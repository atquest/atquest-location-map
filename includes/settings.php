<?php
/**
 * Location, geocoding and tile settings.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

const ATQUEST_LOCATION_MAP_ENDPOINT = 'https://nominatim.openstreetmap.org/search';

add_action( 'admin_menu', 'atquest_location_map_add_page' );
add_action( 'admin_init', 'atquest_location_map_register_settings' );

/**
 * Add the plugin to Settings.
 */
function atquest_location_map_add_page(): void {
	add_options_page(
		__( 'atQuest Location Map', 'atquest-location-map' ),
		__( 'atQuest Location Map', 'atquest-location-map' ),
		'manage_options',
		'atquest-location-map-settings',
		'atquest_location_map_render_settings'
	);
}

/**
 * Register independent sections on one options form.
 */
function atquest_location_map_register_settings(): void {
	register_setting(
		'atquest_location_map_settings',
		'atquest_location_map_source',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'atquest_location_map_sanitize_source',
		)
	);
	register_setting(
		'atquest_location_map_settings',
		'atquest_location_map_geocoding',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'atquest_location_map_sanitize_geocoding',
		)
	);
	add_settings_section(
		'atquest_location_map_source',
		__( 'Locations', 'atquest-location-map' ),
		'atquest_location_map_source_fields',
		'atquest-location-map-settings'
	);
	add_settings_section(
		'atquest_location_map_geocoding',
		__( 'Geocoding', 'atquest-location-map' ),
		'atquest_location_map_geocoding_fields',
		'atquest-location-map-settings'
	);
	atquest_location_map_register_tiles();
}

/**
 * Get the post type and optional direct parent.
 */
function atquest_location_map_source(): array {
	return get_option( 'atquest_location_map_source', array() ) + array(
		'post_type'    => 'page',
		'parent'       => 0,
		'place_source' => 'field',
		'field_key'    => '',
		'place_label'  => '',
		'name_label'   => '',
	);
}

/**
 * Read the service configuration without enabling requests on install.
 */
function atquest_location_map_geocoding(): array {
	return get_option( 'atquest_location_map_geocoding', array() ) + array(
		'enabled'      => false,
		'url'          => ATQUEST_LOCATION_MAP_ENDPOINT,
		'countrycodes' => '',
	);
}

/**
 * Reject invalid filters as a unit so a typo cannot broaden a query.
 *
 * @param mixed $input Submitted settings.
 */
function atquest_location_map_sanitize_source( $input ): array {
	$mode   = $input['place_source'] ?? 'field';
	$key    = $input['field_key'] ?? '';
	$place  = sanitize_text_field( $input['place_label'] ?? '' );
	$name   = sanitize_text_field( $input['name_label'] ?? '' );
	$type   = $input['post_type'] ?? '';
	$parent = $input['parent'] ?? 0;
	if ( '' === $parent ) {
		$parent = 0;
	}
	if ( ! is_string( $type ) || ! in_array( $type, get_post_types( array( 'public' => true ) ), true )
		|| ! in_array( $mode, array( 'field', 'meta', 'table' ), true ) ) {
		$error = __( 'Choose a public post type and a place source.', 'atquest-location-map' );
	} elseif ( ( ! is_int( $parent ) && ! is_string( $parent ) ) || ! ctype_digit( (string) $parent )
		|| ( (int) $parent && ( ! is_post_type_hierarchical( $type ) || get_post_type( (int) $parent ) !== $type
			|| 'publish' !== get_post_status( (int) $parent ) || '' !== get_post_field( 'post_password', (int) $parent, 'raw' ) ) ) ) {
		$error = __( 'Choose a published parent of this type or select Any parent.', 'atquest-location-map' );
	} elseif ( 'meta' === $mode && ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z0-9_.-]{1,255}$/D', $key ) ) ) {
		$error = __( 'Enter a metadata key of up to 255 letters, digits, underscores, dots or hyphens.', 'atquest-location-map' );
	} elseif ( 'meta' === $mode && str_starts_with( $key, '_' ) && ! current_user_can( 'manage_options' ) ) {
		$error = __( 'Only an administrator can select a protected field.', 'atquest-location-map' );
	} elseif ( 'table' === $mode && '' === rtrim( $place, ': ' ) ) {
		$error = __( 'Enter the row label for the place in the first table.', 'atquest-location-map' );
	} else {
		return array(
			'post_type'    => $type,
			'parent'       => (int) $parent,
			'place_source' => $mode,
			'field_key'    => 'meta' === $mode ? $key : '',
			'place_label'  => $place,
			'name_label'   => $name,
		);
	}
	add_settings_error( 'atquest_location_map_source', 'atquest_location_map_invalid_source', $error );
	return atquest_location_map_source();
}

