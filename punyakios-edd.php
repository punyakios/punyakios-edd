<?php
/**
 * Plugin Name: PunyaKios Gateway for Easy Digital Downloads
 * Plugin URI: https://punyakios.web.id
 * Description: Terima pembayaran QRIS PunyaKios di toko EDD Anda.
 * Version: 1.0.0
 * Author: PunyaKios Team
 * License: MIT
 */

if (!defined('ABSPATH')) exit;

// Register Gateway
add_filter('edd_payment_gateways', 'punyakios_edd_register_gateway');
function punyakios_edd_register_gateway($gateways) {
    $gateways['punyakios'] = array(
        'admin_label'    => 'PunyaKios (QRIS)',
        'checkout_label' => 'QRIS (PunyaKios)',
        'icon'           => plugin_dir_url(__FILE__) . 'assets/logo.png'
    );
    return $gateways;
}

// Process Payment
add_action('edd_gateway_punyakios', 'punyakios_edd_process_payment');
function punyakios_edd_process_payment($purchase_data) {
    require_once plugin_dir_path(__FILE__) . 'includes/PunyaKios.php';
    
    $api_key = edd_get_option('punyakios_api_key');
    $sdk = new \PunyaKios\PunyaKios($api_key);

    $payment_data = array(
        'price'         => $purchase_data['price'],
        'date'          => $purchase_data['date'],
        'user_email'    => $purchase_data['user_email'],
        'purchase_key'  => $purchase_data['purchase_key'],
        'currency'      => edd_get_currency(),
        'downloads'     => $purchase_data['downloads'],
        'cart_details'  => $purchase_data['cart_details'],
        'status'        => 'pending'
    );

    $payment_id = edd_insert_payment($payment_data);

    try {
        $response = $sdk->createPaymentRequest([
            'external_id' => (string)$payment_id,
            'amount' => (int)$purchase_data['price'],
            'description' => 'EDD Purchase #' . $payment_id,
            'callback_url' => add_query_arg('edd-listener', 'PunyaKios', home_url('/'))
        ]);

        if ($response['status_code'] === 200) {
            wp_redirect($response['data']['data']['checkout_url']);
            exit;
        } else {
            edd_set_error('punyakios_error', 'PunyaKios API Error: ' . $response['data']['message']);
            edd_send_back_to_checkout('?payment-mode=punyakios');
        }
    } catch (Exception $e) {
        edd_set_error('punyakios_sys_error', 'System Error: ' . $e->getMessage());
        edd_send_back_to_checkout('?payment-mode=punyakios');
    }
}

// Settings
add_filter('edd_settings_gateways', 'punyakios_edd_add_settings');
function punyakios_edd_add_settings($settings) {
    $punyakios_settings = array(
        array(
            'id'   => 'punyakios_settings',
            'name' => '<strong>PunyaKios Settings</strong>',
            'type' => 'header'
        ),
        array(
            'id'   => 'punyakios_api_key',
            'name' => 'API Key Merchant',
            'desc' => 'Dapatkan API Key di Dashboard PunyaKios.',
            'type' => 'text',
            'size' => 'regular'
        )
    );
    return array_merge($settings, $punyakios_settings);
}

// Listener for Callback
add_action('edd_verify_webhook_punyakios', 'punyakios_edd_handle_callback');
function punyakios_edd_handle_callback() {
    require_once plugin_dir_path(__FILE__) . 'includes/PunyaKios.php';
    $data = \PunyaKios\PunyaKios::parseCallback();

    if ($data && $data['status'] === 'PAID') {
        $payment_id = $data['external_id'];
        edd_update_payment_status($payment_id, 'publish');
        edd_insert_payment_note($payment_id, 'Pembayaran lunas via PunyaKios QRIS.');
        status_header(200);
        exit('OK');
    }
    status_header(400);
    exit;
}

// Map custom listener to edd-listener action
add_action('edd_api_punyakios', 'punyakios_edd_handle_callback');
