<?php
/**
 * Where the gift card sender name comes from.
 *
 * Setting "Gift card sender name field options" (Gift Card Form > Gift card form text & validation):
 * - buyer   (default): the buyer types the sender name on the product form (same as before this setting).
 * - billing : the sender name is the order's billing first name + last name. The product form hides the field.
 * - custom  : one name set by the store is used for every gift card. The product form hides the field.
 * - none    : no sender name. The product form hides the field and the card is saved without a sender name.
 *
 * @package wallet-ready-gift-cards-for-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WALLREGI_SENDER_NAME_MAX_LENGTH' ) ) {
	// The sender_name column is VARCHAR(100); a longer value makes the card insert fail.
	define( 'WALLREGI_SENDER_NAME_MAX_LENGTH', 100 );
}

if ( ! function_exists( 'wallregi_limit_sender_name' ) ) {
	/**
	 * Trim, collapse spaces and cap a sender name to the column length.
	 *
	 * @param string $name Raw name.
	 * @return string
	 */
	function wallregi_limit_sender_name( $name ) {
		$name = trim( (string) preg_replace( '/\s+/u', ' ', (string) $name ) );
		if ( function_exists( 'mb_substr' ) ) {
			return trim( mb_substr( $name, 0, WALLREGI_SENDER_NAME_MAX_LENGTH ) );
		}
		return trim( substr( $name, 0, WALLREGI_SENDER_NAME_MAX_LENGTH ) );
	}
}

if ( ! function_exists( 'wallregi_get_sender_name_custom' ) ) {
	/**
	 * The store-defined sender name used when the source is "custom".
	 *
	 * @return string
	 */
	function wallregi_get_sender_name_custom() {
		$settings = get_option( 'wallregi_settings', array() );
		$value    = ( is_array( $settings ) && isset( $settings['sender_name_custom'] ) ) ? (string) $settings['sender_name_custom'] : '';
		return wallregi_limit_sender_name( sanitize_text_field( $value ) );
	}
}

if ( ! function_exists( 'wallregi_get_sender_name_source' ) ) {
	/**
	 * Current sender name source: 'buyer', 'billing', 'custom' or 'none'.
	 *
	 * "custom" with an empty name falls back to "buyer", so a card never ends up without a sender.
	 *
	 * @return string
	 */
	function wallregi_get_sender_name_source() {
		$settings = get_option( 'wallregi_settings', array() );
		$source   = ( is_array( $settings ) && isset( $settings['sender_name_source'] ) ) ? (string) $settings['sender_name_source'] : 'buyer';
		if ( ! in_array( $source, array( 'buyer', 'billing', 'custom', 'none' ), true ) ) {
			$source = 'buyer';
		}
		if ( 'custom' === $source && '' === wallregi_get_sender_name_custom() ) {
			$source = 'buyer';
		}

		/**
		 * Filter where the gift card sender name comes from.
		 *
		 * @param string $source 'buyer', 'billing', 'custom' or 'none'.
		 */
		$source = (string) apply_filters( 'wallregi_sender_name_source', $source );

		return in_array( $source, array( 'buyer', 'billing', 'custom', 'none' ), true ) ? $source : 'buyer';
	}
}

if ( ! function_exists( 'wallregi_sender_name_is_buyer_entered' ) ) {
	/**
	 * Whether the buyer types the sender name on the product form (field shown and required).
	 *
	 * @return bool
	 */
	function wallregi_sender_name_is_buyer_entered() {
		return 'buyer' === wallregi_get_sender_name_source();
	}
}

if ( ! function_exists( 'wallregi_get_cart_sender_name' ) ) {
	/**
	 * Sender name to store on the cart line when a gift card is added to the cart.
	 *
	 * Billing mode stores the logged-in customer's billing name when known; otherwise it stays empty
	 * and is filled from the order at checkout.
	 *
	 * @param string $typed Name the buyer typed (sanitized).
	 * @return string
	 */
	function wallregi_get_cart_sender_name( $typed ) {
		$source = wallregi_get_sender_name_source();
		if ( 'none' === $source ) {
			return '';
		}
		if ( 'custom' === $source ) {
			return wallregi_get_sender_name_custom();
		}
		if ( 'billing' === $source ) {
			$name = '';
			if ( function_exists( 'WC' ) && WC()->customer instanceof WC_Customer ) {
				$name = WC()->customer->get_billing_first_name() . ' ' . WC()->customer->get_billing_last_name();
			}
			return wallregi_limit_sender_name( $name );
		}
		return wallregi_limit_sender_name( $typed );
	}
}

