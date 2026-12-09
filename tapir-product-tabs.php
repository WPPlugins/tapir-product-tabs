<?php
/**
 * Plugin Name:       TapirWP Product Tabs for WooCommerce
 * Description:       Add custom tabs to WooCommerce products, reuse saved tabs across products, and migrate from Custom Product Tabs (YIKES) in one click.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            TapirWP
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tapir-product-tabs
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

define( 'TAPIRTABS_VERSION', '0.1.0' );
define( 'TAPIRTABS_FILE', __FILE__ );
define( 'TAPIRTABS_DIR', plugin_dir_path( __FILE__ ) );
define( 'TAPIRTABS_URL', plugin_dir_url( __FILE__ ) );

require_once TAPIRTABS_DIR . 'includes/class-tapirtabs-tabs.php';
require_once TAPIRTABS_DIR . 'includes/class-tapirtabs-saved-tabs.php';
require_once TAPIRTABS_DIR . 'includes/class-tapirtabs-saved-tabs-rest-controller.php';
require_once TAPIRTABS_DIR . 'includes/class-tapirtabs-frontend.php';
require_once TAPIRTABS_DIR . 'includes/class-tapirtabs-admin.php';
require_once TAPIRTABS_DIR . 'includes/class-tapirtabs-importer.php';
require_once TAPIRTABS_DIR . 'includes/class-tapirtabs-csv.php';

// TapirWP Product Tabs only stores product meta and its own post type, so it is safe with HPOS.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TAPIRTABS_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		Tapirtabs_Saved_Tabs::init();
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		Tapirtabs_Frontend::init();
		Tapirtabs_Importer::init();
		Tapirtabs_Csv::init();
		if ( is_admin() ) {
			Tapirtabs_Admin::init();
		}
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'tapirtabs import-yikes', array( 'Tapirtabs_Importer', 'cli_import' ) );
}
