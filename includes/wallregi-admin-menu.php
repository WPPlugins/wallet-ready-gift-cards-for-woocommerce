<?php
/**
 * Admin menu slug and URLs for Gift Cards / Gift Rocket screens.
 *
 * @package Wallet_Ready_Gift_Cards
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Top-level admin menu slug (Gift Rocket → main gift card dashboard).
 *
 * @return string
 */
function wallregi_gift_cards_parent_menu_slug() {
	return 'wx-gift-cards';
}

/**
 * Build an admin.php URL for a Gift Rocket–family screen.
 *
 * @param array<string, string> $query_args Merged into the query string. Include `page` for sub-screens (e.g. Pro bulk import).
 * @return string
 */
function wallregi_gift_cards_admin_url( array $query_args = [] ) {
	if ( ! isset( $query_args['page'] ) ) {
		$query_args['page'] = wallregi_gift_cards_parent_menu_slug();
	}

	return add_query_arg( $query_args, admin_url( 'admin.php' ) );
}

/**
 * Redirect legacy URLs (Products → Gift Cards) to the top-level menu URL.
 */
function wallregi_redirect_legacy_gift_cards_admin_url() {
	if ( ! is_admin() || ! isset( $_GET['post_type'], $_GET['page'] ) ) {
		return;
	}
	if ( 'product' !== $_GET['post_type'] || wallregi_gift_cards_parent_menu_slug() !== $_GET['page'] ) {
		return;
	}

	$tab    = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
	$nonce  = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	$target = wallregi_gift_cards_admin_url();
	if ( '' !== $tab ) {
		$target = add_query_arg( 'tab', $tab, $target );
	}
	if ( '' !== $nonce ) {
		$target = add_query_arg( '_wpnonce', $nonce, $target );
	}

	wp_safe_redirect( $target );
	exit;
}
add_action( 'admin_init', 'wallregi_redirect_legacy_gift_cards_admin_url', 1 );
