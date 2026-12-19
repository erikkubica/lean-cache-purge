<?php
/**
 * Admin bar buttons, Tools screen, settings and Site Health.
 *
 * @package LeanCachePurge
 */

namespace LeanCachePurge;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Admin {

	const PAGE = 'lean-cache-purge';


	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'lean-cache-purge' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers hooks.
	 */
	public static function init() {
		$cls = __CLASS__;
		add_action( 'admin_bar_menu', array( $cls, 'admin_bar' ), 100 );
		add_action( 'admin_post_lean_cache_purge', array( $cls, 'handle_purge' ) );
		add_action( 'admin_menu', array( $cls, 'menu' ) );
		add_action( 'admin_init', array( $cls, 'register_settings' ) );
		add_action( 'admin_notices', array( $cls, 'notice' ) );
		add_filter( 'removable_query_args', array( $cls, 'removable_args' ) );
		add_filter( 'site_status_tests', array( $cls, 'site_health' ) );
	}

	/**
	 * Nonce'd purge link.
	 *
	 * @param string $url URL to purge; empty purges everything.
	 * @return string
	 */
	private static function purge_link( $url = '' ) {
		$args = array( 'action' => 'lean_cache_purge' );
		if ( $url ) {
			$args['url'] = rawurlencode( $url );
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'lean_cache_purge' );
	}

	/**
	 * Adds "Purge cache" and, on the front end, "Purge this page".
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$done = isset( $_GET['lean-cache-purged'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$bar->add_node(
			array(
				'id'    => 'lean-cache-purge',
				'title' => '<span class="ab-icon dashicons dashicons-' . ( $done ? 'yes' : 'update' ) . '" style="margin-top:2px"></span><span class="ab-label">' . esc_html( $done ? __( 'Cache purged', 'lean-cache-purge' ) : __( 'Purge cache', 'lean-cache-purge' ) ) . '</span>',
				'href'  => self::purge_link(),
				'meta'  => array( 'title' => __( 'Purge the entire page cache', 'lean-cache-purge' ) ),
			)
		);
		if ( ! is_admin() ) {
			$bar->add_node(
				array(
					'parent' => 'lean-cache-purge',
					'id'     => 'lean-cache-purge-page',
					'title'  => esc_html__( 'Purge this page', 'lean-cache-purge' ),
					'href'   => self::purge_link( self::current_url() ),
				)
			);
		}
	}

	/**
	 * The current front-end URL, on the site's own scheme and host.
	 *
	 * @return string
	 */
	private static function current_url() {
		$home = wp_parse_url( home_url() );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw.
		$base = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return remove_query_arg( 'lean-cache-purged', $base . $uri );
	}

