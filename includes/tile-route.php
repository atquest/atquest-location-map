<?php
/**
 * Signed Leaflet URLs and on-demand raster tiles.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

const ATQUEST_LOCATION_MAP_ROUTE = 'atquest-location-map/v1';
// Five tiles cover half of a 2560px screen. Allow one more for panning and rounding.
const ATQUEST_LOCATION_MAP_MARGIN = 6;

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			ATQUEST_LOCATION_MAP_ROUTE,
			'/tiles/(?P<z>[0-9]{1,2})/(?P<x>[0-9]{1,10})/(?P<y>[0-9]{1,10})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => 'atquest_location_map_tile_request',
			)
		);
		register_rest_route(
			ATQUEST_LOCATION_MAP_ROUTE,
			'/tiles',
			array(
				// No page cache or proxy stores the answer to a POST request.
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => '__return_true',
				'callback'            => 'atquest_location_map_batch_request',
			)
		);
	}
);
add_filter( 'rest_pre_serve_request', 'atquest_location_map_serve_image', 10, 3 );

/**
 * Sign only the map extent, scoped to this site and resolved tile source.
 *
 * @param array  $service Resolved provider.
 * @param string $area    Map extent in millionths of a degree.
 */
function atquest_location_map_tile_signature( array $service, string $area ): string {
	return wp_hash( implode( '|', array( 'alm-tiles', get_current_blog_id(), $service['id'], $service['style'], $service['url'], $area ) ) );
}

/**
 * Name the stored files of one layer. The names are public, so a key in the URL needs a secret salt.
 *
 * @param array $service Resolved provider.
 */
function atquest_location_map_tile_source( array $service ): string {
	return hash_hmac( 'sha256', $service['id'] . '|' . $service['style'] . '|' . $service['url'], wp_salt() );
}

/**
 * Build a Leaflet layer from the same public locations as the markers.
 * Leaflet's bounds option limits provider coverage. The signed area limits requests.
 *
 * @param array $locations Public markers returned by atquest_location_map_locations().
 */
function atquest_location_map_tile_config( array $locations ): ?array {
	$service = atquest_location_map_active_provider();
	if ( ! $service || ! $locations ) {
		return null;
	}
	$url   = $service['url'];
	$files = '';
	$batch = '';
	if ( 'server' === $service['loading'] ) {
		$lat  = array_column( $locations, 'lat' );
		$lng  = array_column( $locations, 'lng' );
		$area = implode(
			',',
			array_map(
				static fn( $value ) => (int) round( $value * 1000000 ),
				array( min( $lat ), min( $lng ), max( $lat ), max( $lng ) )
			)
		);
		// Insert Leaflet placeholders after WordPress encodes the plain rest_route query.
		$signed = array(
			'area' => $area,
			'sig'  => atquest_location_map_tile_signature( $service, $area ),
		);
		$url    = add_query_arg( $signed, rest_url( ATQUEST_LOCATION_MAP_ROUTE . '/tiles/ALMZ/ALMX/ALMY' ) );
		$batch  = add_query_arg( $signed, rest_url( ATQUEST_LOCATION_MAP_ROUTE . '/tiles' ) );
		$files  = atquest_location_map_files_path( atquest_location_map_tile_source( $service ) );
		$url    = str_replace( array( 'ALMZ', 'ALMX', 'ALMY', '%2F' ), array( '{z}', '{x}', '{y}', '/' ), $url );
	}
	return array(
		'url'         => $url,
		'files'       => $files,
		'batch'       => $batch,
		'provider'    => atquest_location_map_provider_name( $service['id'], $service ),
		'id'          => $service['id'],
		'remember'    => $service['remember'],
		'privacy'     => $service['privacy_url'],
		'maptiler'    => 'maptiler' === $service['id'] && 'direct' === $service['loading'],
		'server'      => 'server' === $service['loading'],
		'margin'      => 'server' === $service['loading'] ? ATQUEST_LOCATION_MAP_MARGIN : 0,
		'autoload'    => $service['autoload'],
		'attribution' => $service['attribution'],
		'minZoom'     => $service['min_zoom'],
		'maxZoom'     => $service['max_zoom'],
		'bounds'      => $service['bounds'],
	);
}

/**
 * Intersect the whole tile with a Web Mercator rectangle at this zoom.
 *
 * @param array $bounds Southwest and northeast corners.
 * @param int   $z      Zoom.
 * @param int   $x      Column.
 * @param int   $y      Row.
 * @param int   $margin Extra tiles on each side.
 */
