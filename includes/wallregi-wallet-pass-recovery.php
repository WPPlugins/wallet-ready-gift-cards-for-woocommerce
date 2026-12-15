<?php
/**
 * Wallet pass recovery and email hold.
 *
 * Wallet passes are created on another server (ePasscard or GiftToWallet). When that fails while a gift card is
 * issued, the card is checked again later: at most 3 times, 5 minutes apart. Each check re-reads the card from the
 * database and stops as soon as it has a pass, and creation runs under a per-card database lock, so a card never
 * gets a second pass.
 *
 * While a wallet provider is active and a card that should get a pass has none, its gift card email and SMS are
 * not sent: they wait with status 4 ("Waiting for wallet pass") and go out as soon as the pass exists.
 *
 * @package Wallet_Ready_Gift_Cards_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WALLREGI_WALLET_PASS_RECOVERY_HOOK' ) ) {
	define( 'WALLREGI_WALLET_PASS_RECOVERY_HOOK', 'wallregi_wallet_pass_recovery_check' );
}

if ( ! defined( 'WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS' ) ) {
	// wx_gift_cards.email_status and sms_status: 0 pending, 1 sent, 2 failed, 3 sending, 4 waiting for the wallet pass.
	define( 'WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS', 4 );
}

/**
 * Register hooks.
 *
 * @return void
 */
function wallregi_wallet_pass_recovery_init() {
	// After the providers' own attempt (priority 15) on the same hooks.
	add_action( 'wallregi_giftcard_created', 'wallregi_wallet_pass_recovery_on_created', 99, 1 );
	add_action( 'wallregi_giftcard_created_by_admin', 'wallregi_wallet_pass_recovery_on_created', 99, 1 );
	add_action( WALLREGI_WALLET_PASS_RECOVERY_HOOK, 'wallregi_wallet_pass_recovery_run', 10, 2 );

	// SMS extension: hold the SMS while the pass is missing (an admin "Resend" is never held).
	add_filter( 'wallregi_should_send_giftcard_sms', 'wallregi_wallet_pass_filter_native_sms', 5, 3 );

	// A pass was created (any path: issue, retry, admin "Generate pass", GTW dashboard): send what was waiting.
	add_action( 'wallregi_epass_pass_issued', 'wallregi_wallet_pass_on_pass_created', 99, 1 );
	add_action( 'wallregi_gtw_after_issue', 'wallregi_wallet_pass_on_pass_created', 99, 1 );

	// Safety net: release waiting emails / SMS whose pass appeared another way, or that no longer need one.
	add_action( 'wallregi_cron_after_email_queue', 'wallregi_wallet_pass_sweep_waiting_emails', 20, 0 );
}

/*
 * ----------------------------------------------------------------------
 * Per-card lock
 * ----------------------------------------------------------------------
 */

/**
 * Name of the MySQL lock that guards pass creation for one gift card.
 * Lock names are server-wide and at most 64 characters, so they are scoped by database and table prefix.
 *
 * @param int $giftcard_id Gift card row ID.
 * @return string
 */
function wallregi_wallet_pass_lock_name( $giftcard_id ) {
	global $wpdb;
	$scope = substr( md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $wpdb->prefix ), 0, 12 );
	return 'wallregi_pass_' . $scope . '_' . absint( $giftcard_id );
}

/**
 * Take the pass-creation lock for a gift card (ePasscard and GiftToWallet use the same lock).
 *
 * @param int $giftcard_id Gift card row ID.
 * @param int $wait        Seconds to wait for the lock (0 = do not wait).
 * @return bool True when the lock is held (or the database has no named locks), false when another request holds it.
 */
function wallregi_wallet_pass_lock( $giftcard_id, $wait = 0 ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named lock, nothing to cache.
	$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', wallregi_wallet_pass_lock_name( $giftcard_id ), max( 0, (int) $wait ) ) );
	if ( null === $got ) {
		// No named locks on this database (or the query failed): carry on as before rather than block issuance.
		return true;
	}
	return '1' === (string) $got;
}

/**
 * Release the pass-creation lock for a gift card.
 *
 * @param int $giftcard_id Gift card row ID.
 * @return void
 */
