<?php
/**
 * Collects URLs to purge during the request and purges them once at shutdown.
 *
 * @package LeanCachePurge
 */

namespace LeanCachePurge;

defined( 'ABSPATH' ) || exit;

/**
 * Automatic purge triggers and the purge queue.
 */
class Triggers {

	/**
	 * Queued URLs (keys).
	 *
	 * @var array
	 */
	private static $urls = array();

	/**
	 * Whether everything is to be purged.
	 *
	 * @var bool
	 */
	private static $all = false;

	/**
	 * Registers hooks.
	 */
	public static function init() {
		$cls = __CLASS__;
		add_action( 'shutdown', array( $cls, 'flush' ), 0 );

		// Public API, plus Nginx Helper's purge-all action.
		add_action( 'lean_cache_purge_all', array( $cls, 'all' ) );
		add_action( 'rt_nginx_helper_purge_all', array( $cls, 'all' ) );
		add_action( 'lean_cache_purge_urls', array( $cls, 'urls' ) );

		// Posts.
		add_action( 'transition_post_status', array( $cls, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( $cls, 'on_post_updated' ), 10, 3 );
		add_action( 'before_delete_post', array( $cls, 'on_post_deleted' ), 10, 2 );

		// Terms.
		add_action( 'created_term', array( $cls, 'on_term' ), 10, 3 );
		add_action( 'edited_term', array( $cls, 'on_term' ), 10, 3 );
		add_action( 'pre_delete_term', array( $cls, 'on_term_deleted' ), 10, 2 );

		// Comments.
		add_action( 'transition_comment_status', array( $cls, 'on_comment_status' ), 10, 3 );
		add_action( 'wp_insert_comment', array( $cls, 'on_comment' ), 10, 2 );
		add_action( 'edit_comment', array( $cls, 'on_comment' ) );

		// WooCommerce stock and product saves.
		$woo = array( 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_product_set_stock_status', 'woocommerce_variation_set_stock_status', 'woocommerce_update_product', 'woocommerce_update_product_variation' );
		foreach ( $woo as $hook ) {
			add_action( $hook, array( $cls, 'on_product' ) );
		}

		// Site-wide changes.
		$all = array( 'wp_update_nav_menu', 'customize_save_after', 'switch_theme', 'update_option_sidebars_widgets', 'update_option_permalink_structure', 'update_option_category_base', 'update_option_tag_base' );
		foreach ( $all as $hook ) {
			add_action(
				$hook,
				function () use ( $hook ) {
					/**
					 * Filters whether a site-wide change purges the whole cache.
					 *
					 * @param bool   $purge   Default true.
					 * @param string $trigger Hook name.
					 */
					if ( apply_filters( 'lean_cache_purge_all_on', true, $hook ) ) {
						self::all();
					}
				}
			);
		}
	}

	/**
	 * Queues a full purge.
	 */
	public static function all() {
		self::$all = true;
	}

	/**
	 * Queues URLs.
	 *
	 * @param string|string[] $urls    URLs.
	 * @param string          $trigger Trigger name (api, post, term, comment, product).
	 * @param mixed           $context Object that triggered it.
	 */
	public static function urls( $urls, $trigger = 'api', $context = null ) {
		/**
		 * Filters the URLs queued by a trigger.
		 *
		 * @param string[] $urls    URLs.
		 * @param string   $trigger api, post, term, comment or product.
		 * @param mixed    $context WP_Post, WP_Term, WP_Comment, WC_Product or null.
		 */
		$urls = (array) apply_filters( 'lean_cache_purge_queue', array_filter( (array) $urls ), $trigger, $context );
		foreach ( $urls as $url ) {
			self::$urls[ (string) $url ] = true;
		}
	}

	/**
	 * Purges what was queued, once, at shutdown.
	 */
	public static function flush() {
		if ( ! self::$all && ! self::$urls ) {
			return;
		}
		if ( self::$all || Cache::get( 'all_only' ) || count( self::$urls ) > (int) Cache::get( 'max_urls' ) ) {
			Cache::purge_all();
		} else {
			Cache::purge_urls( array_keys( self::$urls ) );
		}
		self::$all  = false;
		self::$urls = array();
	}

	/**
	 * Post status changes (publishing, scheduled posts going live).
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		self::post( $post );
	}

	/**
	 * Post updates: purges the old URL too (slug changes, trashing).
	 *
	 * @param int      $id     Post ID.
	 * @param \WP_Post $after  Post after the update.
	 * @param \WP_Post $before Post before the update.
	 */
	public static function on_post_updated( $id, $after, $before ) {
		self::post( $before );
		self::post( $after );
	}

	/**
	 * Post deleted without being trashed first.
	 *
	 * @param int      $id   Post ID.
	 * @param \WP_Post $post Post.
	 */
	public static function on_post_deleted( $id, $post ) {
		self::post( $post );
	}

	/**
	 * Term created or edited.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function on_term( $term_id, $tt_id, $taxonomy ) {
		self::on_term_deleted( $term_id, $taxonomy );
	}

	/**
	 * Term about to be deleted (its link still resolves).
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function on_term_deleted( $term_id, $taxonomy ) {
		$term = get_term( $term_id, $taxonomy );
		if ( $term instanceof \WP_Term && is_taxonomy_viewable( $taxonomy ) ) {
			self::urls( self::term_urls( $term ), 'term', $term );
		}
	}

	/**
	 * Comment approved or unapproved.
	 *
	 * @param string      $new_status New status.
	 * @param string      $old_status Old status.
	 * @param \WP_Comment $comment    Comment.
	 */
	public static function on_comment_status( $new_status, $old_status, $comment ) {
		if ( 'approved' === $new_status || 'approved' === $old_status ) {
			self::comment( $comment );
		}
	}

	/**
	 * Comment inserted or edited.
	 *
	 * @param int $id Comment ID.
	 */
	public static function on_comment( $id ) {
		$comment = get_comment( $id );
		if ( $comment && '1' === (string) $comment->comment_approved ) {
			self::comment( $comment );
		}
	}

	/**
	 * WooCommerce stock, stock status or product save.
	 *
	 * @param int|\WC_Product $product Product or ID.
	 */
	public static function on_product( $product ) {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product ) : null;
		if ( ! $product ) {
			return;
		}
		self::post( get_post( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ), 'product', $product );
	}

	/**
	 * Queues a published, publicly viewable post (once per slug/parent per request).
	 *
	 * @param \WP_Post|null $post    Post.
	 * @param string        $trigger Trigger name.
	 * @param mixed         $context Object passed to the queue filter.
	 */
	private static function post( $post, $trigger = 'post', $context = null ) {
		static $seen = array();
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! is_post_type_viewable( $post->post_type ) ) {
			return;
		}
		$sig = $post->ID . '|' . $post->post_name . '|' . $post->post_parent;
		if ( empty( $seen[ $sig ] ) ) {
			$seen[ $sig ] = true;
			self::urls( self::post_urls( $post ), $trigger, $context ? $context : $post );
		}
	}

