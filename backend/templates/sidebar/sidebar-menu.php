<?php
// Security check
if (!defined('ABSPATH')) {
    exit;
}


$wallregi_sidebar_menus  = apply_filters( 'wallregi_sidebar_menu_items', [
    [
        'type'       => 'link',
        'tab'        => 'wallregi_dashboard',
        'icon'       => 'dashicons-dashboard',
        'label'      => __('Dashboard', 'wallet-ready-gift-cards-for-woocommerce'),
    ],
    [
        'type'       => 'link',
        'tab'        => 'wallregi_scheduled_deliveries',
        'icon'       => 'dashicons-email-alt',
        'label'      => __( 'Scheduled deliveries', 'wallet-ready-gift-cards-for-woocommerce' ),
    ],
    [
        'type'       => 'submenu',
        'icon'       => 'dashicons-admin-generic',
        'label'      => __('Settings', 'wallet-ready-gift-cards-for-woocommerce'),
        'sub_items'  => [
            [
                'tab'   => 'wallregi_general',
                'label' => __('General Settings', 'wallet-ready-gift-cards-for-woocommerce'),
            ],
            [
                'tab'   => 'wallregi_form',
                'label' => __('Gift card form', 'wallet-ready-gift-cards-for-woocommerce'),
            ],
            [
                'tab'   => 'wallregi_templates',
                'label' => __('PDF & email card design', 'wallet-ready-gift-cards-for-woocommerce'),
            ],
            [
                'tab'   => 'wallregi_email',
                'label' => __('Email Settings', 'wallet-ready-gift-cards-for-woocommerce'),
            ],
            [
                'tab'   => 'wallregi_wallet',
                'label' => __( 'Google/Apple Wallet', 'wallet-ready-gift-cards-for-woocommerce' ),
            ],
            [
                'tab'   => 'wallregi_status',
                'label' => __('System status', 'wallet-ready-gift-cards-for-woocommerce'),
            ],
        ],
    ],
     [
        'type'       => 'link',
        'tab'        => 'wallregi_features',
        'icon'       => 'dashicons-list-view',
        'label'      => __( 'What\'s included', 'wallet-ready-gift-cards-for-woocommerce' ),
    ],
    [
        'type'       => 'link',
        'tab'        => 'wallregi_support',
        'icon'       => 'dashicons-sos',
        'label'      => __('Get Support', 'wallet-ready-gift-cards-for-woocommerce'),
    ],
    [
        'type'       => 'static',
        'icon'       => 'dashicons-admin-collapse',
        'label'      => __('Collapse', 'wallet-ready-gift-cards-for-woocommerce'),
    ],
]);



// Function to build tab links
function wallregi_admin_tab_url($tab) {
    return wallregi_gift_cards_admin_url(
        [
            'tab'      => $tab,
            '_wpnonce' => wp_create_nonce( 'wallregi_nonce_action' ),
        ]
    );
}


?>
<div class="wallregi_panel_sidebar">
    <div class="wallregi_sidebar_header">
        <a href="<?php echo esc_url(wallregi_admin_tab_url('wallregi_dashboard')); ?>" class="plugin_logo">
            <span class="logo_text"><?php esc_html_e( 'Gift Cards', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
        </a>
    </div>

    <div class="wallregi_sidebar_menu_wrapper">
        <ul class="wallregi_sidebar_menu">
            <?php foreach ($wallregi_sidebar_menus as $menu): ?>
                <?php if ($menu['type'] === 'link'): ?>
                    <li class="menu-item" data-tab="<?php echo esc_attr($menu['tab']); ?>">
                        <a href="<?php echo esc_url(wallregi_admin_tab_url($menu['tab'])); ?>" class="item-link">
                            <span class="dashicons <?php echo esc_attr($menu['icon']); ?>"></span>
                            <span class="name"><?php echo esc_html($menu['label']); ?></span>
                        </a>
                    </li>
                <?php elseif ($menu['type'] === 'submenu'): ?>
                    <li class="menu-item<?php echo ! empty( $menu['pro_section'] ) ? ' menu-item--pro-section' : ''; ?>">
                        <a href="#" class="item-link">
                            <span class="dashicons <?php echo esc_attr($menu['icon']); ?>"></span>
                            <span class="name"><?php echo esc_html($menu['label']); ?></span>
                            <?php if ( ! empty( $menu['pro_section'] ) ) : ?>
                                <span class="wallregi-label pro"><?php esc_html_e( 'Pro', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
                            <?php endif; ?>
                            <span class="dashicons dashicons-arrow-down-alt2 arrow-icon"></span>
                        </a>
                        <ul class="wallregi_panel_submenu">
                            <?php foreach ($menu['sub_items'] as $wallregi_sub): ?>
                                <?php
                                $wallregi_sub_href = ! empty( $wallregi_sub['href'] )
                                    ? $wallregi_sub['href']
                                    : wallregi_admin_tab_url( $wallregi_sub['tab'] ?? 'wallregi_features' );
                                $wallregi_sub_tab   = isset( $wallregi_sub['tab'] ) ? (string) $wallregi_sub['tab'] : '';
                                ?>
                                <li class="submenu-item<?php echo ! empty( $wallregi_sub['pro_badge'] ) ? ' submenu-item--pro-placeholder' : ''; ?>">
                                    <a href="<?php echo esc_url( $wallregi_sub_href ); ?>" class="item-link"<?php echo '' !== $wallregi_sub_tab ? ' data-tab="' . esc_attr( $wallregi_sub_tab ) . '"' : ''; ?>>
                                        <?php echo esc_html( $wallregi_sub['label'] ); ?>
                                        <?php if ( ! empty( $wallregi_sub['pro_badge'] ) ) : ?>
                                            <span class="wallregi-label pro"><?php esc_html_e( 'Pro', 'wallet-ready-gift-cards-for-woocommerce' ); ?></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                <?php elseif ($menu['type'] === 'static'): ?>
                    <li class="menu-item collapse-item">
                        <a href="#" class="item-link">
                            <span class="dashicons <?php echo esc_attr($menu['icon']); ?>"></span>
                            <span class="name"><?php echo esc_html($menu['label']); ?></span>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>
   
</div>

