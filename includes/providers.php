<?php
/**
 * Tile services and usage notes from the provider survey.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return the built-in services. Styles are URL components, never arbitrary input.
 */
function atquest_location_map_builtin_providers(): array {
	$osm      = '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>';
	$defaults = array(
		'styles'        => array( 'default' => __( 'Default', 'atquest-location-map' ) ),
		'default_style' => 'default',
		'min_zoom'      => 0,
		'max_zoom'      => 19,
		'bounds'        => null,
		'auth'          => 'none',
		'key_url'       => null,
		'key_steps'     => null,
		'domain_steps'  => null,
		'logo_required' => false,
		'checked'       => '2026-12-13',
		'server_cache'  => 'forbidden',
	);

	return array(
		'osm'           => array(
			'label'        => 'OpenStreetMap',
			'url'          => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			'attribution'  => $osm,
			'privacy_text' => __( 'Provider: OpenStreetMap Foundation, United Kingdom. According to its privacy policy it receives the IP address and referring website and uses a global network of cache servers. We measured no cookies.', 'atquest-location-map' ),
			'free_use'     => __( 'Free, without a service guarantee. OpenStreetMap discourages server caching and requires compliance with its tile usage policy.', 'atquest-location-map' ),
			'server_cache' => 'allowed',
			'terms_url'    => 'https://operations.osmfoundation.org/policies/tiles/',
			'privacy_url'  => 'https://osmfoundation.org/wiki/Privacy_Policy',
		) + $defaults,
		'pdok'          => array(
			'label'         => __( 'PDOK BRT (Netherlands only)', 'atquest-location-map' ),
			'url'           => 'https://service.pdok.nl/kadaster/brt-achtergrondkaart/wmts/v2_0/{style}/EPSG:3857/{z}/{x}/{y}.png',
			'styles'        => array(
				'standaard' => __( 'Standard', 'atquest-location-map' ),
				'grijs'     => __( 'Gray', 'atquest-location-map' ),
				'pastel'    => __( 'Pastel', 'atquest-location-map' ),
				'water'     => __( 'Water', 'atquest-location-map' ),
			),
			'default_style' => 'standaard',
			// Approximate viewport for the European Netherlands, not a coverage guarantee.
			'bounds'        => array( array( 50.75, 3.35 ), array( 53.56, 7.23 ) ),
			'attribution'   => '<a href="https://creativecommons.org/licenses/by/4.0/deed.en">CC-BY Kadaster ' . gmdate( 'Y' ) . '</a>',
			'privacy_text'  => __( 'Provider: Kadaster, the Netherlands. According to its privacy policy it records IP addresses and any referring website. The location of its servers is not stated. We measured no cookies.', 'atquest-location-map' ),
			'free_use'      => __( 'Free for commercial and personal use under CC BY 4.0. No server caching restriction was found.', 'atquest-location-map' ),
			'server_cache'  => 'allowed',
			'terms_url'     => 'https://www.kadaster.nl/zakelijk/registraties/basisregistraties/brt',
			'privacy_url'   => 'https://www.pdok.nl/privacy',
		) + $defaults,
		'maptiler'      => array(
			'label'         => 'MapTiler',
			'url'           => 'https://api.maptiler.com/maps/{style}/256/{z}/{x}/{y}.png?key={key}',
			'styles'        => array(
				'streets-v4' => __( 'Streets v4', 'atquest-location-map' ),
				'base-v4'    => __( 'Base v4', 'atquest-location-map' ),
			),
			'default_style' => 'streets-v4',
			'max_zoom'      => 22,
			'auth'          => 'key',
			'key_url'       => 'https://cloud.maptiler.com/account/keys/',
			'key_steps'     => array(
				__( 'Open API keys and select New key.', 'atquest-location-map' ),
				__( 'Set the domain restrictions below.', 'atquest-location-map' ),
				__( 'Save and copy the key.', 'atquest-location-map' ),
			),
			'domain_steps'  => array(
				__( 'Find Allowed HTTP origins in the key settings.', 'atquest-location-map' ),
				__( 'Enter one domain per line. Use example.org for the main domain and *.example.org for its subdomains.', 'atquest-location-map' ),
			),
			'attribution'   => '© <a href="https://www.maptiler.com/copyright/">MapTiler</a> ' . $osm,
			'logo_required' => true,
			'privacy_text'  => __( 'Provider: MapTiler, Switzerland. According to its documentation it uses a worldwide network and keeps security data for up to 2 months. We measured one session cookie, _cfuvid, without a valid key.', 'atquest-location-map' ),
			'free_use'      => __( '100,000 requests per month for non-commercial use only. Server caching requires a separate agreement.', 'atquest-location-map' ),
			'terms_url'     => 'https://www.maptiler.com/terms/cloud/',
			'privacy_url'   => 'https://www.maptiler.com/privacy-policy/',
		) + $defaults,
		'stadia'        => array(
			'label'         => 'Stadia Maps',
			'url'           => 'https://tiles-eu.stadiamaps.com/tiles/{style}/{z}/{x}/{y}.png',
			'styles'        => array(
				'alidade_smooth'      => __( 'Alidade Smooth', 'atquest-location-map' ),
				'alidade_smooth_dark' => __( 'Alidade Smooth Dark', 'atquest-location-map' ),
			),
			'default_style' => 'alidade_smooth',
			'max_zoom'      => 20,
			'auth'          => 'domain',
			'key_url'       => 'https://client.stadiamaps.com/dashboard/',
			'domain_steps'  => array(
				__( 'Open the dashboard.', 'atquest-location-map' ),
				__( 'Choose Manage Properties and select your website.', 'atquest-location-map' ),
				__( 'Add your domain under Authentication Configuration.', 'atquest-location-map' ),
			),
			'attribution'   => '<a href="https://stadiamaps.com/attribution/">© Stadia Maps</a> <a href="https://openmaptiles.org/">© OpenMapTiles</a> <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap</a>',
			'privacy_text'  => __( 'Provider: Stadia Maps, United States. This plugin uses its EU address. According to its documentation that traffic is processed in Frankfurt and Paris, and its map addresses use no cookies. We measured no cookies.', 'atquest-location-map' ),
			'free_use'      => __( '200,000 credits per month for non-commercial use only.', 'atquest-location-map' ),
			'terms_url'     => 'https://stadiamaps.com/terms-of-service/',
			'privacy_url'   => 'https://stadiamaps.com/privacy/privacy-policy/',
		) + $defaults,
		'thunderforest' => array(
			'label'         => 'Thunderforest',
			'url'           => 'https://api.thunderforest.com/{style}/{z}/{x}/{y}.png?apikey={key}',
			'styles'        => array(
				'cycle'     => __( 'Cycle', 'atquest-location-map' ),
				'transport' => __( 'Transport', 'atquest-location-map' ),
			),
			'default_style' => 'cycle',
			'max_zoom'      => 22,
			'auth'          => 'key',
			'key_url'       => 'https://manage.thunderforest.com/users/sign_in',
			'key_steps'     => array(
				__( 'Register or sign in.', 'atquest-location-map' ),
				__( 'Open the dashboard.', 'atquest-location-map' ),
				__( 'Copy the API key.', 'atquest-location-map' ),
			),
			'attribution'   => sprintf(
				/* translators: 1: linked map provider, 2: linked data provider. */
				esc_html__( 'Maps © %1$s, Data %2$s', 'atquest-location-map' ),
				'<a href="https://www.thunderforest.com/">Thunderforest</a>',
				$osm
			),
			'privacy_text'  => __( 'Provider: Thunderforest, United Kingdom. According to its data processing agreement it processes data in Germany and the United States and keeps IP logs for 45 days. We measured no cookies without a valid key.', 'atquest-location-map' ),
			'free_use'      => __( '150,000 tiles per month. Commercial use on the free plan is unconfirmed.', 'atquest-location-map' ),
			'terms_url'     => 'https://www.thunderforest.com/terms/',
			'privacy_url'   => 'https://www.thunderforest.com/privacy/',
		) + $defaults,
		'custom'        => array(
			'label'        => __( 'Custom', 'atquest-location-map' ),
			'url'          => '',
			'attribution'  => '',
			'privacy_text' => __( 'You chose this provider yourself. Check its privacy policy for the data it receives, its cookies and the countries involved.', 'atquest-location-map' ),
			'free_use'     => __( 'Check usage limits and permissions with your provider.', 'atquest-location-map' ),
			'server_cache' => 'confirm',
			'terms_url'    => '',
			'privacy_url'  => '',
		) + $defaults,
	);
}