	/**
	 * Queues the post a comment belongs to.
	 *
	 * @param \WP_Comment $comment Comment.
	 */
	private static function comment( $comment ) {
		$post = get_post( $comment->comment_post_ID );
		if ( $post && 'publish' === $post->post_status ) {
			self::urls( self::translated_permalinks( $post ), 'comment', $comment );
		}
	}

	/**
	 * Everything showing a post: itself, home, archives, its terms, author, feeds.
	 *
	 * @param \WP_Post $post Post (may be a pre-update copy).
	 * @return string[]
	 */
	public static function post_urls( $post ) {
		$urls = self::translated_permalinks( $post );
		$type = $post->post_type;

		$urls = array_merge( $urls, self::localize( home_url( '/' ) ) );
		if ( 'post' === $type && get_option( 'page_for_posts' ) ) {
			$urls = array_merge( $urls, self::localize( get_permalink( get_option( 'page_for_posts' ) ) ) );
		}
		if ( 'post' !== $type && get_post_type_archive_link( $type ) ) {
			$urls = array_merge( $urls, self::localize( get_post_type_archive_link( $type ) ) );
		}
		foreach ( get_object_taxonomies( $type ) as $taxonomy ) {
			if ( ! is_taxonomy_viewable( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $post->ID, $taxonomy );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$urls = array_merge( $urls, self::term_urls( $term ) );
			}
		}
		if ( 'post' === $type ) {
			$urls = array_merge( $urls, self::localize( get_author_posts_url( (int) $post->post_author ) ) );
		}

		/**
		 * Filters whether feeds are purged too (only useful if nginx caches feeds).
		 *
		 * @param bool $feeds Default false.
		 */
		if ( apply_filters( 'lean_cache_purge_feeds', false ) ) {
			$urls[] = get_post_comments_feed_link( $post->ID );
			$urls[] = get_feed_link();
		}
		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * A term's archive, its ancestors, and their translations.
	 *
	 * @param \WP_Term $term Term.
	 * @return string[]
	 */
	public static function term_urls( $term ) {
		$urls = array();
		$ids  = array_merge( array( $term->term_id ), get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
		foreach ( $ids as $id ) {
			$link = function ( $tid ) use ( $term ) {
				$url = get_term_link( (int) $tid, $term->taxonomy );
				return is_wp_error( $url ) ? '' : $url;
			};
			$urls = array_merge( $urls, self::in_languages( $id, $term->taxonomy, $link ) );
		}
		return $urls;
	}

	/**
	 * Permalinks of a post in every language.
	 *
	 * @param \WP_Post $post Post (may be a pre-update copy).
	 * @return string[]
	 */
	private static function translated_permalinks( $post ) {
		$link = function ( $id ) use ( $post ) {
			return get_permalink( $id === $post->ID ? $post : $id );
		};
		return self::in_languages( $post->ID, $post->post_type, $link );
	}

	/**
	 * An object's URL in every active WPML language: the translation's own URL,
	 * or the original under the language's URL when it is not translated.
	 *
	 * @param int      $id   Post or term ID.
	 * @param string   $type Post type or taxonomy.
	 * @param callable $link Returns the URL for an ID.
	 * @return string[]
	 */
	private static function in_languages( $id, $type, $link ) {
		$own  = (string) call_user_func( $link, (int) $id );
		$urls = array( $own );
		foreach ( self::languages() as $lang ) {
			$tid    = (int) apply_filters( 'wpml_object_id', $id, $type, false, $lang );
			$urls[] = $tid && (int) $id !== $tid ? call_user_func( $link, $tid ) : apply_filters( 'wpml_permalink', $own, $lang, false );
		}
		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * A URL that is not an object (home, archives) in every WPML language.
	 *
	 * @param string $url URL.
	 * @return string[]
	 */
	private static function localize( $url ) {
		$urls = array( $url );
		foreach ( self::languages() as $lang ) {
			$full   = apply_filters( 'wpml_permalink', $url, $lang, true );
			$urls[] = $full !== $url ? $full : apply_filters( 'wpml_permalink', $url, $lang, false );
		}
		return array_values( array_unique( array_filter( $urls ) ) );
	}

	/**
	 * Active WPML language codes.
	 *
	 * @return string[]
	 */
	private static function languages() {
		static $codes = null;
		if ( null === $codes ) {
			$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			$codes     = is_array( $languages ) ? array_keys( $languages ) : array();
		}
		return $codes;
	}
}
