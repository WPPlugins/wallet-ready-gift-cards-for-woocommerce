<?php
/**
 * Pro feature placeholder screen (WordPress admin submenu).
 *
 * @var string $wallregi_pro_placeholder_title
 * @var string $wallregi_pro_placeholder_description
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Pro active: license screen. Pro installed but inactive: Plugins screen filtered to Pro. Otherwise: pricing page.
$wallregi_pro_cta_url   = WALLREGI_Pro_Admin_Placeholders::wallregi_get_cta_url();
$wallregi_pro_cta_label = WALLREGI_Pro_Admin_Placeholders::wallregi_get_cta_label();

$wallregi_pro_cta_target = '';
if ( 'missing' === WALLREGI_Pro_Admin_Placeholders::wallregi_get_pro_state() ) {
	// The pricing page is external, so it opens in a new tab.
	$wallregi_pro_cta_target = ' target="_blank" rel="noopener noreferrer"';
}
?>
<div class="wrap wallregi-pro-placeholder-screen">
	<h1>
		<?php echo esc_html( $wallregi_pro_placeholder_title ); ?>
		<span class="wallregi-label pro wallregi-pro-badge"><?php esc_html_e( 'Pro', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
	</h1>

	<div class="wallregi-pro-placeholder-card">
		<p><?php echo esc_html( $wallregi_pro_placeholder_description ); ?></p>
		<p class="description">
			<?php esc_html_e( 'This feature is part of GiftRocketWP Pro. Install and activate a valid license to use it on this site.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
		</p>
		<p>
			<a href="<?php echo esc_url( $wallregi_pro_cta_url ); ?>" class="button button-primary"<?php echo $wallregi_pro_cta_target; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed string. ?>>
				<?php echo esc_html( $wallregi_pro_cta_label ); ?>
			</a>
			<a href="<?php echo esc_url( WALLREGI_Pro_Admin_Placeholders::wallregi_get_purchase_url() ); ?>" class="button" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'View Pro plans', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
			</a>
		</p>
	</div>
</div>
