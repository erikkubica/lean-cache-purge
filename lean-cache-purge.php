<?php
/**
 * Plugin Name:       Lean Cache Purge
 * Plugin URI:        https://github.com/erikkubica/lean-cache-purge
 * Description:       Purges the nginx FastCGI page cache when content changes. No nags, no bloat.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Erik Kubica NetLime
 * Author URI:        https://erik-kubica.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lean-cache-purge
 * Domain Path:       /languages
 *
 * @package LeanCachePurge
 */

defined( 'ABSPATH' ) || exit;

define( 'LEAN_CACHE_PURGE_VERSION', '1.1.0' );

require_once __DIR__ . '/includes/class-cache.php';
require_once __DIR__ . '/includes/class-triggers.php';
require_once __DIR__ . '/includes/class-admin.php';

LeanCachePurge\Triggers::init();
LeanCachePurge\Admin::init();
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'LeanCachePurge\Admin', 'action_links' ) );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/includes/class-cli.php';
	WP_CLI::add_command( 'lean-cache', 'LeanCachePurge\CLI' );
}

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