	/**
	 * Handles purge requests from the admin bar and the Tools screen.
	 */
	public static function handle_purge() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'lean-cache-purge' ), 403 );
		}
		check_admin_referer( 'lean_cache_purge' );
		$url = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- esc_url_raw.
		if ( $url ) {
			Cache::purge_urls( array( $url ) );
			$back = $url;
		} else {
			Cache::purge_all();
			$back = wp_get_referer() ? wp_get_referer() : admin_url( 'tools.php?page=' . self::PAGE );
		}
		wp_safe_redirect( add_query_arg( 'lean-cache-purged', $url ? 'url' : 'all', $back ) );
		exit;
	}

	/**
	 * Success notice after a purge from wp-admin.
	 */
	public static function notice() {
		if ( isset( $_GET['lean-cache-purged'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Page cache purged.', 'lean-cache-purge' ) . '</p></div>';
		}
	}

	/**
	 * Strips the notice flag from the address bar.
	 *
	 * @param string[] $args Query args.
	 * @return string[]
	 */
	public static function removable_args( $args ) {
		$args[] = 'lean-cache-purged';
		return $args;
	}

	/**
	 * Adds Tools › Page cache.
	 */
	public static function menu() {
		add_management_page( __( 'Page cache', 'lean-cache-purge' ), __( 'Page cache', 'lean-cache-purge' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Settings fields shown on the Tools screen.
	 *
	 * @return array Name => array( label, description ).
	 */
	private static function fields() {
		return array(
			'path'     => array( __( 'Cache path', 'lean-cache-purge' ), __( 'Directory from nginx fastcgi_cache_path.', 'lean-cache-purge' ) ),
			'levels'   => array( __( 'Levels', 'lean-cache-purge' ), __( 'The levels= value from fastcgi_cache_path, e.g. 1:2.', 'lean-cache-purge' ) ),
			'key'      => array( __( 'Cache key', 'lean-cache-purge' ), __( 'Supports $scheme, $request_method, $host, $http_host, $request_uri and $uri.', 'lean-cache-purge' ) ),
			'variants' => array( __( 'Key variants', 'lean-cache-purge' ), __( 'Optional suffixes appended to the key, one per line, for keys that include cookies. The key without suffix is always purged.', 'lean-cache-purge' ) ),
			'all_only' => array( __( 'Purge mode', 'lean-cache-purge' ), __( 'Always purge the entire cache instead of single URLs', 'lean-cache-purge' ) ),
		);
	}

	/**
	 * Registers the settings option.
	 */
	public static function register_settings() {
		register_setting(
			self::PAGE,
			Cache::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitizes the settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$path  = isset( $input['path'] ) ? untrailingslashit( sanitize_text_field( $input['path'] ) ) : '';
		$lvl   = isset( $input['levels'] ) ? sanitize_text_field( $input['levels'] ) : '';
		$vars  = isset( $input['variants'] ) ? preg_split( '/\r?\n/', (string) $input['variants'] ) : array();
		return array(
			'path'     => ( '' !== $path && 0 === strpos( $path, '/' ) && false === strpos( $path, '..' ) ) ? $path : '',
			'levels'   => preg_match( '/^[12](:[12]){0,2}$/', $lvl ) ? $lvl : '',
			'key'      => isset( $input['key'] ) ? sanitize_text_field( $input['key'] ) : '',
			'variants' => implode( "\n", array_filter( array_map( 'sanitize_text_field', $vars ), 'strlen' ) ),
			'all_only' => ! empty( $input['all_only'] ),
		);
	}

	/**
	 * Renders Tools › Page cache.
	 */
	public static function render() {
		$dir   = Cache::dir();
		$stats = Cache::stats();
		$last  = get_option( 'lean_cache_purge_last' );
		$saved = (array) get_option( Cache::OPTION, array() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Page cache', 'lean-cache-purge' ); ?></h1>
			<?php
			$tab = isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ? 'settings' : 'status'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
			echo '<nav class="nav-tab-wrapper wp-clearfix">';
			foreach ( array(
				'status'   => __( 'Status', 'lean-cache-purge' ),
				'settings' => __( 'Settings', 'lean-cache-purge' ),
			) as $slug => $label ) {
				$url = admin_url( 'tools.php?page=' . self::PAGE . ( 'settings' === $slug ? '&tab=settings' : '' ) );
				printf( '<a href="%s" class="nav-tab%s"%s>%s</a>', esc_url( $url ), $tab === $slug ? ' nav-tab-active' : '', $tab === $slug ? ' aria-current="page"' : '', esc_html( $label ) );
			}
			echo '</nav>';
			if ( 'status' === $tab ) :
				?>
			<table class="widefat striped" style="max-width:50em;margin:1em 0">
				<tbody>
					<tr><th><?php esc_html_e( 'Status', 'lean-cache-purge' ); ?></th><td>
						<?php
						if ( ! $dir ) {
							echo '<span class="dashicons dashicons-warning"></span> ' . esc_html__( 'Cache path not found. Purging is disabled.', 'lean-cache-purge' );
						} elseif ( ! wp_is_writable( $dir ) ) {
							echo '<span class="dashicons dashicons-warning"></span> ' . esc_html__( 'Cache path is not writable by PHP.', 'lean-cache-purge' );
						} else {
							echo '<span class="dashicons dashicons-yes"></span> ' . esc_html__( 'Ready', 'lean-cache-purge' );
						}
						?>
					</td></tr>
					<tr><th><?php esc_html_e( 'Cached files', 'lean-cache-purge' ); ?></th><td><?php echo esc_html( number_format_i18n( $stats['files'] ) . ' (' . size_format( $stats['bytes'] ) . ')' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Last purge', 'lean-cache-purge' ); ?></th><td>
						<?php
						if ( is_array( $last ) ) {
							/* translators: 1: date and time, 2: number of URLs or "entire cache", 3: number of files deleted */
							printf( esc_html__( '%1$s: %2$s, %3$d files deleted', 'lean-cache-purge' ), esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last['time'] ) ), 'all' === $last['type'] ? esc_html__( 'entire cache', 'lean-cache-purge' ) : esc_html( sprintf( /* translators: %d: number of URLs */ _n( '%d URL', '%d URLs', $last['count'], 'lean-cache-purge' ), $last['count'] ) ), (int) $last['files'] );
						} else {
							echo '&mdash;';
						}
						?>
					</td></tr>
					<tr><th><?php esc_html_e( 'Purged hosts', 'lean-cache-purge' ); ?></th><td><code><?php echo esc_html( implode( ', ', Cache::bases( home_url() ) ) ); ?></code></td></tr>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="lean_cache_purge" />
				<?php wp_nonce_field( 'lean_cache_purge' ); ?>
				<?php submit_button( __( 'Purge entire cache', 'lean-cache-purge' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php else : ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<?php
					foreach ( self::fields() as $name => $field ) {
						$locked = defined( Cache::constant_name( $name ) );
						$value  = $locked ? Cache::get( $name ) : ( isset( $saved[ $name ] ) ? $saved[ $name ] : '' );
						$id     = 'lean-cache-purge-' . $name;
						$attr   = 'id="' . esc_attr( $id ) . '" name="' . esc_attr( Cache::OPTION . '[' . $name . ']' ) . '"' . ( $locked ? ' disabled' : '' );
						echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $field[0] ) . '</label></th><td>';
						if ( 'all_only' === $name ) {
							echo '<label><input type="checkbox" value="1" ' . $attr . checked( (bool) $value, true, false ) . ' /> ' . esc_html( $field[1] ) . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
						} elseif ( 'variants' === $name ) {
							$value = is_array( $value ) ? implode( "\n", array_filter( $value, 'strlen' ) ) : $value;
							echo '<textarea rows="3" cols="50" class="regular-text code" ' . $attr . '>' . esc_textarea( $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
						} else {
							$default = Cache::defaults()[ $name ];
							echo '<input type="text" class="regular-text code" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $default ) . '" ' . $attr . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
						}
						if ( 'all_only' !== $name ) {
							echo '<p class="description">' . esc_html( $field[1] ) . '</p>';
						}
						if ( $locked ) {
							/* translators: %s: constant name */
							echo '<p class="description">' . sprintf( esc_html__( 'Set by the %s constant.', 'lean-cache-purge' ), '<code>' . esc_html( Cache::constant_name( $name ) ) . '</code>' ) . '</p>';
						}
						echo '</td></tr>';
					}
					?>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Registers the Site Health test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function site_health( $tests ) {
		$tests['direct']['lean_cache_purge'] = array(
			'label' => __( 'Page cache purging', 'lean-cache-purge' ),
			'test'  => array( __CLASS__, 'health_test' ),
		);
		return $tests;
	}

	/**
	 * Site Health test: the cache path exists and is writable.
	 *
	 * @return array
	 */
	public static function health_test() {
		$dir = Cache::dir();
		$ok  = $dir && wp_is_writable( $dir );
		/* translators: %s: directory */
		$good = __( 'The nginx cache directory %s is writable by PHP.', 'lean-cache-purge' );
		/* translators: %s: directory */
		$bad = __( 'The nginx cache directory %s does not exist or is not writable by PHP, so changed pages stay cached until they expire.', 'lean-cache-purge' );
		return array(
			'label'       => $ok ? __( 'The page cache can be purged', 'lean-cache-purge' ) : __( 'The page cache cannot be purged', 'lean-cache-purge' ),
			'status'      => $ok ? 'good' : 'recommended',
			'badge'       => array(
				'label' => __( 'Performance', 'lean-cache-purge' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( sprintf( $ok ? $good : $bad, (string) Cache::get( 'path' ) ) ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Page cache settings', 'lean-cache-purge' ) . '</a></p>',
			'test'        => 'lean_cache_purge',
		);
	}
}
