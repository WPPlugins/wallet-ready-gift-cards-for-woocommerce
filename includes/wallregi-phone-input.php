<?php
/**
 * Recipient phone input with country code selector (intl-tel-input).
 *
 * Configuration lives in the SMS extension settings (Recipient Phone Number Rules):
 * - phone_country_selector     yes|no
 * - phone_default_country      ISO 3166-1 alpha-2 (empty = store country)
 * - phone_allowed_countries    ISO codes (empty = all countries)
 *
 * When the selector is on, numbers are always stored in E.164 format (+3545551234).
 *
 * @package Wallet_Ready_Gift_Cards
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Raw phone input settings (from the SMS extension), normalized.
 *
 * @return array{enabled: bool, default_country: string, allowed_countries: string[]}
 */
function wallregi_phone_input_settings() {
	$settings = array();
	if ( class_exists( 'WALLREGI_SMS_Provider_Registry' ) ) {
		$settings = WALLREGI_SMS_Provider_Registry::get_settings();
	}

	$enabled = isset( $settings['phone_country_selector'] ) && 'yes' === $settings['phone_country_selector'];

	$allowed = array();
	if ( ! empty( $settings['phone_allowed_countries'] ) && is_array( $settings['phone_allowed_countries'] ) ) {
		foreach ( $settings['phone_allowed_countries'] as $code ) {
			$code = strtoupper( sanitize_key( (string) $code ) );
			if ( 2 === strlen( $code ) ) {
				$allowed[] = $code;
			}
		}
	}
	$allowed = array_values( array_unique( $allowed ) );

	$default = isset( $settings['phone_default_country'] ) ? strtoupper( sanitize_key( (string) $settings['phone_default_country'] ) ) : '';
	if ( 2 !== strlen( $default ) ) {
		$default = function_exists( 'wallregi_giftcard_phone_store_country' ) ? wallregi_giftcard_phone_store_country() : 'US';
	}
	if ( ! empty( $allowed ) && ! in_array( $default, $allowed, true ) ) {
		$default = $allowed[0];
	}

	$result = array(
		'enabled'           => $enabled,
		'default_country'   => $default,
		'allowed_countries' => $allowed,
	);

	/**
	 * Filter recipient phone input (country selector) settings.
	 *
	 * @param array $result enabled, default_country, allowed_countries.
	 */
	return (array) apply_filters( 'wallregi_phone_input_settings', $result );
}

/**
 * Whether the country code selector is active.
 *
 * @return bool
 */
function wallregi_phone_country_selector_enabled() {
	$settings = wallregi_phone_input_settings();
	return ! empty( $settings['enabled'] );
}

/**
 * Country names keyed by lower-case ISO code (WooCommerce, translated to the site language).
 *
 * @return array<string, string>
 */
function wallregi_phone_input_country_names() {
	$names = array();
	if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) ) {
		foreach ( (array) WC()->countries->get_countries() as $code => $name ) {
			$names[ strtolower( (string) $code ) ] = html_entity_decode( wp_strip_all_tags( (string) $name ), ENT_QUOTES, 'UTF-8' );
		}
	}
	return $names;
}

/**
 * Validate a phone number in country-selector mode (E.164) and check the allowed countries.
 *
 * Input without a leading "+" (JavaScript disabled) is treated as a national number of the default country.
 *
 * @param string               $clean Sanitized digits / plus.
 * @param array<string, mixed> $rules Validation rules.
 * @return string|\WP_Error E.164 number or error.
 */
function wallregi_phone_validate_e164( $clean, array $rules ) {
	$settings = wallregi_phone_input_settings();
	$messages = isset( $rules['messages'] ) && is_array( $rules['messages'] ) ? $rules['messages'] : array();
	$invalid  = new WP_Error(
		'wallregi_phone_invalid_intl',
		$messages['invalid_selector'] ?? __( 'Please enter a valid mobile number for the selected country.', 'wallet-ready-gift-cards-for-woocommerce' )
	);

	if ( '+' !== $clean[0] ) {
		$calling = wallregi_giftcard_phone_get_country_calling_code( $settings['default_country'] );
		if ( '' === $calling ) {
			return $invalid;
		}
		// National format: drop the trunk prefix (leading zeros) and add the country calling code.
		$clean = $calling . ltrim( $clean, '0' );
	}

	$digits = substr( $clean, 1 );
	$length = strlen( $digits );
	$min    = max( 1, (int) ( $rules['min_intl_digits'] ?? 8 ) );
	$max    = max( $min, (int) ( $rules['max_intl_digits'] ?? 15 ) );

	if ( ! preg_match( '/^[1-9]\d*$/', $digits ) || $length < $min || $length > $max ) {
		return $invalid;
	}

	if ( ! empty( $settings['allowed_countries'] ) ) {
		$matches = false;
		foreach ( $settings['allowed_countries'] as $country ) {
			$calling = preg_replace( '/\D/', '', wallregi_giftcard_phone_get_country_calling_code( $country ) );
			if ( '' !== $calling && 0 === strpos( $digits, $calling ) ) {
				$matches = true;
				break;
			}
		}
		if ( ! $matches ) {
			return new WP_Error(
				'wallregi_phone_country_not_allowed',
				$messages['country_not_allowed'] ?? __( 'Phone numbers from this country are not accepted.', 'wallet-ready-gift-cards-for-woocommerce' )
			);
		}
	}

	return '+' . $digits;
}

