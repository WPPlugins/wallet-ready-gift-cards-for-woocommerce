<?php
/**
 * Sendcloud checkout compatibility for gift-card-only orders.
 *
 * Sendcloud's Blocks checkout handler calls reset() on the WooCommerce session
 * value chosen_shipping_methods. On PHP 8 that fatals when the value is a
 * string instead of an array. Gift-card-only carts often have no shipping
 * method, so the session value is empty or a leftover string and checkout
 * returns a 500. Physical and mixed carts are left alone.
 *
 * @package Wallet_Ready_Gift_Cards_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register Sendcloud compatibility hooks.
 *
 * @return void
 */
function wallregi_sendcloud_compatibility_init() {
	// Current Sendcloud reads the session here (priority 10). Run first.
	add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'wallregi_normalize_sendcloud_shipping_for_order', 1, 2 );
	// Older Sendcloud versions still read the session on this hook.
	add_action( 'woocommerce_store_api_checkout_order_processed', 'wallregi_normalize_sendcloud_shipping_for_order', 1, 1 );
	// Classic checkout, before shipping validation.
	add_action( 'woocommerce_checkout_process', 'wallregi_normalize_sendcloud_shipping_for_cart', 1 );
	add_action( 'woocommerce_checkout_update_order_review', 'wallregi_normalize_sendcloud_shipping_for_cart', 1 );
	// Catch a leftover string before Place Order, once the cart is gift cards only.
	add_action( 'woocommerce_cart_loaded_from_session', 'wallregi_normalize_sendcloud_shipping_for_cart', 20 );

	add_action( 'woocommerce_before_product_object_save', 'wallregi_force_giftcard_product_virtual', 10, 1 );
	add_action( 'woocommerce_init', 'wallregi_maybe_mark_existing_giftcards_virtual' );
}

/**
 * Normalize shipping session before Sendcloud reads a Blocks checkout order.
 *
 * @param WC_Order $order Order being checked out.
 * @return void
 */
function wallregi_normalize_sendcloud_shipping_for_order( $order ) {
	if ( ! wallregi_order_is_giftcard_only_without_shipping( $order ) ) {
		return;
	}
	wallregi_normalize_sendcloud_chosen_shipping_methods();
}

/**
 * Normalize shipping session for a gift-card-only cart (classic checkout and cart load).
 *
 * @return void
 */
function wallregi_normalize_sendcloud_shipping_for_cart() {
	if ( ! wallregi_cart_is_giftcard_only() ) {
		return;
	}
	wallregi_normalize_sendcloud_chosen_shipping_methods();
}

/**
 * Make chosen_shipping_methods safe for reset() without inventing a method.
 *
 * A real method array is left as-is. A leftover string is wrapped so reset()
 * does not fatal. Empty, null, and other non-arrays become an empty array,
 * which Sendcloud already treats as "nothing to ship" and returns early.
 *
 * @return void
 */
function wallregi_normalize_sendcloud_chosen_shipping_methods() {
	if ( ! function_exists( 'WC' ) || ! WC()->session ) {
		return;
	}

	$chosen = WC()->session->get( 'chosen_shipping_methods', null );

	if ( is_array( $chosen ) ) {
		$first = reset( $chosen );
		if ( is_string( $first ) && '' !== $first ) {
			return;
		}
		if ( empty( $chosen ) ) {
			return;
		}
		WC()->session->set( 'chosen_shipping_methods', array() );
		return;
	}

	if ( is_string( $chosen ) && '' !== $chosen ) {
		WC()->session->set( 'chosen_shipping_methods', array( $chosen ) );
		return;
	}

	WC()->session->set( 'chosen_shipping_methods', array() );
}

/**
 * True when every line is a gift card and the order has no shipping lines.
 *
 * Mixed carts have a physical product, so this returns false and Sendcloud
 * shipping is not changed.
 *
 * @param mixed $order Order object.
 * @return bool
 */
function wallregi_order_is_giftcard_only_without_shipping( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return false;
	}
	if ( $order->get_items( 'shipping' ) ) {
		return false;
	}

	$line_items = $order->get_items( 'line_item' );
	if ( empty( $line_items ) ) {
		return false;
	}

	foreach ( $line_items as $item ) {
		$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
		if ( ! $product || ! is_callable( array( $product, 'get_type' ) ) ) {
			return false;
		}
		// A physical gift ships, so it counts as a normal product here.
		if ( 'wxgiftcard' !== $product->get_type() || ( function_exists( 'wallregi_product_is_physical_gift' ) && wallregi_product_is_physical_gift( $product ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * True when the cart contains only gift card products.
 *
 * @return bool
 */
function wallregi_cart_is_giftcard_only() {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return false;
	}

	$cart = WC()->cart->get_cart();
	if ( empty( $cart ) ) {
		return false;
	}

	foreach ( $cart as $item ) {
		$product = isset( $item['data'] ) ? $item['data'] : null;
		if ( ! $product || ! is_callable( array( $product, 'get_type' ) ) ) {
			return false;
		}
		// A physical gift ships, so it counts as a normal product here.
		if ( 'wxgiftcard' !== $product->get_type() || ( function_exists( 'wallregi_product_is_physical_gift' ) && wallregi_product_is_physical_gift( $product ) ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Persist virtual on every gift card save so admin, REST, and Sendcloud agree.
 *
 * @param WC_Product $product Product being saved.
 * @return void
 */
function wallregi_force_giftcard_product_virtual( $product ) {
	if ( ! $product instanceof WC_Product ) {
		return;
	}
	if ( 'wxgiftcard' !== $product->get_type() ) {
		return;
	}
	// A physical gift (option added by an extension such as Pro) ships, so it is not virtual.
	$product->set_virtual( ! ( function_exists( 'wallregi_product_is_physical_gift' ) && wallregi_product_is_physical_gift( $product ) ) );
}

/**
 * One-time: write _virtual = yes on gift cards created before this fix.
 *
 * Runtime already treats them as virtual. This keeps post meta in sync for
 * anything that reads the checkbox or REST product data directly.
 *
 * @return void
 */
function wallregi_maybe_mark_existing_giftcards_virtual() {
	if ( '1' === get_option( 'wallregi_giftcards_marked_virtual', '' ) ) {
		return;
	}
	if ( ! function_exists( 'wc_get_products' ) ) {
		return;
	}

	$page = 1;
	do {
		$ids = wc_get_products(
			array(
				'type'   => 'wxgiftcard',
				'status' => 'any',
				'limit'  => 100,
				'page'   => $page,
				'return' => 'ids',
			)
		);
		if ( ! is_array( $ids ) || empty( $ids ) ) {
			break;
		}
		foreach ( $ids as $product_id ) {
			update_post_meta( (int) $product_id, '_virtual', 'yes' );
		}
		++$page;
	} while ( count( $ids ) === 100 );

	update_option( 'wallregi_giftcards_marked_virtual', '1', false );
}
