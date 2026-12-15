<?php
defined('ABSPATH') || exit;

/**
 * GiftRocketWP — Black Friday 2026 admin notice.
 *
 * Shows only between START and END (site time), only to store managers on the Free plugin.
 * Preview outside the window with ?giftrocket_bf_preview=1.
 */
class Giftrocket_Campaign_Notice
{
	const START = '2026-11-10 00:00:00';
	const END = '2026-11-30 23:59:59';
	const DISCOUNT = 40;

	/**
	 * Option key for the snooze state.
	 *
	 * @var string
	 */
	private $option_name = 'giftrocket_bf_2026_notice';

	/**
	 * Deal URL.
	 *
	 * @var string
	 */
	private $deal_url = 'https://www.webcartisan.com/black-friday-2026/';

	/**
	 * Constructor.
	 */
	public function __construct()
	{
		// in_admin_header prints the banner at the very top of the page, above the page title.
		add_action('in_admin_header', array($this, 'show_admin_notice'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
		add_action('wp_ajax_giftrocket_dismiss_black_friday_notice', array($this, 'ajax_dismiss_notice'));
	}

	/**
	 * Site-time timestamp for a 'Y-m-d H:i:s' string.
	 *
	 * @param string $datetime Date in site time.
	 * @return int
	 */
	private function site_ts($datetime)
	{
		$timezone = function_exists('wp_timezone') ? wp_timezone() : null;
		$date = date_create_immutable($datetime, $timezone);
		return $date ? $date->getTimestamp() : 0;
	}

	/**
	 * Whether the admin asked for a preview.
	 *
	 * @return bool
	 */
	private function is_preview()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview flag.
		return !empty($_GET['giftrocket_bf_preview']);
	}

	/**
	 * Check if the notice should be displayed.
	 *
	 * @return bool
	 */
	private function should_show_notice()
	{
		if (!current_user_can('manage_options') && !current_user_can('manage_woocommerce')) {
			return false;
		}

		if ($this->is_preview()) {
			return true;
		}

		// Not on the setup wizard: it is a focused, notice-free screen.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		if (isset($_GET['page']) && 'wallregi-welcome' === sanitize_key(wp_unslash($_GET['page']))) {
			return false;
		}

		// No promotions until WooCommerce is active; the GiftRocketWP screen shows only the "WooCommerce first" notice.
		if (function_exists('wallregi_is_woocommerce_active') && !wallregi_is_woocommerce_active()) {
			return false;
		}

		// Pro users already have everything on sale.
		if (defined('WALLREGI_PRO_VERSION')) {
			return false;
		}

		if (!function_exists('is_plugin_active')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if (is_plugin_active('wallet-ready-gift-cards-for-woocommerce-pro/wallet-ready-gift-cards-for-woocommerce-pro.php')) {
			return false;
		}

		$now = time();
		if ($now < $this->site_ts(self::START) || $now > $this->site_ts(self::END)) {
			return false;
		}

		$notice_status = get_option($this->option_name, array());
		if (is_array($notice_status) && !empty($notice_status['dismissed_until'])) {
			if (current_time('mysql') < $notice_status['dismissed_until']) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Enqueue scripts and styles.
	 *
	 * @return void
	 */
	public function enqueue_scripts()
	{
		if (!$this->should_show_notice()) {
			return;
		}

		$version = defined('WALLREGI_VERSION') ? WALLREGI_VERSION : '1.1.2';

		wp_enqueue_style(
			'giftrocket-campaign-notice',
			WALLREGI_PLUGIN_URL . 'backend/assets/css/campaign-notice.css',
			array(),
			$version
		);

		wp_enqueue_script(
			'giftrocket-campaign-notice',
			WALLREGI_PLUGIN_URL . 'backend/assets/js/bfcm-admin-notice.js',
			array(),
			$version,
			true
		);

		wp_localize_script(
			'giftrocket-campaign-notice',
			'giftrocketNotice',
			array(
				'ajax_url' => admin_url('admin-ajax.php'),
				'nonce' => wp_create_nonce('giftrocket_black_friday_notice_nonce'),
			)
		);
	}

	/**
	 * Display the Black Friday admin notice.
	 *
	 * @return void
	 */
	public function show_admin_notice()
	{
		if (!$this->should_show_notice()) {
			return;
		}

		$seconds_left = max(0, $this->site_ts(self::END) - time());
		$cta_url = add_query_arg(
			array(
				'utm_source' => 'giftrocketwp-free',
				'utm_medium' => 'admin-notice',
				'utm_campaign' => 'black-friday-2026',
			),
			$this->deal_url
		);
		$nonce = wp_create_nonce('giftrocket_black_friday_notice_nonce');
		?>
		<div class="grwp-bf" id="grwp-bf-notice" role="region" aria-label="<?php esc_attr_e('GiftRocketWP Black Friday offer', 'wallet-ready-gift-cards-for-woocommerce'); ?>">
			<button type="button" class="grwp-bf-close" aria-label="<?php esc_attr_e('Hide for 1 day', 'wallet-ready-gift-cards-for-woocommerce'); ?>" title="<?php esc_attr_e('Hide for 1 day', 'wallet-ready-gift-cards-for-woocommerce'); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">&times;</button>
			<div class="grwp-bf-badge" aria-hidden="true">
				<strong><?php echo esc_html(self::DISCOUNT . '%'); ?></strong>
				<span><?php esc_html_e('OFF', 'wallet-ready-gift-cards-for-woocommerce'); ?></span>
			</div>
			<div class="grwp-bf-body">
				<p class="grwp-bf-eyebrow"><?php esc_html_e('Black Friday Sale · Ends 30 November', 'wallet-ready-gift-cards-for-woocommerce'); ?></p>
				<h2 class="grwp-bf-title">
					<?php
					/* translators: %d: discount percentage. */
					echo esc_html(sprintf(__('Get %d%% OFF GiftRocketWP Pro', 'wallet-ready-gift-cards-for-woocommerce'), self::DISCOUNT));
					?>
				</h2>
				<p class="grwp-bf-text"><?php esc_html_e('Unlock Apple Wallet & Google Pay digital passes, scheduled delivery, custom PDF templates, and instant QR redemption.', 'wallet-ready-gift-cards-for-woocommerce'); ?></p>
			</div>
			<div class="grwp-bf-side">
				<div class="grwp-bf-timer" data-seconds="<?php echo esc_attr((string) $seconds_left); ?>" aria-label="<?php esc_attr_e('Time left', 'wallet-ready-gift-cards-for-woocommerce'); ?>">
					<div><b data-unit="d">0</b><small><?php esc_html_e('Days', 'wallet-ready-gift-cards-for-woocommerce'); ?></small></div>
					<div><b data-unit="h">00</b><small><?php esc_html_e('Hrs', 'wallet-ready-gift-cards-for-woocommerce'); ?></small></div>
					<div><b data-unit="m">00</b><small><?php esc_html_e('Min', 'wallet-ready-gift-cards-for-woocommerce'); ?></small></div>
					<div><b data-unit="s">00</b><small><?php esc_html_e('Sec', 'wallet-ready-gift-cards-for-woocommerce'); ?></small></div>
				</div>
				<a class="grwp-bf-cta" href="<?php echo esc_url($cta_url); ?>" target="_blank" rel="noopener noreferrer">
					<?php
					/* translators: %d: discount percentage. */
					echo esc_html(sprintf(__('Claim %d%% OFF →', 'wallet-ready-gift-cards-for-woocommerce'), self::DISCOUNT));
					?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX handler: hide the notice for 1 day.
	 *
	 * @return void
	 */
	public function ajax_dismiss_notice() {
		check_ajax_referer( 'giftrocket_black_friday_notice_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
		}
		$until = wp_date('Y-m-d H:i:s', time() + DAY_IN_SECONDS);
		update_option($this->option_name, array('dismissed_until' => $until), false);

		wp_send_json_success(
			array(
				'message'         => 'Notice snoozed for 1 day',
				'dismissed_until' => $until,
			)
		);
	}
}

new Giftrocket_Campaign_Notice();