if ( ! function_exists( 'wallregi_resolve_order_giftcard_sender_name' ) ) {
	/**
	 * Final sender name for a gift card line on an order.
	 *
	 * @param string        $current Name already on the line (from the cart).
	 * @param WC_Order|null $order   Order.
	 * @return string
	 */
	function wallregi_resolve_order_giftcard_sender_name( $current, $order ) {
		$source = wallregi_get_sender_name_source();
		$name   = (string) $current;

		if ( 'none' === $source ) {
			$name = '';
		} elseif ( 'custom' === $source ) {
			$name = wallregi_get_sender_name_custom();
		} elseif ( 'billing' === $source && $order instanceof WC_Order ) {
			$billing = wallregi_limit_sender_name( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			if ( '' !== $billing ) {
				$name = $billing;
			}
		}

		/**
		 * Filter the sender name saved on a gift card order line.
		 *
		 * @param string        $name    Sender name.
		 * @param string        $source  'buyer', 'billing' or 'custom'.
		 * @param WC_Order|null $order   Order.
		 * @param string        $current Name that was on the cart line.
		 */
		$name = (string) apply_filters( 'wallregi_resolved_giftcard_sender_name', $name, $source, $order, (string) $current );

		return wallregi_limit_sender_name( $name );
	}
}

if ( ! function_exists( 'wallregi_get_sender_name_cart_display' ) ) {
	/**
	 * Sender name shown on cart and checkout lines.
	 *
	 * @param string $name Name stored on the cart line.
	 * @return string
	 */
	function wallregi_get_sender_name_cart_display( $name ) {
		$name = (string) $name;
		if ( '' === trim( $name ) && 'billing' === wallregi_get_sender_name_source() ) {
			return __( 'Your billing name', 'wallet-ready-gift-cards-for-woocommerce' );
		}
		return $name;
	}
}

if ( ! function_exists( 'wallregi_filter_editable_fields_sender_name_source' ) ) {
	/**
	 * Remove the sender name from cart editing when the buyer does not type it.
	 *
	 * @param array $fields Editable field keys.
	 * @return array
	 */
	function wallregi_filter_editable_fields_sender_name_source( $fields ) {
		if ( ! is_array( $fields ) || wallregi_sender_name_is_buyer_entered() ) {
			return $fields;
		}
		return array_values( array_diff( $fields, array( 'sender_name' ) ) );
	}
	add_filter( 'wallregi_editable_giftcard_fields', 'wallregi_filter_editable_fields_sender_name_source', 20 );
}

if ( ! function_exists( 'wallregi_sync_order_sender_names' ) ) {
	/**
	 * Fill the sender name on an order's gift card lines once the checkout is final.
	 *
	 * The Blocks checkout creates the order lines before the shopper types the billing name,
	 * so billing mode (and a custom name changed meanwhile) is applied again here.
	 *
	 * @param WC_Order|int $order Order or order ID.
	 */
	function wallregi_sync_order_sender_names( $order ) {
		if ( wallregi_sender_name_is_buyer_entered() ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$changed = false;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$data = $item->get_meta( '_wallregi_giftcard_data', true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$name = wallregi_resolve_order_giftcard_sender_name( $data['sender_name'] ?? '', $order );
			if ( ( '' === $name && 'none' !== wallregi_get_sender_name_source() ) || ( ( $data['sender_name'] ?? '' ) === $name && $item->get_meta( 'giftcard_sender_name', true ) === $name ) ) {
				continue;
			}
			$data['sender_name'] = $name;
			$item->update_meta_data( '_wallregi_giftcard_data', $data );
			$item->update_meta_data( 'giftcard_sender_name', $name );
			$item->save();
			$changed = true;
		}
		if ( $changed ) {
			$order->save();
		}
	}
	add_action(
		'woocommerce_checkout_order_processed',
		static function ( $order_id, $posted_data = array(), $order = null ) {
			wallregi_sync_order_sender_names( $order instanceof WC_Order ? $order : $order_id );
		},
		5,
		3
	);
	add_action( 'woocommerce_store_api_checkout_order_processed', 'wallregi_sync_order_sender_names', 5 );
}
