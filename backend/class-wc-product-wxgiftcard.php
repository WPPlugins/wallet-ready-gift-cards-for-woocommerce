<?php
    defined( 'ABSPATH' ) || exit;
    class WALLREGI_Product_Wxgiftcard extends WC_Product_Simple {
        /**
         * Load the product and keep it virtual in memory, even if older products
         * were saved without the virtual checkbox. A product marked Physical (by an
         * extension such as Pro) is the one exception: it ships.
         *
         * @param int|WC_Product|object $product Product to init.
         */
        public function __construct( $product = 0 ) {
            parent::__construct( $product );
            $this->set_virtual( ! $this->wallregi_is_physical_gift() );
        }

        /**
         * Whether this gift card product is marked Physical.
         *
         * @return bool
         */
        public function wallregi_is_physical_gift() {
            return function_exists( 'wallregi_product_is_physical_gift' ) && wallregi_product_is_physical_gift( $this );
        }

        /**
         * Return the product type
         * @return string
         */
        public function get_type() {
            return 'wxgiftcard';
        }

        /**
         * Gift cards are delivered digitally. Always virtual so shipping plugins
         * such as Sendcloud do not build a parcel for this product.
         *
         * @param string $context What the value is for. Valid values are view and edit.
         * @return bool
         */
        public function get_virtual( $context = 'view' ) {
            return ! $this->wallregi_is_physical_gift();
        }

        /**
         * @return bool
         */
        public function is_virtual() {
            return apply_filters( 'woocommerce_is_virtual', ! $this->wallregi_is_physical_gift(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
        }

        /**
         * A mixed cart must still ship physical products. This only drops the gift card line.
         * A physical gift ships like any other product.
         *
         * @return bool
         */
        public function needs_shipping() {
            return apply_filters( 'woocommerce_product_needs_shipping', $this->wallregi_is_physical_gift(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
        }

        public function add_to_cart_url(){
            return get_permalink( $this->get_id() );;
        }

        public function add_to_cart_text(){
            $wallregi_settings = get_option( 'wallregi_settings', [] );
            $wallregi_defaults = [
                'shop_giftcard_button' => 'View Giftcard',
            ];
            $wallregi_settings = wp_parse_args( $wallregi_settings, $wallregi_defaults );

            return esc_html( $wallregi_settings['shop_giftcard_button'] );
        }

        public function supports( $feature ) {
            if('ajax_add_to_cart' === $feature){
                return false;
            } else {
                // phpcs:ignore
                return apply_filters( 'wallregi_woocommerce_product_supports', in_array( $feature, $this->supports, true ), $feature, $this );
            }
        }

        public function is_purchasable() {
            // Gift card amounts come from the gift card form, so an empty catalog price is allowed,
            // but drafts/private/trashed products must not be purchasable by shoppers.
            $purchasable = $this->exists()
                && ( 'publish' === $this->get_status() || current_user_can( 'edit_post', $this->get_id() ) );
            return apply_filters( 'woocommerce_is_purchasable', $purchasable, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
        }
       
        public function is_sold_individually() {
            return true;
        }
    }


