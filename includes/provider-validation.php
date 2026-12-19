<?php
/**
 * Validation shared by the provider filter and site settings.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keep only attribution text and links with an HTTPS destination.
 *
 * @param mixed $html Provider credit.
 */
function atquest_location_map_attribution( $html ): string {
	if ( ! is_string( $html ) || '' === atquest_location_map_cell( $html ) ) {
		return '';
	}
	$html = wp_kses( $html, array( 'a' => array( 'href' => true ) ), array( 'https' ) );
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( 'a' ) ) {
		if ( ! atquest_location_map_https( $tags->get_attribute( 'href' ) ) ) {
			$tags->remove_attribute( 'href' );
		}
	}
	return trim( $tags->get_updated_html() );
}

/**
 * Require a complete HTTPS URL without embedded credentials.
 *
 * @param mixed $url Candidate link.
 */
function atquest_location_map_https( $url ): bool {
	return is_string( $url ) && str_starts_with( $url, 'https://' ) && filter_var( $url, FILTER_VALIDATE_URL )
		&& null === wp_parse_url( $url, PHP_URL_USER ) && ! str_contains( $url, '\\' );
}

/**
 * Reject local and special-use IPv4 ranges, including on PHP 8.1.
 *
 * @param string $ip Address returned by the resolver.
 */
function atquest_location_map_public_ip( string $ip ): bool {
	return filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE )
		&& (int) $ip < 224
		&& ! preg_match( '/^(?:100\.(?:6[4-9]|[7-9]\d|1[01]\d|12[0-7])|192\.(?:0\.[02]|88\.99)|198\.(?:1[89]|51\.100)|203\.0\.113)\./D', $ip );
}

/**
 * Check the literal address without doing DNS lookups on a page view.
 * Require a fixed public hostname or a canonical public IPv4 address.
 *
 * @param mixed $url Tile or search URL with placeholders expanded.
 */
function atquest_location_map_service_url( $url ): bool {
	if ( ! atquest_location_map_https( $url ) || str_contains( $url, '#' )
		|| ! preg_match( '~^https://([a-zA-Z0-9.-]+)(?::443)?(?:[/?]|$)~', $url, $parts ) ) {
		return false;
	}
	$host = strtolower( $parts[1] );
	return atquest_location_map_public_ip( $host ) || (
		preg_match( '/\.[a-z][a-z0-9-]*$/D', $host )
		&& ! preg_match( '/\.(?:localhost|local|internal|lan|home|0x[a-f0-9]+)$/D', $host )
	);
}

/**
 * Check every IPv4 answer, including the home host that WordPress exempts.
 * Only accept global unicast IPv6 records alongside the IPv4 answers.
 *
 * @param string $host Fixed service host.
 */