/**
 * Allow developers to extend the catalog. Keep a working fallback for each built-in.
 */
function atquest_location_map_providers(): array {
	$providers = atquest_location_map_builtin_providers();
	$filtered  = apply_filters( 'atquest_location_map_providers', $providers );
	if ( is_array( $filtered ) ) {
		foreach ( $filtered as $id => $service ) {
			// The custom slot is populated exclusively from validated site settings.
			if ( 'custom' === $id || ( $providers[ $id ] ?? null ) === $service ) {
				continue;
			}
			if ( is_string( $id ) && preg_match( '/^[a-z][a-z0-9_-]*$/D', $id )
				&& is_array( $service ) && atquest_location_map_valid_provider( $service ) ) {
				// A filter can further restrict a built-in service, but cannot lift its ban.
				if ( 'forbidden' === ( $providers[ $id ]['server_cache'] ?? null ) ) {
					$service['server_cache'] = 'forbidden';
				}
				if ( ! is_string( $service['privacy_text'] ?? null ) || '' === trim( $service['privacy_text'] ) ) {
					$service['privacy_text'] = $providers['custom']['privacy_text'];
				}
				$service['attribution'] = atquest_location_map_attribution( $service['attribution'] );
				$providers[ $id ]       = $service;
			}
		}
	}
	return $providers;
}
