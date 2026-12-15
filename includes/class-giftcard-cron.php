<?php
if (!defined('ABSPATH')) {
    exit;
}

class WALLREGI_Cron_Schedule
{
    public function wallregi_corn_initialize()
    {
        // Register custom interval early
        add_filter('cron_schedules', [$this, 'wallregi_add_cron_interval']);

        // Register the cron hook
        add_action('init', [$this, 'wallregi_register_giftcard_cron_hook']);
    }

    public function wallregi_register_giftcard_cron_hook()
    {
        // Switch recurring queue check to 1 minute if currently on another interval or unscheduled
        $current_schedule = wp_get_schedule('wallregi_cron_check_email_queue');
        if ($current_schedule && 'every_minute' !== $current_schedule) {
            wp_clear_scheduled_hook('wallregi_cron_check_email_queue');
        }

        if (!wp_next_scheduled('wallregi_cron_check_email_queue')) {
            wp_schedule_event(time(), 'every_minute', 'wallregi_cron_check_email_queue');
        }

        // Schedule the expiry giftcards handler
        if (!wp_next_scheduled('wallregi_cron_check_expired_giftcards')) {
            wp_schedule_event(time(), 'wallregi_daily_expiry', 'wallregi_cron_check_expired_giftcards');
        }
    }

    /**
     * Add custom interval
     */
    public function wallregi_add_cron_interval($schedules)
    {
        $schedules['every_minute'] = [
            'interval' => 60,
            'display'  => __('Every Minute', 'wallet-ready-gift-cards-for-woocommerce'),
        ];

        $schedules['every_five_minutes'] = [
            'interval' => 300,
            'display'  => __('Every 5 Minutes', 'wallet-ready-gift-cards-for-woocommerce'),
        ];

        // Custom "daily" just for giftcard expiry — e.g. run every 86400 seconds (24 hours)
        $schedules['wallregi_daily_expiry'] = [
            'interval' => 86400,  // 24 hours
            'display'  => __('Gift Card Expiry - Every 24 Hours', 'wallet-ready-gift-cards-for-woocommerce'),
        ];
        return $schedules;
    }

    /**
     * Cron job callback: send gift card emails where preferred time has passed
     */
    public function wallregi_cron_email_handler()
    {
        global $wpdb;
        $now = current_time('mysql');

        // Concurrency lock: prevent multiple overlapping cron runs from processing simultaneously
        if (get_transient('wallregi_email_cron_running')) {
            return;
        }
        set_transient('wallregi_email_cron_running', time(), 120);

        try {
            // Self-healing: auto-recover any in-flight cards stuck in status 3 for > 10 minutes.
            // Measured from the claim (updated_at, set with the database clock when the card was claimed),
            // not from the delivery date: a card whose delivery date is long past can still be mid-send.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query(
                $wpdb->prepare(
                    'UPDATE %i SET `email_status` = 0 WHERE `email_status` = 3 AND `preferred_date_time` <= DATE_SUB(%s, INTERVAL 10 MINUTE) AND (`updated_at` IS NULL OR `updated_at` <= DATE_SUB(NOW(), INTERVAL 10 MINUTE))',
                    wallregi_giftcard_db_table_name(),
                    $now
                )
            );

            $query = 'SELECT `giftcard_number` FROM %i
                WHERE `email_status` = 0
                AND `preferred_date_time` <= %s';

            if (function_exists('wallregi_giftcard_table_has_column') && wallregi_giftcard_table_has_column('delivery_channel')) {
                $query .= "
                    AND COALESCE( NULLIF( `delivery_channel`, '' ), 'email' ) IN ( 'email', 'both' )";
            }

            // Limit processing per run to prevent server timeout
            $query .= ' LIMIT 50';

            // Select scheduled gift cards
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; query built from fixed fragments, values prepared.
            $giftcards = $wpdb->get_results(
                $wpdb->prepare(
                    $query, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL fragments with placeholders.
                    wallregi_giftcard_db_table_name(),
                    $now
                )
            );

            if (!empty($giftcards)) {
                // Claim each card as in-flight (status 3) and keep only the ones this run really claimed, so a card
                // that another request (for example the order that just issued it) is already sending is skipped.
                $giftcard_codes = [];
                foreach (wp_list_pluck($giftcards, 'giftcard_number') as $wallregi_code) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table, conditional status change.
                    $wallregi_claimed = $wpdb->query(
                        $wpdb->prepare(
                            'UPDATE %i SET `email_status` = 3, `updated_at` = NOW() WHERE `giftcard_number` = %s AND `email_status` = 0',
                            wallregi_giftcard_db_table_name(),
                            $wallregi_code
                        )
                    );
                    if ($wallregi_claimed) {
                        $giftcard_codes[] = $wallregi_code;
                    }
                }

                // Get email settings
                $wallregi_settings = get_option('wallregi_email_settings', []);

                // Determine batch size (fallback to 5 if invalid)
                $batch_size = isset($wallregi_settings['email_batch_size']) && intval($wallregi_settings['email_batch_size']) > 0
                    ? absint($wallregi_settings['email_batch_size'])
                    : 5;

                $batches = array_chunk($giftcard_codes, $batch_size);

                foreach ($batches as $batch) {
                    // Fire email function
                    do_action('wallregi_send_bulk_giftcard_emails', $batch, ['batch_size' => $batch_size, 'claimed' => true]);
                }
            }