function atquest_location_map_public_host( string $host ): bool {
	if ( atquest_location_map_public_ip( $host ) ) {
		return true;
	}
	if ( ! function_exists( 'gethostbynamel' ) || ! function_exists( 'dns_get_record' ) ) {
		return false;
	}
	$addresses = gethostbynamel( $host );
	if ( ! $addresses ) {
		return false;
	}
	foreach ( $addresses as $address ) {
		if ( ! atquest_location_map_public_ip( $address ) ) {
			return false;
		}
	}
	$records = dns_get_record( $host, DNS_AAAA );
	if ( false === $records ) {
		return false;
	}
	foreach ( $records as $record ) {
		if ( isset( $record['ipv6'] ) && ! preg_match( '/^[23][a-f0-9]{3}:/i', $record['ipv6'] ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Apply one policy to the connection test, search and tile route. Check DNS
 * immediately before WordPress validates a live request, never on a page view
 * or for responses already supplied by an HTTP cache.
 *
 * @param string $url  Expanded URL.
 * @param array  $args WordPress request arguments.
 * @return array|WP_Error HTTP response or a transport failure.
 */
function atquest_location_map_remote_get( string $url, array $args ) {
	$host  = wp_parse_url( $url, PHP_URL_HOST );
	$known = array( ATQUEST_LOCATION_MAP_ENDPOINT );
	foreach ( atquest_location_map_builtin_providers() as $service ) {
		$known[] = $service['url'];
	}
	// Some hosts disable DNS functions. That must not break the services this plugin ships with.
	$trusted = in_array( $host, array_map( static fn( $service ) => wp_parse_url( $service, PHP_URL_HOST ), $known ), true );
	$error   = new WP_Error( 'atquest_location_map_unsafe_url', __( 'Use a public HTTPS service on port 443.', 'atquest-location-map' ) );
	if ( ! atquest_location_map_service_url( $url ) ) {
		return $error;
	}
	$args['redirection'] = 0;
	$args['timeout']     = 8;
	$check               = static function ( $response, $options, $target ) use ( $url, $error, $host, $trusted ) {
		if ( false === $response && $target === $url && ! $trusted && ! atquest_location_map_public_host( $host ) ) {
			return $error;
		}
		return $response;
	};
	add_filter( 'pre_http_request', $check, PHP_INT_MAX, 3 );
	try {
		return wp_safe_remote_get( $url, $args );
	} finally {
		remove_filter( 'pre_http_request', $check, PHP_INT_MAX );
	}
}

/**
 * Check placeholders before substitution. Keep the host independent of the key.
 *
 * @param mixed $url   Template.
 * @param bool  $key   Whether a key is required.
 * @param bool  $style Whether styles are supported.
 */
function atquest_location_map_valid_template( $url, bool $key = false, bool $style = false ): bool {
	if ( ! is_string( $url ) || ! str_contains( $url, '{z}' ) || ! str_contains( $url, '{x}' ) || ! str_contains( $url, '{y}' )
		|| str_contains( $url, '{key}' ) !== $key || ( ! $style && str_contains( $url, '{style}' ) )
		|| ! preg_match( '~^https://[^/?{]+[/?]~', $url ) ) {
		return false;
	}
	$example = str_replace( array( '{x}', '{y}', '{z}', '{key}', '{style}' ), '1', $url );
	return ! strpbrk( $example, '{}' ) && atquest_location_map_service_url( $example );
}

/**
 * Validate the southwest and northeast corners.
 *
 * @param mixed $bounds Optional Leaflet bounds.
 */
function atquest_location_map_valid_bounds( $bounds ): bool {
	if ( null === $bounds ) {
		return true;
	}
	if ( ! is_array( $bounds ) || ! array_is_list( $bounds ) || 2 !== count( $bounds ) ) {
		return false;
	}
	foreach ( $bounds as $point ) {
		if ( ! is_array( $point ) || ! array_is_list( $point ) || 2 !== count( $point )
			|| ! atquest_location_map_point( $point[0], $point[1] ) ) {
			return false;
		}
	}
	return $bounds[0][0] < $bounds[1][0] && $bounds[0][1] < $bounds[1][1];
}

/**
 * Check the complete record before reading any filtered values in the UI.
 *
 * @param array $service Candidate provider.
 */
function atquest_location_map_valid_provider( array $service ): bool {
	static $fields;
	$fields ??= array_diff( array_keys( atquest_location_map_builtin_providers()['osm'] ), array( 'privacy_text' ) );
	if ( array_diff( $fields, array_keys( $service ) ) ) {
		return false;
	}
	foreach ( array( 'label', 'free_use', 'checked', 'default_style' ) as $field ) {
		if ( ! is_string( $service[ $field ] ) || '' === trim( $service[ $field ] ) ) {
			return false;
		}
	}
	$auth = $service['auth'];
	if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $service['checked'] )
		|| ! in_array( $auth, array( 'none', 'domain', 'key' ), true )
		|| ! in_array( $service['server_cache'], array( 'allowed', 'forbidden', 'confirm' ), true )
		|| ! is_bool( $service['logo_required'] ) || ! atquest_location_map_valid_bounds( $service['bounds'] )
		|| ! is_int( $service['min_zoom'] ) || ! is_int( $service['max_zoom'] )
		|| $service['min_zoom'] < 0 || $service['max_zoom'] > 30 || $service['min_zoom'] > $service['max_zoom']
		|| ! is_array( $service['styles'] ) || ! isset( $service['styles'][ $service['default_style'] ] )
		|| ! atquest_location_map_valid_template( $service['url'], 'key' === $auth, true )
		|| ( count( $service['styles'] ) > 1 && ! str_contains( $service['url'], '{style}' ) )
		|| '' === atquest_location_map_attribution( $service['attribution'] ) ) {
		return false;
	}
	foreach ( $service['styles'] as $id => $label ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $id ) || ! is_string( $label ) || '' === trim( $label ) ) {
			return false;
		}
	}
	foreach ( array( 'terms_url', 'privacy_url', 'key_url' ) as $field ) {
		if ( 'key_url' === $field && 'none' === $auth && null === $service[ $field ] ) {
			continue;
		}
		if ( ! atquest_location_map_https( $service[ $field ] ) ) {
			return false;
		}
	}
	foreach ( array(
		'key_steps'    => 'key',
		'domain_steps' => 'domain',
	) as $field => $required ) {
		$steps = $service[ $field ];
		if ( null === $steps && $auth !== $required ) {
			continue;
		}
		if ( ! is_array( $steps ) || ! $steps || ! array_is_list( $steps ) ) {
			return false;
		}
		foreach ( $steps as $step ) {
			if ( ! is_string( $step ) || '' === trim( $step ) ) {
				return false;
			}
		}
	}
	return true;
}
