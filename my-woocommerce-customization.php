<?php
/**
 * Plugin Name: Ismail WooCommerce Customizations
 * Description: WooCommerce হুকস প্র্যাকটিস করার জন্য কাস্টম প্লাগইন।
 * Version: 1.0
 * Author: Md Ismail Hossain
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // সরাসরি ফাইল ওপেন করা বন্ধ করা হলো
}

add_action( 'woocommerce_after_checkout_billing_form', 'ismail_add_gift_message_field' );

function ismail_add_gift_message_field( $checkout ) {
    echo '<div id="ismail_gift_message_field"><h3>' . __('উপহারের বার্তা (Gift Message)') . '</h3>';

    woocommerce_form_field( 'gift_message_text', array(
        'type'          => 'textarea',
        'class'         => array('my-field-class form-row-wide'),
        'label'         => __('আপনার প্রিয়জনের জন্য কিছু লিখুন'),
        'placeholder'   => __('এখানে আপনার বার্তা লিখুন...'),
        'required'      => true, // আমরা এটি বাধ্যতামূলক করছি
    ), $checkout->get_value( 'gift_message_text' ));

    echo '</div>';
}

add_action( 'woocommerce_checkout_process', 'ismail_gift_message_field_process' );

function ismail_gift_message_field_process() {
    // চেক করা হচ্ছে ফিল্ডটি খালি কি না
    if ( ! $_POST['gift_message_text'] ) {
        wc_add_notice( __( 'দয়া করে উপহারের বার্তাটি লিখুন।' ), 'error' );
    }
}

add_action( 'woocommerce_checkout_update_order_meta', 'ismail_save_gift_message_field_meta' );

function ismail_save_gift_message_field_meta( $order_id ) {
    if ( ! empty( $_POST['gift_message_text'] ) ) {
        update_post_meta( $order_id, '_gift_message_text', sanitize_text_field( $_POST['gift_message_text'] ) );
    }
}

add_action( 'woocommerce_admin_order_data_after_billing_address', 'ismail_display_gift_message_in_admin', 10, 1 );

function ismail_display_gift_message_in_admin( $order ){
    $gift_message = get_post_meta( $order->get_id(), '_gift_message_text', true );
    if ( ! empty( $gift_message ) ) {
        echo '<p><strong>' . __( 'উপহারের বার্তা' ) . ':</strong> ' . $gift_message . '</p>';
    }
}

/**
 * কার্টে আইটেম সংখ্যার ওপর ভিত্তি করে অতিরিক্ত ফি যোগ করা
 */
add_action( 'woocommerce_cart_calculate_fees', 'ismail_add_extra_handling_fee' );

function ismail_add_extra_handling_fee() {
    
    // ১. চেক করা হচ্ছে আমরা অ্যাডমিন প্যানেলে আছি কি না (অ্যাডমিনে ফি যোগ হবে না)
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
        return;
    }

    // ২. কার্টে মোট কয়টি আইটেম আছে তা বের করা
    $cart_count = WC()->cart->get_cart_contents_count();

    // ৩. লজিক: যদি আইটেম ৫টির বেশি হয়
    if ( $cart_count > 5 ) {
        $fee_amount = 50; // ফি এর পরিমাণ
        
        // ৪. ফি যোগ করা (নাম, টাকার পরিমাণ, ট্যাক্সেবল কি না, ট্যাক্স ক্লাস)
        WC()->cart->add_fee( __( 'Handling Fee (৫টির বেশি প্রোডাক্টের জন্য)', 'woocommerce' ), $fee_amount, false );
    }
}

add_action('wp_head', 'ismail_custom_cart_button_css');

function ismail_custom_cart_button_css() {
    echo '<style>
        .single_add_to_cart_button, .add_to_cart_button {
            background-color: #ffcc00 !important;
            color: #000 !important;
            border-radius: 30px !important;
            padding: 10px 25px !important;
            border: none !important;
        }
        .single_add_to_cart_button:hover, .add_to_cart_button:hover {
            background-color: #ffd633 !important;
        }
    </style>';
}

add_action( 'admin_menu', 'ismail_bulk_price_menu' );

function ismail_bulk_price_menu() {
    add_menu_page(
        'Bulk Price Updater',      // পেজ টাইটেল
        'Bulk Price Update',       // মেনু টাইটেল
        'manage_options',          // পারমিশন
        'bulk-price-updater',      // স্লাগ
        'ismail_bulk_price_page',  // যে ফাংশনটি পেজ দেখাবে
        'dashicons-tag',           // আইকন
        25                         // পজিশন
    );
}

