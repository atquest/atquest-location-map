=== atQuest Location Map ===
Contributors: atquest
Tags: map, locations, openstreetmap, geocoding
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Show published locations on a map with a list of links. By default, visitors choose when to load map tiles.

== Description ==

Choose a public post type and optionally a parent. Enter coordinates or enable place lookup. Only published posts without a password appear. The map links each pin to its post. Without JavaScript, the list still works.

Insert the atQuest Location Map block or use `[atquest_location_map height="600" zoom="9" list="true"]`. The same shortcode is available in WPBakery when present. Height is in pixels (250 to 1200). Zoom limits the initial view (0 to 30, within provider limits). Use `list="false"` to hide the list when the interactive map is available.

The plugin includes Leaflet 1.9.4 by Volodymyr Agafonkin and contributors (BSD-2-Clause). See `assets/leaflet/LICENSE` and the [Leaflet source](https://github.com/Leaflet/Leaflet/tree/v1.9.4/src). The plugin's own scripts are readable in `assets/`.

The interface includes translations for most European languages. The author reviewed the English and Dutch texts. The other languages are AI translations that native speakers have not checked. Review the privacy wording in your language before you publish it.

== Installation ==

1. Install and activate atQuest Location Map in Plugins.
2. Open Settings > atQuest Location Map. Choose the content, place source and tile provider. Save changes.
3. Edit a location. Enter latitude and longitude in Map location or use a place name with geocoding enabled. Publish or update the post.
4. Insert the block or shortcode on a page. Check the list and select Load map.

== Frequently Asked Questions ==

= How do I set up OpenStreetMap or PDOK? =

1. Choose OpenStreetMap (default) or PDOK BRT (Netherlands only).
2. Select a style if available and save. Neither needs a key.

= How do I set up MapTiler? =

1. Open [API keys](https://cloud.maptiler.com/account/keys/) and select New key.
2. Under Allowed HTTP origins, enter one domain per line. Include subdomains only if needed.
3. Save and copy the key. Choose MapTiler, paste it into API key and save changes.

= How do I set up Stadia Maps? =

1. Open the [dashboard](https://client.stadiamaps.com/dashboard/) and select Manage Properties.
2. Select your site and add its domain under Authentication Configuration.
3. Choose Stadia Maps and save. This integration uses domain authentication without a key.

= How do I set up Thunderforest? =

1. [Sign in](https://manage.thunderforest.com/users/sign_in) and open the dashboard.
2. Copy the key. Choose Thunderforest, paste it into API key and save.
3. Check account limits. We could not confirm a domain restriction setting.

= How do I use a custom address? =

1. Choose Custom. Enter a public HTTPS tile URL with `{z}`, `{x}` and `{y}`, attribution and maximum zoom. Never include a secret.
2. Add the provider's terms and privacy links. Direct loading requires the privacy link. Save before testing.

= Can visitors see my key? =

Yes, direct requests expose it. Restrict it to your domain where possible. To override a saved key, define `ATQUEST_LOCATION_MAP_KEY_MAPTILER` or `ATQUEST_LOCATION_MAP_KEY_THUNDERFOREST` in wp-config.php before WordPress loads, for example `define( 'ATQUEST_LOCATION_MAP_KEY_MAPTILER', 'replace-with-your-key' );`. This does not hide a direct key from visitors.

= Can my server deliver tiles? =

Choose Through this website for OpenStreetMap, PDOK or an eligible custom provider. Check the terms, confirm permission for Custom and enter a working contact email. This uses disk space. OpenStreetMap discourages this setup and can block access without notice. Automatic loading without a click is optional and off by default. Server loading ignores banner choices.

= What does the browser store? =

The plugin sets no cookies. MapTiler may set a session cookie named _cfuvid. We observed it without a valid key. For direct loading, Remember choice is off by default. If enabled and ticked, localStorage holds the provider and expiry for up to six months. Turn off map removes that choice and closes that map on the current page only. Consent given in a banner is withdrawn in that banner. Review browser storage separately in your cookie policy.

= How does consent work? =

For direct loading, Complianz takes priority over WP Consent API. The default category is marketing. WP Consent API requires a consent type and explicit approval. Refusal overrides a remembered click. Withdrawal removes the layer. The button can still load one map. Tested with Complianz GDPR 7.5.9 and WP Consent API 2.1.0. These are independent plugins. No endorsement is implied.

Review the suggested text in Settings > Privacy > Policy Guide. This is an explanation, not legal advice.

== External services ==

Map tiles are small images of the area in view. Only the selected provider supplies them. Direct loading starts after a click, a remembered choice or consent. The browser sends the visitor IP address, site address, browser details, tile coordinates and any API key. With MapTiler, it also requests the [logo](https://api.maptiler.com/resources/logo.svg) when the map loads.

With server loading, a click or optional automatic loading can trigger a download or refresh. The provider receives tile coordinates, server IP address, site address, plugin name and version and contact email. The site stores a copy.

Test the connection sends one test tile request from the server to the provider being tested, including the server IP address, site address, plugin name and version and any applicable saved or trial key. It does not save changes.

* OpenStreetMap Foundation, standard map tiles. [Terms](https://operations.osmfoundation.org/policies/tiles/) and [privacy](https://osmfoundation.org/wiki/Privacy_Policy).
* PDOK, Kadaster BRT map of the Netherlands. [Terms](https://www.kadaster.nl/zakelijk/registraties/basisregistraties/brt) and [privacy](https://www.pdok.nl/privacy).
* MapTiler, street or base map tiles and logo. [Terms](https://www.maptiler.com/terms/cloud/) and [privacy](https://www.maptiler.com/privacy-policy/).
* Stadia Maps, light or dark tiles from the EU endpoint. [Terms](https://stadiamaps.com/terms-of-service/) and [privacy](https://stadiamaps.com/privacy/privacy-policy/).
* Thunderforest, cycle or transport tiles. [Terms](https://www.thunderforest.com/terms/) and [privacy](https://www.thunderforest.com/privacy/).
* Custom, a tile service chosen by the administrator. The same request rules apply. Its terms and privacy URLs depend on the service. Check the links entered in Map tiles and publish them for visitors.

Nominatim converts a place name to coordinates. Lookup is off by default. When an editor saves a published, unprotected location without manual coordinates, the server may send the place name, optional country codes, server IP address, site address, plugin name and version. Viewing the map never triggers lookup. [Usage policy](https://operations.osmfoundation.org/policies/nominatim/) and [privacy](https://osmfoundation.org/wiki/Privacy_Policy). For a replacement search service, check its own terms and privacy policy.

View on OpenStreetMap opens the external site only when an editor follows the link. It receives the coordinates, editor IP address and browser details. [Terms](https://osmfoundation.org/wiki/Terms_of_Use) and [privacy](https://osmfoundation.org/wiki/Privacy_Policy).

== Screenshots ==

1. Map with pins and a list of linked locations.
2. Visitor information and Load map button before the first click.
3. Tile provider settings, attribution and connection test.
4. Map location box in the post editor.

== Changelog ==

= 1.1.0 =

* Pages with a map leave the page cache after a change to a location or map setting. Supports WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache, WP-Optimize, Cache Enabler, Speed Optimizer, Breeze, Hummingbird and Nginx Helper.
* Own copy of Leaflet, so other map plugins can run on the same page.
* Faster server loading: stored tiles load as image files without starting WordPress, and missing tiles share requests.

= 1.0.0 =

* Initial release with a map block, shortcode, optional place lookup and configurable tile loading.
