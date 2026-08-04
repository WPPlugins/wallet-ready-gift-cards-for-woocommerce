<?php
/**
 * Gift card recipient phone validation rules and helpers.
 *
 * @package Wallet_Ready_Gift_Cards
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Example placeholders keyed by WooCommerce base country (ISO).
 *
 * @return array<string, array{intl:string,local:string}>
 */
function wallregi_giftcard_phone_country_examples() {
	$examples = array(
		'US' => array(
			'intl'  => '+14155552671',
			'local' => '4155552671',
		),
		'CA' => array(
			'intl'  => '+14165551234',
			'local' => '4165551234',
		),
		'GB' => array(
			'intl'  => '+447911123456',
			'local' => '07911123456',
		),
		'AU' => array(
			'intl'  => '+61412345678',
			'local' => '0412345678',
		),
		'IN' => array(
			'intl'  => '+919876543210',
			'local' => '9876543210',
		),
		'DE' => array(
			'intl'  => '+491701234567',
			'local' => '01701234567',
		),
		'FR' => array(
			'intl'  => '+33612345678',
			'local' => '0612345678',
		),
	);

	/**
	 * Filter default international/local phone examples by store country.
	 *
	 * @param array<string, array{intl:string,local:string}> $examples Country => examples.
	 */
	return (array) apply_filters( 'wallregi_giftcard_phone_country_examples', $examples );
}

/**
 * Store base country for phone examples.
 *
 * @return string ISO 3166-1 alpha-2.
 */
function wallregi_giftcard_phone_store_country() {
	$country = 'US';

	if ( function_exists( 'wc_get_base_location' ) ) {
		$base    = wc_get_base_location();
		$country = isset( $base['country'] ) ? strtoupper( (string) $base['country'] ) : 'US';
	}

	if ( '' === $country ) {
		$country = 'US';
	}

	return $country;
}

/**
 * Admin + storefront phone validation configuration.
 *
 * @return array<string, mixed>
 */
function wallregi_get_giftcard_phone_validation_rules() {
	$country   = wallregi_giftcard_phone_store_country();
	$examples  = wallregi_giftcard_phone_country_examples();
	$defaults  = $examples[ $country ] ?? $examples['US'];
	$require   = 'yes';
	$intl_ph   = (string) $defaults['intl'];
	$local_ph  = (string) $defaults['local'];

	if ( class_exists( 'WALLREGI_SMS_Provider_Registry' ) ) {
		$sms = WALLREGI_SMS_Provider_Registry::get_settings();
		$require = ( isset( $sms['phone_require_country_code'] ) && 'no' === $sms['phone_require_country_code'] ) ? 'no' : 'yes';

		if ( ! empty( $sms['phone_intl_placeholder'] ) ) {
			$intl_ph = sanitize_text_field( (string) $sms['phone_intl_placeholder'] );
		}
		if ( ! empty( $sms['phone_local_placeholder'] ) ) {
			$local_ph = sanitize_text_field( (string) $sms['phone_local_placeholder'] );
		}
	}

	if ( class_exists( 'WALLREGI_GTW_API_Client' ) && function_exists( 'wallregi_gtw_sms_delivery_is_active' ) && wallregi_gtw_sms_delivery_is_active() ) {
		$gtw = WALLREGI_GTW_API_Client::get_settings();
		if ( isset( $gtw['phone_require_country_code'] ) ) {
			$require = ( 'no' === $gtw['phone_require_country_code'] ) ? 'no' : 'yes';
		}
		if ( ! empty( $gtw['phone_intl_placeholder'] ) ) {
			$intl_ph = sanitize_text_field( (string) $gtw['phone_intl_placeholder'] );
		}
		if ( ! empty( $gtw['phone_local_placeholder'] ) ) {
			$local_ph = sanitize_text_field( (string) $gtw['phone_local_placeholder'] );
		}
	}

	$require_intl = ( 'yes' === $require );
	$active_ph    = $require_intl ? $intl_ph : $local_ph;
	$help_intl    = sprintf(
		/* translators: %s: example phone number with country code */
		__( 'Include country code. Example: %s', 'wallet-ready-gift-cards-for-woocommerce' ),
		$intl_ph
	);
	$help_local   = sprintf(
		/* translators: %s: example local phone number without country code */
		__( 'Enter number without country code. Example: %s', 'wallet-ready-gift-cards-for-woocommerce' ),
		$local_ph
	);

	$rules = array(
		'require_country_code' => $require,
		'placeholder'          => $intl_ph,
		'local_placeholder'    => $local_ph,
		'active_placeholder'   => $active_ph,
		'help_text_intl'       => $help_intl,
		'help_text_local'      => $help_local,
		'active_help_text'     => $require_intl ? $help_intl : $help_local,
		'min_digits'           => 7,
		'max_digits'           => 15,
		'min_intl_digits'      => 8,
		'max_intl_digits'      => 15,
		'messages'             => array(
			'required'      => __( 'Please enter a recipient phone number.', 'wallet-ready-gift-cards-for-woocommerce' ),
			'invalid_intl'  => sprintf(
				/* translators: %s: example phone number with country code */
				__( 'Include country code (example: %s).', 'wallet-ready-gift-cards-for-woocommerce' ),
				$intl_ph
			),
			'invalid_local' => sprintf(
				/* translators: %s: example local phone number without country code */
				__( 'Enter a valid phone number without country code (example: %s).', 'wallet-ready-gift-cards-for-woocommerce' ),
				$local_ph
			),
		),
	);

	/**
	 * Filter recipient phone validation rules for admin and storefront.
	 *
	 * @param array<string, mixed> $rules Validation config.
	 */
	return (array) apply_filters( 'wallregi_giftcard_phone_validation_rules', $rules );
}

