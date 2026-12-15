<?php
/**
 * Physical gift products: shared helpers and safety checks.
 *
 * A gift card product can be marked "Physical" (product meta `_wallregi_physical` = yes) by an extension
 * such as GiftRocketWP Pro. A physical line ships like a normal WooCommerce product and never creates a
 * gift card code, balance, email, PDF or wallet pass.
 *
 * The extension turns the feature on with the `wallregi_physical_gifts_enabled` filter. When it is off
 * (for example Pro deactivated), physical products are not purchasable, so no order is taken without
 * the shipping and gift details. Products without the flag behave exactly as before.
 *
 * @package Wallet_Ready_Gift_Cards
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WALLREGI_PHYSICAL_META' ) ) {
	define( 'WALLREGI_PHYSICAL_META', '_wallregi_physical' );
}

/**
 * Whether an extension has turned physical gifts on.
 *
 * @return bool
 */
function wallregi_physical_gifts_enabled() {
	return (bool) apply_filters( 'wallregi_physical_gifts_enabled', false );
}

/**
 * Whether a gift card product is marked Physical.
 *
 * Reads the product object's meta when an object is given, so a value set during the current save
 * (before it reaches the database) is respected.
 *
 * @param int|WC_Product $product Product or product ID.
 * @return bool
 */
function wallregi_product_is_physical_gift( $product ) {
	if ( $product instanceof WC_Product ) {
		$product_id = $product->get_id();
		$flag       = 'yes' === $product->get_meta( WALLREGI_PHYSICAL_META, true );
	} else {
		$product_id = absint( $product );
		$flag       = $product_id > 0 && 'yes' === get_post_meta( $product_id, WALLREGI_PHYSICAL_META, true );
	}

	return (bool) apply_filters( 'wallregi_product_is_physical_gift', $flag, $product_id );
}

/**
 * Whether a cart line is a physical gift.
 *
 * @param array $cart_item WooCommerce cart line.
 * @return bool
 */
function wallregi_cart_item_is_physical_gift( $cart_item ) {
	return is_array( $cart_item )
		&& ! empty( $cart_item['giftcard_data'] )
		&& is_array( $cart_item['giftcard_data'] )
		&& ! empty( $cart_item['giftcard_data']['is_physical'] );
}

/**
 * Whether an order line is a physical gift (saved at checkout).
 *
 * Old order lines have no flag, so they keep their original gift card behaviour.
 *
 * @param mixed $item Order item.
 * @return bool
 */
function wallregi_order_item_is_physical_gift( $item ) {
	return $item instanceof WC_Order_Item_Product && 'yes' === $item->get_meta( WALLREGI_PHYSICAL_META, true );
}

/**
 * Physical gift products cannot be bought while the feature is off.
 *
 * @param bool       $purchasable Current value.
 * @param WC_Product $product     Product.
 * @return bool
 */
function wallregi_physical_gift_is_purchasable( $purchasable, $product ) {
	if ( ! $purchasable || ! $product instanceof WC_Product || 'wxgiftcard' !== $product->get_type() ) {
		return $purchasable;
	}
	if ( wallregi_product_is_physical_gift( $product ) && ! wallregi_physical_gifts_enabled() ) {
		return false;
	}
	return $purchasable;
}
add_filter( 'woocommerce_is_purchasable', 'wallregi_physical_gift_is_purchasable', 20, 2 );

/**
 * Show the saved gift details (sender, message and the extension's rows) on a physical order line:
 * admin order screen, customer emails, thank-you page and My Account.
 *
 * The rows are saved on the line at checkout (`_wallregi_physical_summary`), so they stay readable
 * even if the extension is later turned off.
 *
 * @param array                 $formatted_meta Formatted meta rows.
 * @param WC_Order_Item_Product $item           Order item.
 * @return array
 */
function wallregi_physical_gift_formatted_meta( $formatted_meta, $item ) {
	if ( ! wallregi_order_item_is_physical_gift( $item ) ) {
		return $formatted_meta;
	}

	$summary = $item->get_meta( '_wallregi_physical_summary', true );
	if ( ! is_array( $summary ) ) {
		return $formatted_meta;
	}

	$index = 0;
	foreach ( $summary as $row ) {
		if ( ! is_array( $row ) || ! isset( $row['label'], $row['value'] ) || '' === trim( (string) $row['value'] ) ) {
			continue;
		}
		++$index;
		$formatted_meta[ 'wallregi_physical_' . $index ] = (object) array(
			'key'           => 'wallregi_physical_' . $index,
			'value'         => (string) $row['value'],
			'display_key'   => esc_html( (string) $row['label'] ),
			'display_value' => wpautop( esc_html( (string) $row['value'] ) ),
		);
	}

	return $formatted_meta;
}
add_filter( 'woocommerce_order_item_get_formatted_meta_data', 'wallregi_physical_gift_formatted_meta', 30, 2 );