function wallregi_wallet_pass_unlock( $giftcard_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL named lock, nothing to cache.
	$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', wallregi_wallet_pass_lock_name( $giftcard_id ) ) );
}

/*
 * ----------------------------------------------------------------------
 * Card state
 * ----------------------------------------------------------------------
 */

/**
 * Maximum automatic checks after the first attempt.
 *
 * @return int
 */
function wallregi_wallet_pass_recovery_max_attempts() {
	/**
	 * Filter how many times a missing wallet pass is checked again (default 3, at most 10).
	 *
	 * @param int $attempts Attempts.
	 */
	return max( 0, min( 10, (int) apply_filters( 'wallregi_wallet_pass_recovery_max_attempts', 3 ) ) );
}

/**
 * Seconds between checks.
 *
 * @return int
 */
function wallregi_wallet_pass_recovery_interval() {
	/**
	 * Filter the wait between wallet pass checks in seconds (default 5 minutes, at least 1 minute).
	 *
	 * @param int $seconds Seconds.
	 */
	return max( MINUTE_IN_SECONDS, (int) apply_filters( 'wallregi_wallet_pass_recovery_interval', 5 * MINUTE_IN_SECONDS ) );
}

/**
 * Wallet provider whose passes are recovered and waited for, or '' when none applies.
 *
 * The ePasscard handler is in core; other providers (GiftToWallet) opt in through the
 * `wallregi_wallet_pass_recovery_providers` filter and answer `wallregi_wallet_pass_recovery_attempt` and
 * `wallregi_wallet_pass_expected`.
 *
 * @return string
 */
function wallregi_wallet_pass_recovery_active_provider() {
	if ( ! function_exists( 'wallregi_get_wallet_provider' ) ) {
		return '';
	}

	$provider = wallregi_get_wallet_provider();
	if ( 'epasscard' === $provider && ( ! function_exists( 'wallregi_wallet_should_use_epasscard' ) || ! wallregi_wallet_should_use_epasscard() ) ) {
		return '';
	}

	/**
	 * Wallet providers that support automatic pass recovery.
	 *
	 * @param string[] $providers Provider slugs.
	 */
	$providers = (array) apply_filters( 'wallregi_wallet_pass_recovery_providers', array( 'epasscard' ) );

	return in_array( $provider, $providers, true ) ? $provider : '';
}

/**
 * Fresh gift card row.
 *
 * @param int $giftcard_id Gift card row ID.
 * @return array<string, mixed>|null
 */
function wallregi_wallet_pass_recovery_get_row( $giftcard_id ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Needs the current row, not a cached copy.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE `id` = %d LIMIT 1',
			wallregi_giftcard_db_table_name(),
			absint( $giftcard_id )
		),
		ARRAY_A
	);

	return is_array( $row ) ? $row : null;
}

/**
 * Whether the gift card already has a wallet pass (link or ePasscard pass ID) saved in the store.
 *
 * @param array<string, mixed> $row Gift card row.
 * @return bool
 */
function wallregi_wallet_pass_recovery_row_has_pass( array $row ) {
	$epass = array();
	if ( ! empty( $row['epass_data'] ) && is_string( $row['epass_data'] ) ) {
		$decoded = json_decode( $row['epass_data'], true );
		$epass   = is_array( $decoded ) ? $decoded : array();
	}
	if ( ! empty( $epass['passUid'] ) || '' !== trim( (string) ( $epass['passLink'] ?? '' ) ) ) {
		return true;
	}

	return function_exists( 'wallregi_giftcard_get_pass_link_for_row' )
		&& '' !== trim( (string) wallregi_giftcard_get_pass_link_for_row( $row ) );
}

/**
 * Whether a card still needs a pass (exists, not cancelled or expired, and has none).
 *
 * @param array<string, mixed>|null $row Gift card row.
 * @return bool
 */
function wallregi_wallet_pass_recovery_row_needs_pass( $row ) {
	if ( ! is_array( $row ) ) {
		return false;
	}
	if ( in_array( (string) ( $row['status'] ?? '' ), array( 'cancelled', 'expired' ), true ) ) {
		return false;
	}
	return ! wallregi_wallet_pass_recovery_row_has_pass( $row );
}

