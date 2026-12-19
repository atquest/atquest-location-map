<?php
/**
 * Location meta box and editor feedback.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

add_action( 'add_meta_boxes', 'atquest_location_map_add_box', 10, 2 );
add_action( 'wp_after_insert_post', 'atquest_location_map_save_form', 20, 2 );
add_action( 'rest_api_init', 'atquest_location_map_editor_routes' );
add_action(
	'init',
	static function () {
		add_action( 'rest_after_insert_' . atquest_location_map_source()['post_type'], 'atquest_location_map_save_rest', 20, 2 );
	}
);
add_action( 'admin_notices', 'atquest_location_map_show_notice' );

/**
 * Register the box only for the selected content.
 *
 * @param string $post_type Editor post type.
 * @param mixed  $post      Post or other object being edited.
 */
function atquest_location_map_add_box( $post_type, $post ): void {
	if ( $post instanceof WP_Post && atquest_location_map_matches_source( $post ) ) {
		add_meta_box(
			'atquest-location-map-box',
			__( 'Map location', 'atquest-location-map' ),
			'atquest_location_map_render_box',
			$post_type,
			'side'
		);
	}
}

/**
 * Explain what happens if a coordinate pair fails validation.
 */
function atquest_location_map_coordinate_error(): string {
	return __( 'Invalid coordinates. Enter latitude from -90 to 90 and longitude from -180 to 180. The previous location is unchanged.', 'atquest-location-map' );
}

/**
 * Register a read-only status endpoint for the post editor.
 */
function atquest_location_map_editor_routes(): void {
	register_rest_route(
		ATQUEST_LOCATION_MAP_ROUTE,
		'/location/(?P<id>[1-9][0-9]*)',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => static function ( WP_REST_Request $request ) {
				$post = get_post( (int) $request->get_url_params()['id'] );
				return $post && current_user_can( 'edit_post', $post->ID ) && atquest_location_map_matches_source( $post );
			},
			'callback'            => static function ( WP_REST_Request $request ) {
				$post = get_post( (int) $request->get_url_params()['id'] );
				return new WP_REST_Response( atquest_location_map_status( $post ), 200, array( 'Cache-Control' => 'private, no-store' ) );
			},
		)
	);
}

/**
 * Use the same text and link on initial render and after a block editor save.
 *
 * @param WP_Post $post Edited post.
 */
function atquest_location_map_status( WP_Post $post ): array {
	$place   = atquest_location_map_fields( $post )['place'];
	$point   = atquest_location_map_current_point( $post->ID, $place );
	$message = __( 'This post has no map location yet.', 'atquest-location-map' );
	$url     = '';
	if ( $point ) {
		$message  = atquest_location_map_manual_point( $post->ID )
			? __( 'Manual location', 'atquest-location-map' ) : __( 'Location from place name', 'atquest-location-map' );
		$message .= sprintf( ' (%s, %s)', $point['lat'], $point['lng'] );
		$url      = add_query_arg(
			array(
				'mlat' => $point['lat'],
				'mlon' => $point['lng'],
			),
			'https://www.openstreetmap.org/'
		);
	}
	$notice = get_transient( atquest_location_map_notice_key( $post->ID ) );
	return array(
		'place'   => $place,
		'message' => $notice ? $notice : $message,
		'url'     => $url,
	);
}

/**
 * Show the current place, source and manual override.
 *
 * @param WP_Post $post Post being edited.
 */
