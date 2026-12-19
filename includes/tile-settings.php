<?php
/**
 * Tile selection and separate site credentials.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the two options on the existing administrator-only form.
 */
function atquest_location_map_register_tiles(): void {
	register_setting(
		'atquest_location_map_settings',
		'atquest_location_map_tiles',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'atquest_location_map_sanitize_tiles',
		)
	);
	// options.php does not specify autoload on first save. Create the empty option explicitly.
	if ( current_user_can( 'manage_options' ) && false === get_option( 'atquest_location_map_keys' ) ) {
		add_option( 'atquest_location_map_keys', array(), '', false );
	}
	register_setting(
		'atquest_location_map_settings',
		'atquest_location_map_keys',
		array(
			'type'              => 'array',
			'show_in_rest'      => false,
			'sanitize_callback' => 'atquest_location_map_sanitize_keys',
		)
	);
	add_settings_section(
		'atquest_location_map_tiles',
		__( 'Map tiles', 'atquest-location-map' ),
		'atquest_location_map_tile_fields',
		'atquest-location-map-settings'
	);
}

/**
 * Prefer deployment configuration over both stored and test keys.
 *
 * @param string $id Provider ID.
 */
function atquest_location_map_key_constant( string $id ): string {
	return match ( $id ) {
		'maptiler' => 'ATQUEST_LOCATION_MAP_KEY_MAPTILER',
		'thunderforest' => 'ATQUEST_LOCATION_MAP_KEY_THUNDERFOREST',
		default => '',
	};
}

/**
 * Accept bounded, URL-safe tokens only.
 *
 * @param mixed $value Candidate key.
 */
function atquest_location_map_valid_key( $value ): bool {
	return is_string( $value ) && preg_match( '/^[a-zA-Z0-9._~-]{8,256}$/D', $value );
}

/**
 * Resolve a credential without ever falling back from an invalid override.
 *
 * @param string $id    Provider ID.
 * @param string $trial Optional unsaved key.
 */
function atquest_location_map_key( string $id, string $trial = '' ): string {
	$name = atquest_location_map_key_constant( $id );
	$key  = match ( true ) {
		$name && defined( $name ) => constant( $name ),
		'' !== $trial => $trial,
		default => get_option( 'atquest_location_map_keys', array() )[ $id ] ?? '',
	};
	return atquest_location_map_valid_key( $key ) ? $key : '';
}

/**
 * The output has the same key fields as the form, so a second pass is safe.
 *
 * @param mixed $input Submitted credentials and optional removal flags.
 */
function atquest_location_map_sanitize_keys( $input ): array {
	$keys = get_option( 'atquest_location_map_keys', array() );
	if ( ! current_user_can( 'manage_options' ) || ! is_array( $input ) ) {
		return $keys;
	}
	foreach ( atquest_location_map_providers() as $id => $service ) {
		$name = atquest_location_map_key_constant( $id );
		if ( 'key' !== $service['auth'] || ( $name && defined( $name ) ) ) {
			continue;
		}
		$value = $input[ $id ] ?? '';
		if ( '1' === ( $input['_remove'][ $id ] ?? '' ) ) {
			unset( $keys[ $id ] );
		} elseif ( atquest_location_map_valid_key( $value ) ) {
			$keys[ $id ] = $value;
		} elseif ( '' !== $value ) {
			add_settings_error(
				'atquest_location_map_keys',
				'atquest_location_map_invalid_key',
				/* translators: %s: tile provider name. */
				sprintf( __( '%s: Invalid API key. Use 8 to 256 letters, digits or . _ ~ - without spaces. The previous key was kept.', 'atquest-location-map' ), esc_html( $service['label'] ) )
			);
		}
	}
	return $keys;
}

/**
 * Read site preferences without including secrets.
 */
function atquest_location_map_tiles(): array {
	return get_option( 'atquest_location_map_tiles', array() ) + array(
		'provider' => 'osm',
		'styles'   => array(),
		'loading'  => 'direct',
		'autoload' => false,
		'remember' => false,
		'contact'  => '',
		'confirm'  => array(),
		'limit_mb' => 200,
		'custom'   => array(),
	);
}

/**
 * Validate the editable subset of the custom provider as one unit.
 *
 * @param mixed $input Custom fields.
 */
