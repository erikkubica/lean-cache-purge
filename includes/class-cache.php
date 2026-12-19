<?php
/**
 * Configuration and cache file operations.
 *
 * @package LeanCachePurge
 */

namespace LeanCachePurge;

defined( 'ABSPATH' ) || exit;

/**
 * Maps URLs to nginx cache files and deletes them.
 */
class Cache {

	const OPTION = 'lean_cache_purge_settings';

	/**
	 * Settings that can come from a constant, the settings screen or a default.
	 *
	 * @return array Setting name => default value.
	 */
	public static function defaults() {
		return array(
			'path'     => self::detect_path(),
			'levels'   => '1:2',
			'key'      => '$scheme$request_method$host$request_uri',
			'variants' => array(),
			'all_only' => false,
			'max_urls' => 50,
		);
	}

	/**
	 * Constant that overrides a setting, e.g. LEAN_CACHE_PURGE_PATH.
	 *
	 * @param string $name Setting name.
	 * @return string
	 */
	public static function constant_name( $name ) {
		return 'LEAN_CACHE_PURGE_' . strtoupper( $name );
	}

	/**
	 * Effective value of a setting: constant, then saved option, then default; filtered.
	 *
	 * @param string $name Setting name.
	 * @return mixed
	 */
	public static function get( $name ) {
		$defaults = self::defaults();
		$saved    = (array) get_option( self::OPTION, array() );
		$value    = isset( $saved[ $name ] ) && '' !== $saved[ $name ] ? $saved[ $name ] : $defaults[ $name ];
		if ( defined( self::constant_name( $name ) ) ) {
			$value = constant( self::constant_name( $name ) );
		}
		if ( 'variants' === $name ) {
			$value = is_array( $value ) ? $value : preg_split( '/\r?\n/', (string) $value );
		}

		/**
		 * Filters a setting: lean_cache_purge_path, _levels, _key, _variants, _all_only, _max_urls.
		 *
		 * @param mixed $value Effective value.
		 */
		$value = apply_filters( "lean_cache_purge_{$name}", $value );

		if ( 'variants' === $name ) {
			return array_values( array_unique( array_merge( array( '' ), array_map( 'strval', (array) $value ) ) ) );
		}
		return $value;
	}

