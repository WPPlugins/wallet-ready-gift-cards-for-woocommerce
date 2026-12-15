<?php

/**
 * Internationalization (i18n) for GiftRocketWP (free plugin).
 *
 * @package Wallet_Ready_Gift_Cards_For_WooCommerce
 */
if (!defined('ABSPATH')) {
	exit;
}

/**
 * Text domain for translatable strings in the free plugin.
 */
const WALLREGI_TEXT_DOMAIN = 'wallet-ready-gift-cards-for-woocommerce';

/**
 * Register text domain loading on init (WordPress 6.7+ recommendation).
 */
function wallregi_register_i18n()
{
	// Load the translations bundled in /languages (ar, es_*); without this they were never used.
	add_action('init', 'wallregi_load_textdomain', 0);
}

/**
 * Load the plugin translations.
 *
 * Translations from translate.wordpress.org (wp-content/languages/plugins) are loaded first,
 * then the files bundled in /languages fill any strings they do not cover.
 */
function wallregi_load_textdomain()
{
	if (!defined('WALLREGI_PLUGIN_FILE')) {
		return;
	}

	$locale = determine_locale();
	$mofile = WALLREGI_TEXT_DOMAIN . '-' . $locale . '.mo';
	$paths  = array(
		WP_LANG_DIR . '/plugins/' . $mofile,
		plugin_dir_path(WALLREGI_PLUGIN_FILE) . 'languages/' . $mofile,
	);
	foreach ($paths as $path) {
		if (is_readable($path)) {
			load_textdomain(WALLREGI_TEXT_DOMAIN, $path, $locale);
		}
	}
}

/**
 * Text that a store owner typed into the plugin settings (button labels, notices, messages).
 *
 * Such text is not part of the plugin's translation files, so it is passed through a filter
 * that multilingual plugins can hook into instead of __().
 *
 * @param string $text Text from the settings.
 * @return string
 */
function wallregi_setting_text($text)
{
	return (string) apply_filters('wallregi_setting_text', (string) $text);
}

/**
 * Kept for extensions that call it: settings text is not in the translation files,
 * so this now returns the text through the wallregi_setting_text filter.
 *
 * @param string $text Text.
 * @return string
 */
function wallregi_translate($text)
{
	return wallregi_setting_text($text);
}
