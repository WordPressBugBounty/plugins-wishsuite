<?php
namespace WishSuite;
if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Ajax handlers class
 */
class Ajax {

    /**
     * [$_instance]
     * @var null
     */
    private static $_instance = null;

    /**
     * [instance] Initializes a singleton instance
     * @return [Ajax]
     */
    public static function instance() {
        if ( is_null( self::$_instance ) ) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }
    
    /**
     * Initialize the class
     */
    private function __construct() {

        // Add Ajax Callback
        add_action( 'wp_ajax_wishsuite_add_to_list', [ $this, 'add_to_wishlist' ] );
        add_action( 'wp_ajax_nopriv_wishsuite_add_to_list', [ $this, 'add_to_wishlist' ] );

        // Remove Ajax Callback
        add_action( 'wp_ajax_wishsuite_remove_from_list', [ $this, 'remove_wishlist' ] );
        add_action( 'wp_ajax_nopriv_wishsuite_remove_from_list', [ $this, 'remove_wishlist' ] );

        // Variation Quick cart Form Ajax Callback
        add_action( 'wp_ajax_wishsuite_quick_variation_form', [ $this, 'variation_form_html' ] );
        add_action( 'wp_ajax_nopriv_wishsuite_quick_variation_form', [ $this, 'variation_form_html' ] );

        // For Add to cart
        add_action( 'wp_ajax_wishsuite_insert_to_cart', [ $this, 'insert_to_cart' ] );
        add_action( 'wp_ajax_nopriv_wishsuite_insert_to_cart', [ $this, 'insert_to_cart' ] );

        // Update Quantity Ajax Callback
        add_action( 'wp_ajax_wishsuite_update_quantity', [ $this, 'update_quantity' ] );
        add_action( 'wp_ajax_nopriv_wishsuite_update_quantity', [ $this, 'update_quantity' ] );

    }

    /**
     * [add_to_wishlist] Product add ajax callback
     */
    public function add_to_wishlist(){
        check_ajax_referer('wishsuite_nonce', 'nonce');
        $id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        $product = $id ? wc_get_product( $id ) : false;
        if ( $product && is_a( $product, 'WC_Product' ) ) {
            $inserted = \WishSuite\Frontend\Manage_Wishlist::instance()->add_product( $id );
            if ( ! $inserted ) {
                wp_send_json_error([
                    'message' => __( 'Product do not add!', 'wishsuite' )
                ]);
            }else{
                $message = wishsuite_get_option( 'success_added_notification_text', 'wishsuite_general_tabs', 'Product successfully added!' );
                $message = str_replace('{product_name}',$product->get_name(), $message);
                wp_send_json_success([
                    'item_count' => count( \WishSuite\Frontend\Manage_Wishlist::instance()->get_products_data() ),
                    'message' => $message,
                ]);
            }
        } else {
            wp_send_json_error([
                'message' => __( 'Invalid product, not added to the wishlist!', 'wishsuite' )
            ]);
        }

    }

    /**
     * [remove_wishlist] Product delete ajax callback
     * @return [void]
     */
    public function remove_wishlist(){
        check_ajax_referer('wishsuite_nonce', 'nonce');
        $id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
        $current_page = isset( $_GET['current_page'] ) ? max( 1, absint( $_GET['current_page'] ) ) : 1;
        $deleted = \WishSuite\Frontend\Manage_Wishlist::instance()->remove_product( $id );
        if ( ! $deleted ) {
            wp_send_json_success([
                'message' => __( 'Product do not delete!', 'wishsuite' )
            ]);
        }else{
            $product_per_page = wishsuite_get_option( 'wishlist_product_per_page', 'wishsuite_table_settings_tabs', 20 );
            $total_items = count( \WishSuite\Frontend\Manage_Wishlist::instance()->get_products_data() );
            $current_page_items = count( \WishSuite\Frontend\Manage_Wishlist::instance()->get_products_data($product_per_page, $current_page) );
            $total_pages = ceil($total_items / $product_per_page);

            $response = [
                'item_count' => (int) $total_items,
                'message' => __( 'Product successfully deleted!', 'wishsuite' ),
                'html' => \WishSuite\Frontend\Shortcode::instance()->table_shortcode([]),
                'total_pages' => (int) $total_pages,
                'current_page' => $current_page_items <= 0 && $current_page > 1 ? $current_page - 1 : $current_page,
            ];
            wp_send_json_success($response);
        }

    }

