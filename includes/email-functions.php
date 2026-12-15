<?php
    if (!defined('ABSPATH')) {
        exit; // Exit if accessed directly
    }

    /**
     * Send gift card email function.
     * This is the global function hooked to 'wallregi_send_giftcard_email' action.
     *
     * @param string $giftcode Gift card coupon code.
     * @return void
     */

    function wallregi_send_giftcard_email_function($giftcode, $extra_data = []) {
        
        global $wpdb;

        // Fetch gift card data
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table.
        $giftcard_data = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE `giftcard_number` = %s',
                wallregi_giftcard_db_table_name(),
                $giftcode
            )
        );

        if (!$giftcard_data) {
            return;
        }

        // With a wallet provider active, the email waits until the card's wallet pass exists (email status 4);
        // it is sent as soon as the pass is created. An admin "Resend" is never held.
        if (
            function_exists('wallregi_wallet_pass_email_should_wait')
            && wallregi_giftcard_should_send_email_for_channel($giftcard_data)
            && wallregi_wallet_pass_email_should_wait($giftcard_data, is_array($extra_data) ? $extra_data : [])
        ) {
            wallregi_wallet_pass_hold_email($giftcard_data);
            return;
        }


    
        // Load saved settings with default values
        $wallregi_settings = get_option('wallregi_email_settings', []);

        $wallregi_defaults = [
            'email_subject'    => 'You’ve Been Sent a Gift Card Worth [giftcard_value] – Use Code: [giftcard_code]',
            'email_heading'    => 'Surprise! A Gift Card Is Waiting for You.',
            'email_body'       => 'Dear [receiver_name],

        [email_heading]

        We’re pleased to let you know that [sender_name] has sent you a gift card worth [giftcard_value].

        Your Gift Card Code: [giftcard_code]

        You can redeem this code during checkout. Please note that the card is valid until [expiry_date], so be sure to use it in time.

        If you have any questions or need assistance, feel free to contact us. This gift was sent to [receiver_email].

        Best regards,
        The Gift Card Team',
            'email_pdf_attach' => 'yes', // Same default as the Email delivery settings screen (email-data.php).
        ];


        // Merge saved settings with defaults
        $wallregi_settings = wp_parse_args($wallregi_settings, $wallregi_defaults);

        $email_subject = $wallregi_settings['email_subject'] ?? $wallregi_defaults['email_subject'];
        $email_heading = $wallregi_settings['email_heading'] ?? $wallregi_defaults['email_heading'];
        $email_message = !empty($wallregi_settings['email_body']) ? nl2br($wallregi_settings['email_body']) : $wallregi_defaults['email_body'];
        // A body saved with HTML tags (HTML editor) is sent as HTML. Plain-text bodies keep the code above unchanged.
        $email_body_is_html = ! empty( $wallregi_settings['email_body'] ) && wallregi_email_body_has_html( (string) $wallregi_settings['email_body'] );
        if ( $email_body_is_html ) {
            // Sent as saved (the editor keeps the <p> tags), so the email matches the Visual tab.
            $email_message = wallregi_sanitize_email_body_html( (string) $wallregi_settings['email_body'] );
        }
        $attach_pdf = !empty($wallregi_settings['email_pdf_attach']) && $wallregi_settings['email_pdf_attach'] === 'yes';
    

        // Prepare email content
        $recipient_email        = $giftcard_data->receipent_email;
        $giftcard_value         = wallregi_giftcard_amount_display($giftcard_data->current_amount);
        $sender_name            = $giftcard_data->sender_name;
        $receiver_name          = $giftcard_data->receipent_name;
        $giftcard_code          = $giftcard_data->giftcard_number;

        $wallregi_giftcard_create_date   = $giftcard_data->created_at; 
        $wallregi_expiry_period          = $giftcard_data->expiry_period; 
        $expiry_date_check      = $giftcard_data->expiry_date;

        $wallregi_calculated_expiry_date = '';

        if (!empty($wallregi_giftcard_create_date) && $wallregi_giftcard_create_date != "0000-00-00" && 'custom' !== (string) $wallregi_expiry_period && '' !== trim((string) $wallregi_expiry_period)) {
            try {
                $wallregi_create_date = new DateTime($wallregi_giftcard_create_date);
                // An unparseable period (e.g. "never") returns false with a warning on PHP < 8.3; skip it quietly.
                if (false !== @$wallregi_create_date->modify('+' . trim((string) $wallregi_expiry_period))) {
                    $wallregi_calculated_expiry_date = $wallregi_create_date->format('Y-m-d');
                }
            } catch (Exception $e) {
                $wallregi_calculated_expiry_date = 'Invalid date';
            }
        }

        $wallregi_expiry_date = '';

        if (empty($expiry_date_check) || $expiry_date_check === "0000-00-00") {
            $wallregi_expiry_date = $wallregi_calculated_expiry_date;
        } else {
            $wallregi_expiry_date = $expiry_date_check;
        }

        $sender_name = $giftcard_data->sender_name ?? 'Unknown Sender';
        $receipent_name = $giftcard_data->receipent_name ?? 'Unknown Recipient';
        $receipent_email = $giftcard_data->receipent_email ?? '';
        $item_id = $giftcard_data->item_id ?? '';
        
        // Validate recipient email
        if (empty($receipent_email) || !filter_var($receipent_email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
    
        // Retrieve gift card message
        $giftcard_message = $giftcard_data->message ?? '';
        if ( '' === trim( (string) $giftcard_message ) && ! empty( $item_id ) && function_exists( 'wc_get_order_item_meta' ) ) {
            $meta_message = wc_get_order_item_meta( $item_id, 'giftcard_message', true );
            if ( ! empty( $meta_message ) ) {
                $giftcard_message = $meta_message;
            }
        }
        if ( '' === trim( (string) $giftcard_message ) && ! empty( $extra_data['message'] ) ) {
            $giftcard_message = $extra_data['message'];
        }

        $giftcard_message_formatted = ! empty( $giftcard_message ) ? nl2br( esc_html( (string) $giftcard_message ) ) : '';

        // Retrieve pass link
        $pass_link = function_exists( 'wallregi_giftcard_get_pass_link_for_row' )
            ? wallregi_giftcard_get_pass_link_for_row( $giftcard_data )
            : '';

        // Build placeholder replacement array
        $placeholders = [
            '[giftcard_code]'      => $giftcard_code,
            '[giftcard_value]'     => $giftcard_value,
            '[expiry_date]'        => $wallregi_expiry_date,
            '[sender_name]'        => $sender_name,
            '[receiver_name]'      => $receipent_name,
            '[receiver_email]'     => $receipent_email,
            '[email_heading]'      => $email_heading,
            '[gift_card_message]'  => $giftcard_message_formatted,
            '[giftcard_message]'   => $giftcard_message_formatted,
            '[pass_link]'          => $pass_link,
            '[wallet_pass_url]'    => $pass_link,
        ];

        // The email is always sent as HTML, so the text values are escaped for both body types
        // (names or quotes typed by the shopper cannot add HTML or links to the email).
        foreach ( array( '[giftcard_code]', '[giftcard_value]', '[expiry_date]', '[sender_name]', '[receiver_name]', '[receiver_email]', '[email_heading]' ) as $wallregi_tag ) {
            $placeholders[ $wallregi_tag ] = esc_html( (string) $placeholders[ $wallregi_tag ] );
        }
        $placeholders['[pass_link]']       = esc_url( (string) $pass_link );
        $placeholders['[wallet_pass_url]'] = esc_url( (string) $pass_link );

        // Text typed by the shopper must not run shortcodes: the body goes through do_shortcode() below.
        foreach ( array( '[sender_name]', '[receiver_name]', '[receiver_email]', '[gift_card_message]', '[giftcard_message]' ) as $wallregi_tag ) {
            $placeholders[ $wallregi_tag ] = str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), (string) $placeholders[ $wallregi_tag ] );
        }

        /**
         * Filter gift card email merge-tag placeholders.
         *
         * @param array<string, string> $placeholders  Tag => value.
         * @param object                $giftcard_data Gift card DB row object.
         * @param array<string, mixed>  $extra_data    Context from the send action.
         */
        $placeholders = apply_filters( 'wallregi_giftcard_email_placeholders', $placeholders, $giftcard_data, is_array( $extra_data ) ? $extra_data : [] );

        // Replace in subject, heading, and message
        // The values above were escaped for the HTML body; the subject is plain text.
        $subject = wp_strip_all_tags( html_entity_decode( str_replace( array_keys( $placeholders ), array_values( $placeholders ), $email_subject ), ENT_QUOTES, 'UTF-8' ) );
        $heading = str_replace(array_keys($placeholders), array_values($placeholders), $email_heading);
        $body = str_replace(array_keys($placeholders), array_values($placeholders), $email_message);
        if ( function_exists( 'do_shortcode' ) ) {
            $body = do_shortcode( $body );
        }

        if ( function_exists( 'wallregi_wrap_email_html_for_locale' ) ) {
            $body = wallregi_wrap_email_html_for_locale( $body );
        }

        // Set email headers
        $headers = array('Content-Type: text/html; charset=UTF-8');
    
        $attachments = [];
        $pdf_path    = '';

        // Check if email should be sent conditionally.
        $extra_data       = is_array( $extra_data ) ? $extra_data : [];
        $force_resend     = ! empty( $extra_data['force_resend'] );
        $should_send_email = wallregi_giftcard_should_send_email_for_channel( $giftcard_data );

        /**
         * Filter whether this gift card email send attempt should proceed.
         *
         * @param bool                 $should_send_email Whether to send.
         * @param object               $giftcard_data     Gift card DB row.
         * @param array<string, mixed> $extra_data        Send context.
         */
        $should_send_email = (bool) apply_filters( 'wallregi_should_send_giftcard_email', $should_send_email, $giftcard_data, $extra_data );

        // Double check fresh DB status to guarantee idempotency and prevent duplicate emails
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $current_db_status = $wpdb->get_var(
            $wpdb->prepare(
                'SELECT `email_status` FROM %i WHERE `giftcard_number` = %s',
                wallregi_giftcard_db_table_name(),
                $giftcard_code
            )
        );

        if ( 1 === (int) $current_db_status && ! $force_resend ) {
            $should_send_email = false;
        }

        // A pending card (0) is claimed as "sending" (3) first, so the email queue cron and this request cannot
        // both send it (that sent the recipient email twice). Callers that already claimed it (queue, wallet
        // release) pass it in as 3 with `claimed`; an admin resend is forced.
        if ( $should_send_email && ! $force_resend && 0 === (int) $current_db_status ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table, conditional status change.
            $claimed = $wpdb->query(
                $wpdb->prepare(
                    'UPDATE %i SET `email_status` = 3, `updated_at` = NOW() WHERE `giftcard_number` = %s AND `email_status` = 0',
                    wallregi_giftcard_db_table_name(),
                    $giftcard_code
                )
            );
            if ( ! $claimed ) {
                $should_send_email = false; // Another request is sending it.
            }
        } elseif ( $should_send_email && ! $force_resend && 3 === (int) $current_db_status
            && empty( $extra_data['claimed'] ) && empty( $extra_data['manual_send'] ) ) {
            $should_send_email = false; // Another request claimed it and is sending it right now.
        }

        // Send only if allowed.
        if ( $should_send_email ) {

            // Handle PDF attachment (made only when the email is really sent).
            if ( $attach_pdf ) {
                $pdf_path = wallregi_generate_giftcard_pdf( base64_encode( $giftcard_code ), $attach_pdf );
                if ( ! empty( $pdf_path ) && file_exists( $pdf_path ) ) {
                    $attachments[] = $pdf_path;
                }
            }

            // Send the email with or without the PDF attachment.
            $mail_sent = ! empty( $attachments )
                ? wp_mail( $recipient_email, $subject, $body, $headers, $attachments )
                : wp_mail( $recipient_email, $subject, $body, $headers );

            if ( $mail_sent ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table.
                $wpdb->update(
                    wallregi_giftcard_db_table_name(),
                    array(
                        'email_status' => 1,
                        'sent_at'      => current_time( 'mysql' ),
                    ),
                    array( 'giftcard_number' => $giftcard_code ),
                    array( '%d', '%s' ),
                    array( '%s' )
                );

                /**
                 * Fires after a gift card delivery email was sent successfully.
                 *
                 * @param string               $giftcard_code Gift card number.
                 * @param object               $giftcard_data Gift card DB row object.
                 * @param array<string, mixed> $extra_data    Context from the send action.
                 */
                do_action( 'wallregi_giftcard_email_sent', $giftcard_code, $giftcard_data, $extra_data );
            } elseif ( $force_resend || (int) $current_db_status !== 1 ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table.
                $wpdb->update(
                    wallregi_giftcard_db_table_name(),
                    array( 'email_status' => 2 ),
                    array( 'giftcard_number' => $giftcard_code ),
                    array( '%d' ),
                    array( '%s' )
                );
            }

            // Delete the PDF file after sending the email.
            if ( ! empty( $pdf_path ) && file_exists( $pdf_path ) ) {
                wp_delete_file( $pdf_path );
            }
        }

    }

    /**
     * Register email action hook
     */
    add_action('wallregi_send_giftcard_email', 'wallregi_send_giftcard_email_function', 10, 2);
    
    // Hook for bulk email processing (already defined)
    add_action('wallregi_send_bulk_giftcard_emails', function($codes, $extra_data = []) {
        foreach ($codes as $code) {
            wallregi_send_giftcard_email_function($code, $extra_data);
        }
    }, 10, 2);

    /**
     * Shortcode callback for [gift_card_message] or [giftcard_message].
     *
     * Usage: [gift_card_message] or [gift_card_message code="WGC-XXXX"]
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    function wallregi_gift_card_message_shortcode($atts = []) {
        global $wpdb;
        $atts = shortcode_atts([
            'code' => '',
        ], $atts, 'gift_card_message');

        $code = sanitize_text_field($atts['code'] ?? '');
        if (!empty($code) && function_exists('wallregi_giftcard_db_table_name')) {
            $table = wallregi_giftcard_db_table_name();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row($wpdb->prepare('SELECT message FROM %i WHERE `giftcard_number` = %s', $table, $code));
            if ($row && !empty($row->message)) {
                return nl2br(esc_html((string) $row->message));
            }
        }
        return '';
    }
    add_shortcode('gift_card_message', 'wallregi_gift_card_message_shortcode');
    add_shortcode('giftcard_message', 'wallregi_gift_card_message_shortcode');

    /**
     * Shortcode callback for [pass_link].
     *
     * Usage: [pass_link] or [pass_link code="WGC-XXXX"]
     *
     * @param array $atts Shortcode attributes.
     * @return string
     */
    function wallregi_gift_card_pass_link_shortcode($atts = []) {
        global $wpdb;
        $atts = shortcode_atts([
            'code' => '',
        ], $atts, 'pass_link');

        $code = sanitize_text_field($atts['code'] ?? '');
        if (!empty($code) && function_exists('wallregi_giftcard_db_table_name') && function_exists('wallregi_giftcard_get_pass_link_for_row')) {
            $table = wallregi_giftcard_db_table_name();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE `giftcard_number` = %s', $table, $code));
            if ($row) {
                return esc_url(wallregi_giftcard_get_pass_link_for_row($row));
            }
        }
        return '';
    }
    add_shortcode('pass_link', 'wallregi_gift_card_pass_link_shortcode');

    if ( ! function_exists( 'wallregi_email_body_allowed_html' ) ) {
        /**
         * HTML allowed in the gift card email body: the same set as post content
         * (formatting, links, images, tables, inline styles). Scripts and event attributes are removed.
         *
         * @return array<string, array<string, bool>>
         */
        function wallregi_email_body_allowed_html() {
            /**
             * Filter the HTML allowed in the gift card email body.
             *
             * @param array $allowed Allowed tags and attributes, in wp_kses() format.
             */
            return (array) apply_filters( 'wallregi_email_body_allowed_html', wp_kses_allowed_html( 'post' ) );
        }
    }

    if ( ! function_exists( 'wallregi_sanitize_email_body_html' ) ) {
        /**
         * Sanitize the gift card email body, keeping safe HTML.
         *
         * @param string $html Body from the editor.
         * @return string
         */
        function wallregi_sanitize_email_body_html( $html ) {
            return wp_kses( (string) $html, wallregi_email_body_allowed_html() );
        }
    }

    if ( ! function_exists( 'wallregi_email_body_has_html' ) ) {
        /**
         * Whether an email body contains HTML tags.
         *
         * @param string $body Email body.
         * @return bool
         */
        function wallregi_email_body_has_html( $body ) {
            $body = (string) $body;
            return '' !== trim( $body ) && $body !== wp_strip_all_tags( $body );
        }
    }

    /*
     * Buyer (sender) gift card PDF on WooCommerce order emails.
     * Email setting "sender_pdf_on_order": the buyer's Processing order and Completed order emails get the PDF.
     * Off by default, so stores that do not turn it on see no change.
     */

    if ( ! function_exists( 'wallregi_sender_pdf_email_map' ) ) {
        /**
         * WooCommerce email IDs that get the buyer PDF, by setting key.
         *
         * @return array<string, string[]>
         */
        function wallregi_sender_pdf_email_map() {
            /**
             * Filter which WooCommerce emails get the gift card PDF for the buyer.
             *
             * @param array<string, string[]> $map Setting key => WooCommerce email IDs.
             */
            return (array) apply_filters(
                'wallregi_sender_pdf_email_ids',
                array(
                    'sender_pdf_on_order' => array( 'customer_processing_order', 'customer_completed_order' ),
                )
            );
        }
    }

    if ( ! function_exists( 'wallregi_sender_pdf_enabled_for' ) ) {
        /**
         * Whether a buyer PDF setting is on for a WooCommerce email ID ('' = any of them).
         *
         * @param string $email_id WooCommerce email ID, or '' for any.
         * @return bool
         */
        function wallregi_sender_pdf_enabled_for( $email_id = '' ) {
            $settings = get_option( 'wallregi_email_settings', array() );
            $settings = is_array( $settings ) ? $settings : array();
            foreach ( wallregi_sender_pdf_email_map() as $setting_key => $email_ids ) {
                if ( ! isset( $settings[ $setting_key ] ) || 'yes' !== $settings[ $setting_key ] ) {
                    continue;
                }
                if ( '' === (string) $email_id || in_array( (string) $email_id, (array) $email_ids, true ) ) {
                    return true;
                }
            }
            return false;
        }
    }

    if ( ! function_exists( 'wallregi_sender_pdf_issue_cards_early' ) ) {
        /**
         * Issue the order's gift cards before WooCommerce sends the status email.
         *
         * WooCommerce sends the Processing / Completed email on "woocommerce_order_status_{from}_to_{to}", and the plugin
         * issues the cards later, on "woocommerce_order_status_changed". When a buyer PDF setting is on, the cards are
         * issued on "woocommerce_order_status_{to}" (which runs first) with the same code; it skips processed orders.
         *
         * @param int $order_id Order ID.
         * @return void
         */
        function wallregi_sender_pdf_issue_cards_early( $order_id ) {
            if ( ! wallregi_sender_pdf_enabled_for( '' ) ) {
                return;
            }
            global $wallregi_gift_card_frontend;
            if ( ! ( $wallregi_gift_card_frontend instanceof WALLREGI_Gift_Card_Frontend ) ) {
                return;
            }
            $order = wc_get_order( $order_id );
            if ( ! $order || 'yes' === (string) $order->get_meta( '_wallregi_giftcard_processed' ) ) {
                return;
            }
            $wallregi_gift_card_frontend->wallregi_order_complete_insert_data( $order->get_id(), '', $order->get_status() );
        }
    }
    add_action( 'woocommerce_order_status_processing', 'wallregi_sender_pdf_issue_cards_early', 1 );

    add_action( 'woocommerce_order_status_completed', 'wallregi_sender_pdf_issue_cards_early', 1 );

    if ( ! function_exists( 'wallregi_sender_pdf_order_attachments' ) ) {
        /**
         * Attach the order's gift card PDFs to the buyer's WooCommerce order email when the setting is on.
         *
         * @param array  $attachments Attachments.
         * @param string $email_id    WooCommerce email ID.
         * @param mixed  $order       Email object (order for order emails).
         * @return array
         */
        function wallregi_sender_pdf_order_attachments( $attachments, $email_id = '', $order = null ) {
            $attachments = is_array( $attachments ) ? $attachments : array();
            if ( ! ( $order instanceof WC_Order ) || ! function_exists( 'wallregi_generate_giftcard_pdf' ) ) {
                return $attachments;
            }

            if ( ! wallregi_sender_pdf_enabled_for( (string) $email_id ) ) {
                return $attachments;
            }

            // Only paid orders have gift cards.
            if ( ! in_array( $order->get_status(), array( 'processing', 'completed' ), true ) ) {
                return $attachments;
            }

            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table.
            $cards = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT `giftcard_number` FROM %i WHERE `order_id` = %d AND `status` <> 'cancelled' ORDER BY `id` ASC",
                    wallregi_giftcard_db_table_name(),
                    $order->get_id()
                )
            );
            if ( empty( $cards ) ) {
                return $attachments;
            }

            if ( function_exists( 'wallregi_giftcard_pdf_storage_dir' ) ) {
                // Creates the folder with index.php and .htaccess (no listing, no direct web access).
                $base = wallregi_giftcard_pdf_storage_dir();
                if ( '' === $base ) {
                    return $attachments;
                }
            } else {
                $upload_dir = wp_upload_dir();
                $base       = trailingslashit( $upload_dir['basedir'] ) . 'giftcards/';
                if ( ! file_exists( $base ) ) {
                    wp_mkdir_p( $base );
                }
                if ( ! file_exists( $base . 'index.php' ) ) {
                    // Stop directory listing of the PDF folder.
                    file_put_contents( $base . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                }
            }
            // Random folder name: the files sit in uploads until the cleanup runs, so their URL must not be guessable.
            $dir = $base . 'buyer-' . wp_generate_password( 20, false, false ) . '/';
            if ( ! wp_mkdir_p( $dir ) ) {
                return $attachments;
            }

            $count = 0;
            foreach ( $cards as $code ) {
                $code      = (string) $code;
                $ob_level  = ob_get_level();
                $generated = '';
                try {
                    $generated = wallregi_generate_giftcard_pdf( base64_encode( $code ), true );
                } catch ( Throwable $e ) {
                    $generated = '';
                }
                // The PDF function leaves an output buffer open; close only what it opened.
                while ( ob_get_level() > $ob_level ) {
                    ob_end_clean();
                }
                if ( empty( $generated ) || ! file_exists( $generated ) ) {
                    continue;
                }
                $target = $dir . sanitize_file_name( 'gift-card-' . $code . '.pdf' );
                // Move it into this email's own folder.
                if ( ! @rename( $generated, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
                    if ( ! @copy( $generated, $target ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                        continue;
                    }
                    wp_delete_file( $generated );
                }
                // The PDF was made in its own random "mail-" folder; remove that folder now that it is empty.
                if ( 0 === strpos( basename( dirname( $generated ) ), 'mail-' ) ) {
                    @rmdir( dirname( $generated ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
                }
                $attachments[] = $target;
                ++$count;
            }

            if ( 0 === $count ) {
                @rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
                return $attachments;
            }

            // Delete later, not right after sending: some mail plugins queue the email and read the file afterwards.
            if ( ! wp_next_scheduled( 'wallregi_cleanup_buyer_pdfs' ) ) {
                wp_schedule_single_event( time() + DAY_IN_SECONDS, 'wallregi_cleanup_buyer_pdfs' );
            }

            return $attachments;
        }
    }
    add_filter( 'woocommerce_email_attachments', 'wallregi_sender_pdf_order_attachments', 10, 3 );

    if ( ! function_exists( 'wallregi_cleanup_buyer_pdfs' ) ) {
        /**
         * Delete gift card PDF folders (buyer and recipient emails) older than one day.
         *
         * Also removes PDFs saved by older versions directly in uploads/giftcards/ ({item_id}-giftcard.pdf),
         * which could be opened by anyone who guessed the URL.
         *
         * @return void
         */
        function wallregi_cleanup_buyer_pdfs() {
            $upload_dir = wp_upload_dir();
            $base       = trailingslashit( $upload_dir['basedir'] ) . 'giftcards/';
            foreach ( (array) glob( $base . '*-giftcard.pdf' ) as $legacy_file ) {
                if ( is_file( $legacy_file ) ) {
                    wp_delete_file( $legacy_file );
                }
            }
            $dirs = array_merge( (array) glob( $base . 'buyer-*', GLOB_ONLYDIR ), (array) glob( $base . 'mail-*', GLOB_ONLYDIR ) );
            $left = false;
            foreach ( (array) $dirs as $dir ) {
                if ( filemtime( $dir ) > time() - DAY_IN_SECONDS ) {
                    $left = true;
                    continue;
                }
                foreach ( (array) glob( trailingslashit( $dir ) . '*' ) as $file ) {
                    wp_delete_file( $file );
                }
                @rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
            }
            if ( $left && ! wp_next_scheduled( 'wallregi_cleanup_buyer_pdfs' ) ) {
                wp_schedule_single_event( time() + DAY_IN_SECONDS, 'wallregi_cleanup_buyer_pdfs' );
            }
        }
    }
    add_action( 'wallregi_cleanup_buyer_pdfs', 'wallregi_cleanup_buyer_pdfs' );

    if ( ! function_exists( 'wallregi_protect_giftcard_pdf_folder_once' ) ) {
        /**
         * Once after updating: protect uploads/giftcards/ and remove PDFs older versions left there.
         *
         * @return void
         */
        function wallregi_protect_giftcard_pdf_folder_once() {
            if ( '1' === get_option( 'wallregi_pdf_folder_protected', '' ) ) {
                return;
            }
            update_option( 'wallregi_pdf_folder_protected', '1', false );

            $upload_dir = wp_upload_dir();
            if ( empty( $upload_dir['basedir'] ) || ! is_dir( trailingslashit( $upload_dir['basedir'] ) . 'giftcards' ) ) {
                return;
            }
            if ( function_exists( 'wallregi_giftcard_pdf_storage_dir' ) ) {
                wallregi_giftcard_pdf_storage_dir();
            }
            wallregi_cleanup_buyer_pdfs();
        }
    }
    add_action( 'admin_init', 'wallregi_protect_giftcard_pdf_folder_once' );