function atquest_location_map_in_area( array $bounds, int $z, int $x, int $y, int $margin ): bool {
	$n   = 2 ** $z;
	$row = static fn( $lat ) => $n * ( 1 - asinh( tan( deg2rad( max( -85.05112878, min( 85.05112878, $lat ) ) ) ) ) / M_PI ) / 2;
	return $x + 1 + $margin >= $n * ( $bounds[0][1] + 180 ) / 360 && $x - $margin <= $n * ( $bounds[1][1] + 180 ) / 360
		&& $y + 1 + $margin >= $row( $bounds[1][0] ) && $y - $margin <= $row( $bounds[0][0] );
}

/**
 * Never explain which check failed.
 */
function atquest_location_map_denied(): WP_REST_Response {
	return new WP_REST_Response( array( 'message' => __( 'Tile access denied.', 'atquest-location-map' ) ), 403 );
}

/**
 * Check the origin and signature. Query parameters cannot override the provider.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return array|null Resolved provider with the signed corners in 'area'.
 */
function atquest_location_map_request_service( WP_REST_Request $request ): ?array {
	$home = wp_parse_url( home_url() );
	foreach ( array( 'origin', 'referer' ) as $header ) {
		foreach ( $request->get_header_as_array( $header ) ?? array() as $value ) {
			$origin = wp_parse_url( $value );
			if ( ! isset( $origin['scheme'], $origin['host'] ) || isset( $origin['user'] ) || str_contains( $value, '\\' )
				|| 0 !== strcasecmp( $origin['host'], $home['host'] ) || $origin['scheme'] !== $home['scheme']
				|| ( $origin['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
				return null;
			}
		}
	}
	$service = atquest_location_map_active_provider();
	$query   = $request->get_query_params();
	$area    = $query['area'] ?? null;
	$sig     = $query['sig'] ?? null;
	if ( ! $service || 'server' !== $service['loading'] || ! is_string( $area ) || ! is_string( $sig )
		|| ! preg_match( '/^-?[0-9]{1,9}(,-?[0-9]{1,9}){3}$/D', $area )
		|| ! hash_equals( atquest_location_map_tile_signature( $service, $area ), $sig ) ) {
		return null;
	}
	$service['area'] = array_chunk( array_map( static fn( $v ) => $v / 1000000, explode( ',', $area ) ), 2 );
	return $service;
}

/**
 * Allow a tile only inside the signed area and the coverage of the provider.
 *
 * @param array $service Provider from the signed request.
 * @param int   $z       Zoom.
 * @param int   $x       Column.
 * @param int   $y       Row.
 */
function atquest_location_map_tile_allowed( array $service, int $z, int $x, int $y ): bool {
	return $z >= $service['min_zoom'] && $z <= $service['max_zoom'] && $x < 2 ** $z && $y < 2 ** $z
		&& atquest_location_map_in_area( $service['area'], $z, $x, $y, ATQUEST_LOCATION_MAP_MARGIN )
		&& ( ! $service['bounds'] || atquest_location_map_in_area( $service['bounds'], $z, $x, $y, 0 ) );
}

/**
 * Read or fetch one permitted tile.
 *
 * @param array $service Provider from the signed request.
 * @param int   $z       Zoom.
 * @param int   $x       Column.
 * @param int   $y       Row.
 * @param bool  $wait    Wait for another worker that fetches the same tile.
 * @return array|WP_REST_Response|null Tile, public error, or null for a busy tile.
 */
function atquest_location_map_get_tile( array $service, int $z, int $x, int $y, bool $wait = true ) {
	$url = strtr(
		$service['url'],
		array(
			'{z}' => $z,
			'{x}' => $x,
			'{y}' => $y,
		)
	);
	$key = atquest_location_map_tile_source( $service ) . "-$z-$x-$y";
	return atquest_location_map_cached_tile( $key, $url, $service['contact'], $service['limit_mb'] * MB_IN_BYTES, $wait );
}

/**
 * Store the tiles that one visitor is looking at, so WordPress starts once and not for each tile.
 * The answer lists public files: null for a refused tile, nothing for a tile that another worker is fetching.
 *
 * @param WP_REST_Request $request Incoming request.
 */
function atquest_location_map_batch_request( WP_REST_Request $request ): WP_REST_Response {
	$service = atquest_location_map_request_service( $request );
	$list    = $request->get_body_params()['tiles'] ?? null;
	if ( ! $service || ! is_string( $list ) || ! preg_match( '~^(?:(?:^|,)(?:0|[1-9]\d?)(?:/(?:0|[1-9]\d{0,9})){2}){1,30}$~D', $list ) ) {
		return atquest_location_map_denied();
	}
	$names = array_unique( explode( ',', $list ) );
	foreach ( $names as $name ) {
		if ( ! atquest_location_map_tile_allowed( $service, ...array_map( 'intval', explode( '/', $name ) ) ) ) {
			return atquest_location_map_denied();
		}
	}

	$deadline = hrtime( true ) + 8000000000;
	$entries  = array();
	foreach ( $names as $name ) {
		// The browser loads the tiles that a slow provider leaves over one by one.
		if ( hrtime( true ) > $deadline ) {
			break;
		}
		$tile = atquest_location_map_get_tile( $service, ...array_map( 'intval', explode( '/', $name ) ), wait: false );
		if ( $tile ) {
			$entries[ $name ] = is_array( $tile ) ? atquest_location_map_entry( $tile ) : null;
		}
	}
	atquest_location_map_index( atquest_location_map_tile_source( $service ), $entries );
	return new WP_REST_Response( array( 'tiles' => $entries ? $entries : new stdClass() ), 200, array( 'Cache-Control' => 'private, no-store' ) );
}

/**
 * Serve one tile. Browsers use this route if the public files are unavailable.
 *
 * @param WP_REST_Request $request Incoming request.
 */
function atquest_location_map_tile_request( WP_REST_Request $request ): WP_REST_Response {
	$service = atquest_location_map_request_service( $request );
	$path    = array_map( 'intval', $request->get_url_params() );
	if ( ! $service || ! atquest_location_map_tile_allowed( $service, $path['z'], $path['x'], $path['y'] ) ) {
		return atquest_location_map_denied();
	}
	$tile  = atquest_location_map_get_tile( $service, $path['z'], $path['x'], $path['y'] );
	$entry = is_array( $tile ) ? atquest_location_map_entry( $tile ) : null;
	atquest_location_map_index( atquest_location_map_tile_source( $service ), array( "{$path['z']}/{$path['x']}/{$path['y']}" => $entry ) );
	if ( ! $entry ) {
		return $tile;
	}
	$etag    = '"' . hash( 'sha256', $tile['body'] ) . '"';
	$matches = array_map( 'trim', explode( ',', (string) $request->get_header( 'if-none-match' ) ) );
	$same    = array_intersect( array( $etag, 'W/' . $etag, '*' ), $matches );
	return new WP_REST_Response(
		$same ? '' : $tile['body'],
		$same ? 304 : 200,
		array(
			'Content-Type'           => $tile['type'],
			'X-Content-Type-Options' => 'nosniff',
			'Cache-Control'          => 'public, max-age=' . max( 0, $tile['expires'] - time() ) . ', must-revalidate',
			'ETag'                   => $etag,
		)
	);
}

/**
 * Bypass JSON encoding exclusively for successful tile responses.
 *
 * @param bool             $served  Already handled.
 * @param WP_REST_Response $result  REST result.
 * @param WP_REST_Request  $request Incoming request.
 */
function atquest_location_map_serve_image( $served, $result, $request ): bool {
	if ( $served || ! str_starts_with( $request->get_route(), '/' . ATQUEST_LOCATION_MAP_ROUTE . '/tiles/' )
		|| ! in_array( $result->get_status(), array( 200, 304 ), true ) || ! is_string( $result->get_data() )
		|| ! isset( $result->get_headers()['ETag'] ) ) {
		return $served;
	}
	if ( 'HEAD' !== $request->get_method() && 200 === $result->get_status() ) {
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Verified raster bytes, served with nosniff.
	}
	return true;
}

/**
 * Determine the format from bytes, including the WebP container signature.
 *
 * @param string $body Response bytes.
 */
function atquest_location_map_image_type( string $body ): string {
	return match ( true ) {
		str_starts_with( $body, "\x89PNG\r\n\x1a\n" ) => 'image/png',
		str_starts_with( $body, "\xff\xd8\xff" ) => 'image/jpeg',
		str_starts_with( $body, 'RIFF' ) && 'WEBP' === substr( $body, 8, 4 ) => 'image/webp',
		default => '',
	};
}

/**
 * Fetch or revalidate one tile. Never forward upstream errors, URLs or validators.
 *
 * @param string $url     Resolved tile URL.
 * @param string $contact Site contact.
 * @param array  $old     Expired tile, if present.
 * @return array|WP_REST_Response Tile or public error.
 */
function atquest_location_map_fetch_tile( string $url, string $contact, array $old ) {
	$site    = home_url( '/' );
	$headers = array(
		'Referer'         => $site,
		'Accept-Encoding' => 'identity',
	);
	if ( ! empty( $old['etag'] ) ) {
		$headers['If-None-Match'] = $old['etag'];
	}
	if ( ! empty( $old['modified'] ) ) {
		$headers['If-Modified-Since'] = $old['modified'];
	}
	$response = atquest_location_map_remote_get(
		$url,
		array(
			'limit_response_size' => MB_IN_BYTES,
			'decompress'          => false,
			'user-agent'          => 'atQuest Location Map/' . ATQUEST_LOCATION_MAP_VERSION . ' (+' . $site . '; ' . $contact . ')',
			'headers'             => $headers,
		)
	);
	$code     = (int) wp_remote_retrieve_response_code( $response );
	$header   = static fn( $name ) => implode( ', ', (array) wp_remote_retrieve_header( $response, $name ) );
	$policy   = $header( 'cache-control' );
	$error    = new WP_REST_Response( array( 'message' => __( 'The provider could not supply a cacheable tile.', 'atquest-location-map' ) ), 502 );
	// OpenStreetMap sends a picture with status 200 to a site that it blocks.
	if ( preg_match( '/(?:^|,)\s*(private|no-store)\b/i', $policy ) || '' !== $header( 'x-blocked' ) ) {
		return $error;
	}
	if ( ! $code || $code >= 500 || in_array( $code, array( 408, 429 ), true ) ) {
		return atquest_location_map_usable_tile( $old ) ? $old : $error;
	}
	$reuse = 304 === $code && $old && ( $old['etag'] || $old['modified'] );
	$body  = $reuse ? $old['body'] : wp_remote_retrieve_body( $response );
	$type  = atquest_location_map_image_type( $body );
	if ( ! $reuse ) {
		$length = $header( 'content-length' );
		if ( 200 !== $code || ! $type || strlen( $body ) > MB_IN_BYTES
			|| ( '' !== $length && strlen( $body ) !== (int) $length ) ) {
			return $error;
		}
		// WordPress may truncate a chunked response at the byte limit.
		if ( MB_IN_BYTES === strlen( $body ) && '' === $length ) {
			$complete = match ( $type ) {
				'image/png' => str_ends_with( $body, "IEND\xae\x42\x60\x82" ),
				'image/jpeg' => str_ends_with( $body, "\xff\xd9" ),
				'image/webp' => MB_IN_BYTES === unpack( 'V', $body, 4 )[1] + 8,
			};
			if ( ! $complete ) {
				return $error;
			}
		}
	}

	$ttl = $reuse ? $old['ttl'] : WEEK_IN_SECONDS;
	if ( preg_match( '/(?:^|,)\s*no-cache\b/i', $policy ) ) {
		$ttl = 0;
	} elseif ( preg_match( '/(?:^|,)\s*s-maxage\s*=\s*"?(\d+)/i', $policy, $match )
		|| preg_match( '/(?:^|,)\s*max-age\s*=\s*"?(\d+)/i', $policy, $match ) ) {
		$ttl = (int) $match[1];
	} elseif ( '' !== $header( 'expires' ) ) {
		$date = strtotime( $header( 'date' ) );
		$ttl  = max( 0, (int) strtotime( $header( 'expires' ) ) - ( $date ? $date : time() ) );
	}
	$ttl   = min( $ttl, 2147483647 );
	$stale = $reuse && '' === $policy ? ( $old['stale'] ?? 0 ) : 0;
	if ( $ttl && ! preg_match( '/(?:^|,)\s*(?:must|proxy)-revalidate\b/i', $policy )
		&& preg_match( '/(?:^|,)\s*stale-while-revalidate\s*=\s*"?(\d+)/i', $policy, $match ) ) {
		$stale = (int) min( $match[1], 30 * DAY_IN_SECONDS );
	}
	$etag     = sanitize_text_field( $header( 'etag' ) );
	$modified = sanitize_text_field( $header( 'last-modified' ) );
	return array(
		'expires'  => time() + $ttl - max( 0, (int) $header( 'age' ) ),
		'ttl'      => $ttl,
		'stale'    => $stale,
		'etag'     => $reuse && '' === $etag ? $old['etag'] : $etag,
		'modified' => $reuse && '' === $modified ? $old['modified'] : $modified,
		'type'     => $type,
		'body'     => $body,
	);
}
