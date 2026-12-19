<?php
/**
 * Tile settings on the existing options page.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

/**
 * Render all providers for browsers without JavaScript.
 */
function atquest_location_map_tile_fields(): void {
	$providers   = atquest_location_map_providers();
	$tiles       = atquest_location_map_tiles();
	$integration = match ( atquest_location_map_consent() ) {
		'complianz' => __( 'Complianz detected', 'atquest-location-map' ),
		'wp' => __( 'WP Consent API detected', 'atquest-location-map' ),
		default => __( 'None', 'atquest-location-map' ),
	};
	$cache = array(
		'allowed'   => __( 'Allowed under the provider’s terms', 'atquest-location-map' ),
		'forbidden' => __( 'Not allowed under standard terms', 'atquest-location-map' ),
		'confirm'   => __( 'Check permission with the provider first', 'atquest-location-map' ),
	);
	wp_enqueue_script( 'atquest-location-map-settings', plugins_url( 'assets/settings.js', ATQUEST_LOCATION_MAP_FILE ), array( 'wp-i18n' ), ATQUEST_LOCATION_MAP_VERSION, true );
	atquest_location_map_translations( 'atquest-location-map-settings' );
	wp_nonce_field( 'atquest_location_map_test', 'atquest_location_map_test_nonce', false );
	if ( ! atquest_location_map_active_provider() ) {
		wp_admin_notice( esc_html__( 'The saved tile provider is unavailable. Check the provider settings, required API key and permission to load tiles. The map cannot display tiles yet.', 'atquest-location-map' ), array( 'type' => 'warning' ) );
	}
	?>
	<table class="form-table" role="presentation">
	<tbody>
	<tr>
		<th scope="row"><label for="atquest-location-map-provider"><?php esc_html_e( 'Tile provider', 'atquest-location-map' ); ?></label></th>
		<td><select id="atquest-location-map-provider" name="atquest_location_map_tiles[provider]">
				<?php foreach ( $providers as $id => $service ) : ?>
					<option data-cache="<?php echo esc_attr( $service['server_cache'] ); ?>" value="<?php echo esc_attr( $id ); ?>" <?php selected( $tiles['provider'], $id ); ?>><?php echo esc_html( $service['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description"><?php esc_html_e( 'Testing requests one tile from the provider using the saved settings and any new key you enter. It sends your site address and server IP address. Testing does not save changes.', 'atquest-location-map' ); ?></p></td>
	</tr>
	</tbody>
	<?php
	foreach ( $providers as $id => $service ) :
		if ( 'custom' === $id ) {
			$service = $tiles['custom'] + $service;
		}
		$style  = $tiles['styles'][ $id ] ?? $service['default_style'];
		$credit = $service['attribution'];
		$name   = $service['url'] ? atquest_location_map_provider_name( $id, $service ) : $service['label'];
		?>
		<tbody data-atquest-provider="<?php echo esc_attr( $id ); ?>">
			<?php if ( count( $service['styles'] ) > 1 ) : ?>
				<tr>
					<th scope="row"><label for="atquest-location-map-style-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Map style', 'atquest-location-map' ); ?></label></th>
					<td><select id="atquest-location-map-style-<?php echo esc_attr( $id ); ?>" name="atquest_location_map_tiles[styles][<?php echo esc_attr( $id ); ?>]">
							<?php foreach ( $service['styles'] as $value => $label ) : ?>
								<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $style, $value ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select></td>
				</tr>
			<?php endif; ?>
			<?php if ( 'custom' === $id ) : ?>
				<?php atquest_location_map_custom_fields( $service ); ?>
			<?php endif; ?>
			<tr><th scope="row"><?php echo esc_html( $service['label'] ); ?></th><td>
			<small><?php esc_html_e( 'Visitors see:', 'atquest-location-map' ); ?></small>
			<p data-atquest-loading="direct"><?php echo esc_html( atquest_location_map_disclosure( $name, $id, false ) ); ?></p>
			<?php if ( 'forbidden' !== $service['server_cache'] ) : ?>
				<p data-atquest-loading="server"><?php echo esc_html( atquest_location_map_disclosure( $name, $id, true ) ); ?></p>
			<?php endif; ?>
			<p><?php echo esc_html( $service['privacy_text'] ); ?></p>
			<p class="description"><?php esc_html_e( 'Checked on 13 December 2026. Providers can change this. This is an explanation, not legal advice.', 'atquest-location-map' ); ?></p>
			<p><?php echo esc_html( $service['free_use'] ); ?>
			<?php
			/* translators: %s: date on which the usage terms were checked. */
			printf( esc_html__( '(checked %s)', 'atquest-location-map' ), esc_html( $service['checked'] ) );
			?>
			</p>
			<?php if ( 'custom' !== $id ) : ?>
				<p>
				<?php
				/* translators: 1: minimum zoom, 2: maximum zoom. */
				printf( esc_html__( 'Zoom levels: %1$d to %2$d', 'atquest-location-map' ), (int) $service['min_zoom'], (int) $service['max_zoom'] );
				?>
				</p>
			<?php endif; ?>
			<?php if ( $credit ) : ?>
				<p><?php esc_html_e( 'Attribution:', 'atquest-location-map' ); ?>
				<?php echo wp_kses( $credit, array( 'a' => array( 'href' => true ) ), array( 'https' ) ); ?>
				<?php if ( $service['logo_required'] ) : ?>
					<?php esc_html_e( 'The free plan also requires the provider’s logo.', 'atquest-location-map' ); ?>
				<?php endif; ?></p>
			<?php endif; ?>
			<p><?php esc_html_e( 'Caching on your server:', 'atquest-location-map' ); ?> <?php echo esc_html( $cache[ $service['server_cache'] ] ); ?></p>
			<?php if ( 'confirm' === $service['server_cache'] ) : ?>
				<p><label><input type="checkbox" name="atquest_location_map_tiles[confirm][<?php echo esc_attr( $id ); ?>]" value="1"
					<?php checked( $tiles['confirm'][ $id ] ?? '', atquest_location_map_permission_token( $id, $service ) ); ?>>
					<?php esc_html_e( 'I confirm that this provider’s terms allow this website to store and serve its tiles.', 'atquest-location-map' ); ?></label></p>
			<?php endif; ?>
			<p>
				<?php if ( $service['terms_url'] ) : ?>
					<a href="<?php echo esc_url( $service['terms_url'], array( 'https' ) ); ?>"><?php esc_html_e( 'Terms of use', 'atquest-location-map' ); ?></a>
				<?php endif; ?>
				<?php if ( $service['privacy_url'] ) : ?>
					<a href="<?php echo esc_url( $service['privacy_url'], array( 'https' ) ); ?>"><?php esc_html_e( 'Privacy policy', 'atquest-location-map' ); ?></a>
				<?php endif; ?>
			</p>
			</td></tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Provider access', 'atquest-location-map' ); ?></th>
				<td><?php atquest_location_map_auth_fields( $id, $service ); ?></td>
			</tr>
			<tr><th scope="row"><?php esc_html_e( 'Connection', 'atquest-location-map' ); ?></th><td>
			<p>
				<button type="submit" class="button" name="action" value="atquest_location_map_test" formnovalidate
					formaction="<?php echo esc_url( add_query_arg( 'provider', $id, admin_url( 'admin-ajax.php' ) ) ); ?>">
					<?php esc_html_e( 'Test the connection', 'atquest-location-map' ); ?>
				</button>
				<span role="status"></span>
			</p>
			</td></tr>
		</tbody>
		<?php
	endforeach;
	?>
	</table>
	<?php
	$usage = 'server' === $tiles['loading'] || is_dir( atquest_location_map_storage_dir() ) ? atquest_location_map_storage_usage() : 0;
	if ( null === $usage && 'server' === $tiles['loading'] ) {
		wp_admin_notice( esc_html__( 'Tile storage is not writable. Check the permissions and free space in the uploads directory. No new tiles can load.', 'atquest-location-map' ), array( 'type' => 'error' ) );
	}
	?>
	<h2><?php esc_html_e( 'Loading and consent', 'atquest-location-map' ); ?></h2>
	<table class="form-table" role="presentation">
	<tr>
		<th scope="row"><label for="atquest-location-map-loading"><?php esc_html_e( 'How tiles load', 'atquest-location-map' ); ?></label></th>
		<td><select id="atquest-location-map-loading" name="atquest_location_map_tiles[loading]">
				<option value="direct" <?php selected( 'direct', $tiles['loading'] ); ?>><?php esc_html_e( 'Direct from the provider', 'atquest-location-map' ); ?></option>
				<option value="server" <?php selected( 'server', $tiles['loading'] ); ?>><?php esc_html_e( 'Through this website', 'atquest-location-map' ); ?></option>
			</select></td>
	</tr>
	<tr data-atquest-loading="direct">
		<th scope="row"><?php esc_html_e( 'Remember choice', 'atquest-location-map' ); ?></th>
		<td><label><input type="checkbox" name="atquest_location_map_tiles[remember]" value="1" <?php checked( $tiles['remember'] ); ?>>
			<?php esc_html_e( 'Let visitors remember their choice for direct loading', 'atquest-location-map' ); ?></label>
			<p class="description"><?php esc_html_e( 'Off by default. If you turn this on, visitors can tick a box to keep their choice. The plugin then stores the provider and an expiry date in the visitor’s browser. This storage may itself require consent or an entry in your cookie policy.', 'atquest-location-map' ); ?></p>
		</td>
	</tr>
	<tr data-atquest-loading="direct">
		<th scope="row"><?php esc_html_e( 'Consent integration', 'atquest-location-map' ); ?></th>
		<td>
			<?php echo esc_html( $integration ); ?>
			<p class="description">
			<?php
			/* translators: %s: consent category, marketing by default. */
			printf( esc_html__( 'If Complianz or a plugin that supports the WP Consent API is active, maps load after the visitor accepts the %s category and stop after the visitor withdraws it. Without such a plugin, visitors use the button on the map.', 'atquest-location-map' ), esc_html( atquest_location_map_category() ) );
			?>
			</p>
		</td>
	</tr>
	<tr data-atquest-loading="server">
		<th scope="row"><?php esc_html_e( 'Automatic loading', 'atquest-location-map' ); ?></th>
		<td><label><input type="checkbox" name="atquest_location_map_tiles[autoload]" value="1" <?php checked( $tiles['autoload'] ); ?>>
			<?php esc_html_e( 'Load maps without a click only when tiles come through this website.', 'atquest-location-map' ); ?></label>
			<div class="notice notice-warning inline">
				<p><?php esc_html_e( 'Loading tiles through this website uses disk space. OpenStreetMap discourages this and can block access without notice. The chosen provider’s terms apply.', 'atquest-location-map' ); ?></p>
				<p><?php esc_html_e( 'The provider receives the server IP address, site address and contact email. The visitor’s IP address stays with this website.', 'atquest-location-map' ); ?></p>
			</div>
		</td>
	</tr>
	<tr data-atquest-loading="server">
		<th scope="row"><label for="atquest-location-map-email"><?php esc_html_e( 'Contact email (required when loading through this website, sent to the provider)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-email" type="email" name="atquest_location_map_tiles[contact]" value="<?php echo esc_attr( $tiles['contact'] ); ?>"></td>
	</tr>
	<tr data-atquest-loading="server">
		<th scope="row"><label for="atquest-location-map-limit"><?php esc_html_e( 'Tile storage limit in MB (10 to 2048)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-limit" type="number" min="10" max="2048" name="atquest_location_map_tiles[limit_mb]" value="<?php echo (int) $tiles['limit_mb']; ?>"></td>
	</tr>
	<tr data-atquest-loading="server">
		<th scope="row"><?php esc_html_e( 'Storage used:', 'atquest-location-map' ); ?></th>
		<td>
			<?php echo esc_html( null === $usage ? __( 'Unavailable', 'atquest-location-map' ) : size_format( $usage, 2 ) ); ?>
		</td>
	</tr>
	<tr<?php echo 0 === $usage ? ' data-atquest-loading="server"' : ''; ?>>
		<td colspan="2">
			<button class="button" type="submit" form="atquest-location-map-clear"><?php esc_html_e( 'Clear tile storage', 'atquest-location-map' ); ?></button>
		</td>
	</tr>
	</table>
	<?php
}

add_action( 'admin_post_atquest_location_map_clear', 'atquest_location_map_clear_action' );

/**
 * Guard the separate POST form even when invoked outside the settings screen.
 */
function atquest_location_map_clear_action(): void {
	if ( ! current_user_can( 'manage_options' ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
		|| ! isset( $_POST['atquest_location_map_clear_nonce'] ) || ! is_string( $_POST['atquest_location_map_clear_nonce'] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['atquest_location_map_clear_nonce'] ) ), 'atquest_location_map_clear' ) ) {
		wp_die( esc_html__( 'Access denied.', 'atquest-location-map' ), '', array( 'response' => 403 ) );
	}
	if ( ! atquest_location_map_clear_storage() ) {
		wp_die( esc_html__( 'Could not clear tile storage. Check the uploads directory permissions.', 'atquest-location-map' ) );
	}
	wp_safe_redirect( admin_url( 'options-general.php?page=atquest-location-map-settings' ) );
	exit;
}

/**
 * Only site-defined services have editable URLs.
 *
 * @param array $service Saved custom fields and defaults.
 */
function atquest_location_map_custom_fields( array $service ): void {
	?>
	<tr>
		<th scope="row"><label for="atquest-location-map-url"><?php esc_html_e( 'HTTPS tile URL with {z}, {x} and {y} (required)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-url" class="large-text" type="text" name="atquest_location_map_tiles[custom][url]" value="<?php echo esc_attr( $service['url'] ); ?>">
			<p class="description"><?php esc_html_e( 'Use a public URL on port 443 without a secret key. Save the template before testing.', 'atquest-location-map' ); ?></p></td>
	</tr>
	<tr>
		<th scope="row"><label for="atquest-location-map-credit"><?php esc_html_e( 'Attribution (required, text and HTTPS links only)', 'atquest-location-map' ); ?></label></th>
		<td><textarea id="atquest-location-map-credit" class="large-text" name="atquest_location_map_tiles[custom][attribution]"><?php echo esc_textarea( $service['attribution'] ); ?></textarea></td>
	</tr>
	<tr>
		<th scope="row"><label for="atquest-location-map-max"><?php esc_html_e( 'Maximum zoom (0 to 30)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-max" type="text" inputmode="numeric" size="2" name="atquest_location_map_tiles[custom][max_zoom]" value="<?php echo esc_attr( $service['max_zoom'] ); ?>"></td>
	</tr>
	<tr>
		<th scope="row"><label for="atquest-location-map-terms"><?php esc_html_e( 'Terms URL (optional)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-terms" class="regular-text" type="text" name="atquest_location_map_tiles[custom][terms_url]" value="<?php echo esc_attr( $service['terms_url'] ); ?>"></td>
	</tr>
	<tr>
		<th scope="row"><label for="atquest-location-map-privacy"><?php esc_html_e( 'Privacy policy URL (required for direct loading)', 'atquest-location-map' ); ?></label></th>
		<td><input id="atquest-location-map-privacy" class="regular-text" type="text" name="atquest_location_map_tiles[custom][privacy_url]" value="<?php echo esc_attr( $service['privacy_url'] ); ?>"></td>
	</tr>
	<?php
}

/**
 * Never render a stored key in an input.
 *
 * @param string $id      Provider ID.
 * @param array  $service Validated service.
 */
function atquest_location_map_auth_fields( string $id, array $service ): void {
	$name = atquest_location_map_key_constant( $id );
	if ( 'key' !== $service['auth'] ) {
		echo '<p>' . esc_html__( 'No API key required.', 'atquest-location-map' ) . '</p>';
	} elseif ( $name && defined( $name ) ) {
		echo '<p>' . esc_html__( 'The API key is configured in wp-config.php.', 'atquest-location-map' ) . '</p>';
		return;
	} else {
		echo '<p>' . esc_html__( 'An API key identifies your account to the provider. Visitors can see it when tiles load directly. Restrict it to your domain where possible.', 'atquest-location-map' ) . '</p>';
	}
	if ( 'none' === $service['auth'] ) {
		return;
	}
	?>
	<p><a href="<?php echo esc_url( $service['key_url'], array( 'https' ) ); ?>"><?php esc_html_e( 'Open provider dashboard', 'atquest-location-map' ); ?></a></p>
	<?php if ( $service['key_steps'] ) : ?>
		<strong><?php esc_html_e( 'Get an API key', 'atquest-location-map' ); ?></strong>
		<ol>
			<?php foreach ( $service['key_steps'] as $step ) : ?>
				<li><?php echo esc_html( $step ); ?></li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
	<?php if ( $service['domain_steps'] ) : ?>
		<strong><?php esc_html_e( 'Register your domain', 'atquest-location-map' ); ?></strong>
		<ol>
			<?php foreach ( $service['domain_steps'] as $step ) : ?>
				<li><?php echo esc_html( $step ); ?></li>
			<?php endforeach; ?>
		</ol>
	<?php else : ?>
		<p><?php esc_html_e( 'This provider has no documented domain restriction steps.', 'atquest-location-map' ); ?></p>
	<?php endif; ?>
	<?php
	if ( 'key' !== $service['auth'] ) {
		return;
	}
	$key = atquest_location_map_key( $id );
	?>
	<p><label for="atquest-location-map-api-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'API key (required)', 'atquest-location-map' ); ?></label>
	<input id="atquest-location-map-api-<?php echo esc_attr( $id ); ?>" type="password" class="regular-text" autocomplete="new-password" name="atquest_location_map_keys[<?php echo esc_attr( $id ); ?>]"></p>
	<?php if ( $key ) : ?>
		<p><?php esc_html_e( 'Leave blank to keep the saved key ending in', 'atquest-location-map' ); ?> <code><?php echo esc_html( substr( $key, -4 ) ); ?></code>.
		<label><input type="checkbox" name="atquest_location_map_keys[_remove][<?php echo esc_attr( $id ); ?>]" value="1"><?php esc_html_e( 'Remove saved key', 'atquest-location-map' ); ?></label></p>
	<?php endif; ?>
	<?php if ( $name ) : ?>
		<p class="description"><?php esc_html_e( 'To override the saved key, define this constant in wp-config.php:', 'atquest-location-map' ); ?> <code><?php echo esc_html( $name ); ?></code></p>
	<?php endif; ?>
	<?php
}
