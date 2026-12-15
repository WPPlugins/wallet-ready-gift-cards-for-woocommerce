<?php
/**
 * GiftRocketWP setup wizard (welcome page).
 *
 * Three steps on the "wallregi-welcome" page:
 * 1. Getting started - checks WooCommerce and installs/activates it if needed (on a click, from WordPress.org).
 * 2. Sample gift card - creates one draft gift card product so the store owner can see how it is built.
 * 3. Free setup help  - WhatsApp contact, support email, Finish.
 *
 * Works without WooCommerce: the plugin stays activatable and step 1 offers the install.
 *
 * @package Wallet_Ready_Gift_Cards
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WALLREGI_Setup_Wizard' ) ) {

	/**
	 * Setup wizard.
	 */
	class WALLREGI_Setup_Wizard {

		/** Welcome page slug (same slug as the old welcome page, so links and the activation redirect keep working). */
		const PAGE = 'wallregi-welcome';

		/** Admin page hook suffix (page registered without a parent menu). */
		const HOOK = 'admin_page_wallregi-welcome';

		/** Option set when the user clicks Finish. */
		const DONE_OPTION = 'wallregi_setup_wizard_done';

		/** Option that stores the sample (virtual) product ID. */
		const SAMPLE_OPTION = 'wallregi_setup_wizard_sample_id';

		/** Option that stores the sample physical product ID. */
		const PHYSICAL_SAMPLE_OPTION = 'wallregi_setup_wizard_physical_sample_id';

		/** AJAX nonce action. */
		const NONCE = 'wallregi_setup_wizard';

		/** WooCommerce plugin file. */
		const WC_FILE = 'woocommerce/woocommerce.php';

		/** WhatsApp number used for free setup help. */
		const WHATSAPP = '8801521404650';

		/** Support email shown in the wizard. */
		const SUPPORT_EMAIL = 'support@webcartisan.com';

		/** Days of free setup help after first activation. */
		const FREE_DAYS = 30;

		/**
		 * Register hooks.
		 *
		 * @return void
		 */
		public static function init() {
			add_action( 'admin_init', array( __CLASS__, 'stop_wc_redirect' ), 1 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
			add_action( 'in_admin_header', array( __CLASS__, 'hide_notices' ), 1000 );
			add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
			add_action( 'wp_ajax_wallregi_wizard_woocommerce', array( __CLASS__, 'ajax_woocommerce' ) );
			add_action( 'wp_ajax_wallregi_wizard_sample', array( __CLASS__, 'ajax_sample' ) );
			add_action( 'wp_ajax_wallregi_wizard_finish', array( __CLASS__, 'ajax_finish' ) );
		}

		/**
		 * Is the current request the wizard page?
		 *
		 * @return bool
		 */
		private static function is_page() {
			return is_admin() && isset( $_GET['page'] ) && self::PAGE === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page check only.
		}

		/**
		 * Capability needed to see the wizard.
		 *
		 * @return string
		 */
		public static function capability() {
			return function_exists( 'wallregi_admin_capability' ) ? wallregi_admin_capability() : 'manage_options';
		}

		/**
		 * Stop WooCommerce's own setup redirect while our wizard is open.
		 *
		 * @return void
		 */
		public static function stop_wc_redirect() {
			if ( self::is_page() ) {
				delete_transient( '_wc_activation_redirect' );
				add_filter( 'woocommerce_prevent_automatic_wizard_redirect', '__return_true' );
			}
		}

		/**
		 * Hide other plugins' admin notices on the wizard page only.
		 *
		 * @return void
		 */
		public static function hide_notices() {
			if ( self::is_page() ) {
				remove_all_actions( 'admin_notices' );
				remove_all_actions( 'all_admin_notices' );
				remove_all_actions( 'network_admin_notices' );
				remove_all_actions( 'user_admin_notices' );
			}
		}

		/**
		 * Body class for the wizard page.
		 *
		 * @param string $classes Classes.
		 * @return string
		 */
		public static function body_class( $classes ) {
			if ( self::is_page() ) {
				$classes .= ' wrsw-screen';
			}
			return $classes;
		}

		/**
		 * WooCommerce state: active, installed or missing.
		 *
		 * @return string
		 */
		public static function wc_state() {
			if ( class_exists( 'WooCommerce' ) ) {
				return 'active';
			}
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			// "Active" in the option but not loaded (for example the folder was removed): treat as not active.
			$plugins = get_plugins();
			return isset( $plugins[ self::WC_FILE ] ) ? 'installed' : 'missing';
		}

		/**
		 * Gift card types the wizard can create.
		 *
		 * @return string[]
		 */
		public static function types() {
			return array( 'virtual', 'physical' );
		}

		/**
		 * Clean a posted or stored gift card type (allow-list, defaults to virtual).
		 *
		 * @param mixed $type Type.
		 * @return string
		 */
		public static function clean_type( $type ) {
			$type = is_scalar( $type ) ? sanitize_key( (string) $type ) : '';
			return in_array( $type, self::types(), true ) ? $type : 'virtual';
		}

		/**
		 * Whether physical gift cards can be sold on this site (an extension such as GiftRocketWP Pro turns them on).
		 *
		 * @return bool
		 */
		public static function physical_available() {
			return function_exists( 'wallregi_physical_gifts_enabled' ) && wallregi_physical_gifts_enabled();
		}

		/**
		 * Option that stores the sample product ID of a type.
		 *
		 * @param string $type virtual|physical.
		 * @return string
		 */
		private static function sample_option( $type ) {
			return 'physical' === $type ? self::PHYSICAL_SAMPLE_OPTION : self::SAMPLE_OPTION;
		}

		/**
		 * Sample gift card product data, if it still exists.
		 *
		 * @param string $type virtual|physical.
		 * @return array|null
		 */
		public static function sample_data( $type = 'virtual' ) {
			$type = self::clean_type( $type );
			$id   = (int) get_option( self::sample_option( $type ) );
			if ( ! $id || ! function_exists( 'wc_get_product' ) ) {
				return null;
			}
			$post = get_post( $id );
			if ( ! $post || 'product' !== $post->post_type || 'trash' === $post->post_status ) {
				return null;
			}
			return array(
				'id'    => $id,
				'type'  => $type,
				'title' => get_the_title( $id ),
				'view'  => 'publish' === $post->post_status ? get_permalink( $id ) : get_preview_post_link( $id ),
				'edit'  => get_edit_post_link( $id, 'raw' ),
			);
		}

		/**
		 * Sample data of every type.
		 *
		 * @return array<string, array|null>
		 */
		public static function samples() {
			$samples = array();
			foreach ( self::types() as $type ) {
				$samples[ $type ] = self::sample_data( $type );
			}
			return $samples;
		}

		/**
		 * Type selected when the wizard opens: physical only when that sample exists and the virtual one does not.
		 *
		 * @return string
		 */
		private static function start_type() {
			return ( ! self::sample_data( 'virtual' ) && self::sample_data( 'physical' ) && self::physical_available() ) ? 'physical' : 'virtual';
		}

		/**
		 * Link that unlocks physical gift cards (Pro pricing, or the Pro plugin / license screen).
		 *
		 * @return array{url:string,label:string,external:bool}
		 */
		private static function physical_cta() {
			if ( class_exists( 'WALLREGI_Pro_Admin_Placeholders' ) ) {
				return array(
					'url'      => WALLREGI_Pro_Admin_Placeholders::wallregi_get_cta_url(),
					'label'    => WALLREGI_Pro_Admin_Placeholders::wallregi_get_cta_label(),
					'external' => 'missing' === WALLREGI_Pro_Admin_Placeholders::wallregi_get_pro_state(),
				);
			}
			return array(
				'url'      => 'https://www.webcartisan.com/giftrocketwp-for-woocommerce/#spc-pricing',
				'label'    => __( 'Get GiftRocketWP Pro', 'wallet-ready-gift-cards-for-woocommerce' ),
				'external' => true,
			);
		}

		/**
		 * Days of free setup help left (counted from the first activation).
		 *
		 * @return int
		 */
		public static function days_left() {
			$first = (int) get_option( 'wallregi_first_activated_time' );
			if ( ! $first ) {
				$first = time();
			}
			$passed = (int) floor( ( time() - $first ) / DAY_IN_SECONDS );
			return max( 0, self::FREE_DAYS - $passed );
		}

		/**
		 * WhatsApp chat link.
		 *
		 * @return string
		 */
		public static function whatsapp_url() {
			return 'https://wa.me/' . self::WHATSAPP . '?text=' . rawurlencode( __( 'Hi, I need free setup help for GiftRocketWP (Wallet Ready Gift Cards for WooCommerce).', 'wallet-ready-gift-cards-for-woocommerce' ) );
		}

		/**
		 * Load CSS/JS on the wizard page.
		 *
		 * @param string $hook_suffix Current admin page hook.
		 * @return void
		 */
		public static function assets( $hook_suffix ) {
			if ( self::HOOK !== $hook_suffix && ! self::is_page() ) {
				return;
			}
			$base = WALLREGI_PLUGIN_DIR . 'backend/setup-wizard/assets/';
			$url  = WALLREGI_PLUGIN_URL . 'backend/setup-wizard/assets/';

			wp_enqueue_style( 'wallregi-setup-wizard', $url . 'setup-wizard.css', array(), file_exists( $base . 'setup-wizard.css' ) ? (string) filemtime( $base . 'setup-wizard.css' ) : WALLREGI_VERSION );
			wp_enqueue_script( 'wallregi-setup-wizard', $url . 'setup-wizard.js', array(), file_exists( $base . 'setup-wizard.js' ) ? (string) filemtime( $base . 'setup-wizard.js' ) : WALLREGI_VERSION, true );

			$step = isset( $_GET['wrsw_step'] ) ? absint( $_GET['wrsw_step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.

			wp_localize_script(
				'wallregi-setup-wizard',
				'wrswSetup',
				array(
					'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
					'nonce'        => wp_create_nonce( self::NONCE ),
					'wc'           => self::wc_state(),
					'step'         => min( 3, max( 1, $step ) ),
					'samples'      => self::samples(),
					'type'         => self::start_type(),
					'physical'     => self::physical_available(),
					'pageUrl'      => admin_url( 'admin.php?page=' . self::PAGE ),
					'i18n'         => array(
						'installing' => __( 'Installing WooCommerce…', 'wallet-ready-gift-cards-for-woocommerce' ),
						'activating' => __( 'Activating WooCommerce…', 'wallet-ready-gift-cards-for-woocommerce' ),
						'reloading'  => __( 'WooCommerce is ready. Reloading…', 'wallet-ready-gift-cards-for-woocommerce' ),
						'creating'   => __( 'Creating your sample gift card…', 'wallet-ready-gift-cards-for-woocommerce' ),
						'error'      => __( 'Something went wrong. Please try again.', 'wallet-ready-gift-cards-for-woocommerce' ),
						'finishing'  => __( 'Finishing…', 'wallet-ready-gift-cards-for-woocommerce' ),
						'manual'     => __( 'Install it manually', 'wallet-ready-gift-cards-for-woocommerce' ),
					),
				)
			);
		}

		/**
		 * Check the AJAX nonce.
		 *
		 * @return void
		 */
		private static function verify() {
			if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
				wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page.', 'wallet-ready-gift-cards-for-woocommerce' ) ), 403 );
			}
		}

		/**
		 * AJAX: install (if needed) and activate WooCommerce.
		 *
		 * @return void
		 */
		public static function ajax_woocommerce() {
			self::verify();

			$manual = admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' );

			if ( 'active' === self::wc_state() ) {
				wp_send_json_success();
			}

			if ( ! current_user_can( 'activate_plugins' ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to activate plugins. Please ask a site administrator to install WooCommerce.', 'wallet-ready-gift-cards-for-woocommerce' ) ) );
			}

			require_once ABSPATH . 'wp-admin/includes/plugin.php';

			if ( 'missing' === self::wc_state() ) {
				if ( ! current_user_can( 'install_plugins' ) ) {
					wp_send_json_error( array( 'message' => __( 'You are not allowed to install plugins. Please ask a site administrator to install WooCommerce.', 'wallet-ready-gift-cards-for-woocommerce' ) ) );
				}

				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/misc.php';
				require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

				$api = plugins_api(
					'plugin_information',
					array(
						'slug'   => 'woocommerce',
						'fields' => array( 'sections' => false ),
					)
				);

				if ( is_wp_error( $api ) ) {
					wp_send_json_error(
						array(
							'message' => $api->get_error_message(),
							'manual'  => $manual,
						)
					);
				}

				$skin     = new WP_Ajax_Upgrader_Skin();
				$upgrader = new Plugin_Upgrader( $skin );
				$result   = $upgrader->install( $api->download_link );

				if ( is_wp_error( $result ) || is_wp_error( $skin->result ) || ! $result ) {
					$error = is_wp_error( $result ) ? $result : $skin->get_errors();
					$text  = ( is_wp_error( $error ) && $error->has_errors() ) ? $error->get_error_message() : __( 'WooCommerce could not be installed automatically.', 'wallet-ready-gift-cards-for-woocommerce' );
					wp_send_json_error(
						array(
							'message' => $text,
							'manual'  => $manual,
						)
					);
				}

				wp_clean_plugins_cache();
			}

			$activated = activate_plugin( self::WC_FILE );

			if ( is_wp_error( $activated ) ) {
				wp_send_json_error(
					array(
						'message' => $activated->get_error_message(),
						'manual'  => admin_url( 'plugins.php' ),
					)
				);
			}

			// Keep the user in our wizard instead of WooCommerce's setup screen.
			delete_transient( '_wc_activation_redirect' );

			wp_send_json_success();
		}

		/**
		 * Create the draft sample gift card product of a type (or return the one that exists).
		 *
		 * Virtual: emailed gift card code, PDF and wallet pass. Physical: ships like a normal product and
		 * creates no gift card code (needs an extension such as GiftRocketWP Pro to be sold).
		 *
		 * @param string $type virtual|physical.
		 * @return int Product ID, 0 on failure.
		 */
		public static function create_sample( $type = 'virtual' ) {
			$type     = self::clean_type( $type );
			$physical = 'physical' === $type;

			$existing = self::sample_data( $type );
			if ( $existing ) {
				return (int) $existing['id'];
			}
			if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
				return 0;
			}
			if ( $physical && ! self::physical_available() ) {
				return 0;
			}

			$amounts = array( 25, 50, 100 );

			$product_id = wp_insert_post(
				array(
					'post_type'    => 'product',
					// Draft: a live store must not show a sample product to customers.
					'post_status'  => 'draft',
					'post_title'   => $physical
						? __( 'Sample Physical Gift Card', 'wallet-ready-gift-cards-for-woocommerce' )
						: __( 'Sample Gift Card', 'wallet-ready-gift-cards-for-woocommerce' ),
					'post_content' => $physical
						? __( 'A sample physical gift card made by the GiftRocketWP setup wizard. It is shipped to the recipient like any other product. Change the amounts, design and gift options, then publish it, or delete it.', 'wallet-ready-gift-cards-for-woocommerce' )
						: __( 'A sample gift card made by the GiftRocketWP setup wizard. Change the amounts, design and texts, then publish it, or delete it.', 'wallet-ready-gift-cards-for-woocommerce' ),
				),
				true
			);
			if ( is_wp_error( $product_id ) || ! $product_id ) {
				return 0;
			}

			wp_set_object_terms( $product_id, 'wxgiftcard', 'product_type' );
			update_post_meta( $product_id, '_regular_price', (string) $amounts[0] );
			update_post_meta( $product_id, '_price', (string) $amounts[0] );
			update_post_meta( $product_id, '_wallregi_custom_prices', $amounts );
			update_post_meta( $product_id, '_wallregi_enable_variation_price', 'yes' );
			update_post_meta( $product_id, '_wallregi_enable_manual_price', 'yes' );

			if ( $physical ) {
				// Ships like a normal product: not virtual, no gift card code, so no expiry date.
				update_post_meta( $product_id, WALLREGI_PHYSICAL_META, 'yes' );
				update_post_meta( $product_id, '_virtual', 'no' );
			} else {
				update_post_meta( $product_id, '_virtual', 'yes' );
				update_post_meta( $product_id, '_wallregi_expiry_date', '1 year' );
			}

			$image_id = self::sample_image_id();
			if ( $image_id ) {
				set_post_thumbnail( $product_id, $image_id );
			}

			update_option( self::sample_option( $type ), (int) $product_id, false );

			/**
			 * Fires after the setup wizard creates a sample gift card product.
			 *
			 * @param int    $product_id Product ID.
			 * @param string $type       virtual|physical.
			 */
			do_action( 'wallregi_setup_wizard_sample_created', (int) $product_id, $type );

			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}

			return (int) $product_id;
		}

		/**
		 * Media library copy of the bundled gift card image (added once, reused after).
		 *
		 * @return int Attachment ID or 0.
		 */
		private static function sample_image_id() {
			$saved = (int) get_option( 'wallregi_setup_wizard_image_id' );
			if ( $saved && wp_attachment_is_image( $saved ) ) {
				return $saved;
			}

			$source = WALLREGI_PLUGIN_DIR . 'backend/assets/giftcard-thumb.png';
			if ( ! file_exists( $source ) ) {
				return 0;
			}

			$upload = wp_upload_bits( 'giftrocketwp-sample-gift-card.png', null, (string) file_get_contents( $source ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
			if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
				return 0;
			}

			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => 'image/png',
					'post_title'     => __( 'Sample gift card design', 'wallet-ready-gift-cards-for-woocommerce' ),
					'post_status'    => 'inherit',
				),
				$upload['file']
			);
			if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
				return 0;
			}

			require_once ABSPATH . 'wp-admin/includes/image.php';
			wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
			update_option( 'wallregi_setup_wizard_image_id', (int) $attachment_id, false );

			return (int) $attachment_id;
		}

		/**
		 * AJAX: create the sample gift card (or return the one that exists).
		 *
		 * @return void
		 */
		public static function ajax_sample() {
			self::verify();

			if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_products' ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'wallet-ready-gift-cards-for-woocommerce' ) ), 403 );
			}
			if ( ! class_exists( 'WooCommerce' ) ) {
				wp_send_json_error( array( 'message' => __( 'Please activate WooCommerce first.', 'wallet-ready-gift-cards-for-woocommerce' ) ) );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in self::verify().
			$type = self::clean_type( isset( $_POST['type'] ) ? wp_unslash( $_POST['type'] ) : 'virtual' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- allow-listed in clean_type().

			if ( 'physical' === $type && ! self::physical_available() ) {
				wp_send_json_error( array( 'message' => __( 'Physical gift cards need GiftRocketWP Pro.', 'wallet-ready-gift-cards-for-woocommerce' ) ) );
			}

			if ( ! self::create_sample( $type ) ) {
				wp_send_json_error( array( 'message' => __( 'The sample gift card could not be created. Please try again.', 'wallet-ready-gift-cards-for-woocommerce' ) ) );
			}

			wp_send_json_success( self::sample_data( $type ) );
		}

		/**
		 * AJAX: mark the wizard as finished.
		 *
		 * @return void
		 */
		public static function ajax_finish() {
			self::verify();
			if ( current_user_can( self::capability() ) ) {
				update_option( self::DONE_OPTION, time(), false );
				update_option( 'wallregi_welcome_page_seen', '1' );
			}
			wp_send_json_success( array( 'redirect' => self::dashboard_url() ) );
		}

		/**
		 * GiftRocketWP dashboard URL.
		 *
		 * @return string
		 */
		public static function dashboard_url() {
			return function_exists( 'wallregi_gift_cards_admin_url' )
				? wallregi_gift_cards_admin_url( array( 'tab' => 'wallregi_dashboard' ) )
				: admin_url( 'admin.php?page=wx-gift-cards' );
		}

		/**
		 * Formatted sample amount in the store currency (plain text).
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		private static function money( $amount ) {
			if ( function_exists( 'wc_price' ) ) {
				return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'decimals' => 0 ) ) ), ENT_QUOTES, 'UTF-8' );
			}
			return '$' . (int) $amount;
		}

		/**
		 * Print the wizard.
		 *
		 * @return void
		 */
		public static function render() {
			$wc        = self::wc_state();
			$type      = self::start_type();
			$sample    = self::sample_data( $type );
			$physical  = self::physical_available();
			$cta       = self::physical_cta();
			$days_left = self::days_left();
			$steps     = array(
				1 => __( 'Getting Started', 'wallet-ready-gift-cards-for-woocommerce' ),
				2 => __( 'Sample Gift Card', 'wallet-ready-gift-cards-for-woocommerce' ),
				3 => __( 'Free Setup', 'wallet-ready-gift-cards-for-woocommerce' ),
			);
			$amounts   = array( self::money( 25 ), self::money( 50 ), self::money( 100 ) );
			?>
			<div class="wrsw" id="wrsw" data-step="1" data-wc="<?php echo esc_attr( $wc ); ?>" data-sample="<?php echo $sample ? 'yes' : 'no'; ?>" data-type="<?php echo esc_attr( $type ); ?>">

				<div class="wrsw-brand">
					<span class="wrsw-brand__name">GiftRocket<span>WP</span></span>
					<span class="wrsw-brand__tag"><?php esc_html_e( 'Setup wizard', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
				</div>

				<div class="wrsw-shell">
					<nav class="wrsw-steps" aria-label="<?php esc_attr_e( 'Setup steps', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
						<?php foreach ( $steps as $n => $label ) : ?>
							<button type="button" class="wrsw-step" data-goto="<?php echo esc_attr( $n ); ?>">
								<span class="wrsw-step__num"><span class="wrsw-step__n"><?php echo esc_html( $n ); ?></span><?php self::icon( 'check' ); ?></span>
								<span class="wrsw-step__label"><?php echo esc_html( $label ); ?></span>
							</button>
						<?php endforeach; ?>
					</nav>

					<!-- Step 1: Getting started -->
					<section class="wrsw-panel" data-panel="1">
						<div class="wrsw-panel__text">
							<span class="wrsw-tile wrsw-tile--violet"><?php self::icon( 'gift' ); ?></span>
							<h1 class="wrsw-title"><?php esc_html_e( 'Welcome to GiftRocketWP', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h1>
							<p class="wrsw-lead"><?php esc_html_e( 'Sell digital gift cards in your WooCommerce store. Let\'s get you ready in under two minutes.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
							<ul class="wrsw-list">
								<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Gift cards with preset or custom amounts', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
								<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'PDF gift cards with QR code and barcode, sent by email', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
								<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Built-in Apple & Google Wallet passes (via ePasscard, free up to 50 live passes)', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
								<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Redeem at cart and checkout like store credit', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
							</ul>

							<div class="wrsw-req" data-req>
								<span class="wrsw-req__icon"><?php self::icon( 'cart' ); ?></span>
								<div class="wrsw-req__body">
									<strong class="wrsw-req__title" data-wc-show="missing installed"><?php esc_html_e( 'WooCommerce is required', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
									<strong class="wrsw-req__title" data-wc-show="active"><?php esc_html_e( 'WooCommerce is active', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
									<span class="wrsw-req__text" data-wc-show="missing"><?php esc_html_e( 'GiftRocketWP sells gift cards through WooCommerce. Install it (free) to continue.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
									<span class="wrsw-req__text" data-wc-show="installed"><?php esc_html_e( 'WooCommerce is installed but not active. Activate it to continue.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
									<span class="wrsw-req__text" data-wc-show="active"><?php esc_html_e( 'You\'re good to go. Click Next to create your first gift card.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
									<span class="wrsw-req__error" data-wc-error hidden></span>
								</div>
								<button type="button" class="wrsw-btn wrsw-btn--primary wrsw-req__btn" data-action="wc" data-wc-show="missing">
									<?php self::icon( 'download' ); ?><span><?php esc_html_e( 'Install & activate', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								</button>
								<button type="button" class="wrsw-btn wrsw-btn--primary wrsw-req__btn" data-action="wc" data-wc-show="installed">
									<?php self::icon( 'power' ); ?><span><?php esc_html_e( 'Activate WooCommerce', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								</button>
								<span class="wrsw-req__ok" data-wc-show="active"><?php self::icon( 'check' ); ?></span>
							</div>
						</div>
						<div class="wrsw-panel__art wrsw-art wrsw-art--orange">
							<?php self::art_store( $amounts ); ?>
						</div>
					</section>

					<!-- Step 2: Sample gift card -->
					<section class="wrsw-panel" data-panel="2" hidden>
						<div class="wrsw-panel__text">
							<fieldset class="wrsw-kinds" data-types>
								<legend class="wrsw-kinds__legend"><?php esc_html_e( 'Which gift card do you want to sell?', 'wallet-ready-gift-cards-for-woocommerce' ); ?></legend>
								<label class="wrsw-kind">
									<input type="radio" name="wrsw_type" value="virtual" <?php checked( 'virtual', $type ); ?> />
									<span class="wrsw-kind__icon"><?php self::icon( 'mail' ); ?></span>
									<span class="wrsw-kind__body">
										<strong><?php esc_html_e( 'Virtual gift card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<em><?php esc_html_e( 'Code, PDF and wallet pass sent by email', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
									</span>
									<span class="wrsw-kind__check"><?php self::icon( 'check' ); ?></span>
								</label>
								<label class="wrsw-kind<?php echo $physical ? '' : ' is-locked'; ?>">
									<input type="radio" name="wrsw_type" value="physical" <?php checked( 'physical', $type ); ?> <?php disabled( ! $physical ); ?> />
									<span class="wrsw-kind__icon"><?php self::icon( 'box' ); ?></span>
									<span class="wrsw-kind__body">
										<strong>
											<?php esc_html_e( 'Physical gift card', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
											<?php if ( ! $physical ) : ?>
												<span class="wrsw-kind__pro"><?php esc_html_e( 'Pro', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
											<?php endif; ?>
										</strong>
										<em><?php esc_html_e( 'A printed card shipped to the recipient', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
									</span>
									<span class="wrsw-kind__check"><?php self::icon( 'check' ); ?></span>
								</label>
								<?php if ( ! $physical ) : ?>
									<p class="wrsw-kinds__note">
										<?php esc_html_e( 'Physical gift cards (delivery date, greeting cards, gift wrapping) come with GiftRocketWP Pro.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
										<a href="<?php echo esc_url( $cta['url'] ); ?>"<?php echo $cta['external'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $cta['label'] ); ?> &rarr;</a>
									</p>
								<?php endif; ?>
							</fieldset>

							<div data-sample-show="no">
								<h2 class="wrsw-title">
									<span data-type-show="virtual"><?php esc_html_e( 'Create your first gift card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
									<span data-type-show="physical"><?php esc_html_e( 'Create your first physical gift card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								</h2>
								<p class="wrsw-lead" data-type-show="virtual"><?php esc_html_e( 'We\'ll add a ready-made sample gift card product as a draft, so you can see how a gift card is put together. Customers will not see it until you publish it.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
								<p class="wrsw-lead" data-type-show="physical"><?php esc_html_e( 'We\'ll add a ready-made sample physical gift card as a draft. You pack and ship it like any other product. Customers will not see it until you publish it.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
								<ul class="wrsw-list">
									<li><?php self::icon( 'tick' ); ?>
										<?php
										/* translators: %s: three amounts, for example "$25, $50, $100" */
										echo esc_html( sprintf( __( 'Amounts: %s, or any amount the customer types', 'wallet-ready-gift-cards-for-woocommerce' ), implode( ', ', $amounts ) ) );
										?>
									</li>
									<li data-type-show="virtual"><?php self::icon( 'tick' ); ?><?php esc_html_e( 'A ready gift card design and a PDF for the recipient', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
									<li data-type-show="virtual"><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Valid for 1 year', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
									<li data-type-show="physical"><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Ships to the recipient: needs shipping, no gift card code', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
									<li data-type-show="physical"><?php self::icon( 'tick' ); ?><?php esc_html_e( 'The buyer picks a delivery date and adds a message', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
									<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Saved as a draft: edit, publish or delete it any time', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
								</ul>
								<button type="button" class="wrsw-btn wrsw-btn--primary wrsw-btn--lg" data-action="sample">
									<?php self::icon( 'sparkle' ); ?><span><?php esc_html_e( 'Create sample gift card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								</button>
								<p class="wrsw-error" data-sample-error hidden></p>
							</div>

							<div data-sample-show="yes">
								<div class="wrsw-success">
									<span class="wrsw-success__icon"><?php self::icon( 'check' ); ?></span>
									<div>
										<strong data-type-show="virtual"><?php esc_html_e( 'Your sample gift card is ready (draft)', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<strong data-type-show="physical"><?php esc_html_e( 'Your sample physical gift card is ready (draft)', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<span data-sample-title><?php echo $sample ? esc_html( $sample['title'] ) : ''; ?></span>
									</div>
								</div>
								<h2 class="wrsw-title wrsw-title--sm"><?php esc_html_e( 'How a gift card is made', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h2>
								<p class="wrsw-lead"><?php esc_html_e( 'Every gift card is a normal WooCommerce product with the "Gift Card" product type. We added yours under Products as a draft. Here\'s where each part was set:', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
								<ol class="wrsw-guide-steps" data-guide-steps>
									<li data-stage="1"><span>1</span><div><strong><?php esc_html_e( 'Add a product', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong><em><?php esc_html_e( 'Products → Add new. Give the gift card a name and an image.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em></div></li>
									<li data-stage="2"><span>2</span><div>
										<strong data-type-show="virtual"><?php esc_html_e( 'Choose "Gift Card"', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<em data-type-show="virtual"><?php esc_html_e( 'In Product data, pick the Gift Card product type.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
										<strong data-type-show="physical"><?php esc_html_e( 'Choose "Gift Card" and tick Physical', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<em data-type-show="physical"><?php esc_html_e( 'In Product data, pick the Gift Card product type and tick Physical so it ships.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
									</div></li>
									<li data-stage="3"><span>3</span><div>
										<strong data-type-show="virtual"><?php esc_html_e( 'Set amounts and expiry', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<em data-type-show="virtual"><?php esc_html_e( 'Add preset amounts, allow custom amounts and pick how long cards stay valid.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
										<strong data-type-show="physical"><?php esc_html_e( 'Set amounts and gift options', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<em data-type-show="physical"><?php esc_html_e( 'Add preset amounts, the delivery date window, greeting cards and gift wrapping.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
									</div></li>
									<li data-stage="4"><span>4</span><div>
										<strong><?php esc_html_e( 'Publish', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<em data-type-show="virtual"><?php esc_html_e( 'Click Publish. Buyers fill in the recipient and the card is emailed after payment.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
										<em data-type-show="physical"><?php esc_html_e( 'Click Publish. Buyers enter the shipping address at checkout and you ship the card.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></em>
									</div></li>
								</ol>
								<div class="wrsw-actions-inline">
									<a class="wrsw-btn wrsw-btn--primary" data-sample-view target="_blank" rel="noopener noreferrer" href="<?php echo $sample ? esc_url( $sample['view'] ) : '#'; ?>"><?php self::icon( 'eye' ); ?><span><?php esc_html_e( 'Preview gift card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span></a>
									<a class="wrsw-btn wrsw-btn--ghost" data-sample-edit target="_blank" rel="noopener noreferrer" href="<?php echo $sample ? esc_url( $sample['edit'] ) : '#'; ?>"><?php self::icon( 'pencil' ); ?><span><?php esc_html_e( 'Edit settings', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span></a>
								</div>
							</div>
						</div>
						<div class="wrsw-panel__art wrsw-art wrsw-art--violet">
							<div class="wrsw-art__fill" data-sample-show="no">
								<?php self::art_product_page(); ?>
							</div>
							<div class="wrsw-art__fill" data-sample-show="yes">
								<?php self::art_product_edit(); ?>
							</div>
						</div>
					</section>

					<!-- Step 3: Free setup -->
					<section class="wrsw-panel" data-panel="3" hidden>
						<div class="wrsw-panel__text">
							<span class="wrsw-tile wrsw-tile--green"><?php self::icon( 'whatsapp' ); ?></span>
							<h2 class="wrsw-title"><?php esc_html_e( 'Free setup help on WhatsApp', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h2>
							<p class="wrsw-lead"><?php esc_html_e( 'Short on time or stuck on a setting? Message us and we\'ll set up your gift cards with you, for free.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
							<ul class="wrsw-list">
								<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Chat directly with our lead developer', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
								<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Help with gift card products, emails, PDFs and wallet passes', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
								<li><?php self::icon( 'tick' ); ?><?php esc_html_e( 'Free setup for your first 30 days', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li>
							</ul>
							<div class="wrsw-wa">
								<a class="wrsw-btn wrsw-btn--whatsapp wrsw-btn--lg" href="<?php echo esc_url( self::whatsapp_url() ); ?>" target="_blank" rel="noopener noreferrer">
									<?php self::icon( 'whatsapp' ); ?><span><?php esc_html_e( 'Chat on WhatsApp', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								</a>
								<div class="wrsw-wa__meta">
									<span class="wrsw-wa__num">+880 1521-404650</span>
									<?php if ( $days_left > 0 ) : ?>
										<span class="wrsw-pill wrsw-pill--green">
											<?php
											/* translators: %d: number of days left */
											echo esc_html( sprintf( _n( '%d day of free setup left', '%d days of free setup left', $days_left, 'wallet-ready-gift-cards-for-woocommerce' ), $days_left ) );
											?>
										</span>
									<?php endif; ?>
								</div>
							</div>
							<p class="wrsw-mail">
								<?php self::icon( 'mail' ); ?>
								<span><?php esc_html_e( 'Prefer email?', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								<a href="<?php echo esc_url( 'mailto:' . self::SUPPORT_EMAIL ); ?>"><?php echo esc_html( self::SUPPORT_EMAIL ); ?></a>
							</p>
						</div>
						<div class="wrsw-panel__art wrsw-art wrsw-art--green">
							<?php self::art_chat(); ?>
						</div>
					</section>
				</div>

				<div class="wrsw-footer">
					<button type="button" class="wrsw-link wrsw-prev" data-action="prev"><?php self::icon( 'arrow-left' ); ?><span><?php esc_html_e( 'Previous', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span></button>
					<span class="wrsw-footer__hint" data-hint><?php esc_html_e( 'Install WooCommerce to continue', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
					<div class="wrsw-footer__right">
						<button type="button" class="wrsw-link" data-action="skip"><?php esc_html_e( 'Skip for now', 'wallet-ready-gift-cards-for-woocommerce' ); ?></button>
						<button type="button" class="wrsw-btn wrsw-btn--primary" data-action="next"><span><?php esc_html_e( 'Next', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span><?php self::icon( 'arrow-right' ); ?></button>
						<button type="button" class="wrsw-btn wrsw-btn--primary" data-action="finish"><span><?php esc_html_e( 'Finish', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span><?php self::icon( 'check' ); ?></button>
					</div>
				</div>

				<!-- Congratulations -->
				<div class="wrsw-modal" data-modal hidden>
					<div class="wrsw-modal__backdrop" data-action="close"></div>
					<div class="wrsw-modal__card" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="wrsw-congrats-title">
						<button type="button" class="wrsw-modal__close" data-action="close" aria-label="<?php esc_attr_e( 'Close', 'wallet-ready-gift-cards-for-woocommerce' ); ?>"><?php self::icon( 'x' ); ?></button>
						<div class="wrsw-confetti" aria-hidden="true"><?php for ( $i = 0; $i < 28; $i++ ) : ?><i></i><?php endfor; ?></div>
						<?php self::art_popper(); ?>
						<h2 id="wrsw-congrats-title" class="wrsw-modal__title"><?php esc_html_e( 'Congratulations!', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h2>
						<p class="wrsw-modal__text"><?php esc_html_e( 'You\'re all set! Start selling gift cards with GiftRocketWP.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
						<div class="wrsw-modal__actions">
							<a class="wrsw-btn wrsw-btn--primary" data-go-dashboard href="<?php echo esc_url( self::dashboard_url() ); ?>"><span><?php esc_html_e( 'Go to dashboard', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span><?php self::icon( 'arrow-right' ); ?></a>
							<a class="wrsw-btn wrsw-btn--ghost" data-sample-view data-sample-show="yes" target="_blank" rel="noopener noreferrer" href="<?php echo $sample ? esc_url( $sample['view'] ) : '#'; ?>"><span><?php esc_html_e( 'Preview sample gift card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span></a>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * SVG text helper: escaped, translatable label.
		 *
		 * @param string $text Text.
		 * @return void
		 */
		private static function t( $text ) {
			echo esc_html( $text );
		}

		/**
		 * Illustration: a gift card product page with amount buttons, PDF and wallet badges.
		 *
		 * @param string[] $amounts Three formatted amounts.
		 * @return void
		 */
		private static function art_store( $amounts ) {
			$font = 'system-ui,-apple-system,Segoe UI,Roboto,sans-serif';
			?>
			<svg class="wrsw-svg" viewBox="0 0 520 420" role="img" aria-label="<?php esc_attr_e( 'A gift card product page with amount buttons, a PDF and a wallet pass', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
				<defs>
					<pattern id="wrsw-dots-o" width="18" height="18" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="1.3" fill="#C4B5FD" opacity=".45"/></pattern>
					<linearGradient id="wrsw-card-g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8B5CF6"/><stop offset="1" stop-color="#5B21B6"/></linearGradient>
				</defs>
				<rect x="24" y="24" width="472" height="372" rx="24" fill="url(#wrsw-dots-o)"/>

				<!-- browser -->
				<g class="wrsw-float-slow">
					<rect x="70" y="62" width="340" height="270" rx="18" fill="#fff" stroke="#E9E5FF"/>
					<circle cx="92" cy="82" r="4" fill="#F87171"/><circle cx="106" cy="82" r="4" fill="#FBBF24"/><circle cx="120" cy="82" r="4" fill="#34D399"/>
					<rect x="96" y="104" width="150" height="100" rx="12" fill="url(#wrsw-card-g)"/>
					<circle cx="222" cy="128" r="10" fill="#fff" opacity=".2"/>
					<path d="M112 186h40" stroke="#fff" stroke-width="4" stroke-linecap="round" opacity=".6"/>
					<text x="112" y="140" font-size="12" font-weight="700" fill="#EDE9FE" font-family="<?php echo esc_attr( $font ); ?>"><?php self::t( __( 'GIFT CARD', 'wallet-ready-gift-cards-for-woocommerce' ) ); ?></text>
					<text x="112" y="170" font-size="24" font-weight="800" fill="#fff" font-family="<?php echo esc_attr( $font ); ?>"><?php self::t( $amounts[1] ); ?></text>
					<rect x="262" y="108" width="120" height="12" rx="6" fill="#1D2939"/>
					<rect x="262" y="128" width="90" height="8" rx="4" fill="#D0D5DD"/>
					<?php foreach ( $amounts as $i => $amount ) : ?>
						<rect x="<?php echo esc_attr( 262 + $i * 42 ); ?>" y="150" width="38" height="24" rx="7" fill="<?php echo 1 === $i ? '#750EF4' : '#fff'; ?>" stroke="#750EF4"/>
						<text x="<?php echo esc_attr( 281 + $i * 42 ); ?>" y="166" text-anchor="middle" font-size="9" font-weight="700" fill="<?php echo 1 === $i ? '#fff' : '#750EF4'; ?>" font-family="<?php echo esc_attr( $font ); ?>"><?php self::t( $amount ); ?></text>
					<?php endforeach; ?>
					<rect x="262" y="186" width="120" height="10" rx="5" fill="#EAECF0"/>
					<rect x="262" y="202" width="120" height="10" rx="5" fill="#EAECF0"/>
					<rect x="96" y="222" width="286" height="34" rx="10" fill="#750EF4"/>
					<text x="239" y="244" text-anchor="middle" font-size="12" font-weight="800" fill="#fff" font-family="<?php echo esc_attr( $font ); ?>"><?php self::t( __( 'ADD TO CART', 'wallet-ready-gift-cards-for-woocommerce' ) ); ?></text>
					<rect x="96" y="270" width="200" height="8" rx="4" fill="#EAECF0"/>
					<rect x="96" y="286" width="150" height="8" rx="4" fill="#EAECF0"/>
				</g>

				<!-- PDF badge -->
				<g class="wrsw-float">
					<rect x="300" y="250" width="150" height="90" rx="16" fill="#fff" stroke="#E9E5FF"/>
					<rect x="316" y="266" width="40" height="52" rx="6" fill="#FEE2E2"/>
					<text x="336" y="298" text-anchor="middle" font-size="12" font-weight="800" fill="#DC2626" font-family="<?php echo esc_attr( $font ); ?>">PDF</text>
					<rect x="366" y="272" width="68" height="8" rx="4" fill="#1D2939"/>
					<rect x="366" y="288" width="54" height="6" rx="3" fill="#D0D5DD"/>
					<rect x="366" y="302" width="44" height="6" rx="3" fill="#D0D5DD"/>
				</g>

				<!-- wallet pass -->
				<g class="wrsw-float-alt">
					<rect x="388" y="70" width="104" height="132" rx="16" fill="#0F172A"/>
					<rect x="400" y="84" width="80" height="10" rx="5" fill="#475467"/>
					<rect x="400" y="102" width="56" height="8" rx="4" fill="#667085"/>
					<rect x="412" y="122" width="56" height="56" rx="6" fill="#fff"/>
					<path d="M418 128h14v14h-14zM448 128h14v14h-14zM418 158h14v14h-14zM438 148h6v6h-6zM450 150h12v4h-12zM440 162h22v6h-22z" fill="#0F172A"/>
					<text x="440" y="194" text-anchor="middle" font-size="9" font-weight="700" fill="#fff" font-family="<?php echo esc_attr( $font ); ?>"><?php self::t( __( 'Wallet pass', 'wallet-ready-gift-cards-for-woocommerce' ) ); ?></text>
				</g>

				<g class="wrsw-twinkle">
					<path d="M56 300l4 8 8 4-8 4-4 8-4-8-8-4 8-4z" fill="#FBBF24"/>
					<circle cx="460" cy="230" r="5" fill="#22C55E"/>
					<rect x="44" y="140" width="8" height="8" rx="2" fill="#750EF4" transform="rotate(25 48 144)"/>
				</g>
			</svg>
			<?php
		}

		/**
		 * Price in the store format, as on the gift card product page (plain text).
		 *
		 * @param float $amount Amount.
		 * @return string
		 */
		private static function price_text( $amount ) {
			if ( function_exists( 'wc_price' ) ) {
				return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
			}
			return '$' . number_format( (float) $amount, 2 );
		}

		/**
		 * Preview: the sample gift card on the store product page, drawn like the real GiftRocketWP form.
		 *
		 * @return void
		 */
		private static function art_product_page() {
			$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
			$image  = WALLREGI_PLUGIN_URL . 'backend/setup-wizard/assets/sample-card.jpg';
			?>
			<figure class="wrsw-store" role="img" aria-label="<?php esc_attr_e( 'Preview: the sample gift card on your store product page', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
				<figcaption class="wrsw-art__cap"><?php self::icon( 'eye' ); ?><?php esc_html_e( 'How it will look in your store', 'wallet-ready-gift-cards-for-woocommerce' ); ?></figcaption>
				<div class="wrsw-store__win" aria-hidden="true">
					<div class="wrsw-mock__bar"><i></i><i></i><i></i><span class="wrsw-mock__crumb"><?php esc_html_e( 'yourstore.com/product/sample-gift-card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span></div>
					<div class="wrsw-store__page">
						<div class="wrsw-store__acc"><span class="wrsw-store__caret"></span><?php esc_html_e( 'Sample Gift Card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></div>
						<div class="wrsw-store__body">
							<div class="wrsw-store__card">
								<img src="<?php echo esc_url( $image ); ?>" alt="" width="640" height="245" loading="lazy" />
								<div class="wrsw-store__cardbody">
									<b><?php esc_html_e( 'Sample Gift Card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></b>
									<span class="wrsw-store__price"><?php echo esc_html( self::price_text( 25 ) ); ?></span>
								</div>
							</div>
							<div class="wrsw-store__form">
								<span class="wrsw-store__label"><?php esc_html_e( 'Choose an amount', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								<div class="wrsw-store__amounts">
									<?php foreach ( array( 25, 50, 100 ) as $i => $value ) : ?>
										<span class="<?php echo 0 === $i ? 'is-on' : ''; ?>"><?php echo esc_html( self::price_text( $value ) ); ?></span>
									<?php endforeach; ?>
								</div>
								<span class="wrsw-store__input"><?php echo esc_html( '(' . $symbol . ') ' . __( 'Enter Custom Amount', 'wallet-ready-gift-cards-for-woocommerce' ) ); ?></span>
								<span class="wrsw-store__label"><?php esc_html_e( 'Send a Gift Card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								<div class="wrsw-store__two" data-type-show="virtual">
									<span class="wrsw-store__input"><?php esc_html_e( 'Recipient Name', 'wallet-ready-gift-cards-for-woocommerce' ); ?><sup>*</sup></span>
									<span class="wrsw-store__input"><?php esc_html_e( 'Recipient Email', 'wallet-ready-gift-cards-for-woocommerce' ); ?><sup>*</sup></span>
								</div>
								<div class="wrsw-store__two" data-type-show="physical">
									<span class="wrsw-store__input"><?php esc_html_e( 'Delivery Date', 'wallet-ready-gift-cards-for-woocommerce' ); ?><sup>*</sup></span>
									<span class="wrsw-store__input"><?php esc_html_e( 'Greeting Card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								</div>
								<span class="wrsw-store__input wrsw-store__input--area"><?php esc_html_e( 'Greeting/Message', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								<span class="wrsw-store__input"><?php esc_html_e( 'Sender Name', 'wallet-ready-gift-cards-for-woocommerce' ); ?><sup>*</sup></span>
							</div>
						</div>
						<div class="wrsw-store__cart"><span>&minus;</span><span>1</span><span>+</span><b><?php esc_html_e( 'Add To Cart', 'wallet-ready-gift-cards-for-woocommerce' ); ?></b></div>
					</div>
				</div>
				<span class="wrsw-store__badge"><?php esc_html_e( 'Saved as a draft: only you can see it', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
			</figure>
			<?php
		}

		/**
		 * Preview: where the sample was created (Products → Edit product), with the 4 guide steps highlighted in turn.
		 *
		 * @return void
		 */
		private static function art_product_edit() {
			$image = WALLREGI_PLUGIN_URL . 'backend/setup-wizard/assets/sample-card.jpg';
			?>
			<figure class="wrsw-made" role="img" aria-label="<?php esc_attr_e( 'Preview: the sample gift card on the WooCommerce Edit product screen', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
				<figcaption class="wrsw-art__cap"><?php self::icon( 'pencil' ); ?><?php esc_html_e( 'Where it was created: Products → Edit product', 'wallet-ready-gift-cards-for-woocommerce' ); ?></figcaption>
				<div class="wrsw-mock" data-mock data-stage="1" aria-hidden="true">
					<div class="wrsw-mock__bar"><i></i><i></i><i></i><span class="wrsw-mock__crumb"><?php esc_html_e( 'Products', 'wallet-ready-gift-cards-for-woocommerce' ); ?> › <b><?php esc_html_e( 'Edit product', 'wallet-ready-gift-cards-for-woocommerce' ); ?></b></span></div>
					<div class="wrsw-mock__body">
						<div>
							<div class="wrsw-mock__title wrsw-hl" data-hl="1"><span class="wrsw-type"><?php esc_html_e( 'Sample Gift Card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span><span class="wrsw-caret"></span></div>
							<div class="wrsw-mock__editor"><i></i><i></i><i></i></div>
							<div class="wrsw-mock__pd">
								<div class="wrsw-mock__pdhead"><?php esc_html_e( 'Product data —', 'wallet-ready-gift-cards-for-woocommerce' ); ?> <span class="wrsw-gc-select wrsw-hl" data-hl="2"><?php esc_html_e( 'Gift Card', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span> <span data-type-show="virtual"><span class="wrsw-gc-check is-on"></span><?php esc_html_e( 'Virtual', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span><span data-type-show="physical"><span class="wrsw-gc-check is-on"></span><?php esc_html_e( 'Physical', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span></div>
								<div class="wrsw-mock__pdbody">
									<ul class="wrsw-mock__tabs"><li class="is-current"><?php esc_html_e( 'General', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li><li><?php esc_html_e( 'Get more options', 'wallet-ready-gift-cards-for-woocommerce' ); ?></li></ul>
									<div class="wrsw-mock__pane">
										<div class="wrsw-gc-fields wrsw-hl" data-hl="3">
											<div class="wrsw-gc-row"><label><?php esc_html_e( 'Enable Variation Price', 'wallet-ready-gift-cards-for-woocommerce' ); ?></label><span class="wrsw-gc-check is-on"></span></div>
											<div class="wrsw-gc-row"><label><?php esc_html_e( 'Enable Manual Price', 'wallet-ready-gift-cards-for-woocommerce' ); ?></label><span class="wrsw-gc-check is-on"></span></div>
											<div class="wrsw-gc-prices"><span>25</span><span>50</span><span>100</span></div>
											<div class="wrsw-gc-row" data-type-show="virtual"><label><?php esc_html_e( 'Gift Card Expiry Date', 'wallet-ready-gift-cards-for-woocommerce' ); ?></label><span class="wrsw-gc-select"><?php esc_html_e( '1 Year', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span></div>
											<div class="wrsw-gc-row" data-type-show="physical"><label><?php esc_html_e( 'Show delivery date', 'wallet-ready-gift-cards-for-woocommerce' ); ?></label><span class="wrsw-gc-check is-on"></span></div>
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="wrsw-mock__side">
							<div class="wrsw-mock__box">
								<div class="wrsw-mock__boxhead"><?php esc_html_e( 'Publish', 'wallet-ready-gift-cards-for-woocommerce' ); ?></div>
								<span class="wrsw-gc-status"><?php esc_html_e( 'Status: Draft', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
								<span class="wrsw-mock__publish wrsw-hl" data-hl="4"><?php esc_html_e( 'Publish', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
							</div>
							<div class="wrsw-mock__box">
								<div class="wrsw-mock__boxhead"><?php esc_html_e( 'Product image', 'wallet-ready-gift-cards-for-woocommerce' ); ?></div>
								<img class="wrsw-gc-img wrsw-hl" data-hl="1" src="<?php echo esc_url( $image ); ?>" alt="" width="640" height="245" loading="lazy" />
							</div>
						</div>
					</div>
					<div class="wrsw-mock__progress"><i data-p="1"></i><i data-p="2"></i><i data-p="3"></i><i data-p="4"></i></div>
					<span class="wrsw-cursor"><svg viewBox="0 0 24 24"><path d="M5 3l14 8-6 1.6L10 19z" fill="#1d2939" stroke="#fff" stroke-width="1.4" stroke-linejoin="round"/></svg></span>
				</div>
			</figure>
			<?php
		}

		/**
		 * Print an inline icon.
		 *
		 * @param string $name Icon name.
		 * @return void
		 */
		public static function icon( $name ) {
			$paths = array(
				'check'       => '<path d="M5 12.5l4.2 4.2L19 7"/>',
				'tick'        => '<path d="M5 12.5l4.2 4.2L19 7"/>',
				'x'           => '<path d="M6 6l12 12M18 6L6 18"/>',
				'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
				'arrow-left'  => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
				'cart'        => '<path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.5L20.5 8H6.2"/><circle cx="10" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/>',
				'download'    => '<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>',
				'power'       => '<path d="M12 3v8M6.6 6.6a8 8 0 1 0 10.8 0"/>',
				'ticket'      => '<path d="M4 7.5A1.5 1.5 0 0 1 5.5 6h13A1.5 1.5 0 0 1 20 7.5V10a2 2 0 0 0 0 4v2.5a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 16.5V14a2 2 0 0 0 0-4z"/><path d="M14 6v12" stroke-dasharray="2 2.2"/>',
				'gift'        => '<rect x="3.5" y="8" width="17" height="4" rx="1"/><path d="M5 12v7.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V12M12 8v13M12 8S10.5 3.5 8 3.8c-2.2.3-2 3.8 4 4.2zM12 8s1.5-4.5 4-4.2c2.2.3 2 3.8-4 4.2z"/>',
				'sparkle'     => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.7 1.8 1.8.7-1.8.7L19 21l-.7-1.8-1.8-.7 1.8-.7z"/>',
				'box'         => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8M7.5 5.5l9 5"/>',
				'mail'        => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M4 7l8 6 8-6"/>',
				'eye'         => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
				'pencil'      => '<path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/>',
				'rocket'      => '<path d="M12.5 15.5l-4-4C10 6.5 14 3.5 20.5 3.5c0 6.5-3 10.5-8 12z"/><path d="M8.5 11.5L5 11l2.5-3.5h4M12.5 15.5L13 19l3.5-2.5v-4"/><circle cx="15" cy="9" r="1.6"/><path d="M6 16c-1.5.5-2.5 2.5-2.5 4.5 2 0 4-1 4.5-2.5"/>',
				'whatsapp'    => '<path d="M4 20l1.2-4.2A8 8 0 1 1 8.4 19z"/><path d="M9.2 8.6c.2-.5.5-.6.8-.6h.5c.2 0 .4.1.5.4l.7 1.6c.1.2 0 .5-.1.6l-.6.7c.6 1.2 1.6 2.1 2.8 2.7l.7-.6c.2-.2.4-.2.6-.1l1.6.7c.3.1.4.3.4.6v.5c0 .4-.2.7-.6.9-.6.3-1.4.4-2.4 0-2.2-.8-4-2.6-4.8-4.8-.3-.9-.3-1.7-.1-2.2z" fill="currentColor" stroke="none"/>',
			);
			if ( ! isset( $paths[ $name ] ) ) {
				return;
			}
			echo '<svg class="wrsw-icon wrsw-icon--' . esc_attr( $name ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		}

		/**
		 * Illustration: WhatsApp chat on a phone.
		 *
		 * @return void
		 */
		private static function art_chat() {
			?>
			<svg class="wrsw-svg" viewBox="0 0 520 420" role="img" aria-label="<?php esc_attr_e( 'A WhatsApp chat with our setup team', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
				<defs>
					<pattern id="wrsw-dots-g" width="18" height="18" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="1.3" fill="#C4B5FD" opacity=".55"/></pattern>
					<clipPath id="wrsw-phone-clip"><rect x="178" y="46" width="164" height="328" rx="22"/></clipPath>
				</defs>
				<rect x="24" y="24" width="472" height="372" rx="24" fill="url(#wrsw-dots-g)"/>

				<!-- phone -->
				<g class="wrsw-float-slow">
					<rect x="174" y="42" width="180" height="344" rx="30" fill="#BBF7D0"/>
					<rect x="166" y="34" width="188" height="348" rx="30" fill="#0F172A"/>
					<g clip-path="url(#wrsw-phone-clip)">
						<rect x="178" y="46" width="164" height="328" fill="#F1F5F0"/>
						<rect x="178" y="46" width="164" height="62" fill="#128C7E"/>
						<circle cx="202" cy="84" r="13" fill="#fff"/>
						<circle cx="202" cy="80" r="5" fill="#128C7E"/>
						<path d="M193 92a9 7 0 0 1 18 0" fill="#128C7E"/>
						<text x="222" y="81" font-size="11" font-weight="700" fill="#fff" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'GiftRocketWP Support', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
						<text x="222" y="95" font-size="8.5" fill="#D1FAE5" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'online', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>

						<g class="wrsw-msg wrsw-msg--1">
							<rect x="232" y="124" width="100" height="44" rx="10" fill="#DCF8C6"/>
							<text x="242" y="142" font-size="8.5" fill="#0F172A" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'Hi! Can you help me', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
							<text x="242" y="156" font-size="8.5" fill="#0F172A" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'set up gift cards?', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
						</g>
						<g class="wrsw-msg wrsw-msg--2">
							<rect x="188" y="180" width="118" height="58" rx="10" fill="#fff"/>
							<text x="198" y="198" font-size="8.5" fill="#0F172A" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'Of course! Tell me your', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
							<text x="198" y="212" font-size="8.5" fill="#0F172A" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'amounts and design and', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
							<text x="198" y="226" font-size="8.5" fill="#0F172A" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'we will set it up together.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
						</g>
						<g class="wrsw-msg wrsw-msg--3">
							<rect x="246" y="250" width="86" height="30" rx="10" fill="#DCF8C6"/>
							<text x="256" y="269" font-size="8.5" fill="#0F172A" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'Amazing, thanks!', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
						</g>
						<g class="wrsw-msg wrsw-msg--4">
							<rect x="188" y="292" width="46" height="24" rx="10" fill="#fff"/>
							<circle class="wrsw-dot1" cx="201" cy="304" r="3" fill="#94A3B8"/>
							<circle class="wrsw-dot2" cx="211" cy="304" r="3" fill="#94A3B8"/>
							<circle class="wrsw-dot3" cx="221" cy="304" r="3" fill="#94A3B8"/>
						</g>
						<rect x="186" y="338" width="122" height="26" rx="13" fill="#fff"/>
						<circle cx="324" cy="351" r="13" fill="#128C7E"/>
						<path d="M319 351h10M325 347l4 4-4 4" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					</g>
					<rect x="232" y="40" width="56" height="10" rx="5" fill="#0F172A"/>
				</g>

				<!-- support agent -->
				<g class="wrsw-float-alt">
					<circle cx="410" cy="120" r="46" fill="#fff" stroke="#DCFCE7"/>
					<circle cx="410" cy="128" r="34" fill="#DCFCE7"/>
					<path d="M384 156a26 22 0 0 1 52 0" fill="#475569"/>
					<path d="M402 142l8 10 8-10" fill="#fff"/>
					<circle cx="410" cy="116" r="15" fill="#FDBA74"/>
					<path d="M395 113c0-9 6-14 15-14s15 5 15 14c-3-4-8-6-15-6s-12 2-15 6z" fill="#334155"/>
					<path d="M393 116a17 17 0 0 1 34 0" fill="none" stroke="#0F172A" stroke-width="3" stroke-linecap="round"/>
					<rect x="390" y="113" width="5" height="10" rx="2.5" fill="#0F172A"/>
					<rect x="425" y="113" width="5" height="10" rx="2.5" fill="#0F172A"/>
					<path d="M392 122c0 6 5 9 10 9" fill="none" stroke="#0F172A" stroke-width="2" stroke-linecap="round"/>
					<circle cx="442" cy="152" r="9" fill="#22C55E" stroke="#fff" stroke-width="3"/>
				</g>

				<!-- free badge -->
				<g class="wrsw-float">
					<rect x="44" y="96" width="122" height="52" rx="14" fill="#fff" stroke="#DCFCE7"/>
					<circle cx="70" cy="122" r="14" fill="#DCFCE7"/>
					<circle cx="70" cy="122" r="8" fill="none" stroke="#16A34A" stroke-width="2"/>
					<path d="M70 117v5l3 2" fill="none" stroke="#16A34A" stroke-width="2" stroke-linecap="round"/>
					<text x="92" y="118" font-size="12" font-weight="800" fill="#0F172A" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'Free setup', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
					<text x="92" y="133" font-size="9" fill="#64748B" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'First 30 days', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
				</g>

				<!-- reply time chip -->
				<g class="wrsw-float-alt">
					<rect x="370" y="290" width="118" height="40" rx="20" fill="#0F172A"/>
					<path d="M392 300l-6 11h6l-2 9 8-12h-6l2-8z" fill="#FBBF24"/>
					<text x="406" y="314" font-size="11" font-weight="700" fill="#fff" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif"><?php esc_html_e( 'Fast replies', 'wallet-ready-gift-cards-for-woocommerce' ); ?></text>
				</g>

				<g class="wrsw-twinkle">
					<path d="M90 300l4 8 8 4-8 4-4 8-4-8-8-4 8-4z" fill="#FBBF24"/>
					<circle cx="130" cy="230" r="5" fill="#22C55E"/>
					<rect x="456" y="214" width="8" height="8" rx="2" fill="#750EF4" transform="rotate(25 460 218)"/>
				</g>
			</svg>
			<?php
		}

		/**
		 * Illustration: party popper for the Congratulations popup.
		 *
		 * @return void
		 */
		private static function art_popper() {
			?>
			<svg class="wrsw-popper" viewBox="0 0 200 170" aria-hidden="true">
				<circle cx="112" cy="80" r="66" fill="#F3F0FF"/>
				<!-- cone -->
				<defs><clipPath id="wrsw-cone-clip"><path d="M34 158l50-100 50 50z"/></clipPath></defs>
				<g class="wrsw-popper__cone">
					<path d="M34 158l50-100 50 50z" fill="#750EF4"/>
					<g clip-path="url(#wrsw-cone-clip)" stroke="#fff" stroke-width="9" opacity=".4">
						<path d="M-20 64L200 284M-20 28L200 248M-20-8L200 212"/>
					</g>
					<path d="M84 58l50 50" stroke="#5B21B6" stroke-width="6" stroke-linecap="round"/>
				</g>
				<!-- check -->
				<g class="wrsw-popper__check">
					<circle cx="128" cy="66" r="26" fill="#22C55E" stroke="#fff" stroke-width="5"/>
					<path d="M116 66.5l8 8 15-16" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round"/>
				</g>
				<!-- burst -->
				<g class="wrsw-popper__burst">
					<rect x="150" y="22" width="6" height="14" rx="2" fill="#750EF4" transform="rotate(30 153 29)"/>
					<rect x="92" y="18" width="6" height="12" rx="2" fill="#38BDF8" transform="rotate(-25 95 24)"/>
					<rect x="166" y="80" width="6" height="12" rx="2" fill="#FBBF24" transform="rotate(60 169 86)"/>
					<circle cx="160" cy="52" r="4" fill="#750EF4"/>
					<circle cx="78" cy="38" r="3.5" fill="#22C55E"/>
					<path d="M128 14q6 6 0 12t0 12" fill="none" stroke="#F472B6" stroke-width="3" stroke-linecap="round"/>
					<path d="M176 112q6 4 2 10t2 10" fill="none" stroke="#750EF4" stroke-width="3" stroke-linecap="round"/>
					<rect x="140" y="118" width="6" height="6" rx="1.5" fill="#22C55E" transform="rotate(20 143 121)"/>
				</g>
			</svg>
			<?php
		}
	}

	WALLREGI_Setup_Wizard::init();
}
