<?php
/**
 * Removes the plugin's options.
 *
 * @package LeanCachePurge
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'lean_cache_purge_settings' );
delete_option( 'lean_cache_purge_last' );
