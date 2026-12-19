<?php
/**
 * Administrator-initiated probe of a single map tile.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_ajax_atquest_location_map_test', 'atquest_location_map_ajax_test' );

/**
 * Respond with a message only. A regular form submission works without JavaScript.
 */
function atquest_location_map_ajax_test(): void {
	if ( ! current_user_can( 'manage_options' ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
		|| ! isset( $_POST['atquest_location_map_test_nonce'] ) || ! is_string( $_POST['atquest_location_map_test_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['atquest_location_map_test_nonce'] ) ), 'atquest_location_map_test' ) ) {
		wp_die( esc_html__( 'Access denied. Reload the settings page and try again.', 'atquest-location-map' ), '', array( 'response' => 403 ) );
	}

	$id    = isset( $_GET['provider'] ) && is_string( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : '';
	$trial = '';
	$name  = atquest_location_map_key_constant( $id );
	if ( ! ( $name && defined( $name ) ) && isset( $_POST['atquest_location_map_keys'][ $id ] ) ) {
		$trial = filter_var(
			wp_unslash( $_POST['atquest_location_map_keys'][ $id ] ),
			FILTER_VALIDATE_REGEXP,
			array( 'options' => array( 'regexp' => '/^[a-zA-Z0-9._~-]{0,256}$/D' ) )
		);
	}
	$message = false === $trial
		? __( 'The API key is invalid. Check the characters and length.', 'atquest-location-map' )
		: atquest_location_map_test_connection( $id, $trial );
	if ( wp_is_json_request() ) {
		wp_send_json( $message );
	}
	wp_die( esc_html( $message ) );
}

/**
 * Test the saved service, never a request-supplied URL.
 *
 * @param string $id    Provider ID.
 * @param string $trial Optional unsaved key.
 */
function atquest_location_map_test_connection( string $id, string $trial = '' ): string {
	$service = '' !== $id ? atquest_location_map_active_provider( $id, $trial ) : null;
	if ( ! $service ) {
		if ( 'key' === ( atquest_location_map_providers()[ $id ]['auth'] ?? '' ) ) {
			return __( 'The API key is missing or invalid. Enter a valid key and try again.', 'atquest-location-map' );
		}
		return __( 'Save a valid tile provider before testing.', 'atquest-location-map' );
	}

	// Utrecht at zoom 10. Scale the same location for services with other zoom limits.
	$zoom     = max( $service['min_zoom'], min( 10, $service['max_zoom'] ) );
	$scale    = 2 ** ( $zoom - 10 );
	$url      = strtr(
		$service['url'],
		array(
			'{z}' => $zoom,
			'{x}' => (int) ( 526.5 * $scale ),
			'{y}' => (int) ( 337.5 * $scale ),
		)
	);
	$site     = home_url( '/' );
	$origin   = wp_parse_url( $site, PHP_URL_SCHEME ) . '://' . wp_parse_url( $site, PHP_URL_HOST );
	$port     = wp_parse_url( $site, PHP_URL_PORT );
	$response = atquest_location_map_remote_get(
		$url,
		array(
			'limit_response_size' => 65536,
			'user-agent'          => 'atQuest Location Map/' . ATQUEST_LOCATION_MAP_VERSION . ' (+' . $site . ')',
			'headers'             => array(
				'Referer' => $site,
				'Origin'  => $port ? $origin . ':' . $port : $origin,
			),
		)
	);

	// Even a transport error message can contain the complete URL and credentials.
	if ( is_wp_error( $response ) ) {
		return __( 'Could not reach the tile provider. Check the connection and try again.', 'atquest-location-map' );
	}
	// OpenStreetMap sends a picture with status 200 to a site that it blocks.
	$code = wp_remote_retrieve_header( $response, 'x-blocked' ) ? 403 : wp_remote_retrieve_response_code( $response );
	$type = wp_remote_retrieve_header( $response, 'content-type' );
	if ( 200 === $code && is_string( $type ) && preg_match( '#^image/[a-z0-9.+_-]+(?:\s*;|$)#i', trim( $type ) ) ) {
		return __( 'Connection successful. The provider returned an image.', 'atquest-location-map' );
	}
	if ( in_array( $code, array( 400, 401, 403 ), true ) ) {
		return match ( $service['auth'] ) {
			'key' => __( 'The provider refused the request. Check the API key and domain restrictions.', 'atquest-location-map' ),
			'domain' => __( 'The provider refused the request. Check your domain registration.', 'atquest-location-map' ),
			default => __( 'The provider refused the tile request. Check the URL and provider terms.', 'atquest-location-map' ),
		};
	}
	if ( 429 === $code ) {
		return __( 'Too many requests. Wait before testing again.', 'atquest-location-map' );
	}
	return __( 'Unexpected response. The provider did not return a tile image.', 'atquest-location-map' );
}
