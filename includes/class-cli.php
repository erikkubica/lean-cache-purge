<?php
/**
 * WP-CLI commands.
 *
 * @package LeanCachePurge
 */

namespace LeanCachePurge;

defined( 'ABSPATH' ) || exit;

/**
 * Purges and inspects the nginx page cache.
 */
class CLI {

	/**
	 * Purges the whole cache or specific URLs.
	 *
	 * ## OPTIONS
	 *
	 * <what>
	 * : What to purge.
	 * ---
	 * options:
	 *   - all
	 *   - url
	 * ---
	 *
	 * [<url>...]
	 * : URLs to purge (with "url").
	 *
	 * ## EXAMPLES
	 *
	 *     wp lean-cache purge all
	 *     wp lean-cache purge url https://example.com/ https://example.com/shop/
	 *
	 * @param array $args Arguments.
	 */
	public function purge( $args ) {
		$what = array_shift( $args );
		if ( ! Cache::dir() ) {
			\WP_CLI::error( sprintf( 'Cache path %s not found.', Cache::get( 'path' ) ) );
		}
		if ( 'all' === $what ) {
			\WP_CLI::success( sprintf( 'Purged the entire cache (%d files).', Cache::purge_all() ) );
			return;
		}
		if ( ! $args ) {
			\WP_CLI::error( 'Pass at least one URL.' );
		}
		\WP_CLI::success( sprintf( 'Purged %d URL(s) (%d files).', count( $args ), Cache::purge_urls( $args ) ) );
	}

	/**
	 * Shows the effective configuration and cache size.
	 */
	public function status() {
		$stats = Cache::stats();
		$rows  = array(
			'path'     => Cache::get( 'path' ),
			'exists'   => Cache::dir() ? 'yes' : 'no',
			'writable' => Cache::dir() && wp_is_writable( Cache::dir() ) ? 'yes' : 'no',
			'files'    => $stats['files'],
			'size'     => size_format( $stats['bytes'] ),
			'levels'   => Cache::get( 'levels' ),
			'key'      => Cache::get( 'key' ),
			'variants' => count( Cache::get( 'variants' ) ),
			'all_only' => Cache::get( 'all_only' ) ? 'yes' : 'no',
			'max_urls' => Cache::get( 'max_urls' ),
			'hosts'    => implode( ', ', Cache::bases( home_url() ) ),
		);
		foreach ( $rows as $name => $value ) {
			\WP_CLI::log( str_pad( $name, 10 ) . ' ' . $value );
		}
	}
}
