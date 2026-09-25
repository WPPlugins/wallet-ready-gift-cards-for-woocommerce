(function ($) {
	'use strict';

	var cfg = window.wallregiBulkImport || window.wallregiProBulkImport || {};
	var str = cfg.strings || {};

	var stagedToken = null;
	var jobId = null;
	var pollTimer = null;

	function __(text, domain) {
		domain = domain || 'wallet-ready-gift-cards-for-woocommerce';
		if (window.wp && window.wp.i18n && typeof window.wp.i18n.__ === 'function') {
			return window.wp.i18n.__(text, domain);
		}
		return text;
	}

	function sprintf() {
		if (window.wp && window.wp.i18n && typeof window.wp.i18n.sprintf === 'function') {
			return window.wp.i18n.sprintf.apply(null, arguments);
		}
		var args = Array.prototype.slice.call(arguments);
		var format = args.shift();
		return format.replace(/%[1-9]\$s|%s/g, function (match) {
			if (match.indexOf('$') > -1) {
				var idx = parseInt(match.charAt(1), 10) - 1;
				return args[idx] !== undefined ? args[idx] : match;
			}
			return args.length ? args.shift() : match;
		});
	}

	function escapeHtml(s) {
		return String(s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function formatBytes(bytes) {
		if (bytes === 0) return __('0 Bytes', 'wallet-ready-gift-cards-for-woocommerce');
		var k = 1024;
		var sizes = [
			__('Bytes', 'wallet-ready-gift-cards-for-woocommerce'),
			__('KB', 'wallet-ready-gift-cards-for-woocommerce'),
			__('MB', 'wallet-ready-gift-cards-for-woocommerce'),
			__('GB', 'wallet-ready-gift-cards-for-woocommerce')
		];
		var i = Math.floor(Math.log(bytes) / Math.log(k));
		return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
	}

	function showMessage(html, type) {
		type = type || 'info';
		var cls = 'notice-info';
		if (type === 'error') {
			cls = 'notice-error';
		} else if (type === 'success') {
			cls = 'notice-success';
		}
		var dismissLabel = str.dismiss || __('Dismiss', 'wallet-ready-gift-cards-for-woocommerce');
		$('#wallregi-pro-bulk-messages').empty().append(
			'<div class="notice ' + cls + ' is-dismissible"><p>' + html + '</p><button type="button" class="notice-dismiss"><span class="screen-reader-text">' + escapeHtml(dismissLabel) + '</span></button></div>'
		);
	}

	function renderValidation(data) {
		var $box = $('#wallregi-pro-bulk-validation-summary');
		$box.empty();
		if (!data) {
			return;
		}

		var rowCount = parseInt(data.row_count || 0, 10);
		var html = '<div class="wallregi-validation-box">';

		if (data.ok) {
			var passTitle = str.validationPassed || __('Validation Passed:', 'wallet-ready-gift-cards-for-woocommerce');
			var passDesc = str.verifiedReady || __('gift card row(s) verified and ready to import!', 'wallet-ready-gift-cards-for-woocommerce');
			html += '<div class="wallregi-validation-success-banner">';
			html += '<span class="dashicons dashicons-yes-alt"></span>';
			html += '<div>';
			html += '<strong>' + escapeHtml(passTitle) + '</strong> <span>' + escapeHtml(String(rowCount)) + ' ' + escapeHtml(passDesc) + '</span>';
			html += '</div>';
			html += '</div>';
		} else {
			var issueTitle = str.validationIssues || __('Validation Issues Found:', 'wallet-ready-gift-cards-for-woocommerce');
			var fixDesc = str.fixErrors || __('Please review and fix the following errors in your CSV file before starting the import.', 'wallet-ready-gift-cards-for-woocommerce');
			html += '<div class="wallregi-validation-error-banner">';
			html += '<span class="dashicons dashicons-warning"></span>';
			html += '<div>';
			html += '<strong>' + escapeHtml(issueTitle) + '</strong> <span>' + escapeHtml(fixDesc) + '</span>';
			html += '</div>';
			html += '</div>';
		}

		if (data.errors && data.errors.length) {
			var thLine = str.csvLine || __('CSV Line', 'wallet-ready-gift-cards-for-woocommerce');
			var thMsg = str.validationErrorReason || __('Validation Error / Reason', 'wallet-ready-gift-cards-for-woocommerce');
			var prefix = str.linePrefix || __('Line ', 'wallet-ready-gift-cards-for-woocommerce');

			html += '<div class="wallregi-table-wrap">';
			html += '<table class="wallregi-custom-table"><thead><tr><th style="width:110px;">' + escapeHtml(thLine) + '</th><th>' + escapeHtml(thMsg) + '</th></tr></thead><tbody>';
			data.errors.forEach(function (e) {
				html += '<tr>';
				html += '<td><span class="wallregi-line-badge">' + escapeHtml(prefix + String(e.line || '')) + '</span></td>';
				html += '<td>' + escapeHtml(String(e.message || '')) + '</td>';
				html += '</tr>';
			});
			html += '</tbody></table>';
			html += '</div>';
		}

		if (data.duplicates && data.duplicates.length) {
			var dupTitle = str.duplicateCodes || __('Duplicate Card Codes Detected in CSV:', 'wallet-ready-gift-cards-for-woocommerce');
			html += '<div style="margin-top:14px; padding:12px 14px; background:#fffbeb; border:1px solid #fde68a; border-radius:8px;">';
			html += '<strong style="color:#b45309; display:block; margin-bottom:6px;">' + escapeHtml(dupTitle) + '</strong>';
			html += '<div style="display:flex; flex-wrap:wrap; gap:6px;">';
			data.duplicates.forEach(function (code) {
				html += '<span class="wallregi-line-badge" style="background:#fef3c7; color:#92400e; border:1px solid #fde68a;">' + escapeHtml(code) + '</span>';
			});
			html += '</div>';
			html += '</div>';
		}

		html += '</div>';
		$box.html(html);
	}

	function renderJob(job) {
		var $box = $('#wallregi-pro-bulk-job-status');
		if (!job) {
			$box.empty();
			return;
		}

		var total = parseInt(job.total || 0, 10);
		var progress = parseInt(job.next_line_index || 0, 10);
		var inserted = parseInt(job.inserted || 0, 10);
		var skipped = parseInt(job.skipped_duplicate || 0, 10);
		var failed = parseInt(job.failed || 0, 10);
		var status = String(job.status || 'processing').toLowerCase();

		var pct = total > 0 ? Math.min(100, Math.round((progress / total) * 100)) : 0;
		if (status === 'completed') {
			pct = 100;
		}

		var pillClass = 'wallregi-status-pill--processing';
		var statusLabel = status;
		if (status === 'completed') {
			pillClass = 'wallregi-status-pill--completed';
			statusLabel = str.statusCompleted || __('completed', 'wallet-ready-gift-cards-for-woocommerce');
		} else if (status === 'failed') {
			pillClass = 'wallregi-status-pill--failed';
			statusLabel = str.statusFailed || __('failed', 'wallet-ready-gift-cards-for-woocommerce');
		} else if (status === 'queued') {
			pillClass = 'wallregi-status-pill--queued';
			statusLabel = str.statusQueued || __('queued', 'wallet-ready-gift-cards-for-woocommerce');
		} else if (status === 'processing') {
			pillClass = 'wallregi-status-pill--processing';
			statusLabel = str.statusProcessing || __('processing', 'wallet-ready-gift-cards-for-woocommerce');
		}

		var progressFmt = str.importProgress || __('Import Progress: %1$s / %2$s rows (%3$s%%)', 'wallet-ready-gift-cards-for-woocommerce');
		var progressLabel = sprintf(progressFmt, progress, total, pct);

		var html = '<div class="wallregi-job-status-card">';
		
		// Header with status
		html += '<div class="wallregi-progress-header">';
		html += '<div style="display:flex; align-items:center; gap:8px;">';
		html += '<span class="dashicons dashicons-update" style="color:var(--wr-brand);"></span>';
		html += '<strong style="font-size:14px; color:var(--wr-slate-900);">' + escapeHtml(progressLabel) + '</strong>';
		html += '</div>';
		html += '<span class="wallregi-status-pill ' + pillClass + '">' + escapeHtml(statusLabel) + '</span>';
		html += '</div>';

		// Progress Bar
		html += '<div class="wallregi-progress-bar-wrap">';
		html += '<div class="wallregi-progress-bar-fill" style="width:' + pct + '%;"></div>';
		html += '</div>';

		// 4 Metric Boxes
		var lblTotal = str.totalRows || __('Total Rows', 'wallet-ready-gift-cards-for-woocommerce');
		var lblCreated = str.created || __('Created', 'wallet-ready-gift-cards-for-woocommerce');
		var lblSkipped = str.skippedDup || __('Skipped (Dup)', 'wallet-ready-gift-cards-for-woocommerce');
		var lblFailed = str.failed || __('Failed', 'wallet-ready-gift-cards-for-woocommerce');

		html += '<div class="wallregi-job-metrics-grid">';
		html += '<div class="wallregi-metric-box"><span class="wallregi-metric-box__label">' + escapeHtml(lblTotal) + '</span><div class="wallregi-metric-box__value">' + escapeHtml(String(total)) + '</div></div>';
		html += '<div class="wallregi-metric-box wallregi-metric-box--created"><span class="wallregi-metric-box__label">' + escapeHtml(lblCreated) + '</span><div class="wallregi-metric-box__value">' + escapeHtml(String(inserted)) + '</div></div>';
		html += '<div class="wallregi-metric-box wallregi-metric-box--skipped"><span class="wallregi-metric-box__label">' + escapeHtml(lblSkipped) + '</span><div class="wallregi-metric-box__value">' + escapeHtml(String(skipped)) + '</div></div>';
		html += '<div class="wallregi-metric-box wallregi-metric-box--failed"><span class="wallregi-metric-box__label">' + escapeHtml(lblFailed) + '</span><div class="wallregi-metric-box__value">' + escapeHtml(String(failed)) + '</div></div>';
		html += '</div>';

		if (job.last_message) {
			var lblLatest = str.latestUpdate || __('Latest Update:', 'wallet-ready-gift-cards-for-woocommerce');
			html += '<div style="padding:10px 14px; background:var(--wr-slate-50); border:1px solid var(--wr-slate-200); border-radius:6px; font-size:12.5px; color:var(--wr-slate-600); margin-bottom:14px;">';
			html += '<strong>' + escapeHtml(lblLatest) + '</strong> ' + escapeHtml(String(job.last_message));
			html += '</div>';
		}

		// Log Table
		if (job.log && job.log.length) {
			var lblLogTitle = str.activityLog || __('Activity & Row Processing Log', 'wallet-ready-gift-cards-for-woocommerce');
			var thLogLine = str.line || __('Line', 'wallet-ready-gift-cards-for-woocommerce');
			var thLogMsg = str.message || __('Message', 'wallet-ready-gift-cards-for-woocommerce');
			var logPrefix = str.linePrefix || __('Line ', 'wallet-ready-gift-cards-for-woocommerce');

			html += '<div style="margin-top:16px;">';
			html += '<h4 style="margin:0 0 8px 0; font-size:13px; color:var(--wr-slate-800);">' + escapeHtml(lblLogTitle) + '</h4>';
			html += '<div class="wallregi-table-wrap" style="max-height:220px; overflow-y:auto;">';
			html += '<table class="wallregi-custom-table"><thead><tr><th style="width:100px;">' + escapeHtml(thLogLine) + '</th><th>' + escapeHtml(thLogMsg) + '</th></tr></thead><tbody>';
			job.log.forEach(function (e) {
				html += '<tr>';
				html += '<td><span class="wallregi-line-badge">' + escapeHtml(logPrefix + String(e.line || '')) + '</span></td>';
				html += '<td>' + escapeHtml(String(e.message || '')) + '</td>';
				html += '</tr>';
			});
			html += '</tbody></table>';
			html += '</div>';
			html += '</div>';
		}

		html += '</div>';
		$box.html(html);
	}

	function stopPoll() {
		if (pollTimer) {
			window.clearInterval(pollTimer);
			pollTimer = null;
		}
	}

	function startPoll() {
		stopPoll();
		if (!jobId || !cfg.ajaxUrl) {
			return;
		}
		pollTimer = window.setInterval(function () {
			$.post(
				cfg.ajaxUrl,
				{
					action: 'wallregi_pro_bulk_job_status',
					nonce: cfg.nonce,
					job_id: jobId,
				}
			)
				.done(function (res) {
					if (!res || !res.success || !res.data) {
						return;
					}
					renderJob(res.data);
					var st = String(res.data.status || '');
					if (st === 'completed' || st === 'failed') {
						stopPoll();
						if (st === 'completed') {
							var finishMsg = str.finished || __('Import finished successfully.', 'wallet-ready-gift-cards-for-woocommerce');
							showMessage(escapeHtml(finishMsg), 'success');
						}
					}
				});
		}, 2000);
	}

	$(document).on('click', '#wallregi-pro-bulk-messages .notice-dismiss', function () {
		$(this).closest('.notice').remove();
	});

	function getBulkCsvFileInput() {
		var el = document.getElementById('wallregi_pro_bulk_csv');
		if (!el) {
			el = document.querySelector('#wallregi-pro-bulk-import-form input[type="file"][name="csv"]');
		}
		return el;
	}

	function updateFilePreview(file) {
		var $preview = $('#wallregi-selected-file-preview');
		if (file) {
			$('#wallregi-file-name').text(file.name);
			$('#wallregi-file-size').text('(' + formatBytes(file.size) + ')');
			$preview.addClass('is-active');
		} else {
			$preview.removeClass('is-active');
			$('#wallregi-file-name').text('');
			$('#wallregi-file-size').text('');
		}
	}

	// File input change
	$(document).on('change', '#wallregi_pro_bulk_csv', function () {
		var input = this;
		if (input.files && input.files.length) {
			updateFilePreview(input.files[0]);
			stagedToken = null;
			$('#wallregi-pro-bulk-queue').prop('disabled', true);
			$('#wallregi-pro-bulk-validation-summary').empty();
		} else {
			updateFilePreview(null);
		}
	});

	// Remove File click
	$(document).on('click', '#wallregi-file-remove-btn', function (e) {
		e.preventDefault();
		var input = getBulkCsvFileInput();
		if (input) {
			input.value = '';
		}
		updateFilePreview(null);
		stagedToken = null;
		$('#wallregi-pro-bulk-queue').prop('disabled', true);
		$('#wallregi-pro-bulk-validation-summary').empty();
	});

	// Drag & Drop
	var $dropzone = $('#wallregi-dropzone');
	if ($dropzone.length) {
		$dropzone.on('dragover dragenter', function (e) {
			e.preventDefault();
			e.stopPropagation();
			$(this).addClass('dragover');
		});

		$dropzone.on('dragleave dragend drop', function (e) {
			e.preventDefault();
			e.stopPropagation();
			$(this).removeClass('dragover');
		});

		$dropzone.on('drop', function (e) {
			var dt = e.originalEvent.dataTransfer;
			if (dt && dt.files && dt.files.length) {
				var input = getBulkCsvFileInput();
				if (input) {
					input.files = dt.files;
					$(input).trigger('change');
				}
			}
		});
	}

	// Validate CSV
	$('#wallregi-pro-bulk-validate').on('click', function () {
		if (typeof cfg === 'undefined' || !cfg.ajaxUrl) {
			return;
		}
		var fileInput = getBulkCsvFileInput();
		if (!fileInput || !fileInput.files || !fileInput.files.length) {
			window.alert(str.pickFile || __('Please choose a CSV file first.', 'wallet-ready-gift-cards-for-woocommerce'));
			return;
		}

		var file = fileInput.files[0];
		var fd = new FormData();
		fd.append('action', 'wallregi_pro_bulk_validate_csv');
		fd.append('nonce', cfg.nonce);
		fd.append('csv', file, file && file.name ? file.name : 'bulk-import.csv');

		stagedToken = null;
		jobId = null;
		stopPoll();
		$('#wallregi-pro-bulk-queue').prop('disabled', true);
		$('#wallregi-pro-bulk-validation-summary').empty();
		$('#wallregi-pro-bulk-job-status').empty();

		var $btn = $(this);
		var origHtml = $btn.html();
		var valText = str.validating || __('Validating…', 'wallet-ready-gift-cards-for-woocommerce');
		$btn.prop('disabled', true).html('<span class="wallregi-spinner"></span> ' + escapeHtml(valText));

		showMessage(valText, 'info');

		$.ajax({
			url: cfg.ajaxUrl,
			type: 'POST',
			data: fd,
			processData: false,
			contentType: false,
		})
			.done(function (res) {
				$('#wallregi-pro-bulk-messages .notice').remove();
				if (!res || !res.success) {
					var err = res && res.data && res.data.message ? String(res.data.message) : (str.requestFailed || __('Request failed.', 'wallet-ready-gift-cards-for-woocommerce'));
					showMessage(escapeHtml(err), 'error');
					return;
				}
				var d = res.data;
				renderValidation(d);
				if (!d.ok) {
					var errMsg = str.validationFailed || __('Validation failed. Please fix the CSV and try again.', 'wallet-ready-gift-cards-for-woocommerce');
					showMessage(escapeHtml(errMsg), 'error');
					return;
				}
				stagedToken = d.token;
				$('#wallregi-pro-bulk-queue').prop('disabled', false);
				var passNotice = str.validationPassedMsg || __('Validation passed! Ready to start background import.', 'wallet-ready-gift-cards-for-woocommerce');
				showMessage(escapeHtml(passNotice), 'success');
			})
			.fail(function () {
				$('#wallregi-pro-bulk-messages .notice').remove();
				var netErr = str.networkError || __('Network error during validation.', 'wallet-ready-gift-cards-for-woocommerce');
				showMessage(escapeHtml(netErr), 'error');
			})
			.always(function () {
				$btn.prop('disabled', false).html(origHtml);
			});
	});

	// Start Import (Async)
	$('#wallregi-pro-bulk-queue').on('click', function () {
		if (typeof cfg === 'undefined' || !cfg.ajaxUrl) {
			return;
		}
		if (!stagedToken) {
			window.alert(str.validateFirst || __('Validate the CSV successfully before starting the import.', 'wallet-ready-gift-cards-for-woocommerce'));
			return;
		}

		var $btn = $(this);
		var origHtml = $btn.html();
		var qText = str.queueing || __('Queueing import…', 'wallet-ready-gift-cards-for-woocommerce');
		$btn.prop('disabled', true).html('<span class="wallregi-spinner"></span> ' + escapeHtml(qText));

		showMessage(qText, 'info');

		$.post(cfg.ajaxUrl, {
			action: 'wallregi_pro_bulk_queue_import',
			nonce: cfg.nonce,
			token: stagedToken,
		})
			.done(function (res) {
				$('#wallregi-pro-bulk-messages .notice').remove();
				if (!res || !res.success || !res.data || !res.data.job_id) {
					var err = res && res.data && res.data.message ? String(res.data.message) : (str.couldNotQueue || __('Could not queue import.', 'wallet-ready-gift-cards-for-woocommerce'));
					showMessage(escapeHtml(err), 'error');
					$btn.prop('disabled', false).html(origHtml);
					return;
				}
				jobId = res.data.job_id;
				stagedToken = null;
				var qSuccess = res.data.message ? String(res.data.message) : (str.importQueued || __('Import Queued.', 'wallet-ready-gift-cards-for-woocommerce'));
				showMessage(escapeHtml(qSuccess), 'success');
				$.post(cfg.ajaxUrl, {
					action: 'wallregi_pro_bulk_job_status',
					nonce: cfg.nonce,
					job_id: jobId,
				}).done(function (r2) {
					if (r2 && r2.success && r2.data) {
						renderJob(r2.data);
					}
				});
				startPoll();
			})
			.fail(function () {
				$('#wallregi-pro-bulk-messages .notice').remove();
				var netErrQ = str.networkErrorQueue || __('Network error while queueing.', 'wallet-ready-gift-cards-for-woocommerce');
				showMessage(escapeHtml(netErrQ), 'error');
				$btn.prop('disabled', false).html(origHtml);
			});
	});

	// Resume existing job on page load
	$(function () {
		var rid = '';
		if (typeof cfg !== 'undefined' && cfg.resumeJobId) {
			rid = String(cfg.resumeJobId).trim();
		}
		if (!rid) {
			var $w = $('#wallregi-pro-bulk-wrap');
			if ($w.length) {
				rid = String($w.data('resumeJobId') || $w.attr('data-resume-job-id') || '').trim();
			}
		}
		if (!rid) {
			return;
		}
		if (typeof cfg === 'undefined' || !cfg.ajaxUrl) {
			return;
		}
		jobId = rid;
		var resumeMsg = str.resumed || __('Resuming import progress for your last job.', 'wallet-ready-gift-cards-for-woocommerce');
		showMessage(escapeHtml(resumeMsg), 'info');
		$.post(cfg.ajaxUrl, {
			action: 'wallregi_pro_bulk_job_status',
			nonce: cfg.nonce,
			job_id: jobId,
		}).done(function (r2) {
			if (r2 && r2.success && r2.data) {
				renderJob(r2.data);
				var st = String(r2.data.status || '');
				if (st !== 'completed' && st !== 'failed') {
					startPoll();
				}
			}
		});
	});
})(jQuery);