/**
 * Whether the active provider creates a pass for this card automatically (for example a pass template is set
 * for ePasscard, or GiftToWallet is enabled for the product). Cards that will never get a pass are not
 * retried and their email is never held.
 *
 * @param array<string, mixed> $row      Gift card row.
 * @param string               $provider Optional provider slug (defaults to the active one).
 * @return bool
 */
function wallregi_wallet_pass_expected_for_row( array $row, $provider = '' ) {
	$provider = '' !== $provider ? (string) $provider : wallregi_wallet_pass_recovery_active_provider();
	if ( '' === $provider ) {
		return false;
	}

	/**
	 * Whether a wallet pass is expected for this card from the given provider.
	 *
	 * @param bool                 $expected Default false; providers answer for themselves.
	 * @param array<string, mixed> $row      Gift card row.
	 * @param string               $provider Provider slug.
	 */
	return (bool) apply_filters( 'wallregi_wallet_pass_expected', false, $row, $provider );
}

/*
 * ----------------------------------------------------------------------
 * Recovery
 * ----------------------------------------------------------------------
 */

/**
 * Schedule a check for a gift card's missing pass.
 *
 * @param int $giftcard_id Gift card row ID.
 * @param int $attempt     Attempt number (1-based).
 * @return bool
 */
function wallregi_wallet_pass_recovery_schedule( $giftcard_id, $attempt ) {
	$giftcard_id = absint( $giftcard_id );
	$attempt     = absint( $attempt );
	if ( $giftcard_id <= 0 || $attempt < 1 || $attempt > wallregi_wallet_pass_recovery_max_attempts() ) {
		return false;
	}

	$args = array( $giftcard_id, $attempt );
	$when = time() + wallregi_wallet_pass_recovery_interval();

	if ( function_exists( 'as_schedule_single_action' ) ) {
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( WALLREGI_WALLET_PASS_RECOVERY_HOOK, $args, 'wallregi-wallet-pass' ) ) {
			return true;
		}
		return (bool) as_schedule_single_action( $when, WALLREGI_WALLET_PASS_RECOVERY_HOOK, $args, 'wallregi-wallet-pass' );
	}

	if ( wp_next_scheduled( WALLREGI_WALLET_PASS_RECOVERY_HOOK, $args ) ) {
		return true;
	}
	return (bool) wp_schedule_single_event( $when, WALLREGI_WALLET_PASS_RECOVERY_HOOK, $args );
}

/**
 * Whether automatic retries are on for a card.
 *
 * @param int $giftcard_id Gift card row ID.
 * @return bool
 */
function wallregi_wallet_pass_recovery_enabled( $giftcard_id ) {
	/**
	 * Filter whether missing wallet passes are retried automatically.
	 *
	 * @param bool $enabled     Default true.
	 * @param int  $giftcard_id Gift card row ID.
	 */
	return (bool) apply_filters( 'wallregi_wallet_pass_recovery_enabled', true, absint( $giftcard_id ) );
}

/**
 * After a card is issued: if the provider could not create its pass, schedule the first check.
 *
 * @param int $giftcard_id Gift card row ID.
 * @return void
 */
function wallregi_wallet_pass_recovery_on_created( $giftcard_id ) {
	if ( ! wallregi_wallet_pass_recovery_enabled( $giftcard_id ) ) {
		return;
	}
	$provider = wallregi_wallet_pass_recovery_active_provider();
	if ( '' === $provider ) {
		return;
	}
	$row = wallregi_wallet_pass_recovery_get_row( $giftcard_id );
	if ( ! wallregi_wallet_pass_recovery_row_needs_pass( $row ) || ! wallregi_wallet_pass_expected_for_row( $row, $provider ) ) {
		return;
	}

	wallregi_wallet_pass_recovery_schedule( $giftcard_id, 1 );
}

/**
 * One scheduled check: create the missing pass if the card still has none.
 *
 * @param int $giftcard_id Gift card row ID.
 * @param int $attempt     Attempt number (1-based).
 * @return void
 */
