<?php
/**
 * Bulk gift card CSV import / migration (admin).
 *
 * @package Wallet_Ready_Gift_Cards_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wallregi_sample_url    = isset( $wallregi_bulk_sample_url ) ? (string) $wallregi_bulk_sample_url : '';
$wallregi_max_rows      = isset( $wallregi_bulk_max_rows ) ? (int) $wallregi_bulk_max_rows : 500;
$wallregi_pro_cap       = ! empty( $wallregi_bulk_pro_high_cap );
$wallregi_resume_job_id = isset( $wallregi_pro_bulk_resume_job_id ) ? (string) $wallregi_pro_bulk_resume_job_id : '';
$wallregi_resume_job    = isset( $wallregi_pro_bulk_resume_job ) && is_array( $wallregi_pro_bulk_resume_job ) ? $wallregi_pro_bulk_resume_job : null;
?>

<div class="wallregi-pro-bulk-import wallregi-bulk-dashboard" id="wallregi-pro-bulk-wrap" data-resume-job-id="<?php echo esc_attr( $wallregi_resume_job_id ); ?>">

	<!-- Top Header Banner -->
	<header class="wallregi-bulk-header">
		<div class="wallregi-bulk-header__content">
			<div class="wallregi-bulk-badge">
				<span class="dashicons dashicons-upload"></span>
				<?php esc_html_e( 'Batch Migration & Onboarding', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
			</div>
			<h1 class="wallregi-bulk-title">
				<?php esc_html_e( 'Bulk Gift Card Import (CSV)', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
			</h1>
			<p class="wallregi-bulk-desc">
				<?php esc_html_e( 'Migrate from YITH Gift Cards, WP Swings, PW Gift Cards, or any spreadsheet: upload your CSV, validate data integrity, and import in the background without timeout issues.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
			</p>
		</div>

		<div class="wallregi-bulk-header__actions">
			<?php if ( $wallregi_pro_cap ) : ?>
				<div class="wallregi-tier-tag wallregi-tier-tag--pro">
					<span class="dashicons dashicons-yes-alt"></span>
					<?php
					printf(
						/* translators: %d: maximum CSV data rows */
						esc_html__( 'Pro Active • Up to %d rows/file', 'wallet-ready-gift-cards-for-woocommerce' ),
						(int) $wallregi_max_rows
					);
					?>
				</div>
			<?php else : ?>
				<div class="wallregi-tier-tag wallregi-tier-tag--free">
					<span class="dashicons dashicons-info"></span>
					<?php
					printf(
						/* translators: %d: maximum CSV data rows */
						esc_html__( 'Free Tier • Up to %d rows/file', 'wallet-ready-gift-cards-for-woocommerce' ),
						(int) $wallregi_max_rows
					);
					?>
				</div>
			<?php endif; ?>

			<?php if ( $wallregi_sample_url ) : ?>
				<a class="wallregi-sample-btn" href="<?php echo esc_url( $wallregi_sample_url ); ?>" download>
					<span class="dashicons dashicons-download"></span>
					<span><?php esc_html_e( 'Download Sample CSV', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
				</a>
			<?php endif; ?>
		</div>
	</header>

	<!-- Main Two-Column Layout -->
	<div class="wallregi-bulk-grid">

		<!-- Left Column: Upload, Validation & Async Job Processing -->
		<div class="wallregi-bulk-col-main">

			<!-- Step 1: Upload Card -->
			<div class="wallregi-bulk-card">
				<div class="wallregi-bulk-card__header">
					<div class="wallregi-bulk-card__title-wrap">
						<span class="wallregi-step-num">1</span>
						<h2 class="wallregi-bulk-card__title"><?php esc_html_e( 'Select & Validate CSV File', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h2>
					</div>
				</div>
				<div class="wallregi-bulk-card__body">
					<form id="wallregi-pro-bulk-import-form" enctype="multipart/form-data" autocomplete="off">
						<?php wp_nonce_field( 'wallregi_pro_bulk_import', 'wallregi_pro_bulk_nonce' ); ?>

						<!-- Drag & Drop Zone -->
						<div class="wallregi-dropzone" id="wallregi-dropzone">
							<input type="file" id="wallregi_pro_bulk_csv" name="csv" class="wallregi-dropzone__input" accept=".csv,text/csv" required />
							<div class="wallregi-dropzone__icon-wrap">
								<span class="dashicons dashicons-cloud-upload"></span>
							</div>
							<div class="wallregi-dropzone__text">
								<?php esc_html_e( 'Drag and drop your CSV file here, or', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
								<span class="wallregi-dropzone__browse"><?php esc_html_e( 'Browse Computer', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
							</div>
							<p class="wallregi-dropzone__subtext">
								<?php
								printf(
									/* translators: 1: max file size in MB, 2: max rows */
									esc_html__( 'Maximum file size: 5 MB • Up to %1$d rows per import batch.', 'wallet-ready-gift-cards-for-woocommerce' ),
									(int) $wallregi_max_rows
								);
								?>
							</p>
						</div>

						<!-- Selected File Bar -->
						<div class="wallregi-selected-file-preview" id="wallregi-selected-file-preview">
							<div class="wallregi-file-info">
								<div class="wallregi-file-info__icon">
									<span class="dashicons dashicons-media-spreadsheet"></span>
								</div>
								<div>
									<span class="wallregi-file-info__name" id="wallregi-file-name"></span>
									<span class="wallregi-file-info__size" id="wallregi-file-size"></span>
								</div>
							</div>
							<button type="button" class="wallregi-file-remove-btn" id="wallregi-file-remove-btn" title="<?php esc_attr_e( 'Remove file', 'wallet-ready-gift-cards-for-woocommerce' ); ?>">
								<span class="dashicons dashicons-no-alt"></span>
							</button>
						</div>

						<!-- Action Toolbar -->
						<div class="wallregi-bulk-actions">
							<button type="button" class="wallregi-btn-primary" id="wallregi-pro-bulk-validate">
								<span class="dashicons dashicons-yes-alt"></span>
								<span><?php esc_html_e( 'Validate CSV', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
							</button>
							<button type="button" class="wallregi-btn-secondary" id="wallregi-pro-bulk-queue" disabled>
								<span class="dashicons dashicons-controls-play"></span>
								<span><?php esc_html_e( 'Start Import (Async)', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
							</button>
						</div>
					</form>
				</div>
			</div>

			<!-- Dynamic Messages Notice -->
			<div id="wallregi-pro-bulk-messages" class="wallregi-pro-bulk-messages" aria-live="polite"></div>

			<!-- Step 2: Validation Summary Card -->
			<div class="wallregi-bulk-card">
				<div class="wallregi-bulk-card__header">
					<div class="wallregi-bulk-card__title-wrap">
						<span class="wallregi-step-num">2</span>
						<h2 class="wallregi-bulk-card__title"><?php esc_html_e( 'Validation Summary & Health Check', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h2>
					</div>
				</div>
				<div class="wallregi-bulk-card__body">
					<div id="wallregi-pro-bulk-validation-summary">
						<p class="description" style="margin:0;">
							<?php esc_html_e( 'No file validated yet. Select a CSV above and click "Validate CSV" to review row integrity before queuing.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
						</p>
					</div>
				</div>
			</div>

			<!-- Step 3: Job Status & Live Background Progress -->
			<div class="wallregi-bulk-card">
				<div class="wallregi-bulk-card__header">
					<div class="wallregi-bulk-card__title-wrap">
						<span class="wallregi-step-num">3</span>
						<h2 class="wallregi-bulk-card__title"><?php esc_html_e( 'Live Import Job Status & Progress', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h2>
					</div>
				</div>
				<div class="wallregi-bulk-card__body">
					<div id="wallregi-pro-bulk-job-status">
						<?php if ( $wallregi_resume_job && '' !== $wallregi_resume_job_id ) : ?>
							<?php
							$wallregi_total     = isset( $wallregi_resume_job['total'] ) ? (int) $wallregi_resume_job['total'] : 0;
							$wallregi_progress  = isset( $wallregi_resume_job['next_line_index'] ) ? (int) $wallregi_resume_job['next_line_index'] : 0;
							$wallregi_pct       = $wallregi_total > 0 ? min( 100, (int) round( ( $wallregi_progress / $wallregi_total ) * 100 ) ) : 0;
							$wallregi_st_status = isset( $wallregi_resume_job['status'] ) ? strtolower( (string) $wallregi_resume_job['status'] ) : 'processing';
							?>
							<div class="wallregi-job-status-card">
								<div class="wallregi-progress-header">
									<div style="display:flex; align-items:center; gap:8px;">
										<span class="dashicons dashicons-update" style="color:var(--wr-brand);"></span>
										<strong style="font-size:14px; color:var(--wr-slate-900);">
											<?php
											printf(
												/* translators: 1: current line, 2: total rows, 3: percentage */
												esc_html__( 'Resumed Job: %1$d / %2$d rows (%3$d%%)', 'wallet-ready-gift-cards-for-woocommerce' ),
												(int) $wallregi_progress,
												(int) $wallregi_total,
												(int) $wallregi_pct
											);
											?>
										</strong>
									</div>
									<span class="wallregi-status-pill wallregi-status-pill--processing"><?php echo esc_html( $wallregi_st_status ); ?></span>
								</div>

								<div class="wallregi-progress-bar-wrap">
									<div class="wallregi-progress-bar-fill" style="width: <?php echo esc_attr( (string) $wallregi_pct ); ?>%;"></div>
								</div>

								<div class="wallregi-job-metrics-grid">
									<div class="wallregi-metric-box">
										<span class="wallregi-metric-box__label"><?php esc_html_e( 'Total', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
										<div class="wallregi-metric-box__value"><?php echo esc_html( (string) $wallregi_total ); ?></div>
									</div>
									<div class="wallregi-metric-box wallregi-metric-box--created">
										<span class="wallregi-metric-box__label"><?php esc_html_e( 'Created', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
										<div class="wallregi-metric-box__value"><?php echo esc_html( (string) ( $wallregi_resume_job['inserted'] ?? 0 ) ); ?></div>
									</div>
									<div class="wallregi-metric-box wallregi-metric-box--skipped">
										<span class="wallregi-metric-box__label"><?php esc_html_e( 'Skipped (Dup)', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
										<div class="wallregi-metric-box__value"><?php echo esc_html( (string) ( $wallregi_resume_job['skipped_duplicate'] ?? 0 ) ); ?></div>
									</div>
									<div class="wallregi-metric-box wallregi-metric-box--failed">
										<span class="wallregi-metric-box__label"><?php esc_html_e( 'Failed', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
										<div class="wallregi-metric-box__value"><?php echo esc_html( (string) ( $wallregi_resume_job['failed'] ?? 0 ) ); ?></div>
									</div>
								</div>

								<?php if ( ! empty( $wallregi_resume_job['last_message'] ) ) : ?>
									<div style="padding:10px 14px; background:var(--wr-slate-50); border:1px solid var(--wr-slate-200); border-radius:6px; font-size:12.5px; color:var(--wr-slate-600); margin-bottom:14px;">
										<strong><?php esc_html_e( 'Latest Note:', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
										<?php echo esc_html( (string) $wallregi_resume_job['last_message'] ); ?>
									</div>
								<?php endif; ?>

								<p class="description" style="margin:0;">
									<?php esc_html_e( 'This job is running in the background. Counts refresh automatically every 2 seconds.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
								</p>
							</div>
						<?php else : ?>
							<p class="description" style="margin:0;">
								<?php esc_html_e( 'No import job currently in progress. Validate your CSV and click "Start Import (Async)" to monitor live background progress here.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
							</p>
						<?php endif; ?>
					</div>
				</div>
			</div>

		</div>

		<!-- Right Column: CSV Schema & Column Mapping Reference -->
		<div class="wallregi-bulk-col-sidebar">

			<div class="wallregi-bulk-card">
				<div class="wallregi-bulk-card__header">
					<div class="wallregi-bulk-card__title-wrap">
						<span class="dashicons dashicons-editor-table" style="color:var(--wr-brand);"></span>
						<h2 class="wallregi-bulk-card__title"><?php esc_html_e( 'CSV Column Mapping Guide', 'wallet-ready-gift-cards-for-woocommerce' ); ?></h2>
					</div>
				</div>
				<div class="wallregi-bulk-card__body">
					<p style="font-size:12.5px; color:var(--wr-slate-600); margin-top:0; margin-bottom:14px; line-height:1.5;">
						<?php esc_html_e( 'First line in your CSV must be the header row. Column headers are case-insensitive and can be arranged in any order.', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
					</p>

					<!-- Required Columns -->
					<h4 style="font-size:12.5px; font-weight:700; color:var(--wr-slate-800); text-transform:uppercase; letter-spacing:0.04em; margin:0 0 10px 0;">
						<?php esc_html_e( 'Required Columns (6)', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
					</h4>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">initial_amount</span>
							<span class="wallregi-tag-req"><?php esc_html_e( 'Required', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Original face value of the gift card (e.g. 100 or 50.00). Must be greater than 0.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">current_amount</span>
							<span class="wallregi-tag-req"><?php esc_html_e( 'Required', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Current unredeemed remaining balance (e.g. 100 or 25.50). Cannot exceed initial_amount.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">expiry_period</span>
							<span class="wallregi-tag-req"><?php esc_html_e( 'Required', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Relative term (1 month, 3 months, 6 months, 1 year) OR exact calendar date (YYYY-MM-DD).', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">recipient_name</span>
							<span class="wallregi-tag-req"><?php esc_html_e( 'Required', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Full name of the recipient (e.g. Jane Doe). Also accepts header "receipent_name".', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">receipent_email</span>
							<span class="wallregi-tag-req"><?php esc_html_e( 'Required', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Valid email address of recipient where card is delivered.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">sender_name</span>
							<span class="wallregi-tag-req"><?php esc_html_e( 'Required', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Sender name or store name (e.g. ACME Store).', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<!-- Optional Columns -->
					<h4 style="font-size:12.5px; font-weight:700; color:var(--wr-slate-800); text-transform:uppercase; letter-spacing:0.04em; margin:18px 0 10px 0;">
						<?php esc_html_e( 'Optional Columns (5)', 'wallet-ready-gift-cards-for-woocommerce' ); ?>
					</h4>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">giftcard_number</span>
							<span class="wallregi-tag-opt"><?php esc_html_e( 'Optional', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( '5–19 characters with at least 1 letter and 1 digit. Leave empty to auto-generate a unique code.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">message</span>
							<span class="wallregi-tag-opt"><?php esc_html_e( 'Optional', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Personal gift greeting or card note (e.g. Enjoy your gift!).', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">product_id</span>
							<span class="wallregi-tag-opt"><?php esc_html_e( 'Optional', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Associated wxgiftcard product post ID, or 0 for general issuance.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">preferred_date_time</span>
							<span class="wallregi-tag-opt"><?php esc_html_e( 'Optional', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Scheduled delivery timestamp in YYYY-MM-DD HH:MM:SS format.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<div class="wallregi-schema-item">
						<div class="wallregi-schema-item__top">
							<span class="wallregi-column-name">giftcard_image</span>
							<span class="wallregi-tag-opt"><?php esc_html_e( 'Optional', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
						</div>
						<p class="wallregi-schema-desc"><?php esc_html_e( 'Custom template background image URL or media library attachment ID.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
					</div>

					<!-- Tip Box -->
					<div class="wallregi-tip-card">
						<div class="wallregi-tip-card__icon">
							<span class="dashicons dashicons-saved"></span>
						</div>
						<div class="wallregi-tip-card__text">
							<strong><?php esc_html_e( 'Auto-Resume & Duplicate Protection', 'wallet-ready-gift-cards-for-woocommerce' ); ?></strong>
							<p><?php esc_html_e( 'If you refresh this page during an active import, your progress restores automatically. Any card codes that already exist in your database are skipped and logged safely.', 'wallet-ready-gift-cards-for-woocommerce' ); ?></p>
						</div>
					</div>

				</div>
			</div>

		</div>

	</div>

</div>