function atquest_location_map_render_box( WP_Post $post ): void {
	$status = atquest_location_map_status( $post );
	$manual = atquest_location_map_manual_point( $post->ID );
	// Keep very small coordinates in decimal notation on subsequent saves.
	$value = $manual ? sprintf( '%.12F, %.12F', $manual['lat'], $manual['lng'] ) : '';
	$value = preg_replace( '/\.?0+(?=,|$)/', '', $value );

	wp_nonce_field( 'atquest_location_map_save_' . $post->ID, 'atquest_location_map_nonce' );
	$block        = get_current_screen() && get_current_screen()->is_block_editor();
	$dependencies = $block ? array( 'wp-data', 'wp-api-fetch', 'wp-dom-ready', 'wp-i18n' ) : array( 'wp-i18n' );
	wp_enqueue_script( 'atquest-location-map-editor', plugins_url( 'assets/editor.js', ATQUEST_LOCATION_MAP_FILE ), $dependencies, ATQUEST_LOCATION_MAP_VERSION, true );
	atquest_location_map_translations( 'atquest-location-map-editor' );
	?>
	<?php if ( 'field' === atquest_location_map_source()['place_source'] ) : ?>
		<p><label><?php esc_html_e( 'Place', 'atquest-location-map' ); ?>
		<input class="widefat" type="text" name="atquest_location_map_place" value="<?php echo esc_attr( $status['place'] ); ?>"></label></p>
	<?php else : ?>
		<p><?php esc_html_e( 'Place', 'atquest-location-map' ); ?>
			<strong id="atquest-location-map-place"><?php echo esc_html( $status['place'] ); ?></strong>
		</p>
	<?php endif; ?>
	<p id="atquest-location-map-status" role="status"
		data-route="<?php echo esc_attr( $block ? rest_get_route_for_post( $post ) : '' ); ?>"
		data-path="<?php echo esc_attr( '/' . ATQUEST_LOCATION_MAP_ROUTE . '/location/' . $post->ID ); ?>">
		<span><?php echo esc_html( $status['message'] ); ?></span>
		<a href="<?php echo esc_url( $status['url'] ); ?>" <?php echo $status['url'] ? '' : 'hidden'; ?> target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'View on OpenStreetMap', 'atquest-location-map' ); ?>
		</a>
	</p>
	<p><label for="atquest-location-map-coordinates"><?php esc_html_e( 'Latitude, longitude', 'atquest-location-map' ); ?></label>
	<input id="atquest-location-map-coordinates" class="widefat" type="text" name="atquest_location_map_coordinates" value="<?php echo esc_attr( $value ); ?>" aria-describedby="atquest-location-map-help atquest-location-map-error"></p>
	<p id="atquest-location-map-error" role="alert" hidden><?php echo esc_html( atquest_location_map_coordinate_error() ); ?></p>
	<p id="atquest-location-map-help" class="description"><?php esc_html_e( 'Example: 12.34, -56.78 or 12,34; -56,78. Clear the field to remove the override and use the place name if geocoding is enabled.', 'atquest-location-map' ); ?></p>
	<?php
}

/**
 * Scope notices to one editor and one post, including across a redirect.
 *
 * @param int $post_id Post ID.
 */
function atquest_location_map_notice_key( int $post_id ): string {
	return 'atquest_location_map_notice_' . get_current_user_id() . '_' . $post_id;
}

/**
 * Display a pending save error once in the post editor.
 */
function atquest_location_map_show_notice(): void {
	$screen = get_current_screen();
	// Saving meta boxes reloads the block editor in the background, which would consume the notice unseen.
	if ( ! $screen || 'post' !== $screen->base || $screen->is_block_editor() || ! get_the_ID() ) {
		return;
	}
	$key     = atquest_location_map_notice_key( get_the_ID() );
	$message = get_transient( $key );
	if ( $message ) {
		delete_transient( $key );
		wp_admin_notice( esc_html( $message ), array( 'type' => 'error' ) );
	}
}

/**
 * Only interactive edits of one matching post can trigger a lookup.
 *
 * @param WP_Post $post Saved post.
 */
function atquest_location_map_can_save( WP_Post $post ): bool {
	return ! ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
		&& ! ( defined( 'WP_IMPORTING' ) && WP_IMPORTING )
		&& ! ( defined( 'WP_CLI' ) && WP_CLI )
		&& ! wp_doing_cron()
		&& ! wp_is_post_revision( $post->ID ) && ! wp_is_post_autosave( $post->ID )
		&& current_user_can( 'edit_post', $post->ID ) && atquest_location_map_matches_source( $post );
}

/**
 * Gutenberg submits an active meta box separately. Wait for its pending values.
 *
 * @param WP_Post         $post    Saved post.
 * @param WP_REST_Request $request REST save.
 */
function atquest_location_map_save_rest( WP_Post $post, WP_REST_Request $request ): void {
	if ( '1' === $request->get_header( 'X-AtQuest-Location-Box' ) || $request->has_param( 'bulk_edit' )
		|| '/batch/v1' === ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ) || ! atquest_location_map_can_save( $post ) ) {
		return;
	}
	// Only the single post and creation routes qualify, never autosaves or revisions.
	$route = rest_get_route_for_post( $post );
	if ( $route && in_array( untrailingslashit( $request->get_route() ), array( $route, dirname( $route ) ), true ) ) {
		atquest_location_map_lookup_post( $post );
	}
}

/**
 * Quick Edit carries its own nonce and never changes the box fields.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Saved post.
 */