function atquest_location_map_custom( $input ): ?array {
	$url    = $input['url'] ?? '';
	$credit = atquest_location_map_attribution( $input['attribution'] ?? '' );
	$zoom   = $input['max_zoom'] ?? '';
	if ( ! atquest_location_map_valid_template( $url ) || '' === $credit
		|| ( ! is_int( $zoom ) && ! is_string( $zoom ) ) || ! ctype_digit( (string) $zoom ) || (int) $zoom > 30 ) {
		return null;
	}
	$custom = array(
		'url'         => $url,
		'attribution' => $credit,
		'max_zoom'    => (int) $zoom,
	);
	foreach ( array( 'terms_url', 'privacy_url' ) as $field ) {
		$link = $input[ $field ] ?? '';
		if ( '' !== $link && ! atquest_location_map_https( $link ) ) {
			return null;
		}
		$custom[ $field ] = $link;
	}
	return $custom;
}

/**
 * Keep each provider's style when switching. Reject incomplete active services.
 *
 * @param mixed $input Submitted preferences.
 */
function atquest_location_map_sanitize_tiles( $input ): array {
	$providers = atquest_location_map_providers();
	$tiles     = atquest_location_map_tiles();
	$id        = $input['provider'] ?? '';
	if ( ! is_string( $id ) || ! isset( $providers[ $id ] ) ) {
		add_settings_error( 'atquest_location_map_tiles', 'atquest_location_map_provider', __( 'Select a listed tile provider. The previous selection was kept.', 'atquest-location-map' ) );
		return $tiles;
	}
	$custom = atquest_location_map_custom( $input['custom'] ?? array() );
	if ( 'custom' === $id && ! $custom ) {
		add_settings_error( 'atquest_location_map_tiles', 'atquest_location_map_custom', __( 'Enter a public HTTPS template on port 443 with {z}, {x} and {y}, attribution and a maximum zoom from 0 to 30. Optional links must use HTTPS. The previous settings were kept.', 'atquest-location-map' ) );
		return $tiles;
	}
	$styles = array();
	foreach ( $providers as $slug => $service ) {
		$style           = $input['styles'][ $slug ] ?? $tiles['styles'][ $slug ] ?? '';
		$styles[ $slug ] = is_string( $style ) && isset( $service['styles'][ $style ] ) ? $style : $service['default_style'];
	}
	$email   = $input['contact'] ?? '';
	$limit   = $input['limit_mb'] ?? 200;
	$service = $providers[ $id ];
	if ( 'custom' === $id ) {
		$service = $custom + $service;
	}
	$choice = array(
		'provider' => $id,
		'styles'   => $styles,
		'custom'   => $custom ?? $tiles['custom'],
		'loading'  => 'server' === ( $input['loading'] ?? '' ) ? 'server' : 'direct',
		'autoload' => false,
		'contact'  => is_string( $email ) && is_email( $email ) ? $email : '',
		'limit_mb' => is_numeric( $limit ) ? max( 10, min( 2048, (int) $limit ) ) : 200,
		'confirm'  => array(),
	);
	if ( 'server' === $choice['loading'] ) {
		$choice['autoload'] = in_array( $input['autoload'] ?? false, array( true, '1' ), true );
		// WordPress sanitizes twice on first save. Bind permission to the specific service and terms.
		$token = atquest_location_map_permission_token( $id, $service );
		if ( 'confirm' === $service['server_cache'] && in_array( $input['confirm'][ $id ] ?? '', array( '1', $token ), true ) ) {
			$choice['confirm'][ $id ] = $token;
		}
		if ( ! atquest_location_map_can_proxy( $choice, $service ) ) {
			add_settings_error( 'atquest_location_map_tiles', 'atquest_location_map_loading', __( 'To load tiles through this website, choose a provider that permits it, confirm permission if requested and enter a valid contact email. The previous settings were kept.', 'atquest-location-map' ) );
			return $tiles;
		}
	} elseif ( ! $service['privacy_url'] ) {
		add_settings_error( 'atquest_location_map_tiles', 'atquest_location_map_privacy', __( 'Enter the provider’s HTTPS privacy policy URL for direct loading. The previous settings were kept.', 'atquest-location-map' ) );
		return $tiles;
	}
	$choice['remember'] = 'direct' === $choice['loading'] && in_array( $input['remember'] ?? false, array( true, '1', 1 ), true );
	return $choice;
}