function wallregi_wallet_pass_recovery_run( $giftcard_id, $attempt = 1 ) {
	$giftcard_id = absint( $giftcard_id );
	$attempt     = max( 1, absint( $attempt ) );

	$row = wallregi_wallet_pass_recovery_get_row( $giftcard_id );
	if ( ! wallregi_wallet_pass_recovery_row_needs_pass( $row ) ) {
		if ( is_array( $row ) && wallregi_wallet_pass_recovery_row_has_pass( $row ) ) {
			wallregi_wallet_pass_on_pass_created( $giftcard_id );
		}
		return;
	}

	$provider = wallregi_wallet_pass_recovery_active_provider();
	if ( '' === $provider ) {
		return;
	}

	/**
	 * Try once more to create a gift card's missing wallet pass.
	 *
	 * Handlers for the given provider must re-check the card under `wallregi_wallet_pass_lock()` and never create a
	 * second pass. Return true when the pass exists, WP_Error when the attempt failed (code
	 * `wallregi_wallet_pass_outcome_unknown` stops further checks), false when there is nothing to do.
	 *
	 * @param true|false|WP_Error|null $result      Null when no handler ran.
	 * @param int                      $giftcard_id Gift card row ID.
	 * @param string                   $provider    Wallet provider slug.
	 * @param int                      $attempt     Attempt number (1-based).
	 */
	$result = apply_filters( 'wallregi_wallet_pass_recovery_attempt', null, $giftcard_id, $provider, $attempt );

	$row = wallregi_wallet_pass_recovery_get_row( $giftcard_id );
	if ( is_array( $row ) && wallregi_wallet_pass_recovery_row_has_pass( $row ) ) {
		wallregi_wallet_pass_recovery_order_note(
			$row,
			sprintf(
				/* translators: 1: gift card number, 2: attempt number */
				__( 'Wallet pass for gift card %1$s was created on automatic retry %2$d.', 'wallet-ready-gift-cards-for-woocommerce' ),
				(string) ( $row['giftcard_number'] ?? '' ),
				$attempt
			)
		);
		// Usually already released by the pass-created hook; harmless when it was.
		wallregi_wallet_pass_on_pass_created( $giftcard_id );
		/**
		 * A missing wallet pass was created by an automatic retry.
		 *
		 * @param int    $giftcard_id Gift card row ID.
		 * @param string $provider    Wallet provider slug.
		 * @param int    $attempt     Attempt number.
		 */
		do_action( 'wallregi_wallet_pass_recovered', $giftcard_id, $provider, $attempt );
		return;
	}

	if ( ! is_wp_error( $result ) || ! is_array( $row ) ) {
		// Nothing to do for this card (provider not configured for it, card no longer eligible, or no handler).
		return;
	}

	$code = (string) $result->get_error_code();

	if ( 'wallregi_wallet_pass_outcome_unknown' === $code ) {
		wallregi_wallet_pass_recovery_give_up( $row, $provider, $result, $attempt, true );
		return;
	}

	if ( $attempt < wallregi_wallet_pass_recovery_max_attempts() ) {
		wallregi_wallet_pass_recovery_schedule( $giftcard_id, $attempt + 1 );
		return;
	}

	if ( 'wallregi_wallet_pass_busy' !== $code ) {
		wallregi_wallet_pass_recovery_give_up( $row, $provider, $result, $attempt, false );
	}
}

/**
 * Stop checking a card and tell the store.
 *
 * @param array<string, mixed> $row      Gift card row.
 * @param string               $provider Wallet provider slug.
 * @param WP_Error             $error    Last error.
 * @param int                  $attempt  Last attempt number.
 * @param bool                 $unknown  True when the provider could not confirm whether it created something.
 * @return void
 */
