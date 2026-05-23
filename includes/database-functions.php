<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Normalize preferred send / scheduled datetime for `wx_gift_cards.preferred_date_time`
 * and storefront `email_schedule` payloads before DB or order meta persistence.
 *
 * Empty, whitespace-only, or unparseable values use the current site time (MySQL format).
 * Parsed values are stored as UTC `Y-m-d H:i:s` (same as checkout order flow).
 *
 * @param mixed $raw Datetime string from CSV, REST, admin form, cart, etc.
 * @return string MySQL datetime `Y-m-d H:i:s`.
 */
function wallregi_normalize_giftcard_preferred_datetime( $raw ) {
    $raw = is_string( $raw ) ? trim( $raw ) : '';
    if ( '' === $raw ) {
        return current_time( 'mysql' );
    }
    $sanitized = sanitize_text_field( $raw );
    $ts        = strtotime( $sanitized );
    if ( false === $ts || $ts < 86400 ) {
        return current_time( 'mysql' );
    }
    return gmdate( 'Y-m-d H:i:s', $ts );
}

/**
 * Canonical whitelist of wx_gift_cards columns (must match wallregi_create_database_tables()).
 *
 * @return string[]
 */
function wallregi_get_giftcard_table_column_names() {
    return array(
        'id',
        'order_id',
        'item_id',
        'product_id',
        'initial_amount',
        'current_amount',
        'giftcard_number',
        'expiry_date',
        'expiry_period',
        'total_redeem',
        'receipent_name',
        'receipent_email',
        'sender_name',
        'message',
        'send_date_time',
        'preferred_date_time',
        'giftcard_image',
        'created_at',
        'created_by',
        'updated_at',
        'updated_by',
        'send_mail_time',
        'sent_at',
        'email_status',
        'status',
        'epass_data',
    );
}

/**
 * Gift card table name including $wpdb->prefix (not escaped; use for $wpdb->* APIs).
 *
 * @return string
 */
function wallregi_giftcard_db_table_name() {
    global $wpdb;

    return $wpdb->prefix . 'wx_gift_cards';
}

/**
 * Table reference for raw SQL fragments: `tablename` with identifier escaping.
 * Build outside wpdb::prepare(); only values belong in prepare().
 *
 * @return string
 */
function wallregi_giftcard_db_table_sql() {
    return '`' . esc_sql(wallregi_giftcard_db_table_name()) . '`';
}

/**
 * Transaction table name including prefix (for $wpdb->insert/update/delete).
 *
 * @return string
 */
function wallregi_transaction_db_table_name() {
    global $wpdb;

    return $wpdb->prefix . 'wx_giftcard_transaction';
}

/**
 * Quoted transaction table for raw SQL fragments.
 *
 * @return string
 */
function wallregi_transaction_db_table_sql() {
    return '`' . esc_sql(wallregi_transaction_db_table_name()) . '`';
}

/**
 * Gift card image upload table name including prefix.
 *
 * @return string
 */
function wallregi_image_upload_db_table_name() {
    global $wpdb;

    return $wpdb->prefix . 'wx_giftcard_image_upload';
}

/**
 * Quoted image upload table for raw SQL fragments.
 *
 * @return string
 */
function wallregi_image_upload_db_table_sql() {
    return '`' . esc_sql(wallregi_image_upload_db_table_name()) . '`';
}

/**
 * Security / fraud audit log table name including prefix.
 *
 * @return string
 */
function wallregi_security_audit_db_table_name() {
    global $wpdb;

    return $wpdb->prefix . 'wallregi_security_audit';
}

/**
 * Quoted security audit table for raw SQL fragments.
 *
 * @return string
 */
function wallregi_security_audit_db_table_sql() {
    return '`' . esc_sql(wallregi_security_audit_db_table_name()) . '`';
}

/**
 * Load one gift card row by public gift card number (coupon code).
 *
 * @param string $giftcard_number Exact gift card number.
 * @return object|null Row object or null.
 */