/**
 * Normalize a set of assigned ISO 3166-1 alpha-2 codes for both lookup and storage.
 *
 * @param mixed $input Comma-separated list, or blank for all countries.
 */
function atquest_location_map_countrycodes( $input ): ?string {
	if ( ! is_string( $input ) ) {
		return null;
	}
	if ( '' === trim( $input ) ) {
		return '';
	}
	$assigned = 'ad ae af ag ai al am ao aq ar as at au aw ax az ba bb bd be bf bg bh bi bj bl bm bn bo bq br bs bt bv bw by bz '
		. 'ca cc cd cf cg ch ci ck cl cm cn co cr cu cv cw cx cy cz de dj dk dm do dz ec ee eg eh er es et fi fj fk fm fo fr '
		. 'ga gb gd ge gf gg gh gi gl gm gn gp gq gr gs gt gu gw gy hk hm hn hr ht hu id ie il im in io iq ir is it je jm jo jp '
		. 'ke kg kh ki km kn kp kr kw ky kz la lb lc li lk lr ls lt lu lv ly ma mc md me mf mg mh mk ml mm mn mo mp mq mr ms mt mu mv mw mx my mz '
		. 'na nc ne nf ng ni nl no np nr nu nz om pa pe pf pg ph pk pl pm pn pr ps pt pw py qa re ro rs ru rw '
		. 'sa sb sc sd se sg sh si sj sk sl sm sn so sr ss st sv sx sy sz tc td tf tg th tj tk tl tm tn to tr tt tv tw tz '
		. 'ua ug um us uy uz va vc ve vg vi vn vu wf ws ye yt za zm zw';
	$codes    = array_unique( array_map( 'trim', explode( ',', strtolower( $input ) ) ) );
	if ( array_diff( $codes, explode( ' ', $assigned ) ) ) {
		return null;
	}
	sort( $codes );
	return implode( ',', $codes );
}

/**
 * Accept an HTTPS search endpoint without credentials, query or fragment.
 *
 * @param mixed $url Candidate URL.
 */
function atquest_location_map_valid_endpoint( $url ): bool {
	return atquest_location_map_service_url( $url ) && ! str_contains( $url, '?' )
		&& sanitize_url( $url, array( 'https' ) ) === $url;
}

/**
 * Disable requests on validation failure instead of sending to a fallback.
 *
 * @param mixed $input Submitted settings.
 */
function atquest_location_map_sanitize_geocoding( $input ): array {
	$url   = $input['url'] ?? '';
	$codes = atquest_location_map_countrycodes( $input['countrycodes'] ?? '' );
	if ( ! atquest_location_map_valid_endpoint( $url ) || null === $codes ) {
		add_settings_error(
			'atquest_location_map_geocoding',
			'atquest_location_map_invalid_geocoding',
			null === $codes
				? __( 'Enter comma-separated ISO two-letter country codes. Geocoding has been disabled.', 'atquest-location-map' )
				: __( 'Enter a public HTTPS search URL on port 443 without credentials, parameters or a fragment. Geocoding has been disabled.', 'atquest-location-map' )
		);
		return array( 'enabled' => false ) + atquest_location_map_geocoding();
	}
	return array(
		'enabled'      => in_array( $input['enabled'] ?? false, array( true, '1', 1 ), true ),
		'url'          => $url,
		'countrycodes' => $codes,
	);
}

/**
 * Render the Settings API form. WordPress checks its nonce in options.php.
 */
function atquest_location_map_render_settings(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<?php atquest_location_map_overview(); ?>
		<form id="atquest-location-map-search" method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>">
			<?php wp_nonce_field( 'atquest_location_map_search', 'alm_search_nonce', false ); ?>
			<input type="hidden" name="page" value="atquest-location-map-settings">
		</form>
		<form action="options.php" method="post">
			<!-- Pressing Enter must never activate a connection test. -->
			<button type="submit" hidden><?php esc_html_e( 'Save Changes', 'atquest-location-map' ); ?></button>
			<?php
			settings_fields( 'atquest_location_map_settings' );
			do_settings_sections( 'atquest-location-map-settings' );
			echo '<p>' . esc_html__( 'After you change these settings or a location, the plugin clears pages with a map from common page cache plugins. If you still see an old map, clear the cache of your hosting or CDN.', 'atquest-location-map' ) . '</p>';
			submit_button();
			?>
		</form>
		<form id="atquest-location-map-clear" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="atquest_location_map_clear">
			<?php wp_nonce_field( 'atquest_location_map_clear', 'atquest_location_map_clear_nonce' ); ?>
		</form>
	</div>
	<?php
}