function wallregi_wallet_pass_recovery_give_up( array $row, $provider, WP_Error $error, $attempt, $unknown ) {
	$number = (string) ( $row['giftcard_number'] ?? '' );
	$reason = wp_strip_all_tags( (string) $error->get_error_message() );

	if ( $unknown ) {
		$note = sprintf(
			/* translators: 1: gift card number, 2: error message */
			__( 'Wallet pass for gift card %1$s: the pass service did not confirm whether it created the card (%2$s). It is not retried automatically. Check the pass service, then use "Generate pass" or "Retry" on the gift card dashboard.', 'wallet-ready-gift-cards-for-woocommerce' ),
			$number,
			$reason
		);
	} else {
		$note = sprintf(
			/* translators: 1: gift card number, 2: number of retries, 3: error message */
			__( 'Wallet pass for gift card %1$s could not be created after %2$d automatic retries (%3$s). Use "Generate pass" on the gift card dashboard to try again.', 'wallet-ready-gift-cards-for-woocommerce' ),
			$number,
			$attempt,
			$reason
		);
	}

	// The checks are over: send the waiting gift card email now, without the wallet pass, so the recipient still
	// gets the card (code and PDF). Before, it waited until someone created the pass by hand.
	$email_sent = wallregi_wallet_pass_send_waiting_email_without_pass( absint( $row['id'] ?? 0 ) );
	if ( $email_sent ) {
		$note .= ' ' . __( 'The gift card email was sent without the wallet pass.', 'wallet-ready-gift-cards-for-woocommerce' );
	}
	if ( WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS === (int) ( $row['sms_status'] ?? -1 ) ) {
		$note .= ' ' . __( 'The gift card SMS is waiting and is sent as soon as the pass exists.', 'wallet-ready-gift-cards-for-woocommerce' );
	}

	wallregi_wallet_pass_recovery_order_note( $row, $note );

	/**
	 * Automatic wallet pass recovery stopped without a pass.
	 *
	 * @param int      $giftcard_id Gift card row ID.
	 * @param string   $provider    Wallet provider slug.
	 * @param WP_Error $error       Last error.
	 * @param int      $attempt     Last attempt number.
	 * @param bool     $unknown     True when the outcome of the last request is unknown.
	 */
	do_action( 'wallregi_wallet_pass_recovery_failed', absint( $row['id'] ?? 0 ), (string) $provider, $error, (int) $attempt, (bool) $unknown );
}

/**
 * Add a private note to the card's order, when it has one.
 *
 * @param array<string, mixed> $row  Gift card row.
 * @param string               $note Note text.
 * @return void
 */
function wallregi_wallet_pass_recovery_order_note( array $row, $note ) {
	$order_id = absint( $row['order_id'] ?? 0 );
	if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
		return;
	}
	$order = wc_get_order( $order_id );
	if ( $order ) {
		$order->add_order_note( $note );
	}
}

/*
 * ----------------------------------------------------------------------
 * Email / SMS hold
 * ----------------------------------------------------------------------
 */

/**
 * Status column for a delivery channel.
 *
 * @param string $channel email|sms.
 * @return string
 */
function wallregi_wallet_pass_status_column( $channel ) {
	return 'sms' === $channel ? 'sms_status' : 'email_status';
}

/**
 * Whether a gift card email or SMS must wait for the card's wallet pass.
 *
 * True when a wallet provider is active, the card should get a pass from it and has none yet. An admin's
 * explicit "Resend" from the dashboard is never held.
 *
 * @param object|array         $giftcard_data Gift card row.
 * @param array<string, mixed> $extra_data    Send context.
 * @param string               $channel       email|sms.
 * @return bool
 */