	/**
	 * First existing common cache location, or the most common default.
	 *
	 * @return string
	 */
	private static function detect_path() {
		$candidates = array( '/var/cache/nginx/fastcgi', '/var/run/nginx-cache', '/var/cache/nginx-cache' );
		if ( defined( 'RT_WP_NGINX_HELPER_CACHE_PATH' ) ) {
			array_unshift( $candidates, RT_WP_NGINX_HELPER_CACHE_PATH );
		}
		foreach ( $candidates as $candidate ) {
			if ( @is_dir( $candidate ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
				return untrailingslashit( $candidate );
			}
		}
		return $candidates[0];
	}

	/**
	 * Resolved cache directory, or null when it is missing or unsafe.
	 *
	 * @return string|null
	 */
	public static function dir() {
		$dir = @realpath( (string) self::get( 'path' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
		if ( ! $dir || ! is_dir( $dir ) || strlen( $dir ) < 5 ) {
			return null;
		}
		foreach ( array( ABSPATH, WP_CONTENT_DIR, get_temp_dir() ) as $protected ) {
			if ( realpath( $protected ) === $dir ) {
				return null;
			}
		}
		return $dir;
	}

	/**
	 * Scheme + host bases a URL is cached under (e.g. http and https behind a proxy).
	 *
	 * @param string $url URL.
	 * @return string[] Bases like "https://example.com".
	 */
	public static function bases( $url ) {
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url() );
		$own   = $parts['scheme'] . '://' . $parts['host'];
		if ( $parts['host'] !== $home['host'] ) {
			return array( $own );
		}

		/**
		 * Filters the scheme://host bases site URLs are purged for.
		 *
		 * @param string[] $bases Default: the home URL's scheme and host.
		 */
		$bases = (array) apply_filters( 'lean_cache_purge_bases', array( $home['scheme'] . '://' . $home['host'] ) );
		return array_unique( array_merge( array( $own ), $bases ) );
	}

	/**
	 * Cache file paths for a URL, across bases, methods and key variants.
	 *
	 * @param string $url Absolute URL.
	 * @return string[]
	 */
	public static function files_for_url( $url ) {
		$dir   = self::dir();
		$parts = wp_parse_url( $url );
		if ( ! $dir || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return array();
		}
		$uri   = ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		$files = array();

		/**
		 * Filters the request methods whose cache entries are purged.
		 *
		 * @param string[] $methods Default GET and HEAD.
		 */
		$methods = (array) apply_filters( 'lean_cache_purge_methods', array( 'GET', 'HEAD' ) );
		foreach ( self::bases( $url ) as $base ) {
			$b = wp_parse_url( $base );
			foreach ( $methods as $method ) {
				$key = strtr(
					(string) self::get( 'key' ),
					array(
						'$request_method' => $method,
						'$request_uri'    => $uri,
						'$http_host'      => $b['host'] . ( isset( $b['port'] ) ? ':' . $b['port'] : '' ),
						'$scheme'         => $b['scheme'],
						'$host'           => $b['host'],
						'$uri'            => isset( $parts['path'] ) ? $parts['path'] : '/',
					)
				);
				foreach ( self::get( 'variants' ) as $variant ) {
					$files[] = $dir . '/' . self::hash_path( md5( $key . $variant ) );
				}
			}
		}
		return array_unique( $files );
	}

	/**
	 * Relative file path for a key hash according to the levels setting.
	 *
	 * @param string $hash MD5 hash.
	 * @return string
	 */
	private static function hash_path( $hash ) {
		$path = '';
		$pos  = 32;
		foreach ( explode( ':', (string) self::get( 'levels' ) ) as $len ) {
			$len   = max( 1, min( 2, (int) $len ) );
			$pos  -= $len;
			$path .= substr( $hash, $pos, $len ) . '/';
		}
		return $path . $hash;
	}

	/**
	 * Deletes the cached copies of the given URLs.
	 *
	 * @param string[] $urls URLs.
	 * @return int Number of files deleted.
	 */
	public static function purge_urls( $urls ) {
		$urls    = array_values( array_unique( array_filter( array_map( 'esc_url_raw', (array) $urls ) ) ) );
		$deleted = 0;
		$dir     = self::dir();
		foreach ( $urls as $url ) {
			foreach ( self::files_for_url( $url ) as $file ) {
				if ( is_file( $file ) && ! is_link( $file ) && 0 === strpos( (string) realpath( $file ), $dir . '/' ) && @unlink( $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- races with nginx are harmless.
					++$deleted;
				}
			}
		}
		self::done( 'urls', $urls, $deleted );
		return $deleted;
	}

	/**
	 * Deletes every file inside the cache directory (never the directory itself).
	 *
	 * @return int Number of files deleted.
	 */
	public static function purge_all() {
		$deleted = 0;
		foreach ( self::walk() as $item ) {
			if ( $item->isLink() ) {
				continue;
			}
			if ( $item->isDir() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- may be non-empty.
			} elseif ( @unlink( $item->getPathname() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- races with nginx are harmless.
				++$deleted;
			}
		}
		self::done( 'all', array(), $deleted );
		return $deleted;
	}

	/**
	 * Number of cached files and their total size.
	 *
	 * @return array{files:int,bytes:int}
	 */
	public static function stats() {
		$stats = array(
			'files' => 0,
			'bytes' => 0,
		);
		foreach ( self::walk() as $item ) {
			if ( $item->isFile() && ! $item->isLink() ) {
				++$stats['files'];
				$stats['bytes'] += $item->getSize();
			}
		}
		return $stats;
	}

	/**
	 * Iterates the cache directory children-first without following symlinks.
	 *
	 * @return \Iterator
	 */
	private static function walk() {
		$dir = self::dir();
		if ( ! $dir ) {
			return new \ArrayIterator( array() );
		}
		return new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST,
			\RecursiveIteratorIterator::CATCH_GET_CHILD
		);
	}

	/**
	 * Records the purge and fires the public action.
	 *
	 * @param string   $type    "all" or "urls".
	 * @param string[] $urls    Purged URLs.
	 * @param int      $deleted Files deleted.
	 */
	private static function done( $type, $urls, $deleted ) {
		update_option(
			'lean_cache_purge_last',
			array(
				'time'  => time(),
				'type'  => $type,
				'count' => count( $urls ),
				'files' => $deleted,
			),
			false
		);

		/**
		 * Fires after a purge.
		 *
		 * @param string   $type    "all" or "urls".
		 * @param string[] $urls    Purged URLs (empty for "all").
		 * @param int      $deleted Number of cache files deleted.
		 */
		do_action( 'lean_cache_purge_purged', $type, $urls, $deleted );
	}
}
