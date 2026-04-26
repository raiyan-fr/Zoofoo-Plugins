<?php
/*
Plugin Name: Zoofoo Performance Food Core
Description: High-energy food ordering system (Sizes + Nutrition + Delivery/Pickup) for Zoofoo.
Version: 1.0.0
Author: Raiyan Ali Khan
Github: https://github.com/raiyan-fr/zoofoo-plugins
Text Domain: zoofoo-food
*/

if (!defined('ABSPATH')) exit;

final class Zoofoo_Food_Core {

    /* =========================
       SETTINGS MENU
    ========================= */
    public function settings_menu(){
        add_menu_page(
            'Food Settings',
            'Food Settings',
            'manage_options',
            'zoofoo-food-settings',
            [$this,'settings_page'],
            'dashicons-carrot',
            56
        );
    }

    public function __construct() {
        /* INIT */
        add_action('init', [$this,'load_textdomain']);
        add_action('rest_api_init', [$this,'register_rest_routes']);
        add_action('admin_enqueue_scripts', [$this,'admin_styles']);

        /* ADMIN */
        if (is_admin()) {
            add_action('woocommerce_product_options_general_product_data', [$this,'admin_product_fields']);
            add_action('woocommerce_process_product_meta', [$this,'save_product_meta']);
            add_action('admin_menu', [$this,'settings_menu']);
        }

        /* FRONTEND */
        add_action('woocommerce_single_product_summary', [$this, 'display_nutrition_info'], 15);
        add_action('woocommerce_before_add_to_cart_button', [$this,'frontend_fields']);
        add_filter('woocommerce_add_cart_item_data', [$this,'add_cart_item_data'],10,2);
        add_action('woocommerce_before_calculate_totals', [$this,'override_cart_price']);
        add_filter('woocommerce_get_item_data', [$this,'display_cart_item_data'],10,2);
        add_action('woocommerce_checkout_create_order_line_item', [$this,'save_order_item_meta'],10,4);

        /* CHECKOUT */
        add_action('woocommerce_checkout_before_customer_details', [$this,'checkout_order_type']);
        add_action('woocommerce_checkout_create_order', [$this,'save_order_meta']);
        add_filter('woocommerce_checkout_fields', [$this,'custom_checkout_fields']);

        /* ADMIN ORDER VIEW */
        add_action('woocommerce_admin_order_data_after_billing_address', [$this,'admin_order_view']);

        /* SCRIPTS */
        add_action('wp_enqueue_scripts', [$this,'enqueue_front_scripts']);
        add_action('wp_ajax_zoofoo_format_price', [$this,'ajax_format_price']);
        add_action('wp_ajax_nopriv_zoofoo_format_price', [$this,'ajax_format_price']);
    }