function ismail_bulk_price_page() {
    ?>
    <div class="wrap">
        <h1>Bulk Product Price Updater</h1>
        <form method="post" action="">
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="price_percentage">মূল্য পরিবর্তনের হার (%)</label></th>
                    <td>
                        <input name="price_percentage" type="number" id="price_percentage" placeholder="উদা: 10 বা -10" class="regular-text" required>
                        <p class="description">পজিটিভ (+) দিলে বাড়বে, নেগেটিভ (-) দিলে কমবে।</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('সব প্রোডাক্টের দাম আপডেট করুন', 'primary', 'update_prices'); ?>
        </form>
    </div>
    <?php
    
    // ডাটা প্রসেস করার ফাংশন কল করা
    if ( isset( $_POST['update_prices'] ) ) {
        ismail_process_bulk_price_update();
    }
}


function ismail_process_bulk_price_update() {
    // ১. সিকিউরিটি চেক (ঐচ্ছিক কিন্তু ভালো)
    if ( ! current_user_can( 'manage_options' ) ) return;

    $percentage = floatval( $_POST['price_percentage'] );
    if ( $percentage == 0 ) return;

    // ২. সব সিম্পল প্রোডাক্ট খুঁজে বের করা
    $args = array(
        'limit' => -1, // সব প্রোডাক্ট নিবে
        'status' => 'publish',
        'type' => 'simple', // আপনি চাইলে ভ্যারিয়েবল প্রোডাক্টও নিতে পারেন
    );
    $products = wc_get_products( $args );

    $count = 0;

    // ৩. লুপ চালিয়ে দাম আপডেট করা
    foreach ( $products as $product ) {
        $old_price = $product->get_regular_price();
        
        if ( ! empty( $old_price ) ) {
            // নতুন দাম ক্যালকুলেশন
            $new_price = $old_price + ($old_price * ($percentage / 100));
            
            // নতুন দাম সেট করা এবং সেভ করা
            $product->set_regular_price( $new_price );
            $product->save();
            $count++;
        }
    }

    echo "<div class='updated'><p>সফলভাবে $count টি প্রোডাক্টের দাম আপডেট করা হয়েছে!</p></div>";
}


// এই লাইনটি পরিবর্তন করে নিচেরটি দিন
add_action( 'woocommerce_after_checkout_billing_form', 'ismail_location_selector_field' );

function ismail_location_selector_field( $checkout ) {
    // এখানে আপনার আগের কোডটি থাকবে
    echo '<div id="ismail_location_selector" style="margin-top:20px;"><h3>' . __('ডেলিভারি লোকেশন') . '</h3>';

    woocommerce_form_field( 'delivery_location', array(
        'type'          => 'select',
        'class'         => array('form-row-wide'),
        'label'         => __('আপনার এলাকা নির্বাচন করুন'),
        'required'      => true,
        'options'       => array(
            ''         => __('একটি এলাকা বেছে নিন'), // ডিফল্ট খালি রাখা ভালো
            'dhaka'    => __('ঢাকার ভেতরে (৭০ টাকা)'),
            'outside'  => __('ঢাকার বাইরে (১৫০ টাকা)'),
        ),
    ), $checkout->get_value( 'delivery_location' ));

    echo '</div>';
}

add_action( 'wp_footer', 'ismail_checkout_refresh_script' );

function ismail_checkout_refresh_script() {
    if ( is_checkout() ) {
        ?>
        <script type="text/javascript">
            jQuery(function($){
                $(document.body).on('change', 'select[name="delivery_location"]', function(){
                    // যখন ড্রপডাউন চেঞ্জ হবে, কুইক আপডেট ট্রিগার করবে
                    $('body').trigger('update_checkout');
                });
            });
        </script>
        <?php
    }
}


add_action( 'woocommerce_cart_calculate_fees', 'ismail_apply_smart_delivery_charge' );

function ismail_apply_smart_delivery_charge() {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;

    // চেকআউট পেজ থেকে ডাটা নেওয়া
    $location = isset( $_POST['post_data'] ) ? array() : '';
    if ( isset( $_POST['post_data'] ) ) {
        parse_str( $_POST['post_data'], $post_data );
        $location = $post_data['delivery_location'];
    }

    // লজিক সেট করা
    if ( $location == 'dhaka' ) {
        WC()->cart->add_fee( __('ডেলিভারি চার্জ (ঢাকা)'), 70 );
    } elseif ( $location == 'outside' ) {
        WC()->cart->add_fee( __('ডেলিভারি চার্জ (ঢাকার বাইরে)'), 150 );
    }
}