/**
 * GiftRocketWP recipient phone input: country code selector (intl-tel-input) wrapper.
 *
 * Exposes window.WallregiPhone used by the storefront form (incl. cloned cards when the
 * gift card quantity changes), the cart/checkout edit modal and the admin gift card form.
 * Numbers are always read back as E.164 (+3545551234).
 */
(function () {
	'use strict';

	var cfg = window.wallregiPhoneInputConfig || {};
	var SELECTOR = '.wallregi_receiver_phone_field, [data-wallregi-phone]';

	function enabled() {
		return !!cfg.enabled && typeof window.intlTelInput === 'function' && typeof WeakMap === 'function';
	}

	/*
	 * Instances created by this wrapper, keyed by the exact input element. A cloned input
	 * (gift card quantity change) carries a copy of data-intl-tel-input-id that points to the
	 * original's instance, so intlTelInput.getInstance() cannot be trusted for clones.
	 */
	var registry = typeof WeakMap === 'function' ? new WeakMap() : null;

	function instanceFor(input) {
		if (!input || !registry) {
			return null;
		}
		return registry.get(input) || null;
	}

	/** Turn a cloned (dead) intl-tel-input wrapper back into a plain input. */
	function unwrapClone(input) {
		if (instanceFor(input)) {
			return;
		}
		if (input.dataset && input.dataset.intlTelInputId) {
			delete input.dataset.intlTelInputId;
		}
		var wrapper = input.closest('.iti');
		if (wrapper && wrapper.parentNode) {
			wrapper.parentNode.insertBefore(input, wrapper);
			wrapper.parentNode.removeChild(wrapper);
		}
		input.classList.remove('iti__tel-input');
		input.style.paddingLeft = '';
		input.style.paddingRight = '';
	}

	function init(input) {
		if (!enabled() || !input || input.tagName !== 'INPUT') {
			return null;
		}
		var existing = instanceFor(input);
		if (existing) {
			return existing;
		}

		unwrapClone(input);

		var startValue = String(input.value || '').trim();
		var options = {
			initialCountry: cfg.defaultCountry || '',
			onlyCountries: Array.isArray(cfg.onlyCountries) ? cfg.onlyCountries : [],
			countryOrder: cfg.defaultCountry ? [cfg.defaultCountry] : null,
			separateDialCode: true,
			strictMode: true,
			formatAsYouType: false,
			containerClass: 'wallregi-iti',
			/*
			 * Render the country list in <body>: the gift card form sits inside a jQuery UI
			 * accordion panel (overflow:auto) and the cart edit modal scrolls, which would clip
			 * an inline dropdown or make the panel scroll.
			 */
			dropdownContainer: document.body,
			i18n: cfg.i18n || {},
			validationNumberTypes: ['MOBILE']
		};
		if (cfg.utilsUrl) {
			options.loadUtils = function () {
				return import(cfg.utilsUrl);
			};
		}

		var iti = window.intlTelInput(input, options);
		if (registry) {
			registry.set(input, iti);
		}
		input.setAttribute('data-wallregi-phone-ready', '1');

		if (startValue) {
			iti.setNumber(startValue);
		}
		return iti;
	}

	function initAll(root) {
		if (!enabled()) {
			return;
		}
		var scope = root && root.querySelectorAll ? root : document;
		Array.prototype.forEach.call(scope.querySelectorAll(SELECTOR), function (input) {
			if (input.tagName === 'INPUT') {
				init(input);
			}
		});
	}

	function digitsOnly(value) {
		return String(value || '').replace(/[^\d]/g, '');
	}

	/** E.164 number for an input (falls back to raw value when the selector is off). */
	function getNumber(input) {
		if (!input) {
			return '';
		}
		var iti = instanceFor(input);
		if (!iti) {
			return String(input.value || '').trim();
		}
		var national = digitsOnly(input.value);
		if (!national) {
			return '';
		}
		if (window.intlTelInput.utils) {
			var e164 = iti.getNumber();
			if (e164) {
				return e164;
			}
		}
		var country = iti.getSelectedCountryData() || {};
		var dial = country.dialCode ? String(country.dialCode) : '';
		return dial ? '+' + dial + national.replace(/^0+/, '') : national;
	}

	function setNumber(input, value) {
		if (!input) {
			return;
		}
		var iti = instanceFor(input) || init(input);
		if (iti) {
			if (value) {
				iti.setNumber(String(value));
			} else {
				input.value = '';
			}
		} else {
			input.value = value || '';
		}
	}

	/**
	 * Validate an input.
	 * @return {{valid: boolean, number: string, message: string}}
	 */
	function validate(input) {
		var messages = cfg.messages || {};
		var number = getNumber(input);
		if (!number) {
			return { valid: false, number: '', message: messages.required || 'Please enter a recipient phone number.' };
		}
		var iti = instanceFor(input);
		var valid;
		if (iti && window.intlTelInput.utils) {
			valid = iti.isValidNumber() === true;
		} else {
			var digits = number.charAt(0) === '+' ? number.slice(1) : '';
			var min = parseInt(cfg.minIntlDigits, 10) || 8;
			var max = parseInt(cfg.maxIntlDigits, 10) || 15;
			valid = /^[1-9]\d*$/.test(digits) && digits.length >= min && digits.length <= max;
		}
		return {
			valid: valid,
			number: number,
			message: valid ? '' : (messages.invalid || 'Please enter a valid mobile number for the selected country.')
		};
	}

	window.WallregiPhone = {
		isEnabled: enabled,
		init: init,
		initAll: initAll,
		getNumber: getNumber,
		setNumber: setNumber,
		validate: validate,
		instance: instanceFor
	};

	function boot() {
		initAll(document);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