function wallregi_get_giftcard_by_number( $giftcard_number ) {
    global $wpdb;

    $code = sanitize_text_field( (string) $giftcard_number );
    if ( '' === $code ) {
        return null;
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-row lookup by indexed code.
    return $wpdb->get_row(
        $wpdb->prepare(
            'SELECT * FROM %i WHERE `giftcard_number` = %s',
            wallregi_giftcard_db_table_name(),
            $code
        )
    );
}

/**
 * Validate a gift card row for applying to the WooCommerce session (cart/checkout).
 *
 * @param string $giftcard_number Gift card number.
 * @return true|\WP_Error True if valid; WP_Error with message code otherwise.
 */
function wallregi_validate_giftcard_for_session_apply( $giftcard_number ) {
    $giftcard = wallregi_get_giftcard_by_number( $giftcard_number );
    if ( ! $giftcard ) {
        return new WP_Error(
            'wallregi_giftcard_not_found',
            __( 'Gift card not found. Please check the code and try again.', 'wallet-ready-gift-cards-for-woocommerce' )
        );
    }

    if ( isset( $giftcard->current_amount ) && (int) $giftcard->current_amount <= 0 ) {
        return new WP_Error(
            'wallregi_giftcard_no_balance',
            __( 'This gift card has no remaining balance.', 'wallet-ready-gift-cards-for-woocommerce' )
        );
    }

    if ( ! empty( $giftcard->expiry_date ) && strtotime( (string) $giftcard->expiry_date ) < current_time( 'timestamp' ) ) {
        return new WP_Error(
            'wallregi_giftcard_expired',
            __( 'This gift card has expired.', 'wallet-ready-gift-cards-for-woocommerce' )
        );
    }

    if ( ! empty( $giftcard->status ) ) {
        switch ( $giftcard->status ) {
            case 'cancelled':
                return new WP_Error(
                    'wallregi_giftcard_cancelled',
                    __( 'This gift card has been cancelled.', 'wallet-ready-gift-cards-for-woocommerce' )
                );
            case 'expired':
                return new WP_Error(
                    'wallregi_giftcard_expired_status',
                    __( 'This gift card has expired.', 'wallet-ready-gift-cards-for-woocommerce' )
                );
            case 'used':
                return new WP_Error(
                    'wallregi_giftcard_used',
                    __( 'This gift card has already been used.', 'wallet-ready-gift-cards-for-woocommerce' )
                );
        }
    }

    /**
     * Allow add-ons (e.g. Pro) to enforce per-order limits on how many distinct gift cards may be in session.
     *
     * @param true|\WP_Error $allow           Default true (no extra restriction).
     * @param string         $giftcard_number Code being applied (not yet in session).
     * @param object|null    $giftcard        Row from wallregi_get_giftcard_by_number(), if available.
     * @return true|\WP_Error
     */
    $session_limits = apply_filters( 'wallregi_validate_giftcard_session_limits_before_apply', true, $giftcard_number, $giftcard );
    if ( is_wp_error( $session_limits ) ) {
        return $session_limits;
    }

    return true;
}

/**
 * Sum of wallet gift card discount amounts currently in the session (after cart totals).
 *
 * @return float
 */
function wallregi_get_session_applied_giftcard_total_amount() {
    if ( ! function_exists( 'WC' ) || ! WC()->session ) {
        return 0.0;
    }

    $amounts = WC()->session->get( 'applied_giftcard_amounts', [] );
    if ( ! is_array( $amounts ) ) {
        return 0.0;
    }

    $total = 0.0;
    foreach ( $amounts as $amount ) {
        $total += (float) $amount;
    }

    return $total;
}

/**
 * Remove one applied gift card code from the session and recalculate the cart.
 *
 * @param string $coupon_code Gift card number (same as session entry).
 */
function wallregi_revert_applied_giftcard_from_session( $coupon_code ) {
    $coupon_code = sanitize_text_field( (string) $coupon_code );
    if ( '' === $coupon_code || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
        return;
    }

    $applied = WC()->session->get( 'applied_giftcards', [] );
    if ( ! is_array( $applied ) ) {
        return;
    }

    $normalized = array_map( 'trim', $applied );
    $giftcard_key = array_search( $coupon_code, $normalized, true );
    if ( false === $giftcard_key ) {
        return;
    }

    $stored_coupon_code = $applied[ $giftcard_key ];
    unset( $applied[ $giftcard_key ] );

    $amounts = WC()->session->get( 'applied_giftcard_amounts', [] );
    if ( is_array( $amounts ) ) {
        unset( $amounts[ $stored_coupon_code ], $amounts[ $coupon_code ] );
    }

    WC()->session->set( 'applied_giftcards', array_values( $applied ) );
    WC()->session->set( 'applied_giftcard_amounts', is_array( $amounts ) ? $amounts : [] );

    $buyer = WC()->session->get( 'applied_giftcard_buyer_amounts', [] );
    if ( is_array( $buyer ) ) {
        unset( $buyer[ $stored_coupon_code ], $buyer[ $coupon_code ] );
        WC()->session->set( 'applied_giftcard_buyer_amounts', $buyer );
    }

    WC()->cart->calculate_totals();
}

/**
 * Buyer-requested redeem amounts per code (when Pro UI is enabled).
 *
 * @return array<string, int>
 */
function wallregi_session_get_applied_giftcard_buyer_amounts() {
    if ( ! function_exists( 'WC' ) || ! WC()->session ) {
        return [];
    }
    $b = WC()->session->get( 'applied_giftcard_buyer_amounts', [] );
    return is_array( $b ) ? $b : [];
}

/**
 * @param string $coupon_code Gift card number.
 * @param int    $amount      Requested amount (store units); 0 removes the override.
 */
function wallregi_session_set_applied_giftcard_buyer_amount( $coupon_code, $amount ) {
    if ( ! function_exists( 'WC' ) || ! WC()->session ) {
        return;
    }
    $code   = sanitize_text_field( (string) $coupon_code );
    $amount = max( 0, (int) $amount );
    $buyer  = wallregi_session_get_applied_giftcard_buyer_amounts();
    if ( $amount <= 0 ) {
        unset( $buyer[ $code ] );
    } else {
        $buyer[ $code ] = $amount;
    }
    WC()->session->set( 'applied_giftcard_buyer_amounts', $buyer );
}

/**
 * Single gift card column as SQL identifier (whitelist only).
 *
 * @param string $column Column name.
 * @return string Backtick-wrapped column, or empty string if not allowed.
 */
function wallregi_giftcard_quoted_column_sql( $column ) {
    $key = sanitize_key( (string) $column );
    if ( ! in_array( $key, wallregi_get_giftcard_table_column_names(), true ) ) {
        return '';
    }

    return '`' . esc_sql( $key ) . '`';
}

/**
 * Column names from DESCRIBE for plugin tables only.
 *
 * @param string $table_full_name Full table name including prefix.
 * @return string[]
 */
function wallregi_db_describe_column_names( $table_full_name ) {
    global $wpdb;

    $allowed = array(
        wallregi_giftcard_db_table_name(),
        wallregi_transaction_db_table_name(),
        wallregi_image_upload_db_table_name(),
    );
    if ( ! in_array( $table_full_name, $allowed, true ) ) {
        return array();
    }

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- DESCRIBE on allowlisted plugin tables only.
    return $wpdb->get_col( $wpdb->prepare( 'DESCRIBE %i', $table_full_name ), 0 );
}

/**
 * Whether all expected columns exist on a plugin table.
 *
 * @param string   $table_full_name   Full table name including prefix.
 * @param string[] $expected_columns Column names to require.
 * @return bool
 */
function wallregi_check_table_columns_exist( $table_full_name, $expected_columns ) {
    if ( empty( $expected_columns ) || ! is_array( $expected_columns ) ) {
        return false;
    }
    $existing_columns = wallregi_db_describe_column_names( $table_full_name );
    if ( empty( $existing_columns ) ) {
        return false;
    }

    return empty( array_diff( $expected_columns, $existing_columns ) );
}

/**
 * Comma-separated, backtick-quoted column list for SELECT. Whitelist-only; not passed through wpdb::prepare().
 *
 * @param string[]|null $columns Requested columns; each must be in the schema list, or null for all columns.
 * @return string
 */
function wallregi_giftcard_select_columns_sql( $columns = null ) {
    $allowed = wallregi_get_giftcard_table_column_names();
    if ( null === $columns ) {
        $use = $allowed;
    } else {
        $use = array();
        foreach ( $columns as $col ) {
            $key = sanitize_key( (string) $col );
            if ( in_array( $key, $allowed, true ) ) {
                $use[] = $key;
            }
        }
        if ( empty( $use ) ) {
            $use = $allowed;
        }
    }
    $parts = array();
    foreach ( $use as $col ) {
        $parts[] = '`' . esc_sql( $col ) . '`';
    }

    return implode( ', ', $parts );
}

/**
 * Create the Gift Cards table on plugin activation
 */
function wallregi_create_database_tables() {
    global $wpdb;

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset_collate = $wpdb->get_charset_collate();

    $wallregi_giftcard_table = $wpdb->prefix . 'wx_gift_cards';
    $wallregi_transaction_table = $wpdb->prefix . 'wx_giftcard_transaction';
    $giftcard_image_upload = $wpdb->prefix . 'wx_giftcard_image_upload';

    // Create Gift Card Table
    $giftcard_sql = "CREATE TABLE IF NOT EXISTS $wallregi_giftcard_table (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id BIGINT(20) DEFAULT 0,
        item_id BIGINT(20) DEFAULT 0,
        product_id BIGINT(20) DEFAULT 0,
        initial_amount BIGINT(20) NOT NULL, 
        current_amount BIGINT(20) NOT NULL, 
        giftcard_number VARCHAR(255) NOT NULL UNIQUE,  
        expiry_date DATE NOT NULL,
        expiry_period VARCHAR(100) NOT NULL,
        total_redeem BIGINT(20) DEFAULT 0, 
        receipent_name VARCHAR(100) NOT NULL,
        receipent_email VARCHAR(100) NOT NULL,
        sender_name VARCHAR(100) NOT NULL,
        message TEXT NULL,
        send_date_time DATETIME NOT NULL,
        preferred_date_time DATETIME NULL,
        giftcard_image VARCHAR(255) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        created_by BIGINT(20) UNSIGNED NULL,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        updated_by BIGINT(20) UNSIGNED NULL,
        send_mail_time DATETIME DEFAULT CURRENT_TIMESTAMP,
        sent_at DATETIME DEFAULT '0000-00-00 00:00:00',
        email_status TINYINT(1) NOT NULL DEFAULT 0,  -- 0 = Pending, 1 = Sent, 2 = Failed
        status ENUM('active', 'used', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
        epass_data LONGTEXT NULL,
        PRIMARY KEY (id)
    ) $charset_collate;";

    dbDelta($giftcard_sql);

    // Create Transaction Table
    $transaction_sql = "CREATE TABLE IF NOT EXISTS $wallregi_transaction_table (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        giftcard_id BIGINT(20) UNSIGNED NOT NULL,  -- Fixed foreign key column definition
        amount INT(11) NOT NULL, 
        order_id VARCHAR(50) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        created_by BIGINT(20) UNSIGNED NULL,
        updated_by BIGINT(20) UNSIGNED NULL,
        reconciled TINYINT(1) DEFAULT 0,
        message TEXT NULL,
        PRIMARY KEY (id),
        FOREIGN KEY (giftcard_id) REFERENCES $wallregi_giftcard_table(id) ON DELETE CASCADE  -- Fixed the foreign key constraint
    ) $charset_collate;";
    dbDelta($transaction_sql);

    // Gift Card Image Upload Table (WITHOUT giftcard_id)
    $image_upload_sql = "CREATE TABLE IF NOT EXISTS $giftcard_image_upload (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        giftcard_image_url VARCHAR(255) NULL,
        uploaded_time DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset_collate;";
    dbDelta($image_upload_sql);

    $wallregi_security_audit = wallregi_security_audit_db_table_name();
    $audit_sql                = "CREATE TABLE IF NOT EXISTS $wallregi_security_audit (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        created_at DATETIME NOT NULL,
        action VARCHAR(64) NOT NULL,
        result VARCHAR(16) NOT NULL,
        ip VARCHAR(45) NOT NULL DEFAULT '',
        identifier VARCHAR(191) NOT NULL DEFAULT '',
        user_id BIGINT(20) UNSIGNED NULL,
        detail VARCHAR(500) NULL,
        PRIMARY KEY (id),
        KEY created_at (created_at),
        KEY action_created (action, created_at),
        KEY ip_created (ip, created_at)
    ) $charset_collate;";
    dbDelta( $audit_sql );
}


function wallregi_delete_database_tables() {
    global $wpdb;

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall removes plugin-only custom tables.
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', wallregi_transaction_db_table_name() ) );
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', wallregi_image_upload_db_table_name() ) );
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', wallregi_giftcard_db_table_name() ) );
    $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', wallregi_security_audit_db_table_name() ) );
    // phpcs:enable
}
