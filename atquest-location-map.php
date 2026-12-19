<?php
/**
 * Plugin Name: atQuest Location Map
 * Description: Show published locations on a map with a location list and click-to-load tiles.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Author: atQuest
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: atquest-location-map
 * Domain Path: /languages
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

const ATQUEST_LOCATION_MAP_VERSION = '1.1.0';
const ATQUEST_LOCATION_MAP_FILE    = __FILE__;

// WordPress 6.5 to 6.7 does not find translations inside the plugin folder by itself.
add_action(
	'init',
	static function () {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Needed for the bundled Dutch texts before WordPress 6.8.
		load_plugin_textdomain( 'atquest-location-map', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	0
);

add_filter( 'wp_consent_api_registered_' . plugin_basename( __FILE__ ), '__return_true' );

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/privacy.php';
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/providers.php';
require_once __DIR__ . '/includes/provider-validation.php';
require_once __DIR__ . '/includes/tile-settings.php';
require_once __DIR__ . '/includes/tile-fields.php';
require_once __DIR__ . '/includes/connection.php';
require_once __DIR__ . '/includes/tile-storage.php';
require_once __DIR__ . '/includes/tile-route.php';
require_once __DIR__ . '/includes/geocode.php';
require_once __DIR__ . '/includes/editor.php';
require_once __DIR__ . '/includes/shortcode.php';
require_once __DIR__ . '/includes/page-cache.php';