/**
 * Validate and normalize a recipient phone for SMS delivery.
 *
 * @param mixed $raw      Raw input.
 * @param bool  $required Whether empty is an error.
 * @return string|\WP_Error Sanitized phone or error.
 */
function wallregi_validate_giftcard_phone( $raw, $required = true ) {
	$clean = wallregi_sanitize_giftcard_phone( $raw );

	if ( '' === $clean ) {
		if ( $required ) {
			$rules = wallregi_get_giftcard_phone_validation_rules();
			return new WP_Error(
				'wallregi_phone_required',
				$rules['messages']['required'] ?? __( 'Please enter a recipient phone number.', 'wallet-ready-gift-cards-for-woocommerce' )
			);
		}
		return '';
	}

	$rules         = wallregi_get_giftcard_phone_validation_rules();
	$require_intl  = ( 'yes' === ( $rules['require_country_code'] ?? 'yes' ) );
	$min_local     = max( 1, (int) ( $rules['min_digits'] ?? 7 ) );
	$max_local     = max( $min_local, (int) ( $rules['max_digits'] ?? 15 ) );
	$min_intl      = max( 1, (int) ( $rules['min_intl_digits'] ?? 8 ) );
	$max_intl      = max( $min_intl, (int) ( $rules['max_intl_digits'] ?? 15 ) );

	if ( $require_intl ) {
		if ( '+' !== $clean[0] ) {
			return new WP_Error(
				'wallregi_phone_invalid_intl',
				$rules['messages']['invalid_intl'] ?? __( 'Include country code.', 'wallet-ready-gift-cards-for-woocommerce' )
			);
		}

		$digits = substr( $clean, 1 );
		if ( ! preg_match( '/^\d+$/', $digits ) ) {
			return new WP_Error(
				'wallregi_phone_invalid_intl',
				$rules['messages']['invalid_intl'] ?? __( 'Include country code.', 'wallet-ready-gift-cards-for-woocommerce' )
			);
		}

		$length = strlen( $digits );
		if ( $length < $min_intl || $length > $max_intl ) {
			return new WP_Error(
				'wallregi_phone_invalid_intl',
				$rules['messages']['invalid_intl'] ?? __( 'Include country code.', 'wallet-ready-gift-cards-for-woocommerce' )
			);
		}

		return '+' . $digits;
	}

	if ( '+' === $clean[0] ) {
		return new WP_Error(
			'wallregi_phone_invalid_local',
			$rules['messages']['invalid_local'] ?? __( 'Enter a valid phone number without country code.', 'wallet-ready-gift-cards-for-woocommerce' )
		);
	}

	if ( ! preg_match( '/^\d+$/', $clean ) ) {
		return new WP_Error(
			'wallregi_phone_invalid_local',
			$rules['messages']['invalid_local'] ?? __( 'Enter a valid phone number without country code.', 'wallet-ready-gift-cards-for-woocommerce' )
		);
	}

	$length = strlen( $clean );
	if ( $length < $min_local || $length > $max_local ) {
		return new WP_Error(
			'wallregi_phone_invalid_local',
			$rules['messages']['invalid_local'] ?? __( 'Enter a valid phone number without country code.', 'wallet-ready-gift-cards-for-woocommerce' )
		);
	}

	/**
	 * Filter validated local-format phone before persistence.
	 *
	 * @param string $clean Sanitized digits-only phone.
	 * @param mixed  $raw   Original input.
	 */
	return (string) apply_filters( 'wallregi_giftcard_recipient_phone_validated', $clean, $raw );
}
