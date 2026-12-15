<?php
/**
 * Admin menu slug and URLs for Gift Cards / GiftRocketWP screens.
 *
 * @package Wallet_Ready_Gift_Cards
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Top-level admin menu slug (GiftRocketWP → main gift card dashboard).
 *
 * @return string
 */
function wallregi_gift_cards_parent_menu_slug() {
	return 'wx-gift-cards';
}

/**
 * Build an admin.php URL for a GiftRocketWP–family screen.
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
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect of an old admin URL; the target screen checks its own nonce.
	$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
	$page      = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
	$tab       = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
	$nonce     = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	if ( ! is_admin() || 'product' !== $post_type || wallregi_gift_cards_parent_menu_slug() !== $page ) {
		return;
	}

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

/**
 * Capability required for GiftRocketWP admin screens.
 *
 * Uses manage_woocommerce when WooCommerce is active; otherwise manage_options
 * so site administrators can access the menu without WooCommerce.
 *
 * @return string
 */
function wallregi_admin_capability() {
	if ( function_exists( 'wallregi_is_woocommerce_active' ) && wallregi_is_woocommerce_active() ) {
		return 'manage_woocommerce';
	}

	return 'manage_options';
}

/**
 * Register the GiftRocketWP admin menu when WooCommerce is not active.
 *
 * WooCommerce-dependent screens are not loaded; the dashboard shows a notice
 * that WooCommerce must be installed and activated for full functionality.
 */
function wallregi_register_admin_menu_without_woocommerce() {
	if ( ! function_exists( 'wallregi_is_woocommerce_active' ) || wallregi_is_woocommerce_active() ) {
		return;
	}

	$parent_slug = wallregi_gift_cards_parent_menu_slug();
	$menu_title  = apply_filters(
		'wallregi_gift_rocket_menu_title',
		__( 'GiftRocketWP', 'wallet-ready-gift-cards-for-woocommerce' )
	);
	$capability  = wallregi_admin_capability();

	add_menu_page(
		$menu_title,
		$menu_title,
		$capability,
		$parent_slug,
		'wallregi_render_woocommerce_required_admin_page',
		'dashicons-awards',
		56
	);

	add_submenu_page(
		$parent_slug,
		__( 'Gift Cards', 'wallet-ready-gift-cards-for-woocommerce' ),
		__( 'Gift Cards', 'wallet-ready-gift-cards-for-woocommerce' ),
		$capability,
		$parent_slug,
		'wallregi_render_woocommerce_required_admin_page'
	);
}
add_action( 'admin_menu', 'wallregi_register_admin_menu_without_woocommerce' );

/**
 * Whether the current admin request is a GiftRocketWP screen (main menu, add-on sub-pages or the welcome page).
 *
 * @return bool
 */
function wallregi_is_giftrocket_admin_request() {
	if ( ! is_admin() ) {
		return false;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the requested admin page slug.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( '' === $page ) {
		return false;
	}

	$parent = wallregi_gift_cards_parent_menu_slug();

	return $parent === $page || 0 === strpos( $page, $parent . '-' ) || 'wallregi-welcome' === $page;
}

/**
 * Without WooCommerce, remove every GiftRocketWP sub-menu (free placeholders, Pro, GiftToWallet, SMS, …)
 * so the panel shows only the "WooCommerce first" screen. Runs late so add-on menus are already registered.
 */
function wallregi_prune_admin_menu_without_woocommerce() {
	if ( ! function_exists( 'wallregi_is_woocommerce_active' ) || wallregi_is_woocommerce_active() ) {
		return;
	}

	global $submenu;

	$parent = wallregi_gift_cards_parent_menu_slug();
	if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
		return;
	}

	foreach ( $submenu[ $parent ] as $item ) {
		$slug = isset( $item[2] ) ? (string) $item[2] : '';
		if ( '' !== $slug && $parent !== $slug ) {
			remove_submenu_page( $parent, $slug );
		}
	}
}
add_action( 'admin_menu', 'wallregi_prune_admin_menu_without_woocommerce', 9999 );

