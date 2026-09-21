<?php
/**
 * Post view counter (cache-safe).
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const CRUMBS_VIEW_META_KEY     = '_crumbs_view_count';
const CRUMBS_VIEW_BUFFER_KEY   = 'crumbs_view_buffer';
const CRUMBS_VIEW_BUFFER_GROUP = 'crumbs';
const CRUMBS_VIEW_FLUSH_HOOK   = 'crumbs_flush_view_buffer';

/**
 * Get the view count for a post.
 */
function crumbs_get_view_count( $post ): int {
	return (int) get_post_meta( crumbs_resolve_post_id( $post ), CRUMBS_VIEW_META_KEY, true );
}

/**
 * Detect bots via User-Agent regex.
 */
function crumbs_is_bot_request(): bool {
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
	if ( '' === $ua ) {
		return (bool) apply_filters( 'crumbs_empty_ua_is_bot', false );
	}
	return (bool) preg_match( '/(bot|crawl|spider|preview|monitor|slurp|wget|curl|httpclient|headless)/i', $ua );
}

/**
 * Register the view-tracking REST route.
 */
function crumbs_register_view_route(): void {
	register_rest_route(
		'crumbs/v1',
		'/view',
		array(
			'methods'             => 'POST',
			'callback'            => 'crumbs_rest_record_view',
			'permission_callback' => '__return_true',
			'args'                => array(
				'post_id' => array(
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'crumbs_register_view_route' );

/**
 * REST handler. Validates, dedupes by cookie, buffers an increment.
 */
function crumbs_rest_record_view( WP_REST_Request $request ) {
	$post_id = (int) $request['post_id'];

	if ( $post_id <= 0 || 'publish' !== get_post_status( $post_id ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 400 );
	}
	if ( 'post' !== get_post_type( $post_id ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 400 );
	}
	if ( current_user_can( 'edit_post', $post_id ) ) {
		return crumbs_view_response( $post_id, array( 'ok' => true, 'skipped' => 'author' ) );
	}
	if ( crumbs_is_bot_request() ) {
		return crumbs_view_response( $post_id, array( 'ok' => true, 'skipped' => 'bot' ) );
	}
	$cookie = 'crumbs_viewed_' . $post_id;
	if ( isset( $_COOKIE[ $cookie ] ) ) {
		return crumbs_view_response( $post_id, array( 'ok' => true, 'skipped' => 'cookie' ) );
	}

	if ( ! crumbs_rate_limit_check( 'view_' . $post_id, 5, MINUTE_IN_SECONDS ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 429 );
	}

	setcookie( $cookie, '1', time() + HOUR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );

	crumbs_buffer_view_increment( $post_id );

	return crumbs_view_response( $post_id, array( 'ok' => true ) );
}

/**
 * Build a view-beacon response carrying the post's current counters.
 */
function crumbs_view_response( int $post_id, array $payload ): WP_REST_Response {
	$payload['counts'] = array(
		'views' => crumbs_get_view_count( $post_id ) + crumbs_buffered_view_count( $post_id ),
		'likes' => function_exists( 'crumbs_get_like_count' ) ? crumbs_get_like_count( $post_id ) : 0,
	);

	$response = new WP_REST_Response( $payload );
	$response->header( 'Cache-Control', 'no-store, private, max-age=0' );

	return $response;
}

/**
 * Buffer a +1 for a post. Uses object cache when available, falls back
 * to direct DB update if no persistent object cache
 */
function crumbs_buffer_view_increment( int $post_id ): void {
	if ( ! wp_using_ext_object_cache() && ! apply_filters( 'crumbs_count_views_without_object_cache', true, $post_id ) ) {
		return;
	}

	if ( wp_using_ext_object_cache() ) {
		$buffer = wp_cache_get( CRUMBS_VIEW_BUFFER_KEY, CRUMBS_VIEW_BUFFER_GROUP );
		if ( ! is_array( $buffer ) ) {
			$buffer = array();
		}
		$buffer[ $post_id ] = ( isset( $buffer[ $post_id ] ) ? (int) $buffer[ $post_id ] : 0 ) + 1;
		wp_cache_set( CRUMBS_VIEW_BUFFER_KEY, $buffer, CRUMBS_VIEW_BUFFER_GROUP, 0 );
		return;
	}

	crumbs_apply_view_delta( $post_id, 1 );
}

/**
 * Increments for a post that are buffered but not yet flushed to the DB.
 */
function crumbs_buffered_view_count( int $post_id ): int {
	if ( ! wp_using_ext_object_cache() ) {
		return 0;
	}

	$buffer = wp_cache_get( CRUMBS_VIEW_BUFFER_KEY, CRUMBS_VIEW_BUFFER_GROUP );
	if ( ! is_array( $buffer ) || ! isset( $buffer[ $post_id ] ) ) {
		return 0;
	}

	return (int) $buffer[ $post_id ];
}

/**
 * Apply +$delta to a post's view counter in the DB.
 */
function crumbs_apply_view_delta( int $post_id, int $delta ): void {
	if ( $post_id <= 0 || $delta <= 0 ) {
		return;
	}
	global $wpdb;
	$meta_key = CRUMBS_VIEW_META_KEY;

	add_post_meta( $post_id, $meta_key, 0, true );

	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS SIGNED) + %d WHERE post_id = %d AND meta_key = %s",
			$delta,
			$post_id,
			$meta_key
		)
	);

	wp_cache_delete( $post_id, 'post_meta' );
}

/**
 * Cron: drain buffered increments to the DB. One UPDATE per post per flush.
 */
function crumbs_flush_view_buffer(): void {
	$buffer = wp_cache_get( CRUMBS_VIEW_BUFFER_KEY, CRUMBS_VIEW_BUFFER_GROUP );
	if ( ! is_array( $buffer ) || empty( $buffer ) ) {
		return;
	}
	wp_cache_delete( CRUMBS_VIEW_BUFFER_KEY, CRUMBS_VIEW_BUFFER_GROUP );

	foreach ( $buffer as $post_id => $delta ) {
		crumbs_apply_view_delta( (int) $post_id, (int) $delta );
	}
}
add_action( CRUMBS_VIEW_FLUSH_HOOK, 'crumbs_flush_view_buffer' );

/**
 * Ensure the flush cron is scheduled. Only runs on admin/cron requests so
 * we don't burn a cache lookup on every frontend HTML render.
 */
function crumbs_ensure_view_flush_schedule(): void {
	if ( ! is_admin() && ! wp_doing_cron() ) {
		return;
	}
	if ( ! wp_next_scheduled( CRUMBS_VIEW_FLUSH_HOOK ) ) {
		wp_schedule_event( time() + 60, 'crumbs_five_minutes', CRUMBS_VIEW_FLUSH_HOOK );
	}
}
add_action( 'init', 'crumbs_ensure_view_flush_schedule' );

/**
 * Register the 5-minute schedule used by the view flush.
 */
function crumbs_register_view_schedule( array $schedules ): array {
	if ( ! isset( $schedules['crumbs_five_minutes'] ) ) {
		$schedules['crumbs_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => esc_html__( 'Every 5 minutes (Crumbs)', 'crumbs' ),
		);
	}
	return $schedules;
}
add_filter( 'cron_schedules', 'crumbs_register_view_schedule' );

/**
 * Render the view count pill (icon + number).
 */
function crumbs_the_views( $post = 0 ): void {
	$post_id = crumbs_resolve_post_id( $post );
	$count   = crumbs_get_view_count( $post_id );
	?>
	<span
		class="inline-flex items-center gap-1"
		data-crumbs-views="<?php echo (int) $post_id; ?>"
		title="<?php echo esc_attr( sprintf( _n( '%s view', '%s views', $count, 'crumbs' ), number_format_i18n( $count ) ) ); ?>"
	>
		<i class="fa-solid fa-eye" aria-hidden="true"></i>
		<span class="crumbs-view-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
	</span>
	<?php
}
