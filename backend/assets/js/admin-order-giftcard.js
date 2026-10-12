(function ($) {
	'use strict';

	var cfg = window.wallregiAdminOrderGiftcard;
	if (!cfg) {
		return;
	}

	function getOrderId($wrap) {
		var id = parseInt($wrap.data('order-id'), 10);
		if (id > 0) {
			return id;
		}
		if (typeof woocommerce_admin_meta_boxes !== 'undefined' && woocommerce_admin_meta_boxes.order_id) {
			return parseInt(woocommerce_admin_meta_boxes.order_id, 10);
		}
		return 0;
	}

	function showMsg($wrap, text, type) {
		type = type || 'info';
		var cls = 'notice-info';
		if (type === 'error') {
			cls = 'notice-error';
		} else if (type === 'success') {
			cls = 'notice-success';
		}
		$wrap.find('.wallregi-admin-order-giftcard-msg').html(
			'<div class="notice ' + cls + ' inline"><p>' + $('<div>').text(text).html() + '</p></div>'
		);
	}

	function post(action, data, $wrap) {
		data.action = action;
		data.nonce = cfg.nonce;
		return $.post(cfg.ajaxUrl, data)
			.done(function (res) {
				if (!res || !res.success) {
					var err =
						res && res.data && res.data.message
							? String(res.data.message)
							: 'Request failed.';
					showMsg($wrap, err, 'error');
					return;
				}
				showMsg($wrap, res.data && res.data.message ? String(res.data.message) : cfg.strings.reloadHint, 'success');
				if (res.data && res.data.reload) {
					window.setTimeout(function () {
						window.location.reload();
					}, 600);
				}
			})
			.fail(function () {
				showMsg($wrap, 'Network error.', 'error');
			});
	}

	$(document).on('click', '.wallregi-admin-order-apply-giftcard', function () {
		var $wrap = $(this).closest('.wallregi-admin-order-giftcard-wrap');
		if (!$wrap.length || $wrap.data('editable') !== 1 && $wrap.data('editable') !== '1') {
			return;
		}
		var code = $.trim($wrap.find('.wallregi-admin-order-giftcard-code').val());
		if (!code) {
			window.alert(cfg.strings.codeRequired);
			return;
		}
		var orderId = getOrderId($wrap);
		if (!orderId) {
			return;
		}
		var payload = {
			order_id: orderId,
			giftcard_code: code,
		};
		if (cfg.buyerUi) {
			var amt = $.trim($wrap.find('.wallregi-admin-order-giftcard-amount').val());
			if (amt !== '') {
				payload.redeem_amount = amt;
			}
		}
		showMsg($wrap, cfg.strings.working, 'info');
		post('wallregi_admin_order_apply_giftcard', payload, $wrap);
	});

	$(document).on('click', '.wallregi-admin-order-remove-giftcard', function () {
		var $wrap = $(this).closest('.wallregi-admin-order-giftcard-wrap');
		var code = $(this).data('code') || '';
		var orderId = getOrderId($wrap);
		if (!orderId || !code) {
			return;
		}
		var confirmMsg = (typeof wp !== 'undefined' && wp.i18n && typeof wp.i18n.sprintf === 'function' && typeof wp.i18n.__ === 'function')
			? wp.i18n.sprintf(wp.i18n.__('Remove gift card %s from this order and restore its balance?', 'wallet-ready-gift-cards-for-woocommerce'), code)
			: ('Remove gift card ' + code + ' from this order and restore its balance?');
		if (!window.confirm(confirmMsg)) {
			return;
		}
		showMsg($wrap, cfg.strings.working, 'info');
		post(
			'wallregi_admin_order_remove_giftcard',
			{
				order_id: orderId,
				giftcard_code: code,
			},
			$wrap
		);
	});

	$(document).on('click', '.wallregi-admin-order-restore-giftcard', function () {
		var $wrap = $(this).closest('.wallregi-admin-order-giftcard-wrap');
		var code = $(this).data('code') || '';
		var amount = $.trim($(this).siblings('.wallregi-admin-order-restore-amount').val() || '');
		var orderId = getOrderId($wrap);
		if (!orderId || !code) {
			return;
		}
		if (amount === '' || !(parseFloat(amount.replace(',', '.')) > 0)) {
			showMsg($wrap, cfg.strings.amountInvalid, 'error');
			return;
		}
		var confirmMsg = String(cfg.strings.restoreConfirm || 'Give %1$s back to gift card %2$s?')
			.replace('%1$s', amount)
			.replace('%2$s', code);
		if (!window.confirm(confirmMsg)) {
			return;
		}
		var $btn = $(this);
		if ($btn.prop('disabled')) {
			return;
		}
		$btn.prop('disabled', true);
		showMsg($wrap, cfg.strings.working, 'info');
		post(
			'wallregi_admin_order_restore_to_giftcard',
			{
				order_id: orderId,
				giftcard_code: code,
				amount: amount,
			},
			$wrap
		).always(function (res) {
			// Stay disabled while the page reloads after a success.
			if (!res || !res.success) {
				$btn.prop('disabled', false);
			}
		});
	});
})(jQuery);
