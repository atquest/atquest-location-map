<?php
/**
 * Shared block and shortcode output.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'atquest_location_map', 'atquest_location_map_shortcode' );
add_action( 'init', 'atquest_location_map_register_block' );
add_action( 'vc_before_init', 'atquest_location_map_register_wpbakery' );
add_action( 'enqueue_block_editor_assets', 'atquest_location_map_preview' );

/**
 * Expose the existing shortcode when WPBakery builds its element catalog.
 */
function atquest_location_map_register_wpbakery(): void {
	if ( ! function_exists( 'vc_map' ) ) {
		return;
	}
	vc_map(
		array(
			'name'   => __( 'atQuest Location Map', 'atquest-location-map' ),
			'base'   => 'atquest_location_map',
			'params' => array(
				array(
					'type'       => 'textfield',
					'heading'    => __( 'Height in pixels', 'atquest-location-map' ),
					'param_name' => 'height',
					'value'      => '600',
				),
				array(
					'type'       => 'textfield',
					'heading'    => __( 'Maximum initial zoom', 'atquest-location-map' ),
					'param_name' => 'zoom',
					'value'      => '9',
				),
				array(
					'type'       => 'dropdown',
					'heading'    => __( 'Show location list', 'atquest-location-map' ),
					'param_name' => 'list',
					'value'      => array(
						__( 'Yes', 'atquest-location-map' ) => 'true',
						__( 'No', 'atquest-location-map' ) => 'false',
					),
				),
			),
		)
	);
}

/**
 * Load JavaScript translations from the plugin or WordPress language packs.
 *
 * @param string $handle Registered script handle.
 */
function atquest_location_map_translations( string $handle ): void {
	wp_set_script_translations( $handle, 'atquest-location-map', dirname( ATQUEST_LOCATION_MAP_FILE ) . '/languages' );
}

/**
 * The editor uses only WordPress packages and local preview data.
 */
function atquest_location_map_register_block(): void {
	wp_register_script(
		'atquest-location-map-block',
		plugins_url( 'assets/block.js', ATQUEST_LOCATION_MAP_FILE ),
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n' ),
		ATQUEST_LOCATION_MAP_VERSION,
		true
	);
	atquest_location_map_translations( 'atquest-location-map-block' );
	register_block_type( dirname( ATQUEST_LOCATION_MAP_FILE ), array( 'render_callback' => 'atquest_location_map_render' ) );
}

/**
 * Keep tile configuration and location details out of the editor preview.
 */
function atquest_location_map_preview(): void {
	wp_localize_script(
		'atquest-location-map-block',
		'atquestLocationMapPreview',
		array(
			'count'    => count( atquest_location_map_locations() ),
			'settings' => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=atquest-location-map-settings' ) : '',
		)
	);
}

/**
 * Convert shortcode strings to block attributes.
 *
 * @param array|string $attributes Shortcode attributes.
 */
function atquest_location_map_shortcode( $attributes ): string {
	$attributes         = shortcode_atts(
		array(
			'height' => 600,
			'zoom'   => 9,
			'list'   => 'true',
		),
		$attributes,
		'atquest_location_map'
	);
	$attributes['list'] = ! in_array( strtolower( $attributes['list'] ), array( 'false', '0', 'off', 'no' ), true );
	return atquest_location_map_render( $attributes );
}

/**
 * Render the list even when the map cannot run.
 *
 * @param array $attributes Per-map options.
 */
