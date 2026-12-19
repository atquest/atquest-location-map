<?php
/**
 * Read public locations without contacting the search service.
 *
 * @package AtQuestLocationMap
 */

defined( 'ABSPATH' ) || exit;

const ATQUEST_LOCATION_MAP_PLACE = '_atquest_location_map_place';
const ATQUEST_LOCATION_MAP_LAT   = '_atquest_location_map_lat';
const ATQUEST_LOCATION_MAP_LNG   = '_atquest_location_map_lng';
const ATQUEST_LOCATION_MAP_AUTO  = '_atquest_location_map_auto';

/**
 * Match the configured type and, if specified, its direct parent.
 *
 * @param WP_Post $post Candidate post.
 */
function atquest_location_map_matches_source( WP_Post $post ): bool {
	$source = atquest_location_map_source();
	$type   = get_post_type_object( $post->post_type );
	return $type && $type->public && $post->post_type === $source['post_type'] && is_post_type_viewable( $type )
		&& ( ! $source['parent'] || $source['parent'] === (int) $post->post_parent );
}

/**
 * Read only the chosen field. Structured metadata is never a place name.
 *
 * @param WP_Post $post Location candidate.
 */
function atquest_location_map_fields( WP_Post $post ): array {
	$source = atquest_location_map_source();
	$fields = array(
		'place' => '',
		'name'  => '',
	);
	if ( 'table' !== $source['place_source'] ) {
		$key             = 'meta' === $source['place_source'] ? $source['field_key'] : ATQUEST_LOCATION_MAP_PLACE;
		$value           = '' !== $key ? get_post_meta( $post->ID, $key, true ) : '';
		$fields['place'] = is_string( $value ) ? atquest_location_map_cell( $value ) : '';
		return $fields;
	}

	$content = $post->post_content;
	if ( ! preg_match( '#<table\b.*?</table>#is', $content, $table ) ) {
		return $fields;
	}
	preg_match_all( '#<tr\b[^>]*>(.*?)</tr>#is', $table[0], $rows );
	foreach ( $rows[1] as $row ) {
		preg_match_all( '#<t[dh]\b[^>]*>(.*?)</t[dh]>#is', $row, $cells );
		if ( count( $cells[1] ) < 2 ) {
			continue;
		}
		$key = rtrim( atquest_location_map_cell( $cells[1][0] ), ': ' );
		foreach ( $fields as $field => $value ) {
			$label = rtrim( $source[ $field . '_label' ], ': ' );
			if ( '' === $value && '' !== $label && preg_match( '/^' . preg_quote( $label, '/' ) . '$/iu', $key ) ) {
				$fields[ $field ] = atquest_location_map_cell( $cells[1][1] );
			}
		}
	}
	return $fields;
}

/**
 * Normalize whitespace and entities in a cell or title.
 *
 * @param string $html Cell or title markup.
 */
function atquest_location_map_cell( string $html ): string {
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Validate both manual coordinates and search results.
 *
 * @param mixed $lat Latitude.
 * @param mixed $lng Longitude.
 */
function atquest_location_map_point( $lat, $lng ): ?array {
	if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || ! ( abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180 ) ) {
		return null;
	}
	return array(
		'lat' => (float) $lat,
		'lng' => (float) $lng,
	);
}

/**
 * Decimal commas require a semicolon or whitespace between the numbers.
 *
 * @param string $input Coordinate pair.
 */
function atquest_location_map_parse_coordinates( string $input ): ?array {
	$input = trim( $input );
	if ( preg_match( '/^([+-]?\d{1,3}(?:\.\d+)?)\s*,\s*([+-]?\d{1,3}(?:\.\d+)?)$/', $input, $pair )
		|| preg_match( '/^([+-]?\d{1,3}(?:[.,]\d+)?)(?:\s*;\s*|\s+)([+-]?\d{1,3}(?:[.,]\d+)?)$/', $input, $pair ) ) {
		return atquest_location_map_point( str_replace( ',', '.', $pair[1] ), str_replace( ',', '.', $pair[2] ) );
	}
	return null;
}

