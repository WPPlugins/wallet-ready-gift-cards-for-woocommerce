<?php
// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wallregi_epass_api_keys_url = 'https://app.epasscard.com/api-keys';
$wallregi_has_encrypted_key   = ! empty( $wallregi_wallet_settings['epass_api_key_encrypted'] );
$wallregi_legacy_plain_key   = ! $wallregi_has_encrypted_key && ! empty( $wallregi_wallet_settings['epass_api_key'] )
	? (string) $wallregi_wallet_settings['epass_api_key']
	: '';
$wallregi_expiry_utc          = isset( $wallregi_wallet_settings['epass_key_expires_utc'] ) ? (string) $wallregi_wallet_settings['epass_key_expires_utc'] : '';
$wallregi_expiry_display      = wallregi_wallet_format_expiry_for_display( $wallregi_expiry_utc );
$wallregi_input_value         = $wallregi_has_encrypted_key ? '' : $wallregi_legacy_plain_key;
$wallregi_input_placeholder   = $wallregi_has_encrypted_key ? '****' : '';
$wallregi_input_masked_attr   = $wallregi_has_encrypted_key ? '1' : '0';

?>

<section class="wallregi_card_body">
	<div class="wallregi_section_panel" style="border-bottom: none">
		<div class="wodg_panels">
			<div class="single_section_panel wallregi_options">
				<div class="panel_rows">
					<div class="option_showhide full_width_body">
						<table class="form-table" role="presentation">
							<tr class="wallregi-form-field">
								<th scope="row">
									<label for="wallregi_epass_api_key"><?php esc_html_e( 'API Key', 'wallet-ready-gift-cards-for-woocommerce' ); ?></label>
								</th>
								<td>
									<div class="wallregi-wallet-api-key-row" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; max-width: 52rem;">
										<input
											type="text"
											id="wallregi_epass_api_key"
											name="wallregi_epass_api_key"
											value="<?php echo esc_attr( $wallregi_input_value ); ?>"
											<?php echo $wallregi_input_placeholder ? 'placeholder="' . esc_attr( $wallregi_input_placeholder ) . '"' : ''; ?>
											class="regular-text"
											autocomplete="off"
											spellcheck="false"
											data-wallregi-masked="<?php echo esc_attr( $wallregi_input_masked_attr ); ?>"
											style="flex: 1 1 220px; min-width: 12rem;"
										/>
										<button type="button" id="wallregi_wallet_connect_btn" class="wallregi_button btn_grad">
											<?php esc_html_e( 'Connect', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
										</button>
									</div>
									<p class="description" style="margin-top: 12px;">
										<?php
										echo wp_kses_post(
											sprintf(
												/* translators: 1: URL (href), 2: visible URL text */
												__( 'Get your API key from <a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>.', 'wallet-ready-gift-cards-for-woocommerce' ),
												esc_url( $wallregi_epass_api_keys_url ),
												esc_html( $wallregi_epass_api_keys_url )
											)
										);
										?>
									</p>

									<div
										id="wallregi-wallet-status"
										class="wallregi-wallet-status"
										style="margin-top: 14px;"
										aria-live="polite"
									>
										<?php if ( $wallregi_has_encrypted_key ) : ?>
											<div class="notice notice-success inline wallregi-wallet-status__inner">
												<p><strong><?php esc_html_e( 'Connected successfully.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong></p>
												<?php if ( '' !== $wallregi_expiry_display ) : ?>
													<p class="description" style="margin: 0.35em 0 0;">
														<?php
														printf(
															/* translators: %s: formatted date/time in site timezone */
															esc_html__( 'Key expiry (your site time): %s', 'wallet-ready-gift-cards-for-woocommerce' ),
															esc_html( $wallregi_expiry_display )
														);
														?>
													</p>
												<?php endif; ?>
											</div>
										<?php endif; ?>
									</div>
								</td>
							</tr>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>
</section>

<?php
$wallregi_epass_api_file = WALLREGI_PLUGIN_DIR . 'includes/class-wallregi-wallet-epass-public-api.php';
if ( file_exists( $wallregi_epass_api_file ) ) {
	require_once $wallregi_epass_api_file;
}
if ( function_exists( 'wallregi_wallet_epass_is_api_configured' ) && wallregi_wallet_epass_is_api_configured() ) {
	$wallregi_global_pass_partial = __DIR__ . '/content-wallet-global-pass.php';
	if ( file_exists( $wallregi_global_pass_partial ) ) {
		include $wallregi_global_pass_partial;
	}
} else {
	?>
	<section class="wallregi_card_body wallregi-wallet-global-pass--disabled">
		<p class="description" style="margin: 0;">
			<?php esc_html_e( 'Connect your ePasscard API key above to configure a global pass template and field mapping.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
		</p>
	</section>
	<?php
}
