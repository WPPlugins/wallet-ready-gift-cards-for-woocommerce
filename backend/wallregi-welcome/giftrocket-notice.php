<?php
defined( 'ABSPATH' ) || exit;

/**
 * GiftRocketWP — Halloween Deal Admin Notice
 */
class Giftrocket_Campaign_Notice {

	/**
	 * Option key for dismiss state.
	 *
	 * @var string
	 */
	private $option_name = 'giftrocket_halloween_deal_notice';

	/**
	 * Deal URL.
	 *
	 * @var string
	 */
	private $deal_url = 'https://www.webcartisan.com/halloween-deals/#wc-ps-row-two-article';

	/**
	 * Agency Bundle Deal URL.
	 *
	 * @var string
	 */
	private $bundle_url = 'https://www.webcartisan.com/halloween-deals/#agency-bundle';

	/**
	 * Folder that holds the Halloween artwork (same images as the deals page).
	 *
	 * @var string
	 */
	private $img_base = 'https://www.webcartisan.com/wp-content/uploads/2026/10/';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// in_admin_header prints the banner at the very top of the page, above the page title.
		add_action( 'in_admin_header', array( $this, 'show_admin_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_giftrocket_dismiss_halloween_notice', array( $this, 'ajax_dismiss_notice' ) );
	}

	/**
	 * Check if notice should be displayed.
	 *
	 * @return bool
	 */
	private function should_show_notice() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}

		// No promotions until WooCommerce is active; the GiftRocketWP screen shows only the "WooCommerce first" notice.
		if ( function_exists( 'wallregi_is_woocommerce_active' ) && ! wallregi_is_woocommerce_active() ) {
			return false;
		}

		$pro_plugin_path = WP_PLUGIN_DIR . '/wallet-ready-gift-cards-for-woocommerce-pro/wallet-ready-gift-cards-for-woocommerce-pro.php';
		if ( file_exists( $pro_plugin_path ) ) {
			return false;
		}

		$notice_status = get_option( $this->option_name, array() );

		if ( ! empty( $notice_status['dismissed'] ) ) {
			return false;
		}

		if ( isset( $notice_status['dismissed_until'] ) ) {
			$current_datetime = current_time( 'mysql' );
			if ( $current_datetime < $notice_status['dismissed_until'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Display Halloween Deal admin notice.
	 *
	 * @return void
	 */
	public function show_admin_notice() {
		if ( ! $this->should_show_notice() ) {
			return;
		}

		$img = $this->img_base;
		?>
		<?php // Not using the core "notice" class on purpose: WordPress JS moves those below the page title. ?>
		<div class="giftrocket-hw-notice giftrocket-halloween-notice" role="region" aria-label="<?php esc_attr_e( 'Halloween Sale', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">

			<button type="button" class="giftrocket-hw-close" aria-label="<?php esc_attr_e( 'Dismiss this notice.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">&times;</button>

			<img class="giftrocket-hw-ghost" src="<?php echo esc_url( $img . 'Cute-Glowing-Purple-Ghost-Sticker-2.png' ); ?>" alt="" aria-hidden="true">

			<div class="giftrocket-hw-art">
				<div class="giftrocket-hw-title">
					<img class="giftrocket-hw-sale" src="<?php echo esc_url( $img . 'halloween-sale-text.png' ); ?>" alt="<?php esc_attr_e( 'Halloween Sale', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
				</div>

				<div class="giftrocket-hw-discount">
					<span class="giftrocket-hw-flat"><?php esc_html_e( 'Flat', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
					<img class="giftrocket-hw-30" src="<?php echo esc_url( $img . 'Glossy_Dripping_Halloween_30_-removebg-preview.png' ); ?>" alt="30%">
					<img class="giftrocket-hw-off" src="<?php echo esc_url( $img . 'off.png' ); ?>" alt="<?php esc_attr_e( 'OFF', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
				</div>
			</div>

			<div class="giftrocket-hw-body">
				<p class="giftrocket-hw-text">
					<?php esc_html_e( 'Upgrade your WooCommerce store with GiftRocketWP Pro! Unlock Apple Wallet & Google Pay digital passes, scheduled delivery, custom PDF templates, and instant QR redemption.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
				</p>

				<div class="giftrocket-hw-actions">
					<span class="giftrocket-hw-cta">
						<a href="<?php echo esc_url( $this->deal_url ); ?>" target="_blank" rel="noopener noreferrer" class="giftrocket-hw-btn-primary">
							<?php esc_html_e( 'Get Deal (30% OFF)', 'wallet-ready-gift-cards-for-woocommerce' ); ?> <span aria-hidden="true">→</span>
						</a>
					</span>

					<a href="<?php echo esc_url( $this->bundle_url ); ?>" target="_blank" rel="noopener noreferrer" class="giftrocket-hw-bundle">
						<img src="<?php echo esc_url( $img . 'agency-bundle-button.png' ); ?>" alt="<?php esc_attr_e( 'Agency Bundle', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
					</a>
				</div>
			</div>

		</div>
		<?php
	}

	/**
	 * Enqueue scripts and styles.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		if ( ! $this->should_show_notice() ) {
			return;
		}

		wp_enqueue_style(
			'giftrocket-campaign-notice',
			WALLREGI_PLUGIN_URL . 'backend/assets/css/campaign-notice.css',
			array(),
			defined( 'WALLREGI_VERSION' ) ? WALLREGI_VERSION : '1.1.2'
		);

		wp_enqueue_script(
			'giftrocket-campaign-notice',
			WALLREGI_PLUGIN_URL . 'backend/assets/js/bfcm-admin-notice.js',
			array( 'jquery' ),
			defined( 'WALLREGI_VERSION' ) ? WALLREGI_VERSION : '1.1.2',
			true
		);

		wp_localize_script(
			'giftrocket-campaign-notice',
			'giftrocketHalloweenNotice',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'giftrocket_halloween_notice_nonce' ),
			)
		);
	}

	/**
	 * AJAX handler for dismissing notice.
	 *
	 * @return void
	 */
	public function ajax_dismiss_notice() {
		check_ajax_referer( 'giftrocket_halloween_notice_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}

		$action = isset( $_POST['dismiss_action'] ) ? sanitize_text_field( wp_unslash( $_POST['dismiss_action'] ) ) : '';

		if ( 'later' === $action ) {
			$until = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + ( 3 * DAY_IN_SECONDS ) );
			update_option(
				$this->option_name,
				array(
					'dismissed_until' => $until,
				)
			);

			wp_send_json_success(
				array(
					'message'         => 'Notice snoozed for 3 days',
					'dismissed_until' => $until,
				)
			);
		}

		if ( 'forever' === $action ) {
			update_option(
				$this->option_name,
				array(
					'dismissed' => true,
				)
			);

			wp_send_json_success( array( 'message' => 'Notice dismissed' ) );
		}

		wp_send_json_error( array( 'message' => 'Invalid action' ) );
	}
}

new Giftrocket_Campaign_Notice();
