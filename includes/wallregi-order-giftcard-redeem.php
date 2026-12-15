<?php
/**
 * Shared gift card redemption helpers for orders (checkout session + admin orders).
 *
 * @package Wallet_Ready_Gift_Cards_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gift card numbers and amounts stored on an order.
 *
 * @param WC_Order|null $order Order.
 * @return array<int, array{number: string, amount: float, fee_item_id: int}>
 */
function wallregi_order_get_wallet_redemptions( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return array();
	}
	if ( 'yes' !== $order->get_meta( '_wallregi_giftcard_applied', true ) ) {
		return array();
	}

	$prefix = '_giftcard_discount_';
	$rows   = array();

	foreach ( $order->get_meta_data() as $meta_data ) {
		$data     = $meta_data->get_data();
		$meta_key = isset( $data['key'] ) ? (string) $data['key'] : '';
		if ( strpos( $meta_key, $prefix ) !== 0 ) {
			continue;
		}
		$number = substr( $meta_key, strlen( $prefix ) );
		$amount = isset( $data['value'] ) ? (float) $data['value'] : 0.0;
		if ( $amount <= 0 || '' === $number ) {
			continue;
		}
		$fee_id = (int) $order->get_meta( '_giftcard_fee_item_id_' . $number, true );
		$rows[] = array(
			'number'      => $number,
			'amount'      => $amount,
			'fee_item_id' => $fee_id,
		);
	}

	return $rows;
}

/**
 * Sum of gift card amounts already applied on this order.
 *
 * @param WC_Order $order Order.
 * @return float
 */
function wallregi_order_get_wallet_redemption_total( $order ) {
	$sum = 0.0;
	foreach ( wallregi_order_get_wallet_redemptions( $order ) as $row ) {
		$sum += (float) $row['amount'];
	}
	return $sum;
}

/**
 * Whether a gift card code is already on the order.
 *
 * @param WC_Order $order Order.
 * @param string   $code  Gift card number.
 * @return bool
 */
function wallregi_order_has_giftcard_code( $order, $code ) {
	$code = strtoupper( str_replace( ' ', '-', trim( (string) $code ) ) );
	foreach ( wallregi_order_get_wallet_redemptions( $order ) as $row ) {
		if ( $row['number'] === $code ) {
			return true;
		}
	}
	return false;
}

/**
 * Remaining order total that can still be paid with gift cards (after prior gift card fees).
 *
 * @param WC_Order $order Order.
 * @return float Non-negative amount in store currency units (integer-style amounts).
 */
function wallregi_order_get_remaining_giftcard_payable( $order ) {
	$remaining = (float) $order->get_total();
	return max( 0.0, $remaining );
}

/**
 * Deduct gift card balance and record a transaction for an order redemption.
 *
 * @param WC_Order $order           Order.
 * @param string   $giftcard_number Code.
 * @param int      $discount_amount Amount to deduct.
 * @param string   $context         Context string for hooks (e.g. admin_order, checkout_redeem).
 * @return true|WP_Error
 */
