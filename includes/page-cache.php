<?php
/**
 * Clear cached pages that show a map after a location or map setting changes.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

add_action( 'transition_post_status', 'atquest_location_map_status_changed', 10, 3 );
add_action( 'post_updated', 'atquest_location_map_post_changed', 10, 3 );
add_action( 'before_delete_post', 'atquest_location_map_post_deleted', 10, 2 );
foreach ( array( 'added', 'updated', 'deleted' ) as $atquest_location_map_event ) {
	add_action( $atquest_location_map_event . '_post_meta', 'atquest_location_map_meta_changed', 10, 3 );
}
foreach ( array( 'source', 'tiles', 'keys' ) as $atquest_location_map_event ) {
	foreach ( array( 'add', 'update', 'delete' ) as $atquest_location_map_verb ) {
		add_action( $atquest_location_map_verb . '_option_atquest_location_map_' . $atquest_location_map_event, 'atquest_location_map_changed', 10, 0 );
	}
}
// Before WordPress flushes its output buffers, because LiteSpeed sends its purge in a header.
add_action( 'shutdown', 'atquest_location_map_clear_changed_pages', 0 );

/**
 * Remember sites with a change. One request often writes several fields.
 *
 * @param bool $reset Return and forget the sites instead of adding the current one.
 */
function atquest_location_map_changed( bool $reset = false ): array {
	static $sites = array();
	$changed      = $sites;
	if ( $reset ) {
		$sites = array();
	} else {
		$sites[ get_current_blog_id() ] = true;
	}
	return array_keys( $changed );
}

/**
 * Use the same conditions as the query for public pins.
 *
 * @param WP_Post $post Post in its old or new state.
 */
function atquest_location_map_is_pin( WP_Post $post ): bool {
	return atquest_location_map_matches_source( $post )
		&& ( metadata_exists( 'post', $post->ID, ATQUEST_LOCATION_MAP_LAT ) || metadata_exists( 'post', $post->ID, ATQUEST_LOCATION_MAP_AUTO ) );
}

/**
 * Check for child pages. The links to children contain the slug of their parent.
 *
 * @param WP_Post $post Possible parent.
 */