/**
 * Keep the internal physical gift fields out of the admin order screen (the readable rows are shown instead).
 *
 * @param array $keys Hidden order item meta keys.
 * @return array
 */
function wallregi_physical_gift_hidden_order_itemmeta( $keys ) {
	return array_merge(
		(array) $keys,
		array( WALLREGI_PHYSICAL_META, '_wallregi_physical_data', '_wallregi_physical_summary', '_wallregi_physical_deliver_by' )
	);
}
add_filter( 'woocommerce_hidden_order_itemmeta', 'wallregi_physical_gift_hidden_order_itemmeta' );

/**
 * Apply an edit from the cart / checkout edit window to a physical gift line.
 *
 * Only the amount, message, sender name, design image and the extension's options can change (a physical
 * gift has no recipient email, phone or send time). Everything is checked again on the server.
 *
 * @param array $cart_item WooCommerce cart line (physical gift).
 * @param array $data      Posted fields (unslashed): giftcard_price, receiver_message, sender_name,
 *                         thumb_image_url and physical_options (array or JSON string).
 * @return array|WP_Error Updated gift data, or error.
 */
function wallregi_update_physical_gift_cart_data( $cart_item, $data ) {
	if ( ! wallregi_physical_gifts_enabled() ) {
		return new WP_Error( 'wallregi_physical_unavailable', __( 'This gift is not available right now.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$giftcard_data = isset( $cart_item['giftcard_data'] ) && is_array( $cart_item['giftcard_data'] ) ? $cart_item['giftcard_data'] : array();
	$product_id    = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : (int) ( $giftcard_data['product_id'] ?? 0 );
	$data          = is_array( $data ) ? $data : array();

	if ( isset( $data['receiver_message'] ) && is_scalar( $data['receiver_message'] ) ) {
		$settings   = get_option( 'wallregi_settings', array() );
		$max_length = isset( $settings['max_mgs_length'] ) ? (int) $settings['max_mgs_length'] : 250;
		$message    = sanitize_textarea_field( (string) $data['receiver_message'] );
		if ( $max_length > 0 && mb_strlen( $message ) > $max_length ) {
			$message = mb_substr( $message, 0, $max_length );
		}
		$giftcard_data['receiver_message'] = $message;
	}

	if ( isset( $data['sender_name'] ) && is_scalar( $data['sender_name'] ) ) {
		$giftcard_data['sender_name'] = sanitize_text_field( (string) $data['sender_name'] );
	}
	$sender_required = function_exists( 'wallregi_sender_name_is_buyer_entered' ) ? wallregi_sender_name_is_buyer_entered() : true;
	if ( $sender_required && '' === trim( (string) ( $giftcard_data['sender_name'] ?? '' ) ) ) {
		return new WP_Error( 'wallregi_physical_invalid', __( 'Missing or invalid gift card fields.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	if ( isset( $data['giftcard_price'] ) && is_scalar( $data['giftcard_price'] ) && '' !== (string) $data['giftcard_price'] ) {
		$giftcard_data['giftcard_price'] = function_exists( 'wallregi_parse_giftcard_amount' )
			? wallregi_parse_giftcard_amount( sanitize_text_field( (string) $data['giftcard_price'] ) )
			: (float) $data['giftcard_price'];
	}
	$amount = wallregi_validate_giftcard_purchase_amount( $product_id, $giftcard_data['giftcard_price'] ?? 0 );
	if ( is_wp_error( $amount ) ) {
		return $amount;
	}
	$giftcard_data['giftcard_price'] = $amount;

	if ( ! empty( $data['thumb_image_url'] ) && is_scalar( $data['thumb_image_url'] ) ) {
		$giftcard_data['giftcard_image'] = esc_url_raw( (string) $data['thumb_image_url'] );
	}

	$raw = array();
	if ( isset( $data['physical_options'] ) ) {
		$raw = is_string( $data['physical_options'] ) ? json_decode( $data['physical_options'], true ) : $data['physical_options'];
		$raw = is_array( $raw ) ? $raw : array();
	}
	$raw['giftcardImage'] = (string) ( $giftcard_data['giftcard_image'] ?? '' );

	$entry = array(
		'product_id'       => $product_id,
		'giftcard_price'   => $amount,
		'sender_name'      => (string) ( $giftcard_data['sender_name'] ?? '' ),
		'receiver_message' => (string) ( $giftcard_data['receiver_message'] ?? '' ),
	);
	$check = apply_filters( 'wallregi_validate_physical_gift_entry', null, $entry, $raw );
	if ( is_wp_error( $check ) ) {
		return $check;
	}

	$giftcard_data = apply_filters( 'wallregi_physical_gift_cart_item_data', $giftcard_data, $raw );
	if ( ! is_array( $giftcard_data ) ) {
		return new WP_Error( 'wallregi_physical_invalid', __( 'Missing or invalid gift card fields.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}
	$giftcard_data['is_physical'] = true;
	$giftcard_data['product_id']  = $product_id;

	return $giftcard_data;
}