function atquest_location_map_render( array $attributes ): string {
	$locations = atquest_location_map_locations();
	if ( ! $locations ) {
		return '<p class="atquest-location-map-notice">' . esc_html__( 'No locations to display.', 'atquest-location-map' ) . '</p>';
	}
	$tiles = atquest_location_map_tile_config( $locations );
	ob_start();
	?>
	<div class="atquest-location-map-container" role="region" aria-label="<?php esc_attr_e( 'Location map', 'atquest-location-map' ); ?>">
		<?php if ( $tiles ) : ?>
			<?php atquest_location_map_canvas( $attributes, $locations, $tiles ); ?>
		<?php elseif ( current_user_can( 'manage_options' ) ) : ?>
			<p role="status"><?php esc_html_e( 'The map provider is unavailable.', 'atquest-location-map' ); ?>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=atquest-location-map-settings' ) ); ?>"><?php esc_html_e( 'Check map settings', 'atquest-location-map' ); ?></a>
			</p>
		<?php endif; ?>
		<ul class="atquest-location-map-list">
			<?php foreach ( $locations as $location ) : ?>
				<li>
					<a href="<?php echo esc_url( $location['url'], array( 'http', 'https' ) ); ?>"><?php echo esc_html( $location['name'] ); ?></a>
					<?php if ( '' !== $location['place'] && $location['name'] !== $location['place'] ) : ?>
						<span aria-hidden="true">·</span> <?php echo esc_html( $location['place'] ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Enqueue assets only when a working map is rendered.
 *
 * @param array $attributes Per-map options.
 * @param array $locations Public pins.
 * @param array $tiles Validated tile configuration.
 */
function atquest_location_map_canvas( array $attributes, array $locations, array $tiles ): void {
	$height = max( 250, min( 1200, (int) ( $attributes['height'] ?? 600 ) ) );
	$assets = plugins_url( 'assets/', ATQUEST_LOCATION_MAP_FILE );

	wp_enqueue_style( 'atquest-location-map-leaflet', $assets . 'leaflet/leaflet.css', array(), '1.9.4' );
	wp_enqueue_style( 'atquest-location-map-style', $assets . 'map.css', array( 'atquest-location-map-leaflet' ), ATQUEST_LOCATION_MAP_VERSION );
	// The plugin version keeps browsers from combining an older cached copy with the current map script.
	wp_enqueue_script( 'atquest-location-map-leaflet', $assets . 'leaflet/leaflet.js', array(), '1.9.4-' . ATQUEST_LOCATION_MAP_VERSION, true );
	wp_enqueue_script( 'atquest-location-map-script', $assets . 'map.js', array( 'atquest-location-map-leaflet' ), ATQUEST_LOCATION_MAP_VERSION, true );

	$config = array(
		'locations' => $locations,
		'tiles'     => $tiles,
		'site'      => home_url( '/' ),
		'consent'   => $tiles['server'] ? 'none' : atquest_location_map_consent(),
		'category'  => atquest_location_map_category(),
		'zoom'      => max( 0, min( 30, (int) ( $attributes['zoom'] ?? 9 ) ) ),
		'list'      => $attributes['list'] ?? true,
		'icons'     => $assets . 'leaflet/images/',
		'zoomIn'    => __( 'Zoom in', 'atquest-location-map' ),
		'zoomOut'   => __( 'Zoom out', 'atquest-location-map' ),
		'close'     => __( 'Close popup', 'atquest-location-map' ),
		'error'     => __( 'Some map tiles could not load. You can still use the pins.', 'atquest-location-map' ),
	);
	?>
	<div class="atquest-location-map-prompt" hidden style="min-height: <?php echo (int) $height; ?>px">
		<p>
		<?php echo esc_html( atquest_location_map_disclosure( $tiles['provider'], $tiles['id'], $tiles['server'] ) ); ?>
		<?php if ( $tiles['privacy'] ) : ?>
			<a href="<?php echo esc_url( $tiles['privacy'], array( 'https' ) ); ?>" rel="noreferrer"><?php esc_html_e( 'Provider privacy policy', 'atquest-location-map' ); ?></a>
		<?php endif; ?>
		</p>
		<?php if ( $tiles['remember'] ) : ?>
			<label><input type="checkbox" autocomplete="off"> <?php esc_html_e( 'Remember my choice on this device for 6 months.', 'atquest-location-map' ); ?></label>
		<?php endif; ?>
		<button type="button"><?php esc_html_e( 'Load map', 'atquest-location-map' ); ?></button>
	</div>
	<div class="atquest-location-map-canvas" hidden tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Interactive map', 'atquest-location-map' ); ?>"
		style="height: <?php echo (int) $height; ?>px" data-atquest-location-map="<?php echo esc_attr( wp_json_encode( $config, JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>">
		<div class="atquest-location-map-hint" aria-hidden="true"><?php esc_html_e( 'Use two fingers to move the map.', 'atquest-location-map' ); ?></div>
	</div>
	<button class="atquest-location-map-off" type="button" hidden><?php esc_html_e( 'Turn off map', 'atquest-location-map' ); ?></button>
	<div role="status"></div>
	<noscript><p><?php esc_html_e( 'Enable JavaScript to use the interactive map. The locations are listed below.', 'atquest-location-map' ); ?></p></noscript>
	<?php
}