function wallregi_order_redeem_giftcard_balance( $order, $giftcard_number, $discount_amount, $context = 'order_redeem' ) {
	global $wpdb;

	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'wallregi_order', __( 'Invalid order.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$discount_amount = wallregi_round_giftcard_amount( $discount_amount );
	$giftcard_number = strtoupper( str_replace( ' ', '-', trim( (string) $giftcard_number ) ) );
	if ( '' === $giftcard_number || $discount_amount <= 0 ) {
		return new WP_Error( 'wallregi_amount', __( 'Invalid redemption amount.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$order_id = $order->get_id();

	// Atomic, conditional debit: succeeds only if the card is usable and still has enough balance.
	// This prevents two concurrent orders from spending the same balance.
	// `status` is assigned first so it sees the pre-debit balance (MySQL evaluates SET left to right).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE %i SET `status` = IF(`current_amount` - %f <= 0, 'used', `status`), `current_amount` = `current_amount` - %f, `total_redeem` = `total_redeem` + %f WHERE `giftcard_number` = %s AND `current_amount` >= %f AND `status` NOT IN ('cancelled', 'expired') AND (`expiry_date` IS NULL OR `expiry_date` = '0000-00-00' OR `expiry_date` >= %s)",
			wallregi_giftcard_db_table_name(),
			$discount_amount,
			$discount_amount,
			$discount_amount,
			$giftcard_number,
			$discount_amount,
			current_time( 'Y-m-d' )
		)
	);

	if ( ! $updated ) {
		return new WP_Error(
			'wallregi_insufficient_balance',
			sprintf(
				/* translators: %s: gift card code */
				__( 'Gift card %s no longer has enough balance (or is no longer valid). Please review your gift cards and try again.', 'wallet-ready-gift-cards-for-woocommerce' ),
				function_exists( 'wallregi_security_redact_code' ) ? wallregi_security_redact_code( $giftcard_number ) : $giftcard_number
			)
		);
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$giftcard_id = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT `id` FROM %i WHERE `giftcard_number` = %s',
			wallregi_giftcard_db_table_name(),
			$giftcard_number
		)
	);
	$giftcard_id = $giftcard_id ? absint( $giftcard_id ) : 0;

	if ( $giftcard_id ) {
		$transaction_data = array(
			'giftcard_id' => $giftcard_id,
			'amount'      => $discount_amount,
			'order_id'    => (string) $order_id,
			'created_at'  => current_time( 'mysql' ),
			'updated_at'  => current_time( 'mysql' ),
			'created_by'  => get_current_user_id(),
			'updated_by'  => get_current_user_id(),
			'message'     => sprintf(
				/* translators: 1: gift card code, 2: order ID, 3: formatted amount */
				__( 'Gift card %1$s applied for order #%2$d. Discount: %3$s', 'wallet-ready-gift-cards-for-woocommerce' ),
				$giftcard_number,
				$order_id,
				html_entity_decode( wp_strip_all_tags( wc_price( $discount_amount ) ), ENT_QUOTES, 'UTF-8' )
			),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$logged = $wpdb->insert( wallregi_transaction_db_table_name(), $transaction_data );
		if ( false === $logged ) {
			// Keep balance and ledger in step: undo the debit when its ledger row could not be written.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET `current_amount` = `current_amount` + %f, `total_redeem` = GREATEST(0, `total_redeem` - %f), `status` = IF(`status` = 'used', 'active', `status`) WHERE `id` = %d",
					wallregi_giftcard_db_table_name(),
					$discount_amount,
					$discount_amount,
					$giftcard_id
				)
			);
			return new WP_Error(
				'wallregi_ledger_write_failed',
				__( 'The gift card could not be charged right now. Please try again.', 'wallet-ready-gift-cards-for-woocommerce' )
			);
		}

		do_action(
			'wallregi_giftcard_balance_changed',
			$giftcard_id,
			array(
				'order_id'        => (int) $order_id,
				'coupon_code'     => $giftcard_number,
				'discount_amount' => $discount_amount,
				'context'         => $context,
			)
		);
	}

	return true;
}

/**
 * Restore gift card balance after admin removal or order cancel/refund.
 *
 * @param WC_Order $order           Order.
 * @param string   $giftcard_number Code.
 * @param int      $refund_amount   Amount to restore.
 * @param string   $context         Context for hooks.
 * @return true|WP_Error
 */