/**
 * Bind consent to the template before substituting the style or API key.
 *
 * @param string $id      Provider ID.
 * @param array  $service Provider definition.
 */
function atquest_location_map_permission_token( string $id, array $service ): string {
	return wp_hash( implode( '|', array( $id, $service['url'], $service['terms_url'] ) ) );
}

/**
 * Check the live policy both on save and on every request.
 *
 * @param array $tiles   Site preferences.
 * @param array $service Provider before URL expansion.
 */
function atquest_location_map_can_proxy( array $tiles, array $service ): bool {
	return 'server' === $tiles['loading'] && is_string( $tiles['contact'] ) && is_email( $tiles['contact'] )
		&& ( 'allowed' === $service['server_cache'] || ( 'confirm' === $service['server_cache']
			&& ( $tiles['confirm'][ $tiles['provider'] ] ?? '' ) === atquest_location_map_permission_token( $tiles['provider'], $service ) ) );
}

/**
 * Resolve the saved service, or a specific service for a connection test.
 * Never use this result to populate the settings form: the URL may contain a key.
 *
 * @param string $id    Optional test provider.
 * @param string $trial Optional unsaved test key.
 */
function atquest_location_map_active_provider( string $id = '', string $trial = '' ): ?array {
	$tiles   = atquest_location_map_tiles();
	$testing = '' !== $id;
	$id      = $testing ? $id : $tiles['provider'];
	$service = atquest_location_map_providers()[ $id ] ?? null;
	if ( ! $service ) {
		return null;
	}
	if ( 'custom' === $id ) {
		$custom = atquest_location_map_custom( $tiles['custom'] );
		if ( ! $custom ) {
			return null;
		}
		$service = $custom + $service;
	}
	$server = 'server' === $tiles['loading'];
	if ( ! $testing && ( $server ? ! atquest_location_map_can_proxy( $tiles, $service ) : ! $service['privacy_url'] ) ) {
		return null;
	}
	$key = 'key' === $service['auth'] ? atquest_location_map_key( $id, $trial ) : '';
	if ( 'key' === $service['auth'] && '' === $key ) {
		return null;
	}
	$style            = $tiles['styles'][ $id ] ?? '';
	$service['style'] = isset( $service['styles'][ $style ] ) ? $style : $service['default_style'];
	$service['url']   = strtr(
		$service['url'],
		array(
			'{style}' => $service['style'],
			'{key}'   => rawurlencode( $key ),
		)
	);
	return array(
		'id'       => $id,
		'remember' => ! $server && true === $tiles['remember'],
		'autoload' => $server && true === $tiles['autoload'],
		'loading'  => $tiles['loading'],
		'contact'  => $tiles['contact'],
		'limit_mb' => max( 10, min( 2048, (int) $tiles['limit_mb'] ) ),
	) + $service;
}

add_action( 'update_option_atquest_location_map_tiles', 'atquest_location_map_reset_tiles', 10, 2 );

/**
 * Remove obsolete layers and apply smaller quotas when settings change.
 *
 * @param array $old   Previous preferences.
 * @param array $saved Saved preferences.
 */
function atquest_location_map_reset_tiles( array $old, array $saved ): void {
	$id = $saved['provider'];
	if ( $id !== $old['provider'] || ( $old['loading'] ?? 'direct' ) !== ( $saved['loading'] ?? 'direct' )
		|| ( $old['styles'][ $id ] ?? null ) !== ( $saved['styles'][ $id ] ?? null )
		|| ( 'custom' === $id && ( $old['custom']['url'] ?? '' ) !== ( $saved['custom']['url'] ?? '' ) ) ) {
		$success = atquest_location_map_clear_storage();
	} elseif ( ( $saved['limit_mb'] ?? 200 ) < ( $old['limit_mb'] ?? 200 ) ) {
		$limit   = $saved['limit_mb'] * MB_IN_BYTES;
		$usage   = atquest_location_map_storage_usage( $limit );
		$success = null !== $usage && $usage <= $limit;
	} else {
		return;
	}
	if ( ! $success && function_exists( 'add_settings_error' ) ) {
		add_settings_error( 'atquest_location_map_tiles', 'atquest_location_map_storage', __( 'Could not clean up stored tiles. Check the uploads directory permissions and clear tile storage.', 'atquest-location-map' ) );
	}
}