/**
 * Choose which content and fields supply public markers.
 */
function atquest_location_map_source_fields(): void {
	$source = atquest_location_map_source();
	?>
	<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><label for="atquest-location-map-type"><?php esc_html_e( 'Post type', 'atquest-location-map' ); ?></label></th>
		<td><select id="atquest-location-map-type" name="atquest_location_map_source[post_type]">
				<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) : ?>
					<option value="<?php echo esc_attr( $type->name ); ?>" <?php selected( $source['post_type'], $type->name ); ?>>
					<?php echo esc_html( $type->labels->name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<p class="description"><?php esc_html_e( 'To change post types, select any parent and save first. You can then select a parent for hierarchical types.', 'atquest-location-map' ); ?></p></td>
	</tr>
	<?php
	if ( is_post_type_hierarchical( $source['post_type'] ) ) {
		atquest_location_map_parent_field( $source );
	}
	?>
	<tr>
		<th scope="row"><label for="atquest-location-map-source"><?php esc_html_e( 'Place source', 'atquest-location-map' ); ?></label></th>
		<td><select id="atquest-location-map-source" name="atquest_location_map_source[place_source]">
				<option value="field" <?php selected( $source['place_source'], 'field' ); ?>><?php esc_html_e( 'Place in the Map location box', 'atquest-location-map' ); ?></option>
				<option value="meta" <?php selected( $source['place_source'], 'meta' ); ?>><?php esc_html_e( 'Existing custom field', 'atquest-location-map' ); ?></option>
				<option value="table" <?php selected( $source['place_source'], 'table' ); ?>><?php esc_html_e( 'First table in the content', 'atquest-location-map' ); ?></option>
			</select></td>
	</tr>
	<tr data-atquest-source="meta">
		<th scope="row"><label for="atquest-location-map-key"><?php esc_html_e( 'Custom field key', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-key" name="atquest_location_map_source[field_key]" maxlength="255" value="<?php echo esc_attr( $source['field_key'] ); ?>">
			<p class="description"><?php esc_html_e( 'The selected value will be public. Only enter a protected key starting with an underscore if it contains a public place name.', 'atquest-location-map' ); ?></p></td>
	</tr>
	<tr data-atquest-source="table">
		<th scope="row"><label for="atquest-location-map-place-label"><?php esc_html_e( 'Table row label for place', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-place-label" name="atquest_location_map_source[place_label]" value="<?php echo esc_attr( $source['place_label'] ); ?>"></td>
	</tr>
	<tr data-atquest-source="table">
		<th scope="row"><label for="atquest-location-map-name-label"><?php esc_html_e( 'Table row label for name (optional)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-name-label" name="atquest_location_map_source[name_label]" value="<?php echo esc_attr( $source['name_label'] ); ?>">
			<p class="description"><?php esc_html_e( 'Use the label in the first cell and the value in the second. Capitalization and a final colon are ignored. The post title is used unless a table row supplies a name.', 'atquest-location-map' ); ?></p></td>
	</tr>
	</table>
	<?php
}

/**
 * Limit results even without JavaScript. Keep the saved choice across searches.
 *
 * @param array $source Current content selection.
 */
function atquest_location_map_parent_field( array $source ): void {
	$search = '';
	if ( isset( $_GET['alm_parent'], $_GET['alm_search_nonce'] ) && is_string( $_GET['alm_search_nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['alm_search_nonce'] ) ), 'atquest_location_map_search' ) ) {
		$search = sanitize_text_field( wp_unslash( $_GET['alm_parent'] ) );
	}
	$parents = get_posts(
		array(
			'post_type'              => $source['post_type'],
			'post_status'            => 'publish',
			'has_password'           => false,
			'posts_per_page'         => 50,
			's'                      => $search,
			'search_columns'         => array( 'post_title' ),
			'orderby'                => 'title ID',
			'order'                  => 'ASC',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	$choices = wp_list_pluck( $parents, 'post_title', 'ID' );
	if ( $source['parent'] && ! isset( $choices[ $source['parent'] ] ) ) {
		$choices[ $source['parent'] ] = get_the_title( $source['parent'] );
	}
	?>
	<tr>
		<th scope="row"><label for="atquest-location-map-parent"><?php esc_html_e( 'Parent (direct children only)', 'atquest-location-map' ); ?></label></th>
		<td><select id="atquest-location-map-parent" name="atquest_location_map_source[parent]">
				<option value="0"><?php esc_html_e( 'Any parent', 'atquest-location-map' ); ?></option>
				<?php foreach ( $choices as $id => $title ) : ?>
					<option value="<?php echo (int) $id; ?>" <?php selected( $source['parent'], $id ); ?>><?php echo esc_html( $title ); ?> (#<?php echo (int) $id; ?>)</option>
				<?php endforeach; ?>
			</select></td>
	</tr>
	<tr>
		<th scope="row"><label for="atquest-location-map-search-title"><?php esc_html_e( 'Find a parent by title', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-search-title" form="atquest-location-map-search" type="search" name="alm_parent" value="<?php echo esc_attr( $search ); ?>">
			<button class="button" form="atquest-location-map-search"><?php esc_html_e( 'Search', 'atquest-location-map' ); ?></button>
			<p class="description"><?php esc_html_e( 'Shows up to 50 matches and the saved parent. Searching reloads this page and discards unsaved changes.', 'atquest-location-map' ); ?></p></td>
	</tr>
	<?php
}

/**
 * Count valid positions and include stale matches among the missing ones.
 */
function atquest_location_map_overview(): void {
	$count   = 0;
	$missing = array();
	foreach ( atquest_location_map_candidates() as list( $post, , $point ) ) {
		if ( $point ) {
			++$count;
		} elseif ( count( $missing ) < 50 ) {
			$missing[] = $post;
		}
	}
	if ( count( $missing ) < 50 ) {
		foreach ( atquest_location_map_posts( true ) as $post ) {
			$missing[] = $post;
			if ( 50 === count( $missing ) ) {
				break;
			}
		}
	}
	?>
	<h2>
	<?php
	/* translators: %d: number of public locations. */
	printf( esc_html__( 'Locations on the map: %d', 'atquest-location-map' ), (int) $count );
	?>
	</h2>
	<?php if ( $missing ) : ?>
		<details>
			<summary><?php esc_html_e( 'Posts without a location (up to 50)', 'atquest-location-map' ); ?></summary>
			<ul>
			<?php foreach ( $missing as $post ) : ?>
				<?php $link = get_edit_post_link( $post->ID, 'raw' ); ?>
				<?php if ( $link ) : ?>
					<li><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( get_the_title( $post ) ); ?> (#<?php echo (int) $post->ID; ?>)</a></li>
				<?php endif; ?>
			<?php endforeach; ?>
			</ul>
		</details>
	<?php endif; ?>
	<?php
}

/**
 * Describe the transfer before the administrator opts in.
 */
function atquest_location_map_geocoding_fields(): void {
	$settings = atquest_location_map_geocoding();
	?>
	<p><?php esc_html_e( 'When you save a public location without manual coordinates, the site sends the place name from the selected source and any country restriction to the search service below. The service receives the site URL, plugin name and version, and the server IP address. Results are cached.', 'atquest-location-map' ); ?></p>
	<p><?php esc_html_e( 'The default service is Nominatim, operated by the OpenStreetMap Foundation. Check the terms and privacy policy of any replacement service before enabling it.', 'atquest-location-map' ); ?>
		<a href="https://operations.osmfoundation.org/policies/nominatim/"><?php esc_html_e( 'Nominatim usage policy', 'atquest-location-map' ); ?></a>
		<a href="https://osmfoundation.org/wiki/Privacy_Policy"><?php esc_html_e( 'Privacy policy', 'atquest-location-map' ); ?></a>
	</p>
	<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><label for="atquest-location-map-endpoint"><?php esc_html_e( 'Search service URL', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-endpoint" class="regular-text" name="atquest_location_map_geocoding[url]" type="url" required value="<?php echo esc_attr( $settings['url'] ); ?>"></td>
	</tr>
	<tr>
		<th scope="row"><label for="atquest-location-map-countries"><?php esc_html_e( 'Country codes (optional)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-countries" name="atquest_location_map_geocoding[countrycodes]" type="text" value="<?php echo esc_attr( $settings['countrycodes'] ); ?>">
			<?php esc_html_e( 'Use two-letter ISO codes separated by commas, for example NL, BE.', 'atquest-location-map' ); ?></td>
	</tr>
	<tr>
		<th scope="row"><?php esc_html_e( 'Place lookup', 'atquest-location-map' ); ?></th>
		<td><label><input name="atquest_location_map_geocoding[enabled]" type="checkbox" value="1" <?php checked( $settings['enabled'] ); ?>>
			<?php esc_html_e( 'Enable geocoding and send place names to this service', 'atquest-location-map' ); ?></label></td>
	</tr>
	</table>
	<?php
}