function wallregi_wallet_pass_delivery_should_wait( $giftcard_data, array $extra_data = array(), $channel = 'email' ) {
	$channel = 'sms' === $channel ? 'sms' : 'email';
	$row     = is_object( $giftcard_data ) ? get_object_vars( $giftcard_data ) : (array) $giftcard_data;
	$column  = wallregi_wallet_pass_status_column( $channel );
	$wait    = false;

	if ( empty( $extra_data['admin_resend'] ) && empty( $extra_data['skip_wallet_pass_wait'] ) && ! empty( $row['id'] )
		&& in_array( (int) ( $row[ $column ] ?? 0 ), array( 0, 3, WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS ), true ) ) {
		$provider = wallregi_wallet_pass_recovery_active_provider();
		$wait     = '' !== $provider
			&& wallregi_wallet_pass_recovery_row_needs_pass( $row )
			&& wallregi_wallet_pass_expected_for_row( $row, $provider );
	}

	/**
	 * Filter whether a gift card delivery waits for the card's wallet pass.
	 *
	 * @param bool                 $wait          Default decision.
	 * @param object|array         $giftcard_data Gift card row.
	 * @param array<string, mixed> $extra_data    Send context.
	 * @param string               $channel       email|sms.
	 */
	$wait = (bool) apply_filters( 'wallregi_wallet_pass_delivery_should_wait', $wait, $giftcard_data, $extra_data, $channel );

	if ( 'email' === $channel ) {
		/**
		 * Filter whether a gift card email waits for the card's wallet pass.
		 *
		 * @param bool                 $wait          Decision so far.
		 * @param object|array         $giftcard_data Gift card row.
		 * @param array<string, mixed> $extra_data    Send context.
		 */
		$wait = (bool) apply_filters( 'wallregi_wallet_pass_email_should_wait', $wait, $giftcard_data, $extra_data );
	}

	return $wait;
}

/**
 * Whether a gift card email must wait for the card's wallet pass.
 *
 * @param object|array         $giftcard_data Gift card row.
 * @param array<string, mixed> $extra_data    Send context.
 * @return bool
 */
function wallregi_wallet_pass_email_should_wait( $giftcard_data, array $extra_data = array() ) {
	return wallregi_wallet_pass_delivery_should_wait( $giftcard_data, $extra_data, 'email' );
}

/**
 * Whether a gift card SMS must wait for the card's wallet pass.
 *
 * @param object|array         $giftcard_data Gift card row.
 * @param array<string, mixed> $extra_data    Send context.
 * @return bool
 */
function wallregi_wallet_pass_sms_should_wait( $giftcard_data, array $extra_data = array() ) {
	return wallregi_wallet_pass_delivery_should_wait( $giftcard_data, $extra_data, 'sms' );
}

/**
 * Put a card's email or SMS on hold until its wallet pass exists (status 4), and make sure the pass is retried.
 *
 * @param object|array $giftcard_data Gift card row.
 * @param string       $channel       email|sms.
 * @return void
 */
function wallregi_wallet_pass_hold_delivery( $giftcard_data, $channel = 'email' ) {
	global $wpdb;

	$channel     = 'sms' === $channel ? 'sms' : 'email';
	$row         = is_object( $giftcard_data ) ? get_object_vars( $giftcard_data ) : (array) $giftcard_data;
	$giftcard_id = absint( $row['id'] ?? 0 );
	if ( $giftcard_id <= 0 ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table, conditional status change.
	$changed = $wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET %i = %d WHERE `id` = %d AND %i IN (0, 3)',
			wallregi_giftcard_db_table_name(),
			wallregi_wallet_pass_status_column( $channel ),
			WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS,
			$giftcard_id,
			wallregi_wallet_pass_status_column( $channel )
		)
	);
	if ( ! $changed ) {
		return; // Already waiting.
	}

	wallregi_wallet_pass_recovery_order_note(
		$row,
		sprintf(
			'sms' === $channel
				/* translators: %s: gift card number */
				? __( 'Gift card %s: the SMS is waiting for the wallet pass and is sent as soon as the pass exists.', 'wallet-ready-gift-cards-for-woocommerce' )
				/* translators: %s: gift card number */
				: __( 'Gift card %s: the email is waiting for the wallet pass and is sent as soon as the pass exists.', 'wallet-ready-gift-cards-for-woocommerce' ),
			(string) ( $row['giftcard_number'] ?? '' )
		)
	);

	// Make sure the missing pass is being retried (for example a scheduled card that is due now).
	if ( wallregi_wallet_pass_recovery_enabled( $giftcard_id ) ) {
		wallregi_wallet_pass_recovery_schedule( $giftcard_id, 1 );
	}

	if ( 'sms' === $channel ) {
		/**
		 * A gift card SMS was put on hold until the wallet pass exists.
		 *
		 * @param int $giftcard_id Gift card row ID.
		 */
		do_action( 'wallregi_giftcard_sms_waiting_for_pass', $giftcard_id );
	} else {
		/**
		 * A gift card email was put on hold until the wallet pass exists.
		 *
		 * @param int $giftcard_id Gift card row ID.
		 */
		do_action( 'wallregi_giftcard_email_waiting_for_pass', $giftcard_id );
	}
}

