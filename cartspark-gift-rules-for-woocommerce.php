<?php
/**
 * Plugin Name:       CartSpark Gift Rules for WooCommerce
 * Description:       Automatically adds a free gift to the cart when the cart amount reaches a limit set by the store owner. Supports multiple gift tiers (e.g. ₹5,000 and ₹10,000), any gift product, and scheduled offers.
 * Version:           1.1.4
 * Author:            Mrunal Kulkarni
 * Author URI:        https://github.com/mrunalkulkarni0699
 * Plugin URI:        https://github.com/mrunalkulkarni0699/auto-free-gift
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * Text Domain: cartspark-gift-rules-for-woocommerce
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'CSGIFT_VERSION', '1.1.4' );
define( 'CSGIFT_FILE', __FILE__ );
define( 'CSGIFT_PATH', plugin_dir_path( __FILE__ ) );
define( 'CSGIFT_URL', plugin_dir_url( __FILE__ ) );

// Compatibility declarations will be added after dedicated HPOS and Blocks testing.

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'CartSpark Gift Rules needs WooCommerce to be installed and active.', 'cartspark-gift-rules-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}

		require_once CSGIFT_PATH . 'includes/class-csgift-settings.php';
		require_once CSGIFT_PATH . 'includes/class-csgift-cart.php';

		CSGIFT_Cart::instance();

		if ( is_admin() ) {
			require_once CSGIFT_PATH . 'includes/class-csgift-admin.php';
			CSGIFT_Admin::instance();
		}
	}
);