/**
 * Get the editor's manual override.
 *
 * @param int $post_id Post ID.
 */
function atquest_location_map_manual_point( int $post_id ): ?array {
	return atquest_location_map_point(
		get_post_meta( $post_id, ATQUEST_LOCATION_MAP_LAT, true ),
		get_post_meta( $post_id, ATQUEST_LOCATION_MAP_LNG, true )
	);
}

/**
 * Prefer manual coordinates. Discard stale place matches.
 *
 * @param int    $post_id Post ID.
 * @param string $place   Current place name.
 */
function atquest_location_map_current_point( int $post_id, string $place ): ?array {
	$manual = atquest_location_map_manual_point( $post_id );
	if ( $manual || '' === $place ) {
		return $manual;
	}
	$auto = get_post_meta( $post_id, ATQUEST_LOCATION_MAP_AUTO, true );
	if ( ( $auto['place'] ?? null ) !== $place ) {
		return null;
	}
	return atquest_location_map_point( $auto['lat'] ?? null, $auto['lng'] ?? null );
}

/**
 * Split candidates from posts with no coordinate data. Only the overview needs
 * the second group, and it can stop after the first page of missing positions.
 *
 * @param bool $missing Select posts without either coordinate record.
 */
function atquest_location_map_posts( bool $missing = false ): Generator {
	$source = atquest_location_map_source();
	if ( ! in_array( $source['post_type'], get_post_types( array( 'public' => true ) ), true ) ) {
		return;
	}
	$compare = $missing ? 'NOT EXISTS' : 'EXISTS';
	$args    = array(
		'post_type'              => $source['post_type'],
		'post_status'            => 'publish',
		'has_password'           => false,
		'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Skip loading content for posts without coordinates.
			'relation' => $missing ? 'AND' : 'OR',
			array(
				'key'     => ATQUEST_LOCATION_MAP_LAT,
				'compare' => $compare,
			),
			array(
				'key'     => ATQUEST_LOCATION_MAP_AUTO,
				'compare' => $compare,
			),
		),
		'posts_per_page'         => $missing ? 50 : 100,
		'paged'                  => 1,
		'orderby'                => 'title ID',
		'order'                  => 'ASC',
		'suppress_filters'       => false,
		'update_post_term_cache' => false,
	);
	if ( $source['parent'] ) {
		$args['post_parent'] = $source['parent'];
	}

	do {
		$posts = get_posts( $args );
		foreach ( $posts as $post ) {
			if ( 'publish' === $post->post_status && '' === $post->post_password && atquest_location_map_matches_source( $post ) ) {
				yield $post;
			}
		}
		$has_more = count( $posts ) === $args['posts_per_page'];
		++$args['paged'];
	} while ( $has_more );
}

/**
 * Resolve candidates once for either public markers or the administrator count.
 */
function atquest_location_map_candidates(): Generator {
	foreach ( atquest_location_map_posts() as $post ) {
		$fields = atquest_location_map_fields( $post );
		yield array( $post, $fields, atquest_location_map_current_point( $post->ID, $fields['place'] ) );
	}
}

/**
 * Do not retain a public list across privacy changes.
 */
function atquest_location_map_locations(): array {
	$locations = array();
	foreach ( atquest_location_map_candidates() as list( $post, $fields, $point ) ) {
		if ( $point ) {
			$name = '' !== $fields['name'] ? $fields['name'] : atquest_location_map_cell( get_the_title( $post ) );
			if ( '' === $name ) {
				/* translators: %d: post ID when both title and place are empty. */
				$name = '' !== $fields['place'] ? $fields['place'] : sprintf( __( 'Location %d', 'atquest-location-map' ), $post->ID );
			}
			$locations[] = array(
				'id'    => $post->ID,
				'name'  => $name,
				'place' => $fields['place'],
				'url'   => esc_url_raw( get_permalink( $post ), array( 'http', 'https' ) ),
				'lat'   => round( $point['lat'], 6 ),
				'lng'   => round( $point['lng'], 6 ),
			);
		}
	}
	return $locations;
}