function atquest_location_map_save_form( int $post_id, WP_Post $post ): void {
	if ( isset( $_REQUEST['bulk_edit'] ) || isset( $_POST['bulk_edit'] ) ) {
		return;
	}
	if ( isset( $_POST['atquest_location_map_nonce'] ) ) {
		atquest_location_map_save_box( $post_id, $post );
		return;
	}
	// A classic edit can move a post under the selected parent before it has a box.
	$quick   = isset( $_POST['action'], $_POST['_inline_edit'] ) && is_string( $_POST['_inline_edit'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_inline_edit'] ) ), 'inlineeditnonce' )
		&& 'inline-save' === $_POST['action'];
	$classic = isset( $_POST['action'], $_POST['_wpnonce'] ) && is_string( $_POST['_wpnonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-post_' . $post_id )
		&& 'editpost' === $_POST['action'];
	if ( ( $quick || $classic ) && isset( $_POST['post_ID'] ) && absint( $_POST['post_ID'] ) === $post_id && atquest_location_map_can_save( $post ) ) {
		atquest_location_map_lookup_post( $post );
	}
}

/**
 * Save both coordinates together or leave both unchanged.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Saved post.
 */
function atquest_location_map_save_box( int $post_id, WP_Post $post ): void {
	if ( ! atquest_location_map_can_save( $post )
		|| ! isset( $_POST['atquest_location_map_nonce'], $_POST['atquest_location_map_coordinates'] )
		|| ! is_string( $_POST['atquest_location_map_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['atquest_location_map_nonce'] ) ), 'atquest_location_map_save_' . $post_id ) ) {
		return;
	}

	$key = atquest_location_map_notice_key( $post_id );
	// Reject markup rather than stripping it into an empty field (deletion).
	$input = filter_var(
		wp_unslash( $_POST['atquest_location_map_coordinates'] ),
		FILTER_VALIDATE_REGEXP,
		array( 'options' => array( 'regexp' => '/^[0-9+.,;\s-]*$/D' ) )
	);
	$point = false === $input ? null : atquest_location_map_parse_coordinates( $input );
	if ( false === $input || ( '' !== trim( $input ) && ! $point ) ) {
		set_transient( $key, atquest_location_map_coordinate_error(), 5 * MINUTE_IN_SECONDS );
		return;
	}

	if ( 'field' === atquest_location_map_source()['place_source'] && isset( $_POST['atquest_location_map_place'] ) && is_string( $_POST['atquest_location_map_place'] ) ) {
		$place = sanitize_text_field( wp_unslash( $_POST['atquest_location_map_place'] ) );
		update_post_meta( $post_id, ATQUEST_LOCATION_MAP_PLACE, wp_slash( $place ) );
	}
	if ( $point ) {
		delete_transient( $key );
		update_post_meta( $post_id, ATQUEST_LOCATION_MAP_LAT, $point['lat'] );
		update_post_meta( $post_id, ATQUEST_LOCATION_MAP_LNG, $point['lng'] );
		return;
	}

	delete_post_meta( $post_id, ATQUEST_LOCATION_MAP_LAT );
	delete_post_meta( $post_id, ATQUEST_LOCATION_MAP_LNG );
	atquest_location_map_lookup_post( $post );
}

/**
 * Skip valid matches, manual overrides and non-public content on every route.
 *
 * @param WP_Post $post Saved post.
 */
function atquest_location_map_lookup_post( WP_Post $post ): void {
	$post_id = $post->ID;
	$key     = atquest_location_map_notice_key( $post_id );
	delete_transient( $key );
	if ( 'publish' !== $post->post_status || '' !== $post->post_password ) {
		return;
	}
	if ( atquest_location_map_manual_point( $post_id ) ) {
		return;
	}
	$place    = atquest_location_map_fields( $post )['place'];
	$auto     = get_post_meta( $post_id, ATQUEST_LOCATION_MAP_AUTO, true );
	$settings = atquest_location_map_geocoding();
	// A new country filter warrants a retry, but only a new place invalidates a match.
	if ( '' === $place || ( $auto['place'] ?? null ) !== $place ) {
		delete_post_meta( $post_id, ATQUEST_LOCATION_MAP_AUTO );
	} elseif ( ( $auto['countrycodes'] ?? '' ) === $settings['countrycodes']
		&& atquest_location_map_point( $auto['lat'] ?? null, $auto['lng'] ?? null ) ) {
		return;
	}
	if ( '' === $place || ! $settings['enabled'] ) {
		return;
	}
	$point = atquest_location_map_geocode( $place );
	if ( is_wp_error( $point ) || ! $point ) {
		$message = is_wp_error( $point ) ? $point->get_error_message() : __( 'No location found. Check the place name or enter coordinates.', 'atquest-location-map' );
		set_transient( $key, $message, 5 * MINUTE_IN_SECONDS );
	} else {
		$point['place']        = $place;
		$point['countrycodes'] = $settings['countrycodes'];
		update_post_meta( $post_id, ATQUEST_LOCATION_MAP_AUTO, wp_slash( $point ) );
	}
}