    /**
     * [variation_form_html]
     * @param  boolean $id product id
     * @return [void]
     */
    public function variation_form_html( $id = false ){
        check_ajax_referer('wishsuite_nonce', 'nonce');
        if( isset( $_POST['id'] ) ) {
            $id = sanitize_text_field( (int) $_POST['id'] );
        }
        if( ! $id || ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        global $post;

        $args = array( 
            'post_type' => 'product',
            'post__in' => array( $id ) 
        );

        $get_posts = get_posts( $args );

        foreach( $get_posts as $post ) :
            setup_postdata( $post );
            woocommerce_template_single_add_to_cart();
        endforeach; 

        wp_reset_postdata(); 

        wp_die();

    }

    /**
     * [insert_to_cart] Insert add to cart
     * @return [JSON]
     */
    public function insert_to_cart(){
        check_ajax_referer('wishsuite_nonce', 'nonce');
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        if ( ! isset( $_POST['product_id'] ) ) {
            return;
        }

        $product_id         = apply_filters( 'woocommerce_add_to_cart_product_id', absint( $_POST['product_id'] ) );
        $quantity           = empty( $_POST['quantity'] ) ? 1 : wc_stock_amount( wp_unslash( $_POST['quantity'] ) );
        $variation_id       = !empty( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
        $posted_variations  = ( isset( $_POST['variations'] ) && is_array( $_POST['variations'] ) ) ? wc_clean( wp_unslash( $_POST['variations'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by wc_clean() and then whitelisted in get_valid_variations().
        $variations         = $this->get_valid_variations( $product_id, $variation_id, $posted_variations );
        $passed_validation  = false !== $variations && apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variations );
        $product_status     = get_post_status( $product_id );

        if ( $passed_validation && 'publish' === $product_status && \WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variations ) ) {
            do_action( 'woocommerce_ajax_added_to_cart', $product_id );
            if ( 'yes' === get_option('woocommerce_cart_redirect_after_add') ) {
                wc_add_to_cart_message( array( $product_id => $quantity ), true );
            }
            \WC_AJAX::get_refreshed_fragments();
        } else {
            $data = array(
                'error' => true,
                'product_url' => apply_filters('woocommerce_cart_redirect_after_error', get_permalink( $product_id ), $product_id ),
            );
            wp_send_json( $data );
        }
        
    }

    /**
     * Build the variation attributes to pass to the cart, accepting only the
     * attributes that belong to the given variation of the given product.
     *
     * @param int   $product_id        Parent product ID.
     * @param int   $variation_id      Variation ID (0 for non-variable products).
     * @param array $posted_variations Posted attribute_* => value pairs.
     * @return array|false Validated attributes, or false if the variation is invalid.
     */
    private function get_valid_variations( $product_id, $variation_id, $posted_variations ) {
        // Non-variable products never carry variation data.
        if ( ! $variation_id ) {
            return array();
        }

        $variation = wc_get_product( $variation_id );
        $parent    = wc_get_product( $product_id );
        if ( ! $variation || ! $parent || ! $variation->is_type( 'variation' ) || (int) $variation->get_parent_id() !== (int) $product_id ) {
            return false;
        }

        // Allowed values per attribute key, taken from the parent product.
        $allowed = array();
        foreach ( $parent->get_variation_attributes() as $name => $options ) {
            $allowed[ 'attribute_' . sanitize_title( $name ) ] = array_map( 'strval', (array) $options );
        }

        $variations = array();
        foreach ( $variation->get_variation_attributes() as $key => $value ) {
            if ( '' === $value ) {
                // "Any" attribute: the shopper picks it, so it must be one of the parent's options.
                $value = isset( $posted_variations[ $key ] ) ? (string) $posted_variations[ $key ] : '';
                if ( '' === $value || ! isset( $allowed[ $key ] ) || ! in_array( $value, $allowed[ $key ], true ) ) {
                    return false;
                }
            }
            $variations[ $key ] = $value;
        }

        return $variations;
    }

    /**
     * [update_quantity] Update wishlist item quantity ajax callback
     */
    public function update_quantity() {
        check_ajax_referer( 'wishsuite_nonce', 'nonce' );
        $id       = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
        $quantity = isset( $_REQUEST['quantity'] ) ? absint( $_REQUEST['quantity'] ) : 1;

        if ( $id > 0 && $quantity > 0 ) {
            $updated = \WishSuite\Frontend\Manage_Wishlist::instance()->update_product_quantity( $id, $quantity );
            if ( $updated !== false ) {
                wp_send_json_success( [
                    'message' => __( 'Quantity updated successfully!', 'wishsuite' )
                ] );
            }
        }
        wp_send_json_error( [
            'message' => __( 'Failed to update quantity!', 'wishsuite' )
        ] );
    }

}