            /**
             * Fires after the email queue cron pass so extensions (e.g. SMS) can process their queue.
             *
             * @param string $now MySQL datetime used for the queue cutoff.
             */
            do_action('wallregi_cron_after_email_queue', $now);
        } finally {
            // Release the concurrency lock
            delete_transient('wallregi_email_cron_running');
        }
    }

    /**
     * Cron job callback: expire gift cards whose expiry date has passed
     */
    public function wallregi_expire_giftcards_handler()
    {
        global $wpdb;
        $today = current_time('Y-m-d');

        // Only active cards whose expiry date has passed (used and cancelled cards keep their status;
        // 0000-00-00 means the card never expires).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table.
        $expired_cards = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT `id` FROM %i WHERE `status` = %s AND `expiry_date` IS NOT NULL AND `expiry_date` != %s AND `expiry_date` < %s',
                wallregi_giftcard_db_table_name(),
                'active',
                '0000-00-00',
                $today
            )
        );

        if (!empty($expired_cards)) {
            foreach ($expired_cards as $card) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom gift card table.
                $wpdb->update(
                    wallregi_giftcard_db_table_name(),
                    [
                        'status' => 'expired',
                        'updated_at' => current_time('mysql'),
                    ],
                    ['id' => $card->id],
                    ['%s', '%s'],
                    ['%d']
                );
            }
        }

        do_action('wallregi_after_expire_giftcards_cron');
    }

    /**
     * Cleanup: Unschedule on deactivation
     */
    public static function deactivate_cron()
    {
        $cleared = wp_clear_scheduled_hook('wallregi_cron_check_email_queue');
        wp_clear_scheduled_hook('wallregi_cron_check_expired_giftcards');
        wp_clear_scheduled_hook('wallregi_cleanup_buyer_pdfs');
    }
}

// Run cron schedule
add_action('plugins_loaded', function () {
    if (class_exists('WALLREGI_Cron_Schedule')) {
        (new WALLREGI_Cron_Schedule())->wallregi_corn_initialize();
    }
});

// Handle email queue
add_action('wallregi_cron_check_email_queue', function ($timestamp = null) {
    $schedule = new WALLREGI_Cron_Schedule();
    $schedule->wallregi_cron_email_handler();
}, 10, 1);

// Handle expiration
add_action('wallregi_cron_check_expired_giftcards', function () {
    $schedule = new WALLREGI_Cron_Schedule();
    $schedule->wallregi_expire_giftcards_handler();
});