/**
 * Without WooCommerce, send direct visits to any other GiftRocketWP screen back to the "WooCommerce first" screen.
 */
function wallregi_redirect_giftrocket_screens_without_woocommerce() {
	if ( ! function_exists( 'wallregi_is_woocommerce_active' ) || wallregi_is_woocommerce_active() ) {
		return;
	}

	if ( wp_doing_ajax() || ! wallregi_is_giftrocket_admin_request() ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect; no data is changed.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect; no data is changed.
	$has_extra_args = isset( $_GET['tab'] ) || isset( $_GET['action'] );

	if ( wallregi_gift_cards_parent_menu_slug() === $page && ! $has_extra_args ) {
		return;
	}

	// The setup wizard's first step installs or activates WooCommerce, so it stays reachable.
	if ( 'wallregi-welcome' === $page && class_exists( 'WALLREGI_Setup_Wizard' ) ) {
		return;
	}

	wp_safe_redirect( wallregi_gift_cards_admin_url() );
	exit;
}
add_action( 'admin_init', 'wallregi_redirect_giftrocket_screens_without_woocommerce', 2 );

/**
 * Without WooCommerce, keep the GiftRocketWP screen clean: no other notices or banners above the "WooCommerce first" message.
 */
function wallregi_hide_notices_on_giftrocket_screen_without_woocommerce() {
	if ( ! function_exists( 'wallregi_is_woocommerce_active' ) || wallregi_is_woocommerce_active() ) {
		return;
	}

	if ( ! wallregi_is_giftrocket_admin_request() ) {
		return;
	}

	remove_all_actions( 'admin_notices' );
	remove_all_actions( 'all_admin_notices' );
	remove_all_actions( 'network_admin_notices' );
	remove_all_actions( 'user_admin_notices' );
}
add_action( 'in_admin_header', 'wallregi_hide_notices_on_giftrocket_screen_without_woocommerce', 1000 );

/**
 * The "WooCommerce first" screen shown in the GiftRocketWP panel while WooCommerce is missing or inactive.
 */
function wallregi_render_woocommerce_required_admin_page() {
	if ( ! current_user_can( wallregi_admin_capability() ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'wallet-ready-gift-cards-for-woocommerce' ) );
	}

	$wc_plugin    = 'woocommerce/woocommerce.php';
	$wc_installed = defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . $wc_plugin );
	$activate_url = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'activate',
				'plugin' => $wc_plugin,
			),
			admin_url( 'plugins.php' )
		),
		'activate-plugin_' . $wc_plugin
	);
	$install_url  = wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'install-plugin',
				'plugin' => 'woocommerce',
			),
			admin_url( 'update.php' )
		),
		'install-plugin_woocommerce'
	);
	?>
	<div class="wrap">
		<h1><?php echo esc_html( apply_filters( 'wallregi_gift_rocket_menu_title', __( 'GiftRocketWP', 'wallet-ready-gift-cards-for-woocommerce' ) ) ); ?></h1>
		<div class="notice notice-warning inline">
			<p>
				<strong><?php esc_html_e( 'WooCommerce first', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
			</p>
			<p>
				<?php
				if ( $wc_installed ) {
					esc_html_e( 'WooCommerce is installed but not active. Activate WooCommerce to create, sell and manage gift cards with GiftRocketWP.', 'wallet-ready-gift-cards-for-woocommerce' );
				} else {
					esc_html_e( 'GiftRocketWP runs on WooCommerce. Install and activate WooCommerce to create, sell and manage gift cards.', 'wallet-ready-gift-cards-for-woocommerce' );
				}
				?>
			</p>
			<?php if ( $wc_installed && current_user_can( 'activate_plugins' ) ) : ?>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $activate_url ); ?>">
						<?php esc_html_e( 'Activate WooCommerce', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
					</a>
				</p>
			<?php elseif ( ! $wc_installed && current_user_can( 'install_plugins' ) ) : ?>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $install_url ); ?>">
						<?php esc_html_e( 'Install WooCommerce', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
					</a>
				</p>
			<?php else : ?>
				<p><?php esc_html_e( 'Ask a site administrator to install and activate WooCommerce.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<?php
}
