<?php
/**
 * Plugin Name:       Qadri Partial COD – Advance Payment for WooCommerce
 * Plugin URI:        https://qadrimarket.com/
 * Description:       Let customers pay an advance online and the rest as Cash on Delivery. The final WooCommerce order becomes a standard COD order for the balance, so any courier API or shipping plugin collects only the remaining amount.
 * Version:           1.1.0
 * Author:            Qadri Market
 * Author URI:        https://qadrimarket.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       qadri-partial-cod
 * Domain Path:       /languages
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package Qadri_Partial_COD
 */

defined( 'ABSPATH' ) || exit;

define( 'QPP_VERSION', '1.1.0' );
define( 'QPP_FILE', __FILE__ );
define( 'QPP_DIR', plugin_dir_path( __FILE__ ) );
define( 'QPP_URL', plugin_dir_url( __FILE__ ) );
define( 'QPP_OPTION', 'qpp_settings' );

/**
 * Declare compatibility with WooCommerce features.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', QPP_FILE, true );
			// The checkout option is built for the classic checkout shortcode.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', QPP_FILE, false );
		}
	}
);

/**
 * Activation: seed defaults, schedule cleanup.
 */
register_activation_hook(
	QPP_FILE,
	static function () {
		if ( ! class_exists( 'QPP_Settings' ) ) {
			require_once QPP_DIR . 'includes/class-qpp-settings.php';
		}
		if ( ! get_option( QPP_OPTION ) ) {
			add_option( QPP_OPTION, QPP_Settings::defaults() );
		}
		if ( ! wp_next_scheduled( 'qpp_cleanup_unpaid_orders' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'qpp_cleanup_unpaid_orders' );
		}
	}
);

/**
 * Deactivation: clear scheduled cleanup.
 */
register_deactivation_hook(
	QPP_FILE,
	static function () {
		wp_clear_scheduled_hook( 'qpp_cleanup_unpaid_orders' );
	}
);

/**
 * Bootstrap.
 */
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>';
					echo esc_html__( 'Qadri Partial COD requires WooCommerce to be installed and active.', 'qadri-partial-cod' );
					echo '</p></div>';
				}
			);
			return;
		}

		require_once QPP_DIR . 'includes/class-qpp-settings.php';
		require_once QPP_DIR . 'includes/class-qpp-product-fields.php';
		require_once QPP_DIR . 'includes/class-qpp-cart.php';
		require_once QPP_DIR . 'includes/class-qpp-checkout.php';
		require_once QPP_DIR . 'includes/class-qpp-order.php';
		require_once QPP_DIR . 'includes/class-qpp-emails.php';
		require_once QPP_DIR . 'includes/class-qpp-admin.php';
		require_once QPP_DIR . 'includes/class-qpp-report.php';
		require_once QPP_DIR . 'includes/class-qpp-sandbox-gateway.php';
		require_once QPP_DIR . 'includes/class-qpp-shipping.php';

		QPP_Plugin::instance();
	},
	20
);

/**
 * Main plugin container.
 */
final class QPP_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var QPP_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get instance.
	 *
	 * @return QPP_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		QPP_Settings::init();
		QPP_Product_Fields::init();
		QPP_Cart::init();
		QPP_Checkout::init();
		QPP_Order::init();
		QPP_Emails::init();
		QPP_Admin::init();
		QPP_Report::init();
		QPP_Sandbox_Gateway::init();
		QPP_Shipping::init();

		add_action( 'qpp_cleanup_unpaid_orders', array( 'QPP_Order', 'cleanup_unpaid_partial_orders' ) );
	}
}
