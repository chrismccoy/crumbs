<?php
/**
 * Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve a post argument that may be ID, WP_Post, or 0/null (current post).
 */
function crumbs_resolve_post_id( $post = null ): int {
	if ( $post instanceof WP_Post ) {
		return (int) $post->ID;
	}
	$post = (int) $post;
	if ( $post > 0 ) {
		return $post;
	}
	return (int) get_the_ID();
}

/**
 * Best-effort client identifier for rate-limit buckets. Logged-in users
 * are keyed by user ID; guests by REMOTE_ADDR (no proxy-header trust).
 */
function crumbs_rate_limit_client_id(): string {
	if ( is_user_logged_in() ) {
		return 'u:' . (int) get_current_user_id();
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$ip = preg_replace( '/[^0-9a-fA-F:.]/', '', $ip );
	return 'i:' . md5( (string) $ip );
}

const CRUMBS_RATE_LIMIT_FALLBACK_CLIENTS = 500;

/**
 * Fixed-window limiter.
 */
function crumbs_rate_limit_check( string $bucket, int $limit, int $window ): bool {
	$client = crumbs_rate_limit_client_id();
	$window = max( 1, $window );

	if ( crumbs_has_object_cache() ) {
		$key = 'crumbs_rl_' . $bucket . '_' . $client;

		if ( wp_cache_add( $key, 1, 'crumbs_rl', $window ) ) {
			return true;
		}

		$count = wp_cache_incr( $key, 1, 'crumbs_rl' );
		if ( false === $count ) {
			wp_cache_set( $key, 1, 'crumbs_rl', $window );
			return true;
		}

		return (int) $count <= $limit;
	}

	$transient = 'crumbs_rl_' . md5( $bucket );
	$counts    = get_transient( $transient );
	if ( ! is_array( $counts ) ) {
		$counts = array();
	}

	$count = isset( $counts[ $client ] ) ? (int) $counts[ $client ] : 0;
	if ( $count >= $limit ) {
		return false;
	}

	if ( count( $counts ) >= CRUMBS_RATE_LIMIT_FALLBACK_CLIENTS && ! isset( $counts[ $client ] ) ) {
		$counts = array_slice( $counts, (int) ( CRUMBS_RATE_LIMIT_FALLBACK_CLIENTS / 2 ), null, true );
	}

	$counts[ $client ] = $count + 1;
	set_transient( $transient, $counts, $window );

	return true;
}

/**
 * True when a persistent object cache is available. Everything else in this
 * file branches on it, so it lives behind one filterable call.
 */
function crumbs_has_object_cache(): bool {
	return (bool) apply_filters( 'crumbs_has_object_cache', wp_using_ext_object_cache() );
}

/**
 * Transient key for the no-object-cache branch of crumbs_cache_get/set().
 * Hashed so long composite keys stay inside the 172-char option-name limit.
 */
function crumbs_cache_transient_key( string $key, string $group ): string {
	return 'crumbs_c_' . md5( $group . '|' . $key );
}

/**
 * Read a Crumbs cache entry. Uses the object cache when one is available and
 * falls back to transients so shared hosting still gets cached widget and
 * related-post payloads instead of re-querying on every render.
 *
 * @return mixed Cached value, or false on miss.
 */
function crumbs_cache_get( string $key, string $group = 'crumbs' ) {
	if ( crumbs_has_object_cache() ) {
		return wp_cache_get( $key, $group );
	}
	return get_transient( crumbs_cache_transient_key( $key, $group ) );
}

/**
 * Write a Crumbs cache entry. See crumbs_cache_get() for the backend split.
 */
function crumbs_cache_set( string $key, $value, string $group = 'crumbs', int $ttl = HOUR_IN_SECONDS ): void {
	if ( crumbs_has_object_cache() ) {
		wp_cache_set( $key, $value, $group, $ttl );
		return;
	}
	set_transient( crumbs_cache_transient_key( $key, $group ), $value, max( MINUTE_IN_SECONDS, $ttl ) );
}

/**
 * Delete a Crumbs cache entry.
 */
function crumbs_cache_delete( string $key, string $group = 'crumbs' ): void {
	if ( crumbs_has_object_cache() ) {
		wp_cache_delete( $key, $group );
		return;
	}
	delete_transient( crumbs_cache_transient_key( $key, $group ) );
}

/**
 * Bump the "last changed" stamp for a Crumbs cache group.
 */
function crumbs_bump_cache_group( string $group ): void {
	$key   = 'crumbs_last_changed_' . $group;
	$stamp = microtime();

	crumbs_cache_group_stamp_memo( $group, $stamp );

	if ( crumbs_has_object_cache() ) {
		wp_cache_set( $key, $stamp, 'crumbs', 0 );
		return;
	}

	update_option( $key, $stamp );
}

/**
 * Per-request memo for group stamps.
 */
function crumbs_cache_group_stamp_memo( string $group, ?string $set = null ): ?string {
	static $memo = array();

	if ( null !== $set ) {
		$memo[ $group ] = $set;
		return $set;
	}

	return $memo[ $group ] ?? null;
}

/**
 * Read (or initialize) the "last changed" stamp for a Crumbs cache group.
 */
function crumbs_cache_group_last_changed( string $group ): string {
	$memo = crumbs_cache_group_stamp_memo( $group );
	if ( null !== $memo ) {
		return $memo;
	}

	$key = 'crumbs_last_changed_' . $group;

	if ( crumbs_has_object_cache() ) {
		$stamp = wp_cache_get( $key, 'crumbs' );
		if ( ! is_string( $stamp ) || '' === $stamp ) {
			$stamp = microtime();
			wp_cache_set( $key, $stamp, 'crumbs', 0 );
		}
		return (string) crumbs_cache_group_stamp_memo( $group, $stamp );
	}

	$stamp = get_option( $key, '' );
	if ( ! is_string( $stamp ) || '' === $stamp ) {
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return (string) crumbs_cache_group_stamp_memo( $group, '0' );
		}
		$stamp = microtime();
		update_option( $key, $stamp );
	}

	return (string) crumbs_cache_group_stamp_memo( $group, $stamp );
}

