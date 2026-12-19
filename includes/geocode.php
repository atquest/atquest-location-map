<?php
/**
 * Optional server-side place search.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cache matches and misses by endpoint, country restriction and place. Never run on a page view.
 *
 * @param string $place Place name from the editor.
 * @return array|WP_Error|null Coordinates, a service error or no match.
 */
function atquest_location_map_geocode( string $place ) {
	global $wpdb;

	$settings = atquest_location_map_geocoding();
	$place    = trim( $place );
	$codes    = atquest_location_map_countrycodes( $settings['countrycodes'] );
	if ( null === $codes || true !== $settings['enabled'] || '' === $place || ! atquest_location_map_valid_endpoint( $settings['url'] ) ) {
		return null;
	}

	$key    = 'atquest_location_map_geo_' . md5( $settings['url'] . "\n" . strtolower( $place ) . "\n" . $codes );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached ? $cached : null;
	}

	// A connection-scoped advisory lock works across web workers and releases on disconnect.
	$lock = 'atquest_location_map_' . md5( DB_NAME . ':' . $wpdb->options );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic server lock, never cache its state.
	$acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
	if ( 1 !== (int) $acquired ) {
		return new WP_Error( 'atquest_location_map_busy', __( 'The search service is busy. Save again later to look up this place.', 'atquest-location-map' ) );
	}

	try {
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}

		$query = array(
			'q'      => rawurlencode( $place ),
			'format' => 'jsonv2',
			'limit'  => 1,
		);
		if ( '' !== $codes ) {
			$query['countrycodes'] = $codes;
		}
		$url = add_query_arg( $query, $settings['url'] );
		try {
			$response = atquest_location_map_remote_get(
				$url,
				array(
					'limit_response_size' => 65536,
					'user-agent'          => 'atQuest Location Map/' . ATQUEST_LOCATION_MAP_VERSION . ' (+' . home_url( '/' ) . ')',
				)
			);
		} finally {
			// Hold the lock for a full second after every attempt, including failures.
			sleep( 1 );
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === wp_remote_retrieve_response_code( $response ) && is_array( $data ) && array_is_list( $data ) ) {
			if ( ! $data ) {
				set_transient( $key, array(), DAY_IN_SECONDS );
				return null;
			}
			$point = atquest_location_map_point( $data[0]['lat'] ?? null, $data[0]['lon'] ?? null );
			if ( $point ) {
				set_transient( $key, $point, 90 * DAY_IN_SECONDS );
				return $point;
			}
		}

		return new WP_Error( 'atquest_location_map_failed', __( 'The search service did not return a valid response. Try again later.', 'atquest-location-map' ) );
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the database lock on this connection.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}
