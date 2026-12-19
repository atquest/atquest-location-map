<?php
/**
 * Remove only this plugin's site data when WordPress uninstalls it.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/tile-storage.php';

/**
 * Delete one site's settings, coordinates and transient records.
 */
function atquest_location_map_uninstall_site(): bool {
	global $wpdb;

	$cleared = atquest_location_map_clear_storage();
	foreach ( array( 'source', 'geocoding', 'tiles', 'keys' ) as $suffix ) {
		delete_option( 'atquest_location_map_' . $suffix );
	}
	foreach ( array( 'lat', 'lng', 'auto', 'place' ) as $suffix ) {
		delete_post_meta_by_key( '_atquest_location_map_' . $suffix );
	}
	// Include orphan timeouts. Entries in an external object cache expire on their own.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The options API cannot enumerate a prefix.
	$options = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_atquest_location_map_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_atquest_location_map_' ) . '%'
		)
	);
	array_map( 'delete_option', $options );
	return $cleared;
}

$atquest_location_map_cleared = true;
if ( is_multisite() ) {
	$atquest_location_map_offset = 0;
	do {
		$atquest_location_map_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $atquest_location_map_offset,
			)
		);
		foreach ( $atquest_location_map_sites as $atquest_location_map_site_id ) {
			switch_to_blog( $atquest_location_map_site_id );
			try {
				if ( ! atquest_location_map_uninstall_site() ) {
					$atquest_location_map_cleared = false;
				}
			} finally {
				restore_current_blog();
			}
		}
		$atquest_location_map_offset += 100;
	} while ( isset( $atquest_location_map_sites[99] ) );
} else {
	$atquest_location_map_cleared = atquest_location_map_uninstall_site();
}
if ( ! $atquest_location_map_cleared ) {
	wp_die( esc_html__( 'Could not clear all map tiles. Check upload permissions on each site and retry removal.', 'atquest-location-map' ) );
}
