<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('wallregi_pdf_font_has_glyphs')) {
    /**
     * Whether the PDF font (DejaVu Sans, regular and bold) can draw every character of a text.
     *
     * The PDF uses DejaVu Sans. Some currency symbols (for example ৳ BDT, ៛ KHR, රු LKR) are not in that font,
     * so they would print as an empty box. The character list comes from the font metrics files shipped with Dompdf.
     *
     * @param string $text Plain text (no HTML entities).
     * @return bool|null True or false, or null when the font metrics cannot be read.
     */
    function wallregi_pdf_font_has_glyphs($text)
    {
        static $glyphs = null;

        if (null === $glyphs) {
            $glyphs = array();
            $fonts_dir = WALLREGI_PLUGIN_DIR . 'vendor/dompdf/dompdf/lib/fonts/';
            foreach (array('DejaVuSans', 'DejaVuSans-Bold') as $font_name) {
                $codes = array();
                // ".ufm" is the font metrics file shipped with Dompdf: one "U <code point> ; ..." line per character.
                $metrics = file_exists($fonts_dir . $font_name . '.ufm') ? file_get_contents($fonts_dir . $font_name . '.ufm') : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                if ($metrics && preg_match_all('/^U (\d+) ;/m', $metrics, $matches)) {
                    $codes = array_flip(array_map('intval', $matches[1]));
                }
                if (empty($codes)) {
                    // Metrics not readable: unknown.
                    $glyphs = false;
                    break;
                }
                $glyphs = empty($glyphs) ? $codes : array_intersect_key($glyphs, $codes);
            }
        }

        if (false === $glyphs || !function_exists('mb_ord')) {
            return null;
        }

        $chars = preg_split('//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach ((array) $chars as $char) {
            if ('' === trim($char)) {
                continue;
            }
            if (!isset($glyphs[mb_ord($char, 'UTF-8')])) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('wallregi_currency_symbol_svg_data_uri')) {
    /**
     * The currency symbol as an SVG image (data URI) for currencies whose symbol the PDF font cannot draw.
     *
     * The images are read from the plugin folder (assets/imgs/currency/{code}.svg) and embedded, because the
     * PDF renderer does not load images from URLs. The symbol gets the PDF price colour.
     *
     * @param string $currency_code Currency code, e.g. BDT.
     * @param string $color         Hex colour, e.g. #333333.
     * @return string Data URI, or '' when there is no image for this currency.
     */
    function wallregi_currency_symbol_svg_data_uri($currency_code, $color = '')
    {
        $currency_code = strtolower(preg_replace('/[^A-Za-z]/', '', (string) $currency_code));
        if ('' === $currency_code) {
            return '';
        }

        /**
         * Filter the SVG file used for a currency symbol in the gift card PDF.
         *
         * @param string $file          Absolute path to the SVG file.
         * @param string $currency_code Lower-case currency code.
         */
        $file = (string) apply_filters(
            'wallregi_pdf_currency_symbol_svg_file',
            WALLREGI_PLUGIN_DIR . 'assets/imgs/currency/' . $currency_code . '.svg',
            $currency_code
        );

        if ('' === $file || !file_exists($file)) {
            return '';
        }

        $svg = file_get_contents($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if (!$svg) {
            return '';
        }

        $color = sanitize_hex_color((string) $color);
        if ($color) {
            $svg = str_replace(array('#000000', 'currentColor'), $color, $svg);
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }
}

/**
 * Format price with currency symbol for the gift card PDF.
 *
 * - Symbols the PDF font can draw are printed as text (same as before).
 * - Symbols it cannot draw (for example BDT, AFN, AZN, GEL, IRR, KHR, LKR, MVR, YER) are shown as an embedded image.
 * - Any other symbol the font cannot draw falls back to the currency code (e.g. "XYZ"), so the price never shows an empty box.
 *
 * @param string $wallregi_price The price amount
 * @param string $symbol The currency symbol
 * @param string $position Currency symbol position (left, right, left_space, right_space)
 * @param string $currency_code Currency code (e.g. BDT, AFN)
 * @param string $color Price colour used for image symbols (optional)
 * @return string Formatted price with currency symbol
 */
function wallregi_format_price($wallregi_price, $symbol, $position, $currency_code = '', $color = '') {
    // WooCommerce returns HTML entities (e.g. "&#2547;&nbsp;" for BDT); work with the real characters.
    $plain_symbol = trim(str_replace("\xC2\xA0", ' ', html_entity_decode((string) $symbol, ENT_QUOTES, 'UTF-8')));

    if ('' === $plain_symbol) {
        $symbol_html = '';
    } else {
        $font_has_symbol = wallregi_pdf_font_has_glyphs($plain_symbol);
        $svg_data_uri    = true === $font_has_symbol ? '' : wallregi_currency_symbol_svg_data_uri($currency_code, $color);

        if (true === $font_has_symbol) {
            $symbol_html = '<span class="currency-symbol">' . esc_html($plain_symbol) . '</span>';
        } elseif ('' !== $svg_data_uri) {
            $symbol_html = '<span class="currency-symbol"><img src="' . esc_attr($svg_data_uri) . '" alt="' . esc_attr($plain_symbol) . '" /></span>';
        } elseif (false === $font_has_symbol && '' !== (string) $currency_code) {
            $symbol_html = '<span class="currency-symbol">' . esc_html((string) $currency_code) . '</span>';
        } else {
            $symbol_html = '<span class="currency-symbol">' . esc_html($plain_symbol) . '</span>';
        }
    }

    switch ($position) {
        case 'left':
            return $symbol_html . $wallregi_price;
        case 'right':
            return $wallregi_price . $symbol_html;
        case 'left_space':
            return $symbol_html . ' ' . $wallregi_price;
        case 'right_space':
            return $wallregi_price . ' ' . $symbol_html;
        default:
            return $symbol_html . $wallregi_price;
    }
}