function atquest_location_map_has_children( WP_Post $post ): bool {
	return atquest_location_map_source()['post_type'] === $post->post_type && is_post_type_hierarchical( $post->post_type )
		&& get_posts(
			array(
				'post_type'   => $post->post_type,
				'post_parent' => $post->ID,
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);
}

/**
 * Cover new, edited, scheduled and trashed locations.
 *
 * @param string  $status New status.
 * @param string  $old    Previous status.
 * @param WP_Post $post   Saved post.
 */
function atquest_location_map_status_changed( $status, $old, $post ): void {
	if ( in_array( 'publish', array( $status, $old ), true ) && atquest_location_map_is_pin( $post ) ) {
		atquest_location_map_changed();
	}
}

/**
 * Cover a location that moves out of the selection, and a parent slug in the URLs of its children.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $after   New state.
 * @param WP_Post $before  Previous state.
 */
function atquest_location_map_post_changed( $post_id, $after, $before ): void {
	$moved = array( $after->post_name, $after->post_parent ) !== array( $before->post_name, $before->post_parent );
	if ( ( 'publish' === $before->post_status && atquest_location_map_is_pin( $before ) )
		|| ( $moved && atquest_location_map_has_children( $after ) ) ) {
		atquest_location_map_changed();
	}
}

/**
 * Permanent deletion has no status transition. WordPress then moves child pages directly in the database.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post being deleted.
 */
function atquest_location_map_post_deleted( $post_id, $post ): void {
	if ( ( 'publish' === $post->post_status && atquest_location_map_is_pin( $post ) ) || atquest_location_map_has_children( $post ) ) {
		atquest_location_map_changed();
	}
}

/**
 * Cover the editor, imports and code that writes the fields directly.
 *
 * @param int|array $meta_id Changed records.
 * @param int       $post_id Post ID, or 0 if all posts lose the field.
 * @param string    $key     Metadata key.
 */
function atquest_location_map_meta_changed( $meta_id, $post_id, $key ): void {
	$source = atquest_location_map_source();
	$keys   = array( ATQUEST_LOCATION_MAP_LAT, ATQUEST_LOCATION_MAP_LNG, ATQUEST_LOCATION_MAP_AUTO );
	$keys[] = 'meta' === $source['place_source'] ? $source['field_key'] : ATQUEST_LOCATION_MAP_PLACE;
	if ( ! in_array( $key, $keys, true ) ) {
		return;
	}
	// Without an ID, get_post() would return the current post.
	$post = $post_id ? get_post( $post_id ) : null;
	if ( ! $post_id || ( $post && 'publish' === $post->post_status && atquest_location_map_matches_source( $post ) ) ) {
		atquest_location_map_changed();
	}
}

/**
 * Search the content, because a cached page never runs the shortcode or block.
 * An empty list means that a map may appear on any page.
 */
function atquest_location_map_pages(): array {
	global $wpdb;

	$shortcode = '%' . $wpdb->esc_like( '[atquest_location_map' ) . '%';
	// Page builders store JSON, which may escape the slash in the block name.
	$block = '%' . $wpdb->esc_like( 'wp:atquest' ) . '%' . $wpdb->esc_like( 'location-map' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs once after a change. WP_Query cannot search content and metadata together.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_type FROM $wpdb->posts WHERE post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s )
			UNION SELECT p.ID, p.post_type FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id
			WHERE p.post_status = 'publish' AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s ) ORDER BY ID LIMIT 101",
			$shortcode,
			$block,
			$shortcode,
			$block
		)
	);

	$shared = count( $rows ) > 100;
	foreach ( $rows as $row ) {
		// Patterns, templates and page builder parts have no page of their own.
		$type   = get_post_type_object( $row->post_type );
		$shared = $shared || ! $type || ! is_post_type_viewable( $type ) || $type->exclude_from_search;
	}
	foreach ( array( 'widget_block', 'widget_text', 'widget_custom_html' ) as $option ) {
		$shared = $shared || preg_match( '~\[atquest_location_map|wp:atquest/location-map~', (string) wp_json_encode( get_option( $option ), JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Filters the pages to clear. Add pages with a map in theme code, or return an empty list for the whole site.
	 *
	 * @param int[] $ids Post IDs.
	 */
	$ids = apply_filters( 'atquest_location_map_pages', $shared ? array() : array_map( 'intval', array_column( $rows, 'ID' ) ) );
	return array_values( array_filter( (array) $ids, 'is_int' ) );
}

/**
 * Clear each changed site once, after all fields and any geocoding result are stored.
 */
function atquest_location_map_clear_changed_pages(): void {
	foreach ( atquest_location_map_changed( true ) as $site ) {
		$switch = get_current_blog_id() !== $site;
		if ( $switch ) {
			switch_to_blog( $site );
		}
		$ids = atquest_location_map_pages();
		// Several hosting caches listen to this core event.
		array_map( 'clean_post_cache', $ids );
		atquest_location_map_clear_cache_plugins( $ids );

		/**
		 * Fires after the known caches are cleared. Use it for a cache that this plugin does not know.
		 *
		 * @param int[] $ids Pages with a map, or an empty list for the whole site.
		 */
		do_action( 'atquest_location_map_clear_page_cache', $ids );
		if ( $switch ) {
			restore_current_blog();
		}
	}
}

/**
 * Call only public functions and events of cache plugins. Unused events do nothing.
 *
 * @param int[] $ids Pages with a map, or an empty list for the whole site.
 */
function atquest_location_map_clear_cache_plugins( array $ids ): void {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Events of the cache plugins.
	$delay = static fn( $delayed ) => $delayed || headers_sent();
	add_filter( 'litespeed_delay_purge', $delay );
	if ( ! $ids ) {
		foreach ( array( 'rocket_clean_domain', 'w3tc_flush_posts', 'wpfc_clear_all_cache', 'sg_cachepress_purge_everything' ) as $clear ) {
			if ( function_exists( $clear ) ) {
				$clear();
			}
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache( is_multisite() ? get_current_blog_id() : 0 );
		}
		if ( is_callable( array( 'WPO_Page_Cache', 'instance' ) ) ) {
			WPO_Page_Cache::instance()->purge();
		}
		do_action( 'litespeed_purge_all' );
		do_action( 'cache_enabler_clear_site_cache' );
		do_action( 'wphb_clear_page_cache' );
		do_action( 'rt_nginx_helper_purge_all' );
	} else {
		$urls = array_map( 'get_permalink', $ids );
		if ( function_exists( 'rocket_clean_files' ) ) {
			rocket_clean_files( $urls );
		}
		foreach ( $ids as $index => $id ) {
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $id, true );
			}
			if ( function_exists( 'wpsc_delete_post_cache' ) ) {
				wpsc_delete_post_cache( $id );
			}
			if ( function_exists( 'wpfc_clear_post_cache_by_id' ) ) {
				wpfc_clear_post_cache_by_id( $id );
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache( $urls[ $index ] );
			}
			if ( is_callable( array( 'WPO_Page_Cache', 'delete_single_post_cache' ) ) ) {
				WPO_Page_Cache::delete_single_post_cache( $id );
			}
			if ( is_callable( array( $GLOBALS['nginx_purger'] ?? null, 'purge_url' ) ) ) {
				$GLOBALS['nginx_purger']->purge_url( $urls[ $index ] );
			}
			do_action( 'litespeed_purge_post', $id );
			do_action( 'cache_enabler_clear_page_cache_by_post', $id );
			do_action( 'wphb_clear_page_cache', $id );
		}
	}
	// Breeze skips the home page when it clears one post.
	do_action( 'breeze_clear_all_cache' );
	remove_filter( 'litespeed_delay_purge', $delay );
	// phpcs:enable
}
