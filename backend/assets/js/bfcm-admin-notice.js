/**
 * GiftRocketWP — Black Friday Admin Notice
 */
(function () {
	'use strict';

	function initNotice() {
		var box = document.getElementById('grwp-bf-notice');
		if (!box) {
			return;
		}

		var timer = box.querySelector('.grwp-bf-timer');
		if (timer) {
			var secondsAttr = timer.getAttribute('data-seconds');
			var seconds = parseInt(secondsAttr, 10);
			if (!isNaN(seconds) && seconds > 0) {
				var end = Date.now() + seconds * 1000;
				var pad = function (n) {
					return (n < 10 ? '0' : '') + n;
				};
				var dEl = timer.querySelector('[data-unit="d"]');
				var hEl = timer.querySelector('[data-unit="h"]');
				var mEl = timer.querySelector('[data-unit="m"]');
				var sEl = timer.querySelector('[data-unit="s"]');

				var tick = function () {
					var s = Math.max(0, Math.floor((end - Date.now()) / 1000));
					if (dEl) {
						dEl.textContent = Math.floor(s / 86400);
					}
					if (hEl) {
						hEl.textContent = pad(Math.floor((s % 86400) / 3600));
					}
					if (mEl) {
						mEl.textContent = pad(Math.floor((s % 3600) / 60));
					}
					if (sEl) {
						sEl.textContent = pad(s % 60);
					}
					if (s > 0) {
						setTimeout(tick, 1000);
					}
				};
				tick();
			}
		}

		var close = box.querySelector('.grwp-bf-close');
		if (close) {
			close.addEventListener('click', function (e) {
				e.preventDefault();
				box.style.display = 'none';

				var ajaxUrl = (typeof giftrocketNotice !== 'undefined' && giftrocketNotice.ajax_url)
					? giftrocketNotice.ajax_url
					: (typeof ajaxurl !== 'undefined' ? ajaxurl : '');
				var nonce = close.getAttribute('data-nonce') || ((typeof giftrocketNotice !== 'undefined' && giftrocketNotice.nonce) ? giftrocketNotice.nonce : '');

				if (!ajaxUrl) {
					return;
				}

				var body = new URLSearchParams();
				body.append('action', 'giftrocket_dismiss_black_friday_notice');
				body.append('nonce', nonce);

				fetch(ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
					},
					body: body.toString()
				});
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initNotice);
	} else {
		initNotice();
	}
})();