    public function load_textdomain(){
        load_plugin_textdomain('zoofoo-food', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }

    /* =========================
       ADMIN PRODUCT FIELDS
    ========================= */
    public function admin_product_fields(){
        echo '<hr><h4>Zoofoo Performance Data (Macros)</h4>';
        
        woocommerce_wp_text_input([
            'id'    => '_protein_count',
            'label' => __('Protein (g)', 'zoofoo-food'),
            'type'  => 'number',
            'description' => __('Grams of protein per serving.', 'zoofoo-food'),
            'desc_tip' => true
        ]);

        woocommerce_wp_text_input([
            'id'    => '_carbs_count',
            'label' => __('Carbs (g)', 'zoofoo-food'),
            'type'  => 'number',
            'description' => __('Grams of Carbs per serving.', 'zoofoo-food'),
            'desc_tip' => true
        ]);

        woocommerce_wp_text_input([
            'id'    => '_fats_count',
            'label' => __('Fats (g)', 'zoofoo-food'),
            'type'  => 'number',
            'description' => __('Grams of Fats per serving.', 'zoofoo-food'),
            'desc_tip' => true
        ]);

        woocommerce_wp_text_input([
            'id'    => '_calorie_count',
            'label' => __('Total Calories', 'zoofoo-food'),
            'type'  => 'number',
            'description' => __('Total calories per serving.', 'zoofoo-food'),
            'desc_tip' => true
        ]);

        echo '<div class="options_group">';
        wp_nonce_field('zoofoo_save_addons','zoofoo_addon_nonce');
        
        woocommerce_wp_select([
            'id'=>'_food_type',
            'label'=>__('Food Type','zoofoo-food'),
            'options'=>[
                'veg'=>'Veg',
                'nonveg'=>'Non-Veg'
            ]
        ]);

        woocommerce_wp_checkbox([
            'id'=>'_enable_sizes',
            'label'=>__('Enable Sizes','zoofoo-food')
        ]);

        woocommerce_wp_text_input(['id'=>'_small_price','label'=>'Small Price','type'=>'number']);
        woocommerce_wp_text_input(['id'=>'_medium_price','label'=>'Medium Price','type'=>'number']);
        woocommerce_wp_text_input(['id'=>'_large_price','label'=>'Large Price','type'=>'number']);
        echo '</div>';
    }

    public function save_product_meta($post_id){
        if (!isset($_POST['zoofoo_addon_nonce']) || !wp_verify_nonce($_POST['zoofoo_addon_nonce'],'zoofoo_save_addons')) {
            return;
        }

        if(isset($_POST['_food_type'])){
            update_post_meta($post_id,'_food_type', sanitize_text_field($_POST['_food_type']));
        }

        update_post_meta($post_id, '_protein_count', sanitize_text_field($_POST['_protein_count']));
        update_post_meta($post_id, '_carbs_count', sanitize_text_field($_POST['_carbs_count']));
        update_post_meta($post_id, '_fats_count', sanitize_text_field($_POST['_fats_count']));
        update_post_meta($post_id, '_calorie_count', sanitize_text_field($_POST['_calorie_count']));

        $enable_sizes = isset($_POST['_enable_sizes']) ? 'yes' : 'no';
        update_post_meta($post_id,'_enable_sizes', $enable_sizes);

        $small  = isset($_POST['_small_price']) ? floatval($_POST['_small_price']) : 0;
        $medium = isset($_POST['_medium_price']) ? floatval($_POST['_medium_price']) : 0;
        $large  = isset($_POST['_large_price']) ? floatval($_POST['_large_price']) : 0;
        
        update_post_meta($post_id,'_small_price', $small);
        update_post_meta($post_id,'_medium_price', $medium);
        update_post_meta($post_id,'_large_price', $large);
    }

    /* =========================
       FRONTEND FIELDS & DISPLAY
    ========================== */
    public function display_nutrition_info() {
        global $product;
        $id = $product->get_id();
        
        $protein = get_post_meta($id, '_protein_count', true);
        $carbs   = get_post_meta($id, '_carbs_count', true);
        $fats    = get_post_meta($id, '_fats_count', true);
        $cals    = get_post_meta($id, '_calorie_count', true);

        if ($protein || $carbs || $fats || $cals) {
            echo '<div class="zoofoo-stats-bar" style="background:#121212; color:#CCFF00; padding:15px; border-left: 5px solid #CCFF00; border-radius:8px; margin-bottom:20px; font-family:sans-serif; display:inline-block; min-width:300px;">';
            echo '<div style="font-size:12px; text-transform:uppercase; letter-spacing:1px; margin-bottom:5px; color:#fff;">Performance Macros</div>';
            echo '<div style="display:flex; gap:15px;">';
                if ($protein) echo '<div><strong>P:</strong> ' . esc_html($protein) . 'g</div>';
                if ($carbs)   echo '<div><strong>C:</strong> ' . esc_html($carbs) . 'g</div>';
                if ($fats)    echo '<div><strong>F:</strong> ' . esc_html($fats) . 'g</div>';
                if ($cals)    echo '<div style="color:#fff; margin-left:auto;">🔥 ' . esc_html($cals) . ' kcal</div>';
            echo '</div>';
            echo '</div>';
        }
    }

    public function frontend_fields(){
        global $product;
        $id = $product->get_id();
        $enable = get_post_meta($id,'_enable_sizes',true);
        wp_nonce_field('zoofoo_add_to_cart','zoofoo_cart_nonce');

        echo '<div class="zoofoo-food-box" data-product-id="'.esc_attr($id).'">';
        if($enable === 'yes'){
            echo '<h4>Select Size</h4>';
            echo '<div class="zoofoo-size-options">';
            foreach(['small','medium','large'] as $size){
                $price = get_post_meta($id,"_{$size}_price",true);
                if($price){
                    $checked = ($size == 'small') ? 'checked' : '';
                    echo '<label class="zoofoo-size-label">
                        <input type="radio" class="zoofoo-size-radio" name="food_size" value="'.esc_attr($size).'" data-price="'.esc_attr($price).'" '.$checked.'>
                        '.ucfirst($size).' '.wc_price($price).'
                    </label>';
                }
            }
            echo '<input type="hidden" name="food_size_price" class="zoofoo-size-hidden" value="">';
            echo '</div>';
        }
        echo '</div>';
    }

    /* =========================
       CART & CHECKOUT LOGIC
    ========================== */
    public function add_cart_item_data($cart_item_data,$product_id){
        if (!isset($_POST['zoofoo_cart_nonce']) || !wp_verify_nonce($_POST['zoofoo_cart_nonce'],'zoofoo_add_to_cart')) {
            return $cart_item_data;
        }
        if(isset($_POST['food_size'])){
            $size = sanitize_text_field($_POST['food_size']);
            $price = floatval($_POST['food_size_price']);
            $cart_item_data['zoofoo_size_name'] = ucfirst($size);
            $cart_item_data['zoofoo_custom_price'] = $price;
        }
        return $cart_item_data;
    }

    public function override_cart_price($cart){
        if (is_admin() && !defined('DOING_AJAX')) return;
        foreach($cart->get_cart() as $cart_item){
            if(isset($cart_item['zoofoo_custom_price']) && $cart_item['zoofoo_custom_price'] > 0){
                $cart_item['data']->set_price($cart_item['zoofoo_custom_price']);
            }
        }
    }

    public function display_cart_item_data($item_data,$cart_item){
        if(isset($cart_item['zoofoo_size_name'])){
            $item_data[] = ['name'=>'Size', 'value'=>$cart_item['zoofoo_size_name']];
        }
        return $item_data;
    }

    public function save_order_item_meta($item,$cart_item_key,$values,$order){
        if(isset($values['zoofoo_custom_price'])){
            $item->add_meta_data('Custom Price',$values['zoofoo_custom_price']);
        }
    }

    /* =========================
       SETTINGS PAGE UI
    ========================== */
    public function settings_page(){
        if(isset($_POST['save_settings']) && check_admin_referer('devx_settings_save','dev_nonce')){
            update_option('devx_delivery',isset($_POST['delivery'])?'yes':'no');
            update_option('devx_pickup',isset($_POST['pickup'])?'yes':'no');
            if(isset($_POST['radio_color'])){
                update_option('devx_radio_color', sanitize_hex_color($_POST['radio_color']));
            }
        }
        ?>
        <div class="wrap">
            <h1>🍔 Food System Settings</h1>
            <div class="devx-admin-card">
                <form method="post">
                    <?php wp_nonce_field('devx_settings_save','dev_nonce'); ?>
                    <h3>Order Options</h3>
                    <input type="checkbox" name="delivery" <?php checked(get_option('devx_delivery'),'yes');?>> Enable Delivery<br>
                    <input type="checkbox" name="pickup" <?php checked(get_option('devx_pickup'),'yes');?>> Enable Pickup<br><br>
                    <button class="button button-primary" name="save_settings">Save Settings</button>
                </form>
            </div>
        </div>
        <?php
    }

    public function checkout_order_type(){
        $delivery = get_option('devx_delivery');
        $pickup   = get_option('devx_pickup');
        if($delivery !== 'yes' && $pickup !== 'yes') return;
        echo '<div class="devx-checkout-switch"><h3>Select Order Type</h3>
              <label><input type="radio" name="order_type" value="delivery" checked> Delivery</label>
              <label><input type="radio" name="order_type" value="pickup"> Pickup</label></div>';
    }

    public function save_order_meta($order){
        if(isset($_POST['order_type'])){
            $order->update_meta_data('Order Type', sanitize_text_field($_POST['order_type']));
        }
    }

    public function custom_checkout_fields($fields){
        if(isset($_POST['order_type']) && $_POST['order_type'] === 'pickup'){
            unset($fields['billing']['billing_address_1']);
            unset($fields['billing']['billing_postcode']);
        }
        return $fields;
    }

    public function admin_order_view($order){
        echo '<p><strong>Order Type:</strong> '.esc_html($order->get_meta('Order Type')).'</p>';
    }

    public function enqueue_front_scripts(){
        wp_enqueue_script('jquery');
        wp_localize_script('jquery','zoofoo_ajax',['ajax_url'=>admin_url('admin-ajax.php')]);
        wp_add_inline_style('woocommerce-inline', ".zoofoo-stats-bar{ border-left: 5px solid #CCFF00; }");
        wp_add_inline_script('jquery', '
            jQuery(function($){
                function updatePrice(){
                    var price = $(".zoofoo-size-radio:checked").data("price");
                    if(!price) return;
                    $(".zoofoo-size-hidden").val(price);
                    $.post(zoofoo_ajax.ajax_url,{action:"zoofoo_format_price", price:price}, function(res){
                        if(res.success){ $(".price").html(res.data); }
                    });
                }
                $(document).on("change", ".zoofoo-size-radio", updatePrice);
                updatePrice();
            });
        ');
    }

    public function register_rest_routes(){
        register_rest_route('zoofoo/v1','/product/(?P<id>\d+)',[
            'methods'=>'GET',
            'callback'=>[$this,'rest_product_data'],
            'permission_callback'=>'__return_true'
        ]);
    }

    public function rest_product_data($request){
        $product = wc_get_product($request['id']);
        return $product ? ['id'=>$product->get_id(), 'name'=>$product->get_name(), 'price'=>$product->get_price()] : new WP_Error('no_prod');
    }

    public function admin_styles(){
        wp_add_inline_style('wp-admin', '.devx-admin-card{ background:#fff; padding:20px; }');
    }

    public function ajax_format_price(){
        if(isset($_POST['price'])) wp_send_json_success(wc_price($_POST['price']));
        wp_send_json_error();
    }
}

new Zoofoo_Food_Core();