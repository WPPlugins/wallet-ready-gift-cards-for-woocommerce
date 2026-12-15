<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Replaces emoji characters with Twemoji SVG images
 * 
 * This function converts Unicode emoji characters in the text to their 
 * corresponding Twemoji SVG image representations while preserving 
 * currency symbols and other text.
 *
 * The images are embedded as data URIs read from the plugin folder: the PDF renderer does not load
 * images from URLs. The text is not HTML-decoded, so escaped content (for example the shopper's message)
 * stays escaped.
 * 
 * @param string $text The text containing emojis to be replaced
 * @return string Text with emoji characters replaced with Twemoji SVG images
 */
if (!function_exists('wallregi_replace_all_emojis_dynamic')) {
    function wallregi_replace_all_emojis_dynamic($text) {
        $twemoji_base_dir = dirname(__DIR__, 2) . '/assets/twemoji/svg/';

        // Replace only emoji codepoints with Twemoji images (keep currency symbols/text)
        $emoji_regex = '/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}\x{1F900}-\x{1F9FF}\x{1FA70}-\x{1FAFF}\x{1F1E6}-\x{1F1FF}]/u';
        $replaced = preg_replace_callback($emoji_regex, 
            function($matches) use ($twemoji_base_dir) {
                static $cache = array();

                $char = $matches[0];
                $codePoint = mb_ord($char, 'UTF-8');
                
                if ($codePoint > 127) {
                    $code = dechex($codePoint);

                    if (!array_key_exists($code, $cache)) {
                        $cache[$code] = '';
                        $local_svg_path = $twemoji_base_dir . $code . '.svg';
                        $svg = file_exists($local_svg_path) ? file_get_contents($local_svg_path) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                        if ($svg) {
                            // The PDF renderer scales an SVG correctly only when it has a width and height
                            // equal to its viewBox (Twemoji files only have viewBox="0 0 36 36").
                            if (false === stripos($svg, ' width=') && preg_match('/viewBox="0 0 ([\d.]+) ([\d.]+)"/', $svg, $vb)) {
                                $svg = preg_replace('/<svg\b/', '<svg width="' . $vb[1] . '" height="' . $vb[2] . '"', $svg, 1);
                            }
                            $cache[$code] = 'data:image/svg+xml;base64,' . base64_encode($svg); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
                        }
                    }

                    // Keep the original character if local asset does not exist.
                    if ('' === $cache[$code]) {
                        return $char;
                    }

                    return '<img src="' . esc_attr($cache[$code]) . '" width="16" height="16" style="vertical-align: middle;">';
                }
                
                return $char;
            }, 
            (string) $text);
        
        return null === $replaced ? (string) $text : $replaced;
    }
}