/**
 * Put a card's email on hold until its wallet pass exists.
 *
 * @param object|array $giftcard_data Gift card row.
 * @return void
 */
function wallregi_wallet_pass_hold_email( $giftcard_data ) {
	wallregi_wallet_pass_hold_delivery( $giftcard_data, 'email' );
}

/**
 * Put a card's SMS on hold until its wallet pass exists (used by the GiftToWallet SMS queue).
 *
 * @param object|array $giftcard_data Gift card row.
 * @return void
 */
function wallregi_wallet_pass_hold_sms( $giftcard_data ) {
	wallregi_wallet_pass_hold_delivery( $giftcard_data, 'sms' );
}

/**
 * SMS extension send gate: hold the SMS while the card's pass is missing.
 *
 * @param bool                 $should_send   Whether the SMS should be sent.
 * @param object               $giftcard_data Gift card row.
 * @param array<string, mixed> $extra_data    Send context.
 * @return bool
 */
function wallregi_wallet_pass_filter_native_sms( $should_send, $giftcard_data, $extra_data = array() ) {
	if ( ! $should_send ) {
		return $should_send;
	}
	if ( wallregi_wallet_pass_sms_should_wait( $giftcard_data, is_array( $extra_data ) ? $extra_data : array() ) ) {
		wallregi_wallet_pass_hold_sms( $giftcard_data );
		return false;
	}
	return $should_send;
}

/**
 * Release a waiting email (status 4) and, when asked and due, send it now.
 *
 * @param int  $giftcard_id Gift card row ID.
 * @param bool $send_now    Send immediately when due (otherwise the email queue sends it on its next run).
 * @return bool True when the card was waiting and has been released.
 */
function wallregi_wallet_pass_release_waiting_email( $giftcard_id, $send_now = true ) {
	global $wpdb;

	$giftcard_id = absint( $giftcard_id );
	$row         = $giftcard_id > 0 ? wallregi_wallet_pass_recovery_get_row( $giftcard_id ) : null;
	if ( ! is_array( $row ) || WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS !== (int) ( $row['email_status'] ?? -1 ) ) {
		return false;
	}

	$scheduled = (string) ( $row['preferred_date_time'] ?? '' );
	$is_due    = '' === $scheduled || 0 === strpos( $scheduled, '0000-00-00' ) || $scheduled <= current_time( 'mysql' );
	$send_now  = $send_now && $is_due && function_exists( 'wallregi_send_giftcard_email_function' );

	// Sending now: claim it as "sending" (3) so the email queue, which only takes pending (0) cards, cannot send
	// it a second time. Otherwise back to pending and the queue sends it when due.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table, conditional status change.
	$changed = $wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET `email_status` = %d WHERE `id` = %d AND `email_status` = %d',
			wallregi_giftcard_db_table_name(),
			$send_now ? 3 : 0,
			$giftcard_id,
			WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS
		)
	);
	if ( ! $changed ) {
		return false; // Another request released it first.
	}

	if ( $send_now ) {
		wallregi_send_giftcard_email_function( (string) ( $row['giftcard_number'] ?? '' ), array( 'source' => 'wallet_pass_ready', 'claimed' => true ) );
	}

	return true;
}

/**
 * Send a waiting email (status 4) now without the wallet pass, after the automatic pass checks gave up.
 *
 * @param int $giftcard_id Gift card row ID.
 * @return bool True when the email was waiting and was handed to the send function.
 */