/**
 * Try to claim the right to rebuild a cache entry.
 */
function crumbs_cache_claim( string $key, int $seconds = 30 ): bool {
	$lock = 'crumbs_lock_' . md5( $key );

	if ( crumbs_has_object_cache() ) {
		return (bool) wp_cache_add( $lock, 1, 'crumbs', $seconds );
	}

	if ( false !== get_transient( $lock ) ) {
		return false;
	}
	set_transient( $lock, 1, $seconds );
	return true;
}

/**
 * Release a rebuild claim.
 */
function crumbs_cache_release( string $key ): void {
	$lock = 'crumbs_lock_' . md5( $key );

	if ( crumbs_has_object_cache() ) {
		wp_cache_delete( $lock, 'crumbs' );
		return;
	}
	delete_transient( $lock );
}

/**
 * Briefly poll for another request's freshly built cache entry.
 */
function crumbs_cache_wait_for( string $key, string $stamp ) {
	$attempts = (int) apply_filters( 'crumbs_cache_wait_attempts', 2 );
	$sleep_us = (int) apply_filters( 'crumbs_cache_wait_microseconds', 50000 );

	for ( $i = 0; $i < $attempts; $i++ ) {
		usleep( max( 1000, $sleep_us ) );

		$entry = crumbs_cache_get( $key, 'crumbs' );
		if ( is_array( $entry ) && array_key_exists( 'stamp', $entry ) && array_key_exists( 'value', $entry )
			&& (string) $entry['stamp'] === $stamp ) {
			return $entry['value'];
		}
	}

	return null;
}

/**
 * Cache a value against a group's "last changed" stamp, rebuilding it when the
 * stamp moves.
 */
function crumbs_cache_remember( string $key, string $stamp_group, callable $producer, int $ttl = HOUR_IN_SECONDS ) {
	$stamp = crumbs_cache_group_last_changed( $stamp_group );
	$entry = crumbs_cache_get( $key, 'crumbs' );
	$valid = is_array( $entry ) && array_key_exists( 'stamp', $entry ) && array_key_exists( 'value', $entry );

	if ( $valid && (string) $entry['stamp'] === $stamp ) {
		return $entry['value'];
	}

	if ( ! crumbs_cache_claim( $key ) ) {
		if ( $valid ) {
			return $entry['value'];
		}

		$waited = crumbs_cache_wait_for( $key, $stamp );
		if ( null !== $waited ) {
			return $waited;
		}

		return $producer();
	}

	$value = $producer();

	crumbs_cache_set(
		$key,
		array(
			'stamp' => $stamp,
			'value' => $value,
		),
		'crumbs',
		$ttl
	);

	crumbs_cache_release( $key );

	return $value;
}

/**
 * Prime post, term, and meta caches for a list of post IDs so downstream
 * get_permalink()/get_the_title()/get_post_meta() calls don't each hit the DB.
 */
function crumbs_prime_posts( array $post_ids ): void {
	$post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
	if ( empty( $post_ids ) ) {
		return;
	}

	if ( function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $post_ids, true, true );
		return;
	}

	get_posts(
		array(
			'post__in'            => $post_ids,
			'posts_per_page'      => count( $post_ids ),
			'post_type'           => 'any',
			'post_status'         => 'any',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
		)
	);
}

/**
 * Cache-busting version string for a theme-relative asset.
 */
function crumbs_asset_version( string $relative_path ): string {
	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$path = get_theme_file_path( ltrim( $relative_path, '/' ) );
		if ( file_exists( $path ) ) {
			return (string) filemtime( $path );
		}
	}
	return CRUMBS_VERSION;
}

/**
 * Sanitize a Font Awesome icon class. Returns empty string if invalid.
 */
function crumbs_sanitize_fa_icon( string $icon ): string {
	$icon = trim( strtolower( $icon ) );
	if ( '' === $icon ) {
		return '';
	}
	if ( ! preg_match( '/^fa-[a-z0-9-]+$/', $icon ) ) {
		return '';
	}
	return $icon;
}

