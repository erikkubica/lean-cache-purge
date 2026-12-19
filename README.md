# Lean Cache Purge

Purges the nginx FastCGI page cache when content changes. Small, fast, no nags.

Requires at least 6.4 · Tested up to 7.2 · Requires PHP 7.4  
License: GPL-2.0-or-later

## Install

Download the [latest release](https://github.com/erikkubica/lean-cache-purge/releases/latest) zip and upload it under Plugins › Add New, or with Composer:

```bash
composer config repositories.lean-cache-purge vcs https://github.com/erikkubica/lean-cache-purge
composer require erikkubica/lean-cache-purge
```

## Description
Lean Cache Purge deletes cached pages straight from the nginx `fastcgi_cache_path` directory when something changes. It needs no nginx module and no extra HTTP requests: PHP only needs write access to the cache directory.

What gets purged, automatically, once per request:

* Posts, pages and any public post type when published, updated, unpublished, trashed or deleted: the post, the home page, the posts page or post type archive, its term archives (and their parents) and, for posts, the author archive.
* Terms when created, edited or deleted: the term archive and its parents.
* Comments when approved, unapproved or edited: the post.
* WooCommerce: products when saved or when stock or stock status changes (also after orders); variations purge their parent product.
* WPML: every language version of affected posts, terms, archives and the home page.
* Menus, Customizer, theme, widgets or permalinks changed: the entire cache.

If more than 50 URLs are queued in one request, the whole cache is purged instead.

Manual purging: "Purge cache" and "Purge this page" in the admin bar, Tools › Page cache, and WP-CLI.

Drop-in compatible with Nginx Helper's `rt_nginx_helper_purge_all` action, so code that calls it keeps working.

## Installation
1. Install and activate the plugin.
2. Make sure the nginx cache directory is writable by PHP (same server or a shared volume).
3. Open Tools › Page cache and check the status. Adjust the path, levels and key to match your nginx `fastcgi_cache_path` and `fastcgi_cache_key`, or define the constants below.

## Frequently Asked Questions
### How does it find a page's cache file?
nginx stores each page at `md5(key)` inside the levels directories. The plugin builds the same key from the URL using your key template, so it can delete the file directly.

### My cache key contains cookies or other variables.
Put the URL part of your key in the template (supports `$scheme`, `$request_method`, `$host`, `$http_host`, `$request_uri`, `$uri`) and list every possible suffix as a key variant. If you cannot enumerate them, enable "Always purge the entire cache".

### My site is behind a proxy and nginx caches both http and https.
Add the extra bases with the `lean_cache_purge_bases` filter.

## Configuration
Constants (in wp-config.php) override the settings screen, which then shows them read-only:

* `LEAN_CACHE_PURGE_PATH` – cache directory. Default: the first existing of `/var/cache/nginx/fastcgi`, `/var/run/nginx-cache`, `/var/cache/nginx-cache` (or `RT_WP_NGINX_HELPER_CACHE_PATH`).
* `LEAN_CACHE_PURGE_LEVELS` – default `1:2`.
* `LEAN_CACHE_PURGE_KEY` – default `$scheme$request_method$host$request_uri`.
* `LEAN_CACHE_PURGE_VARIANTS` – array of key suffixes (or newline-separated string).
* `LEAN_CACHE_PURGE_ALL_ONLY` – `true` to purge the entire cache on every change.
* `LEAN_CACHE_PURGE_MAX_URLS` – default `50`.

Filters:

* `lean_cache_purge_path`, `lean_cache_purge_levels`, `lean_cache_purge_key`, `lean_cache_purge_variants`, `lean_cache_purge_all_only`, `lean_cache_purge_max_urls` – the effective settings.
* `lean_cache_purge_bases` – scheme://host list site URLs are purged for.
* `lean_cache_purge_methods` – request methods, default `GET` and `HEAD`.
* `lean_cache_purge_queue( $urls, $trigger, $object )` – add or remove URLs per trigger (`api`, `post`, `term`, `comment`, `product`).
* `lean_cache_purge_all_on( true, $hook )` – whether a site-wide change purges everything.
* `lean_cache_purge_feeds` – also purge feeds, default false.

Actions:

* `do_action( 'lean_cache_purge_all' )` – purge everything at the end of the request.
* `do_action( 'lean_cache_purge_urls', $urls )` – purge URLs at the end of the request.
* `lean_cache_purge_purged( $type, $urls, $deleted )` – fires after a purge, e.g. for logging.

WP-CLI:

* `wp lean-cache purge all`
* `wp lean-cache purge url <url>...`
* `wp lean-cache status`

Example for a key with currency cookies, `$scheme$request_method$host$request_uri|$cookie_currency`:

`add_filter( 'lean_cache_purge_variants', fn() => array( '|', '|EUR', '|USD' ) );`

## Changelog
### 1.1.0
* Status and Settings tabs.
* Settings link on the Plugins screen.
* Translations for 17 locales.

### 1.0.0
* First release.
