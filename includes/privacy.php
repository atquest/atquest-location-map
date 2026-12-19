<?php
/**
 * Consent integration and suggested privacy policy text.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', 'atquest_location_map_register_privacy' );

/**
 * Use the host instead of exposing a custom URL template.
 *
 * @param string $id      Provider ID.
 * @param array  $service Provider details.
 */
function atquest_location_map_provider_name( string $id, array $service ): string {
	return 'custom' === $id ? (string) wp_parse_url( $service['url'], PHP_URL_HOST ) : $service['label'];
}

/**
 * Share the visitor notice with the settings preview.
 *
 * @param string $name   Provider name or custom host.
 * @param string $id     Provider ID.
 * @param bool   $server Whether the site serves the tiles.
 */
function atquest_location_map_disclosure( string $name, string $id, bool $server ): string {
	if ( $server ) {
		/* translators: %s: tile provider name. */
		return sprintf( __( 'Your browser requests map tiles only from this website. The website obtains them from %s.', 'atquest-location-map' ), $name );
	}
	/* translators: %s: tile provider name. */
	$text = sprintf( __( 'Loading this map sends your IP address and this website’s address to %s.', 'atquest-location-map' ), $name );
	if ( 'maptiler' === $id ) {
		/* translators: %s: tile provider name. */
		$text .= ' ' . sprintf( __( '%s may place a cookie.', 'atquest-location-map' ), $name );
	}
	return $text;
}

/**
 * Detect the available consent plugins after WordPress loads them.
 */
function atquest_location_map_consent(): string {
	return atquest_location_map_select_consent(
		class_exists( 'COMPLIANZ', false ) || function_exists( 'cmplz_has_consent' ),
		function_exists( 'wp_has_consent' )
	);
}

/**
 * Complianz also publishes WP Consent API events. Use only its own decisions.
 *
 * @param bool $complianz Complianz is active.
 * @param bool $api       WP Consent API is available.
 */
function atquest_location_map_select_consent( bool $complianz, bool $api ): string {
	return $complianz ? 'complianz' : ( $api ? 'wp' : 'none' );
}

/**
 * Use the same category in the settings explanation and the browser.
 */
function atquest_location_map_category(): string {
	$category = apply_filters( 'atquest_location_map_consent_category', 'marketing' );
	return is_string( $category ) && sanitize_key( $category ) === $category && '' !== $category ? $category : 'marketing';
}

/**
 * Register the current suggestion with the WordPress policy guide.
 */
function atquest_location_map_register_privacy(): void {
	$content = atquest_location_map_privacy_content();
	if ( $content ) {
		wp_add_privacy_policy_content( __( 'atQuest Location Map', 'atquest-location-map' ), $content );
	}
}

/**
 * Describe the selected provider even while its API key is being configured.
 */
function atquest_location_map_privacy_content(): string {
	$tiles   = atquest_location_map_tiles();
	$id      = $tiles['provider'];
	$service = atquest_location_map_providers()[ $id ] ?? null;
	if ( 'custom' === $id ) {
		$service = atquest_location_map_custom( $tiles['custom'] );
	}
	if ( ! $service ) {
		return '';
	}
	$name   = atquest_location_map_provider_name( $id, $service );
	$lookup = atquest_location_map_geocoding();
	$html   = '<p class="privacy-policy-tutorial">' . esc_html__( 'This is a suggested text based on your current map settings. Check whether it matches your website. It is not legal advice.', 'atquest-location-map' ) . '</p>';
	if ( $lookup['enabled'] ) {
		/* translators: %s: host of the configured place search service. */
		$note  = sprintf( __( 'The plugin sends the place names of your locations to %s when an editor saves a page. Visitors’ data is not sent. If a place name relates to a person, mention this in your privacy policy.', 'atquest-location-map' ), wp_parse_url( $lookup['url'], PHP_URL_HOST ) );
		$html .= '<p class="privacy-policy-tutorial">' . esc_html( $note ) . '</p>';
	}
	$paragraphs = array();
	if ( 'server' === $tiles['loading'] ) {
		/* translators: %1$s: tile provider name. */
		$paragraphs[] = sprintf( __( 'Our website shows a map with data from %1$s. Your browser requests the map from our website. Our server obtains the map from %1$s and stores a copy. %1$s does not receive your IP address from us. Our server processes your IP address, as it does for every visit.', 'atquest-location-map' ), $name );
		$paragraphs[] = __( '“Turn off map” below a map turns off that map on the page you are viewing. It does not affect other pages.', 'atquest-location-map' );
	} else {
		/* translators: 1: tile provider name, 2: provider privacy policy URL. */
		$paragraphs[] = sprintf( __( 'Our website shows a map from %1$s. The map loads only after you choose to load it or accept it in our consent banner. Your browser then contacts %1$s directly. %1$s receives your IP address, the address of our website, technical browser data and the map area you view. Read the privacy policy of %1$s: %2$s.', 'atquest-location-map' ), $name, $service['privacy_url'] );
		if ( 'maptiler' === $id ) {
			/* translators: %s: tile provider name. */
			$paragraphs[] = sprintf( __( '%s may place a cookie named _cfuvid. It expires when you close your browser.', 'atquest-location-map' ), $name );
		}
		if ( true === $tiles['remember'] ) {
			$paragraphs[] = __( 'If you ask us to remember your choice, we store the name of the map provider and an expiry date in your browser for up to 6 months.', 'atquest-location-map' );
		}
		/* translators: %s: tile provider name. */
		$paragraphs[] = sprintf( __( '“Turn off map” below a map turns off that map on the page you are viewing and deletes a remembered choice. If you accepted the map in our consent banner, withdraw your consent there. Until you do, the map loads again on the next page that shows it. Data already sent to %s is covered by its own privacy policy.', 'atquest-location-map' ), $name );
	}
	foreach ( $paragraphs as $paragraph ) {
		$html .= '<p>' . esc_html( $paragraph ) . '</p>';
	}
	return $html;
}