/**
 * Register intl-tel-input and the GiftRocketWP phone input wrapper (enqueued on demand).
 *
 * @return void
 */
function wallregi_register_phone_input_assets() {
	if ( wp_script_is( 'wallregi-phone-input', 'registered' ) ) {
		return;
	}

	$vendor_url = WALLREGI_PLUGIN_URL . 'assets/vendor/intl-tel-input/';
	$vendor_ver = '25.15.1';

	wp_register_style( 'wallregi-intl-tel-input', $vendor_url . 'css/intlTelInput.min.css', array(), $vendor_ver );
	wp_register_script( 'wallregi-intl-tel-input', $vendor_url . 'js/intlTelInput.min.js', array(), $vendor_ver, true );

	wp_register_style(
		'wallregi-phone-input',
		WALLREGI_PLUGIN_URL . 'assets/css/phone-input.css',
		array( 'wallregi-intl-tel-input' ),
		wallregi_asset_version( 'assets/css/phone-input.css' )
	);
	wp_register_script(
		'wallregi-phone-input',
		WALLREGI_PLUGIN_URL . 'assets/js/phone-input.js',
		array( 'wallregi-intl-tel-input' ),
		wallregi_asset_version( 'assets/js/phone-input.js' ),
		true
	);
}
add_action( 'init', 'wallregi_register_phone_input_assets' );

/**
 * Enqueue the phone input assets (no-op when the country selector is off).
 *
 * @return void
 */
function wallregi_enqueue_phone_input_assets() {
	if ( ! wallregi_phone_country_selector_enabled() ) {
		return;
	}

	wallregi_register_phone_input_assets();

	if ( wp_script_is( 'wallregi-phone-input', 'enqueued' ) ) {
		return;
	}

	$settings = wallregi_phone_input_settings();
	$rules    = wallregi_get_giftcard_phone_validation_rules();

	wp_enqueue_style( 'wallregi-phone-input' );
	wp_enqueue_script( 'wallregi-phone-input' );

	$i18n = wallregi_phone_input_country_names();
	$i18n = array_merge(
		$i18n,
		array(
			/* translators: ${countryName} and ${dialCode} are replaced automatically (keep them as they are). */
			'selectedCountryAriaLabel' => __( 'Change country, selected ${countryName} (${dialCode})', 'wallet-ready-gift-cards-for-woocommerce' ),
			'noCountrySelected'        => __( 'Select country', 'wallet-ready-gift-cards-for-woocommerce' ),
			'countryListAriaLabel'     => __( 'List of countries', 'wallet-ready-gift-cards-for-woocommerce' ),
			'searchPlaceholder'        => __( 'Search', 'wallet-ready-gift-cards-for-woocommerce' ),
			'clearSearchAriaLabel'     => __( 'Clear search', 'wallet-ready-gift-cards-for-woocommerce' ),
			'zeroSearchResults'        => __( 'No results found', 'wallet-ready-gift-cards-for-woocommerce' ),
			'oneSearchResult'          => __( '1 result found', 'wallet-ready-gift-cards-for-woocommerce' ),
			/* translators: ${count} is replaced by the number of results (keep it as is). */
			'multipleSearchResults'    => __( '${count} results found', 'wallet-ready-gift-cards-for-woocommerce' ),
		)
	);

	wp_localize_script(
		'wallregi-phone-input',
		'wallregiPhoneInputConfig',
		array(
			'enabled'          => true,
			'defaultCountry'   => strtolower( $settings['default_country'] ),
			'onlyCountries'    => array_map( 'strtolower', $settings['allowed_countries'] ),
			'utilsUrl'         => WALLREGI_PLUGIN_URL . 'assets/vendor/intl-tel-input/js/utils.js?ver=25.15.1',
			'i18n'             => $i18n,
			'messages'         => array(
				'required' => $rules['messages']['required'] ?? __( 'Please enter a recipient phone number.', 'wallet-ready-gift-cards-for-woocommerce' ),
				'invalid'  => $rules['messages']['invalid_selector'] ?? __( 'Please enter a valid mobile number for the selected country.', 'wallet-ready-gift-cards-for-woocommerce' ),
			),
			'minIntlDigits'    => (int) ( $rules['min_intl_digits'] ?? 8 ),
			'maxIntlDigits'    => (int) ( $rules['max_intl_digits'] ?? 15 ),
		)
	);
}