/**
 * Get the FA icon class for a term, with fallback.
 */
function crumbs_get_term_icon( $term, string $default = 'fa-folder' ): string {
	$term_id = is_object( $term ) ? (int) $term->term_id : (int) $term;
	if ( $term_id <= 0 ) {
		return crumbs_sanitize_fa_icon( $default );
	}
	$icon = get_term_meta( $term_id, 'crumbs_icon', true );
	if ( ! is_string( $icon ) ) {
		$icon = '';
	}
	$icon = crumbs_sanitize_fa_icon( $icon );
	if ( '' === $icon ) {
		$icon = crumbs_sanitize_fa_icon( $default );
	}
	return $icon;
}

/**
 * Render a Font Awesome icon <i> element.
 */
function crumbs_the_icon( string $icon, string $style = 'fa-solid', string $extra = '' ): void {
	if ( '' === $icon ) {
		return;
	}
	printf(
		'<i class="%s %s%s" aria-hidden="true"></i>',
		esc_attr( $style ),
		esc_attr( $icon ),
		'' !== $extra ? ' ' . esc_attr( $extra ) : ''
	);
}

/**
 * Build hero data for an archive-style template.
 */
function crumbs_archive_hero_data(): array {
	global $wp_query;
	$count = isset( $wp_query->found_posts ) ? (int) $wp_query->found_posts : 0;

	$hero = array(
		'eyebrow'     => '',
		'title'       => '',
		'icon'        => 'fa-folder',
		'description' => '',
		'count'       => $count,
		'breadcrumb'  => function_exists( 'crumbs_get_breadcrumb_items' ) ? crumbs_get_breadcrumb_items() : array(),
	);

	if ( is_category() ) {
		$term                = get_queried_object();
		$hero['eyebrow']     = esc_html__( 'Category', 'crumbs' );
		$hero['title']       = single_cat_title( '', false );
		$hero['icon']        = crumbs_get_term_icon( $term, 'fa-folder' );
		$hero['description'] = term_description( $term );
	} elseif ( is_tag() ) {
		$term                = get_queried_object();
		$hero['eyebrow']     = esc_html__( 'Tag', 'crumbs' );
		$hero['title']       = single_tag_title( '', false );
		$hero['icon']        = crumbs_get_term_icon( $term, 'fa-tag' );
		$hero['description'] = term_description( $term );
	} elseif ( is_search() ) {
		$hero['eyebrow']     = esc_html__( 'Search results', 'crumbs' );
		$hero['title']       = sprintf( '“%s”', get_search_query() );
		$hero['icon']        = 'fa-magnifying-glass';
		$hero['description'] = sprintf(
			esc_html__( 'Showing posts that mention %s in the title, body, or tags.', 'crumbs' ),
			'<span class="font-medium text-[#1f1f1f]">' . esc_html( get_search_query() ) . '</span>'
		);
	} elseif ( is_day() ) {
		$hero['eyebrow'] = esc_html__( 'Date archive', 'crumbs' );
		$hero['title']   = get_the_date( get_option( 'date_format' ) );
		$hero['icon']    = 'fa-calendar';
	} elseif ( is_month() ) {
		$hero['eyebrow'] = esc_html__( 'Date archive', 'crumbs' );
		$hero['title']   = single_month_title( ' ', false );
		$hero['icon']    = 'fa-calendar';
	} elseif ( is_year() ) {
		$hero['eyebrow'] = esc_html__( 'Date archive', 'crumbs' );
		$hero['title']   = get_the_date( 'Y' );
		$hero['icon']    = 'fa-calendar';
	} elseif ( is_author() ) {
		$hero['eyebrow']     = esc_html__( 'Author', 'crumbs' );
		$hero['title']       = get_the_author();
		$hero['icon']        = 'fa-user';
		$hero['description'] = get_the_author_meta( 'description' );
	} elseif ( is_404() ) {
		$hero['eyebrow']     = esc_html__( 'Error 404', 'crumbs' );
		$hero['title']       = esc_html__( 'Page not found', 'crumbs' );
		$hero['icon']        = 'fa-triangle-exclamation';
		$hero['description'] = esc_html__( 'The page you were looking for does not exist or has been moved.', 'crumbs' );
	} else {
		$hero['eyebrow'] = esc_html__( 'Archive', 'crumbs' );
		$hero['title']   = post_type_archive_title( '', false );
		$hero['icon']    = 'fa-file-lines';
	}

	return $hero;
}

function crumbs_custom_logo_image( string $class ): string {
	$logo_id = (int) get_theme_mod( 'custom_logo' );
	if ( $logo_id <= 0 ) {
		return '';
	}

	$alt = (string) get_post_meta( $logo_id, '_wp_attachment_image_alt', true );

	return (string) wp_get_attachment_image(
		$logo_id,
		'full',
		false,
		array(
			'class' => $class,
			'alt'   => '' !== $alt ? $alt : get_bloginfo( 'name', 'display' ),
		)
	);
}
