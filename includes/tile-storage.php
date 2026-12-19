<?php
/**
 * Site-local tile files. Keep locks, counters and tiles on the same filesystem.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

// A web server sends these files without starting WordPress.
const ATQUEST_LOCATION_MAP_IMAGES = array(
	'image/png'  => 'png',
	'image/jpeg' => 'jpg',
	'image/webp' => 'webp',
);

/**
 * Never descend through a symlink or use the uploads root itself as a fallback.
 *
 * @param bool $read_only Allow existing files when WordPress reports an upload error.
 */
function atquest_location_map_storage_dir( bool $read_only = false ): string {
	$uploads = wp_upload_dir( null, false );
	if ( ( ! $read_only && $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
		return '';
	}
	$base = untrailingslashit( wp_normalize_path( $uploads['basedir'] ) );
	if ( ! preg_match( '~^(?:[a-zA-Z]:)?/[^/]~', $base ) || str_contains( $base, "\0" )
		|| preg_match( '~/(?:\.|\.\.)(?:/|$)~', $base ) || is_link( $base ) ) {
		return '';
	}
	$dir = $base . '/atquest-location-map';
	return is_link( $dir ) || ( file_exists( $dir ) && ! is_dir( $dir ) ) ? '' : $dir;
}

/**
 * Open a local coordination file. Closing the handle releases its lock.
 *
 * @param string $path File in the plugin directory.
 * @param int    $mode Lock mode.
 * @param int    $busy Set to 1 if another worker holds the lock.
 * @return SplFileObject|null Locked handle.
 */
function atquest_location_map_lock( string $path, int $mode = LOCK_EX, &$busy = null ): ?SplFileObject {
	if ( is_link( $path ) || ( file_exists( $path ) && ( ! is_file( $path ) || ! wp_is_writable( $path ) ) ) ) {
		return null;
	}
	try {
		$file = new SplFileObject( $path, 'c+b' );
		$info = $file->fstat();
		return $info && 1 === $info['nlink'] && ! is_link( $path ) && $file->flock( $mode, $busy ) ? $file : null;
	} catch ( RuntimeException $error ) {
		return null;
	}
}

/**
 * Check removal on WordPress versions where wp_delete_file returns void.
 *
 * @param string $path Direct child of the cache directory.
 */
function atquest_location_map_remove_file( string $path ): bool {
	wp_delete_file( $path );
	return ! is_link( $path ) && ! file_exists( $path );
}

/**
 * Rewrite a counter under its exclusive lock.
 *
 * @param SplFileObject $file Locked handle.
 * @param string        $data New contents.
 */
function atquest_location_map_overwrite( SplFileObject $file, string $data ): bool {
	return 0 === $file->fseek( 0 ) && $file->ftruncate( 0 ) && strlen( $data ) === $file->fwrite( $data ) && $file->fflush();
}

/**
 * Reserve a site-wide slot in a rolling minute, including failed requests.
 *
 * @param string $dir Site cache directory.
 */
function atquest_location_map_reserve_fetch( string $dir ): ?WP_REST_Response {
	$limit = (int) apply_filters( 'atquest_location_map_tile_requests_per_minute', 300 );
	$file  = atquest_location_map_lock( $dir . '/requests.bin' );
	if ( ! $file ) {
		return atquest_location_map_storage_error();
	}
	$now   = time();
	$times = json_decode( $file->fgets(), true ) ?? array();
	if ( ! is_array( $times ) || array_filter( $times, 'is_int' ) !== $times ) {
		return atquest_location_map_storage_error();
	}
	$times = array_values( array_filter( $times, static fn( $t ) => $t > $now - MINUTE_IN_SECONDS ) );
	if ( count( $times ) >= $limit ) {
		$wait = ( $times[0] ?? $now ) + MINUTE_IN_SECONDS - $now;
		return new WP_REST_Response( array( 'message' => __( 'Tile request limit reached. Try again later.', 'atquest-location-map' ) ), 429, array( 'Retry-After' => $wait ) );
	}
	$times[] = $now;
	return atquest_location_map_overwrite( $file, wp_json_encode( $times ) ) ? null : atquest_location_map_storage_error();
}

/**
 * Walk through the stored images. Remove the format of version 1.0 and temporary files of a stopped process.
 *
 * @param string $dir Site cache directory. The caller holds the lock on usage.bin.
 */
function atquest_location_map_images( string $dir ): Generator {
	foreach ( new DirectoryIterator( $dir ) as $entry ) {
		if ( $entry->isLink() || ! $entry->isFile() ) {
			continue;
		}
		$extension = $entry->getExtension();
		if ( in_array( $extension, ATQUEST_LOCATION_MAP_IMAGES, true ) ) {
			yield $entry;
		} elseif ( 'tile' === $extension || ( 'part' === $extension && $entry->getMTime() < time() - HOUR_IN_SECONDS ) ) {
			atquest_location_map_remove_file( $entry->getPathname() );
		}
	}
}

/**
 * Read the byte counter. Only scan on initialization or after an interrupted write.
 *
 * @param SplFileObject $file Locked counter.
 * @param string        $dir  Site cache directory.
 */
function atquest_location_map_bytes( SplFileObject $file, string $dir ): int {
	$value = $file->fgets();
	if ( ctype_digit( $value ) ) {
		return (int) $value;
	}
	$total = 0;
	foreach ( atquest_location_map_images( $dir ) as $entry ) {
		$total += $entry->getSize();
	}
	return $total;
}

/**
 * Remove expired files first, then the oldest writes. Free a batch to amortize scans.
 * File modification time stores expiry. Status change time records the write.
 *
 * @param string $dir    Site cache directory.
 * @param int    $used   Current bytes.
 * @param int    $target Desired remaining bytes.
 */
function atquest_location_map_evict( string $dir, int $used, int $target ): int {
	$files = array();
	$now   = time();
	foreach ( atquest_location_map_images( $dir ) as $entry ) {
		$files[ $entry->getPathname() ] = $entry->getCTime() + ( $entry->getMTime() > $now ? 2147483648 : 0 );
	}
	asort( $files, SORT_NUMERIC );
	$removed = array();
	foreach ( $files as $path => $priority ) {
		if ( $used <= $target ) {
			break;
		}
		$size = filesize( $path );
		if ( atquest_location_map_remove_file( $path ) ) {
			$used -= $size;
			if ( preg_match( '/^([a-f0-9]{64})-(\d+)-(\d+)-(\d+)\./', basename( $path ), $name ) ) {
				$removed[ $name[1] ][ "$name[2]/$name[3]/$name[4]" ] = null;
			}
		}
	}
	foreach ( $removed as $source => $changes ) {
		atquest_location_map_write_index( $dir, $source, $changes );
	}
	return $used;
}

/**
 * Commit metadata and bytes as a single file. An empty counter signals recovery.
 * Image formats ignore bytes after the image, so the metadata goes last and the file stays a valid image.
 * Reserve space for the temporary copy too, before writing any image bytes.
 *
 * @param string        $base  Tile destination without extension.
 * @param SplFileObject $temp  Locked temporary file.
 * @param array         $tile  New tile, or empty to discard a rejected response.
 * @param int           $limit Site quota in bytes.
 */
function atquest_location_map_store_tile( string $base, SplFileObject $temp, array $tile, int $limit ): bool {
	$dir     = dirname( $base );
	$old     = atquest_location_map_find_tile( $base );
	$path    = $tile ? $base . '.' . ATQUEST_LOCATION_MAP_IMAGES[ $tile['type'] ] : $old;
	$counter = atquest_location_map_lock( $dir . '/usage.bin' );
	if ( ! $counter ) {
		return false;
	}
	clearstatcache();
	$used = atquest_location_map_bytes( $counter, $dir );
	if ( is_link( $path ) || ! $counter->ftruncate( 0 ) ) {
		return false;
	}
	$body = $tile['body'] ?? '';
	unset( $tile['body'] );
	$data = $body . "\n" . wp_json_encode( $tile );
	if ( $tile && $used + strlen( $data ) > $limit ) {
		$used = atquest_location_map_evict( $dir, $used, min( $limit - strlen( $data ), (int) ( $limit * 0.9 ) ) );
	}
	$previous = is_file( $old ) ? filesize( $old ) : 0;
	if ( $previous && $old !== $path && ! atquest_location_map_remove_file( $old ) ) {
		return false;
	}
	if ( ! $tile ) {
		if ( $previous && ! atquest_location_map_remove_file( $path ) ) {
			return false;
		}
		$used -= $previous;
	} else {
		// Publish only after setting expiry. WP_Filesystem::move may copy instead of renaming.
		if ( $used + strlen( $data ) > $limit || ! atquest_location_map_overwrite( $temp, $data )
			|| ! atquest_location_map_publish_file( $base . '.part', $path, $tile['expires'] ) ) {
			return false;
		}
		$used += strlen( $data ) - $previous;
	}
	return atquest_location_map_overwrite( $counter, (string) $used );
}

/**
 * Move a finished file into place. Like a media upload, it gets the read permissions of its directory.
 *
 * @param string $part Temporary file.
 * @param string $path Public file.
 * @param int    $time Modification time.
 */
function atquest_location_map_publish_file( string $part, string $path, int $time ): bool {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod,WordPress.PHP.NoSilencedErrors.Discouraged -- Some shared file systems refuse this call on a readable file.
	@chmod( $part, ( fileperms( dirname( $path ) ) & 0666 ) | 0600 );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch,WordPress.WP.AlternativeFunctions.rename_rename -- Atomic local publication under flock.
	return touch( $part, $time ) && rename( $part, $path );
}

/**
 * Find a tile without knowing its image type.
 *
 * @param string $base Path without extension.
 */
function atquest_location_map_find_tile( string $base ): string {
	foreach ( ATQUEST_LOCATION_MAP_IMAGES as $extension ) {
		if ( is_link( "$base.$extension" ) || is_file( "$base.$extension" ) ) {
			return "$base.$extension";
		}
	}
	return '';
}

/**
 * Describe a tile for the browser: expiry, end of the period in which the provider
 * allows an old tile during a refresh, and the file extension with a content version.
 *
 * @param array $tile Stored tile.
 */
function atquest_location_map_entry( array $tile ): array {
	return array(
		$tile['expires'],
		$tile['expires'] + ( $tile['stale'] ?? 0 ),
		ATQUEST_LOCATION_MAP_IMAGES[ $tile['type'] ] . '?v=' . substr( hash( 'sha256', $tile['body'] ), 0, 8 ),
	);
}

/**
 * List usable tiles in a small public file. The caller holds the lock on usage.bin.
 * The lowest zoom levels stay if the list gets too long, because every visit starts there.
 *
 * @param string $dir     Site cache directory.
 * @param string $source  Hash of the provider, style and resolved template.
 * @param array  $changes Entries by z/x/y, or null for a removed tile.
 */
function atquest_location_map_write_index( string $dir, string $source, array $changes ): bool {
	$path = "$dir/$source.json";
	if ( is_link( $path ) ) {
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
	$old   = is_file( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null;
	$tiles = array_filter( array_replace( is_array( $old ) ? $old : array(), $changes ), static fn( $entry ) => is_array( $entry ) && ( $entry[1] ?? 0 ) > time() );
	if ( $tiles === $old ) {
		return true;
	}
	if ( count( $tiles ) > 5000 ) {
		uksort( $tiles, 'strnatcmp' );
		$tiles = array_slice( $tiles, 0, 5000, true );
	}
	$temp = atquest_location_map_lock( $path . '.part' );
	return $temp && atquest_location_map_overwrite( $temp, wp_json_encode( $tiles ? $tiles : new stdClass(), JSON_UNESCAPED_SLASHES ) )
		&& atquest_location_map_publish_file( $path . '.part', $path, time() );
}

/**
 * Update the index, also after it was lost. Without an index, count the storage again:
 * version 1.0 can have left its own files.
 *
 * @param string $source  Hash of the provider, style and resolved template.
 * @param array  $entries Entries by z/x/y, or null for a refused tile. An empty list only creates the file.
 */
function atquest_location_map_index( string $source, array $entries = array() ): bool {
	$dir = atquest_location_map_storage_dir();
	if ( ! $dir || ! wp_mkdir_p( $dir ) || ! wp_is_writable( $dir ) ) {
		return false;
	}
	$guard   = atquest_location_map_lock( $dir . '/index.html', LOCK_SH );
	$counter = $guard ? atquest_location_map_lock( $dir . '/usage.bin' ) : null;
	if ( ! $counter ) {
		return false;
	}
	if ( ! is_file( "$dir/$source.json" ) ) {
		if ( ! $counter->ftruncate( 0 ) || ! atquest_location_map_overwrite( $counter, (string) atquest_location_map_bytes( $counter, $dir ) ) ) {
			return false;
		}
	}
	// A small quota can have removed a tile again since it was stored.
	clearstatcache();
	foreach ( $entries as $name => $entry ) {
		if ( ! atquest_location_map_find_tile( "$dir/$source-" . str_replace( '/', '-', $name ) ) ) {
			$entries[ $name ] = null;
		}
	}
	return atquest_location_map_write_index( $dir, $source, $entries );
}

/**
 * Get the public path of the tile files, without extension or coordinates.
 * Create the index first: a missing file would start WordPress for a 404 page.
 * Uploads on another host would pass the visitor's address to that host, so they are not used.
 *
 * @param string $source Hash of the provider, style and resolved template.
 */
function atquest_location_map_files_path( string $source ): string {
	$dir  = atquest_location_map_storage_dir();
	$url  = wp_parse_url( (string) ( wp_upload_dir( null, false )['baseurl'] ?? '' ) );
	$home = wp_parse_url( home_url() );
	if ( ! $dir || ! isset( $url['host'], $url['path'], $home['host'] ) || 0 !== strcasecmp( $url['host'], $home['host'] )
		|| ( $url['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
		return '';
	}
	if ( ! is_file( "$dir/$source.json" ) && ! atquest_location_map_index( $source ) ) {
		return '';
	}
	return untrailingslashit( $url['path'] ) . "/atquest-location-map/$source";
}

/**
 * Reject damaged files and use only a verified raster MIME type.
 *
 * @param string $path Tile file.
 */
function atquest_location_map_read_tile( string $path ): array {
	if ( is_link( $path ) || ! is_file( $path ) ) {
		return array();
	}
	try {
		$file = new SplFileObject( $path, 'rb' );
		$data = (string) $file->fread( MB_IN_BYTES + 65536 );
		$end  = (int) strrpos( $data, "\n" );
		$meta = json_decode( substr( $data, $end + 1 ), true );
		$body = substr( $data, 0, $end );
	} catch ( RuntimeException $error ) {
		// Eviction may have won the race to open this file.
		return array();
	}
	if ( ! isset( $meta['expires'], $meta['type'], $meta['ttl'], $meta['etag'], $meta['modified'] )
		|| ! is_int( $meta['expires'] ) || ! is_int( $meta['ttl'] ) || ! is_int( $meta['stale'] ?? 0 )
		|| ! is_string( $meta['etag'] ) || ! is_string( $meta['modified'] )
		|| preg_match( '/[\x00-\x1f\x7f]/', $meta['etag'] . $meta['modified'] )
		|| ! $meta['type'] || atquest_location_map_image_type( $body ) !== $meta['type'] ) {
		return array();
	}
	$meta['body'] = $body;
	return $meta;
}

/**
 * Never forward a filesystem path or a provider error.
 */
function atquest_location_map_storage_error(): WP_REST_Response {
	return new WP_REST_Response( array( 'message' => __( 'Tile storage is temporarily unavailable.', 'atquest-location-map' ) ), 503, array( 'Retry-After' => 2 ) );
}

/**
 * Keep the original expiry so browsers must revalidate a fallback.
 *
 * @param array $tile Previously stored tile.
 */
function atquest_location_map_usable_tile( array $tile ): bool {
	return $tile && $tile['expires'] >= time() - 30 * DAY_IN_SECONDS;
}

/**
 * Wait only for publication by the current writer. Never start a second fetch.
 *
 * @param callable $read Read the published file.
 * @return array|WP_REST_Response Published tile or temporary failure.
 */
function atquest_location_map_wait_for_tile( callable $read ) {
	$deadline = hrtime( true ) + 5000000000;
	do {
		usleep( 50000 );
		clearstatcache();
		$tile = $read();
		if ( atquest_location_map_usable_tile( $tile ) ) {
			return $tile;
		}
	} while ( hrtime( true ) < $deadline );

	return atquest_location_map_storage_error();
}

/**
 * Hold a shared directory lock against clearing, and one exclusive lock per miss.
 * The filename prefix hashes the provider, style and resolved template.
 *
 * @param string $key     Internal tile identifier.
 * @param string $url     Resolved tile URL.
 * @param string $contact Site contact.
 * @param int    $limit   Site quota in bytes.
 * @param bool   $wait    Wait for another worker that fetches the same tile.
 * @return array|WP_REST_Response|null Tile, public error, or null for a busy tile.
 */
function atquest_location_map_cached_tile( string $key, string $url, string $contact, int $limit, bool $wait = true ) {
	if ( ! preg_match( '/^[a-f0-9]{64}-[0-9]{1,2}-[0-9]{1,10}-[0-9]{1,10}$/D', $key ) ) {
		return atquest_location_map_storage_error();
	}
	$dir   = atquest_location_map_storage_dir();
	$guard = $dir && wp_mkdir_p( $dir ) && wp_is_writable( $dir ) && is_readable( $dir )
		? atquest_location_map_lock( $dir . '/index.html', LOCK_SH ) : null;
	if ( ! $guard ) {
		$dir = atquest_location_map_storage_dir( true );
		$old = $dir ? atquest_location_map_read_tile( atquest_location_map_find_tile( $dir . '/' . $key ) ) : array();
		return atquest_location_map_usable_tile( $old ) ? $old : atquest_location_map_storage_error();
	}

	$base = $dir . '/' . $key;
	$read = static fn() => atquest_location_map_read_tile( atquest_location_map_find_tile( $base ) );
	$old  = $read();
	if ( $old && $old['expires'] > time() ) {
		return $old;
	}
	$temp = atquest_location_map_lock( $base . '.part', LOCK_EX | LOCK_NB, $busy );
	if ( ! $temp ) {
		if ( atquest_location_map_usable_tile( $old ) ) {
			return $old;
		}
		if ( $busy ) {
			return $wait ? atquest_location_map_wait_for_tile( $read ) : null;
		}
		return atquest_location_map_storage_error();
	}
	try {
		// Another worker may have finished between the first read and the lock.
		clearstatcache();
		$old = $read();
		if ( $old && $old['expires'] > time() ) {
			return $old;
		}
		$blocked = ! is_link( atquest_location_map_find_tile( $base ) ) && atquest_location_map_lock( $dir . '/usage.bin' )
			? atquest_location_map_reserve_fetch( $dir ) : atquest_location_map_storage_error();
		if ( $blocked ) {
			return atquest_location_map_usable_tile( $old ) ? $old : $blocked;
		}
		$tile = atquest_location_map_fetch_tile( $url, $contact, $old );
		if ( $tile instanceof WP_REST_Response ) {
			if ( $old ) {
				atquest_location_map_store_tile( $base, $temp, array(), $limit );
			}
			return $tile;
		}
		if ( $tile !== $old && ! atquest_location_map_store_tile( $base, $temp, $tile, $limit ) ) {
			return atquest_location_map_usable_tile( $old ) ? $old : atquest_location_map_storage_error();
		}
		return $tile;
	} finally {
		// After rename a new worker may already own a different temporary file.
		$part = $base . '.part';
		if ( ! is_link( $part ) && is_file( $part ) && fileinode( $part ) === $temp->fstat()['ino'] ) {
			atquest_location_map_remove_file( $part );
		}
	}
}

/**
 * Report disk use to administrators and enforce a newly lowered limit immediately.
 *
 * @param int|null $limit New quota in bytes, if changed.
 */
function atquest_location_map_storage_usage( ?int $limit = null ): ?int {
	$dir = atquest_location_map_storage_dir();
	if ( ! $dir || ! wp_mkdir_p( $dir ) || ! wp_is_writable( $dir ) || ! is_readable( $dir ) ) {
		return null;
	}
	$guard   = atquest_location_map_lock( $dir . '/index.html', LOCK_SH );
	$counter = $guard && atquest_location_map_lock( $dir . '/requests.bin' ) ? atquest_location_map_lock( $dir . '/usage.bin' ) : null;
	if ( ! $counter ) {
		return null;
	}
	$used = atquest_location_map_bytes( $counter, $dir );
	if ( null !== $limit && $used > $limit ) {
		$used = atquest_location_map_evict( $dir, $used, $limit );
	}
	return atquest_location_map_overwrite( $counter, (string) $used ) ? $used : null;
}

/**
 * Delete only direct children. The storage layout has no subdirectories.
 */
function atquest_location_map_clear_storage(): bool {
	$dir = atquest_location_map_storage_dir( true );
	if ( ! $dir || ! is_dir( $dir ) ) {
		return '' !== $dir;
	}
	if ( ! wp_is_writable( $dir ) || ! is_readable( $dir ) ) {
		return false;
	}
	$guard = atquest_location_map_lock( $dir . '/index.html' );
	if ( ! $guard ) {
		return false;
	}
	foreach ( new DirectoryIterator( $dir ) as $entry ) {
		if ( $entry->isDot() || 'index.html' === $entry->getFilename() ) {
			continue;
		}
		if ( ( ! $entry->isLink() && ! $entry->isFile() ) || ! atquest_location_map_remove_file( $entry->getPathname() ) ) {
			return false;
		}
	}
	if ( ! atquest_location_map_remove_file( $dir . '/index.html' ) ) {
		return false;
	}
	// Windows keeps the directory while these handles are open.
	unset( $entry, $guard );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only an empty local directory, never recurse.
	return rmdir( $dir );
}