function wallregi_wallet_pass_send_waiting_email_without_pass( $giftcard_id ) {
	global $wpdb;

	$giftcard_id = absint( $giftcard_id );
	$row         = $giftcard_id > 0 ? wallregi_wallet_pass_recovery_get_row( $giftcard_id ) : null;
	if ( ! is_array( $row ) || WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS !== (int) ( $row['email_status'] ?? -1 ) ) {
		return false;
	}

	/**
	 * Filter whether a waiting gift card email is sent without the wallet pass when the automatic checks give up.
	 *
	 * @param bool                 $send        Default true.
	 * @param array<string, mixed> $row         Gift card row.
	 */
	if ( ! apply_filters( 'wallregi_wallet_pass_send_email_after_give_up', true, $row ) ) {
		return false;
	}

	$scheduled = (string) ( $row['preferred_date_time'] ?? '' );
	$is_due    = '' === $scheduled || 0 === strpos( $scheduled, '0000-00-00' ) || $scheduled <= current_time( 'mysql' );
	if ( ! $is_due || ! function_exists( 'wallregi_send_giftcard_email_function' ) ) {
		return false;
	}

	// Claim it as "sending" (3) so the email queue cannot send it a second time.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table, conditional status change.
	$changed = $wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET `email_status` = 3, `updated_at` = NOW() WHERE `id` = %d AND `email_status` = %d',
			wallregi_giftcard_db_table_name(),
			$giftcard_id,
			WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS
		)
	);
	if ( ! $changed ) {
		return false;
	}

	wallregi_send_giftcard_email_function(
		(string) ( $row['giftcard_number'] ?? '' ),
		array(
			'source'                => 'wallet_pass_gave_up',
			'skip_wallet_pass_wait' => true,
			'claimed'               => true,
		)
	);

	return true;
}

/**
 * Release a waiting SMS (status 4 → 0). The SMS queue (SMS extension or GiftToWallet) sends it on its next run,
 * at most a minute later; "email + SMS" cards usually get it right after their email instead.
 *
 * @param int $giftcard_id Gift card row ID.
 * @return bool True when the SMS was waiting and has been released.
 */
function wallregi_wallet_pass_release_waiting_sms( $giftcard_id ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table, conditional status change.
	return (bool) $wpdb->query(
		$wpdb->prepare(
			'UPDATE %i SET `sms_status` = 0 WHERE `id` = %d AND `sms_status` = %d',
			wallregi_giftcard_db_table_name(),
			absint( $giftcard_id ),
			WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS
		)
	);
}

/**
 * A pass was created for a card: send what was waiting (email first, so "email + SMS" keeps its order).
 *
 * @param int $giftcard_id Gift card row ID.
 * @return void
 */
function wallregi_wallet_pass_on_pass_created( $giftcard_id ) {
	wallregi_wallet_pass_release_waiting_email( $giftcard_id, true );
	wallregi_wallet_pass_release_waiting_sms( $giftcard_id );
}

/**
 * Every few minutes (with the email queue), release waiting emails / SMS whose card now has a pass (created by a
 * path without a hook) or no longer needs one (wallet provider switched off, product no longer issues passes).
 * The queues then send them on their next run.
 *
 * @return void
 */
function wallregi_wallet_pass_sweep_waiting_emails() {
	global $wpdb;

	if ( get_transient( 'wallregi_wallet_pass_sweep' ) ) {
		return;
	}
	set_transient( 'wallregi_wallet_pass_sweep', 1, 5 * MINUTE_IN_SECONDS );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table; small batch.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE `email_status` = %d OR `sms_status` = %d LIMIT 100',
			wallregi_giftcard_db_table_name(),
			WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS,
			WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS
		),
		ARRAY_A
	);

	foreach ( (array) $rows as $row ) {
		$giftcard_id = absint( $row['id'] ?? 0 );
		if ( WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS === (int) ( $row['email_status'] ?? 0 ) && ! wallregi_wallet_pass_email_should_wait( $row ) ) {
			wallregi_wallet_pass_release_waiting_email( $giftcard_id, false );
		}
		if ( WALLREGI_EMAIL_STATUS_WAITING_FOR_PASS === (int) ( $row['sms_status'] ?? 0 ) && ! wallregi_wallet_pass_sms_should_wait( $row ) ) {
			wallregi_wallet_pass_release_waiting_sms( $giftcard_id );
		}
	}
}

wallregi_wallet_pass_recovery_init();