function wallregi_order_restore_giftcard_balance( $order, $giftcard_number, $refund_amount, $context = 'order_refund_restore' ) {
	global $wpdb;

	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'wallregi_order', __( 'Invalid order.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$refund_amount   = wallregi_round_giftcard_amount( $refund_amount );
	$giftcard_number = strtoupper( str_replace( ' ', '-', trim( (string) $giftcard_number ) ) );
	if ( '' === $giftcard_number || $refund_amount <= 0 ) {
		return new WP_Error( 'wallregi_amount', __( 'Invalid restore amount.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$order_id = $order->get_id();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$giftcard_id = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT `id` FROM %i WHERE `giftcard_number` = %s',
			wallregi_giftcard_db_table_name(),
			$giftcard_number
		)
	);

	if ( ! $giftcard_id ) {
		return new WP_Error( 'wallregi_giftcard_not_found', __( 'Gift card not found.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET `current_amount` = `current_amount` + %f, `total_redeem` = GREATEST(0, `total_redeem` - %f) WHERE `giftcard_number` = %s',
			wallregi_giftcard_db_table_name(),
			$refund_amount,
			$refund_amount,
			$giftcard_number
		)
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$new_balance = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT `current_amount` FROM %i WHERE `giftcard_number` = %s',
			wallregi_giftcard_db_table_name(),
			$giftcard_number
		)
	);

	if ( (float) $new_balance > 0 ) {
		// Only a fully-used card becomes active again; cancelled/expired cards keep their status.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET `status` = %s WHERE `giftcard_number` = %s AND `status` = %s',
				wallregi_giftcard_db_table_name(),
				'active',
				$giftcard_number,
				'used'
			)
		);
	}

	$transaction_data = array(
		'giftcard_id' => (int) $giftcard_id,
		'amount'      => -$refund_amount,
		'order_id'    => (string) $order_id,
		'created_at'  => current_time( 'mysql' ),
		'updated_at'  => current_time( 'mysql' ),
		'created_by'  => get_current_user_id(),
		'updated_by'  => get_current_user_id(),
		'message'     => sprintf(
			/* translators: 1: gift card code, 2: order ID, 3: formatted amount */
			__( 'Gift card %1$s balance restored for order #%2$d. Amount: %3$s', 'wallet-ready-gift-cards-for-woocommerce' ),
			$giftcard_number,
			$order_id,
			html_entity_decode( wp_strip_all_tags( wc_price( $refund_amount ) ), ENT_QUOTES, 'UTF-8' )
		),
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$logged = $wpdb->insert( wallregi_transaction_db_table_name(), $transaction_data );
	if ( false === $logged ) {
		// The balance was given back but the ledger row failed: leave the money with the customer and flag it.
		$order->add_order_note(
			sprintf(
				/* translators: 1: amount, 2: gift card code */
				__( '%1$s was given back to gift card %2$s, but the gift card history could not be updated. Please check the gift card transactions.', 'wallet-ready-gift-cards-for-woocommerce' ),
				html_entity_decode( wp_strip_all_tags( wc_price( $refund_amount ) ), ENT_QUOTES, 'UTF-8' ),
				function_exists( 'wallregi_security_redact_code' ) ? wallregi_security_redact_code( $giftcard_number ) : $giftcard_number
			)
		);
	}

	do_action(
		'wallregi_giftcard_balance_changed',
		(int) $giftcard_id,
		array(
			'order_id'       => (int) $order_id,
			'giftcard_number' => $giftcard_number,
			'refund_amount'  => $refund_amount,
			'context'        => $context,
		)
	);

	return true;
}

// wallregi_round_giftcard_amount() lives in includes/database-functions.php (loaded first).

/**
 * Whether a gift card debit on this order has been restored (cancel/refund) and not re-applied.
 *
 * @param WC_Order $order Order.
 * @param string   $code  Gift card number.
 * @return bool
 */
function wallregi_order_giftcard_debit_is_restored( $order, $code ) {
	return 'yes' === $order->get_meta( '_wallregi_giftcard_restored_' . $code, true );
}

/**
 * Amount currently held (debited and not restored) on an order for one gift card.
 *
 * @param WC_Order $order Order.
 * @param string   $code  Gift card number.
 * @return float
 */
function wallregi_order_get_active_giftcard_debit( $order, $code ) {
	if ( ! $order instanceof WC_Order || 'yes' !== $order->get_meta( '_wallregi_giftcard_applied', true ) ) {
		return 0.0;
	}
	if ( wallregi_order_giftcard_debit_is_restored( $order, $code ) ) {
		return 0.0;
	}
	$amount = wallregi_round_giftcard_amount( $order->get_meta( '_giftcard_discount_' . $code, true ) );
	return wallregi_round_giftcard_amount( $amount - wallregi_order_get_giftcard_partial_restored( $order, $code ) );
}

/**
 * Amount an admin already gave back to the gift card with "Restore to gift card" (partial refunds).
 *
 * @param WC_Order $order Order.
 * @param string   $code  Gift card number.
 * @return float
 */
function wallregi_order_get_giftcard_partial_restored( $order, $code ) {
	if ( ! $order instanceof WC_Order ) {
		return 0.0;
	}
	return wallregi_round_giftcard_amount( $order->get_meta( '_wallregi_giftcard_partial_restored_' . $code, true ) );
}

/**
 * Give part of a gift card payment back to the card (admin "Restore to gift card" on a paid order).
 *
 * Use this for partial refunds of the part paid by gift card: WooCommerce can only refund what went
 * through the payment gateway, so this credits the card directly. It never gives back more than the
 * card paid for this order, and a later cancel/full refund only restores what is left.
 *
 * @param WC_Order $order  Order.
 * @param string   $code   Gift card number.
 * @param mixed    $amount Amount to give back.
 * @return float|WP_Error Amount restored.
 */
function wallregi_order_partial_restore_giftcard( $order, $code, $amount ) {
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'wallregi_order', __( 'Invalid order.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}
	$code   = strtoupper( str_replace( ' ', '-', trim( (string) $code ) ) );
	$amount = wallregi_round_giftcard_amount( $amount );
	if ( '' === $code || $amount <= 0 ) {
		return new WP_Error( 'wallregi_amount', __( 'Enter an amount greater than zero.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	// One restore per order at a time (double clicks, two admins): lock, then re-read the order from the database.
	global $wpdb;
	$lock = 'wallregi_partial_restore_' . (int) $order->get_id();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named lock, nothing to cache.
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
		return new WP_Error( 'wallregi_busy', __( 'Another change to this order is in progress. Please try again.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}
	$result = wallregi_order_partial_restore_giftcard_locked( $order->get_id(), $code, $amount );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named lock, nothing to cache.
	$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );

	return $result;
}

/**
 * Body of wallregi_order_partial_restore_giftcard() (caller holds the per-order lock).
 *
 * @param int    $order_id Order ID.
 * @param string $code     Normalized gift card number.
 * @param float  $amount   Rounded amount.
 * @return float|WP_Error
 */
function wallregi_order_partial_restore_giftcard_locked( $order_id, $code, $amount ) {
	// Drop cached copies so the meta reflects any restore that finished while we waited for the lock.
	clean_post_cache( (int) $order_id );
	if ( function_exists( 'wc_get_container' ) && class_exists( 'Automattic\\WooCommerce\\Caches\\OrderCache' ) ) {
		try {
			wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class )->remove( (int) $order_id );
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}
	$order = wc_get_order( (int) $order_id );
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'wallregi_order', __( 'Invalid order.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	if ( ! wallregi_order_has_giftcard_code( $order, $code ) ) {
		return new WP_Error( 'wallregi_not_applied', __( 'This gift card was not used on this order.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$available = wallregi_order_get_active_giftcard_debit( $order, $code );
	if ( $available <= 0 ) {
		return new WP_Error( 'wallregi_nothing_left', __( 'Everything this gift card paid on this order has already been given back.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}
	if ( $amount > $available + 0.00001 ) {
		return new WP_Error(
			'wallregi_amount_too_high',
			sprintf(
				/* translators: %s: maximum amount */
				__( 'You can give back at most %s to this gift card.', 'wallet-ready-gift-cards-for-woocommerce' ),
				html_entity_decode( wp_strip_all_tags( wc_price( $available, array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' )
			)
		);
	}

	$result = wallregi_order_restore_giftcard_balance( $order, $code, $amount, 'admin_partial_restore' );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$partial = wallregi_round_giftcard_amount( wallregi_order_get_giftcard_partial_restored( $order, $code ) + $amount );
	$order->update_meta_data( '_wallregi_giftcard_partial_restored_' . $code, $partial );
	if ( $amount >= $available - 0.00001 ) {
		// Fully given back: a later cancel/refund must not credit it again.
		$order->update_meta_data( '_wallregi_giftcard_restored_' . $code, 'yes' );
	}
	$order->add_order_note(
		sprintf(
			/* translators: 1: amount, 2: gift card code */
			__( '%1$s given back to gift card %2$s (Restore to gift card).', 'wallet-ready-gift-cards-for-woocommerce' ),
			html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
			function_exists( 'wallregi_security_redact_code' ) ? wallregi_security_redact_code( $code ) : $code
		),
		false,
		true
	);
	$order->save();

	return $amount;
}

/**
 * Make the gift card debits on an order match the target amounts (idempotent).
 *
 * Used at checkout: the first attempt debits; a retried/resumed order only debits or restores the
 * difference, so a balance is never taken twice for the same order. If any debit fails, every change
 * made in this call is rolled back and a WP_Error is returned.
 *
 * @param WC_Order             $order   Order.
 * @param array<string, float> $targets Gift card number => amount to hold on this order.
 * @param string               $context Hook context.
 * @return true|WP_Error
 */
function wallregi_order_sync_giftcard_debits( $order, $targets, $context = 'checkout_redeem' ) {
	if ( ! $order instanceof WC_Order ) {
		return new WP_Error( 'wallregi_order', __( 'Invalid order.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$normalized = array();
	foreach ( (array) $targets as $code => $amount ) {
		$code = strtoupper( str_replace( ' ', '-', trim( (string) $code ) ) );
		if ( '' === $code ) {
			continue;
		}
		$normalized[ $code ] = wallregi_round_giftcard_amount( $amount );
	}

	// Include codes already debited on this order but no longer requested (they must be released).
	foreach ( wallregi_order_get_wallet_redemptions( $order ) as $row ) {
		if ( ! isset( $normalized[ $row['number'] ] ) ) {
			$normalized[ $row['number'] ] = 0.0;
		}
	}

	$done = array(); // code => signed delta applied (for rollback).
	foreach ( $normalized as $code => $target ) {
		$current = wallregi_order_get_active_giftcard_debit( $order, $code );
		$delta   = wallregi_round_giftcard_amount( abs( $target - $current ) ) * ( $target >= $current ? 1 : -1 );
		if ( abs( $delta ) < 0.00001 ) {
			continue;
		}

		$result = $delta > 0
			? wallregi_order_redeem_giftcard_balance( $order, $code, $delta, $context )
			: wallregi_order_restore_giftcard_balance( $order, $code, -$delta, $context . '_adjust' );

		if ( is_wp_error( $result ) ) {
			foreach ( $done as $done_code => $done_delta ) {
				if ( $done_delta > 0 ) {
					wallregi_order_restore_giftcard_balance( $order, $done_code, $done_delta, $context . '_rollback' );
				} else {
					wallregi_order_redeem_giftcard_balance( $order, $done_code, -$done_delta, $context . '_rollback' );
				}
			}
			return $result;
		}
		$done[ $code ] = $delta;
	}

	if ( empty( $done ) ) {
		return true;
	}

	foreach ( $normalized as $code => $target ) {
		if ( ! array_key_exists( $code, $done ) ) {
			continue;
		}
		if ( $target > 0 ) {
			$order->update_meta_data( '_giftcard_discount_' . $code, $target );
		} else {
			$order->delete_meta_data( '_giftcard_discount_' . $code );
		}
		$order->delete_meta_data( '_wallregi_giftcard_restored_' . $code );
		$order->delete_meta_data( '_wallregi_giftcard_partial_restored_' . $code );
	}
	$has_any = false;
	foreach ( $normalized as $target ) {
		if ( $target > 0 ) {
			$has_any = true;
			break;
		}
	}
	if ( $has_any ) {
		$order->update_meta_data( '_wallregi_giftcard_applied', 'yes' );
	}
	$order->save();

	return true;
}

/**
 * Restore every gift card debit on an order exactly once (cancel / refund).
 *
 * @param WC_Order $order   Order.
 * @param string   $context Hook context.
 * @return void
 */
function wallregi_order_restore_all_giftcard_debits( $order, $context = 'order_refund_restore' ) {
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	$changed = false;
	foreach ( wallregi_order_get_wallet_redemptions( $order ) as $row ) {
		if ( wallregi_order_giftcard_debit_is_restored( $order, $row['number'] ) ) {
			continue; // Already restored: never credit the same debit twice.
		}
		// Part may already have been given back with "Restore to gift card".
		$net = wallregi_round_giftcard_amount( $row['amount'] - wallregi_order_get_giftcard_partial_restored( $order, $row['number'] ) );
		if ( $net <= 0 ) {
			$order->update_meta_data( '_wallregi_giftcard_restored_' . $row['number'], 'yes' );
			$changed = true;
			continue;
		}
		$result = wallregi_order_restore_giftcard_balance( $order, $row['number'], $net, $context );
		if ( true === $result ) {
			$order->update_meta_data( '_wallregi_giftcard_restored_' . $row['number'], 'yes' );
			$changed = true;
		}
	}
	if ( $changed ) {
		$order->save();
	}
}

/**
 * Re-apply restored debits when a cancelled/refunded order is moved back to a paid status.
 *
 * @param WC_Order $order Order.
 * @return void
 */
function wallregi_order_reapply_restored_giftcard_debits( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return;
	}
	$changed = false;
	foreach ( wallregi_order_get_wallet_redemptions( $order ) as $row ) {
		if ( ! wallregi_order_giftcard_debit_is_restored( $order, $row['number'] ) ) {
			continue;
		}
		$net = wallregi_round_giftcard_amount( $row['amount'] - wallregi_order_get_giftcard_partial_restored( $order, $row['number'] ) );
		if ( $net <= 0 ) {
			continue; // Fully given back with "Restore to gift card": nothing to charge again.
		}
		$result = wallregi_order_redeem_giftcard_balance( $order, $row['number'], $net, 'order_status_reapply' );
		if ( is_wp_error( $result ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: gift card code, 2: amount */
					__( 'Gift card %1$s could not be charged again (%2$s) after the order was reopened: not enough balance. Please review.', 'wallet-ready-gift-cards-for-woocommerce' ),
					function_exists( 'wallregi_security_redact_code' ) ? wallregi_security_redact_code( $row['number'] ) : $row['number'],
					html_entity_decode( wp_strip_all_tags( wc_price( $net ) ), ENT_QUOTES, 'UTF-8' )
				)
			);
			continue;
		}
		$order->delete_meta_data( '_wallregi_giftcard_restored_' . $row['number'] );
		$changed = true;
	}
	if ( $changed ) {
		$order->save();
	}
}

/**
 * Hours a failed order keeps its gift card balance reserved (Settings > Limits & formatting). 0 = release at once.
 *
 * @return int
 */
function wallregi_get_failed_order_release_hours() {
	$settings = get_option( 'wallregi_settings', array() );
	$hours    = is_array( $settings ) && isset( $settings['failed_order_release_hours'] ) && '' !== $settings['failed_order_release_hours']
		? (int) $settings['failed_order_release_hours']
		: 24;
	/**
	 * Filter how long a failed order keeps its gift card balance reserved.
	 *
	 * @param int $hours Hours (0 = release immediately).
	 */
	return max( 0, (int) apply_filters( 'wallregi_failed_order_release_hours', $hours ) );
}

/**
 * Payment failed: schedule giving the gift card balance back (or do it now when the delay is 0).
 *
 * @param WC_Order $order Order.
 * @return void
 */
function wallregi_schedule_failed_order_giftcard_release( $order ) {
	if ( ! $order instanceof WC_Order || empty( wallregi_order_get_wallet_redemptions( $order ) ) ) {
		return;
	}
	$hours = wallregi_get_failed_order_release_hours();

	// 0 hours: still run from the queue (about a minute later), never inside this status change,
	// so the gateway's own save of this order can't overwrite the cancellation.
	wallregi_queue_failed_order_release( $order->get_id(), time() + max( MINUTE_IN_SECONDS, $hours * HOUR_IN_SECONDS ) );
	if ( 0 === $hours ) {
		$order->add_order_note( __( 'Payment failed. The order will be cancelled shortly and the gift card amount will go back to the card.', 'wallet-ready-gift-cards-for-woocommerce' ) );
		return;
	}
	$order->add_order_note(
		sprintf(
			/* translators: %d: hours */
			_n(
				'Payment failed. The gift card amount stays reserved for %d hour so the customer can retry. If the order is still unpaid then, it is cancelled and the amount goes back to the card.',
				'Payment failed. The gift card amount stays reserved for %d hours so the customer can retry. If the order is still unpaid then, it is cancelled and the amount goes back to the card.',
				$hours,
				'wallet-ready-gift-cards-for-woocommerce'
			),
			$hours
		)
	);
}

/**
 * Queue the job that cancels an unpaid order and gives its gift card amount back (replaces an existing one).
 *
 * @param int $order_id Order ID.
 * @param int $when     Unix timestamp.
 * @return void
 */
function wallregi_queue_failed_order_release( $order_id, $when ) {
	$args = array( 'order_id' => (int) $order_id );
	wallregi_unschedule_failed_order_giftcard_release( $order_id );
	if ( function_exists( 'as_schedule_single_action' ) ) {
		as_schedule_single_action( (int) $when, 'wallregi_release_failed_order_giftcards', $args, 'wallet-ready-gift-cards' );
	} else {
		wp_schedule_single_event( (int) $when, 'wallregi_release_failed_order_giftcards', $args );
	}
}

/**
 * Cancel a pending failed-order release (the order got paid).
 *
 * @param int $order_id Order ID.
 * @return void
 */
function wallregi_unschedule_failed_order_giftcard_release( $order_id ) {
	$args = array( 'order_id' => (int) $order_id );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'wallregi_release_failed_order_giftcards', $args, 'wallet-ready-gift-cards' );
	}
	wp_clear_scheduled_hook( 'wallregi_release_failed_order_giftcards', $args );
}

/**
 * Failed order still unpaid after the waiting time: cancel it, which gives the gift card balance back
 * (the cancelled-status handler restores it exactly once).
 *
 * The order is cancelled rather than only releasing the balance: otherwise its total would still include the
 * gift card discount and the customer could pay the old order later at the reduced price after spending the
 * card elsewhere. The customer can place a new order and use the card again.
 *
 * @param int $order_id Order ID.
 * @return void
 */
function wallregi_release_failed_order_giftcards( $order_id ) {
	$order = wc_get_order( absint( $order_id ) );
	if ( ! $order instanceof WC_Order || empty( wallregi_order_get_wallet_redemptions( $order ) ) ) {
		return;
	}

	if ( $order->has_status( 'pending' ) ) {
		// The customer went back to pay after the failure. Wait while there was recent activity.
		$hours    = max( 1, wallregi_get_failed_order_release_hours() );
		$modified = $order->get_date_modified();
		if ( $modified && ( time() - $modified->getTimestamp() ) < $hours * HOUR_IN_SECONDS ) {
			wallregi_queue_failed_order_release( $order->get_id(), $modified->getTimestamp() + $hours * HOUR_IN_SECONDS );
			return;
		}
	} elseif ( ! $order->has_status( 'failed' ) ) {
		return; // Paid, cancelled or refunded in the meantime: other handlers own the balance.
	}

	$held = 0.0;
	foreach ( wallregi_order_get_wallet_redemptions( $order ) as $row ) {
		$held += wallregi_order_get_active_giftcard_debit( $order, $row['number'] );
	}
	$order->update_status(
		'cancelled',
		$held > 0
			? __( 'Payment failed and the order was not paid in time, so it was cancelled and the gift card amount went back to the card.', 'wallet-ready-gift-cards-for-woocommerce' )
			: __( 'Payment failed and the order was not paid in time, so it was cancelled. The gift card amount had already gone back to the card.', 'wallet-ready-gift-cards-for-woocommerce' )
	);
}
add_action( 'wallregi_release_failed_order_giftcards', 'wallregi_release_failed_order_giftcards', 10, 1 );
