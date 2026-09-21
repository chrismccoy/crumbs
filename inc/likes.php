<?php
/**
 * Post likes (heart)
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get current like count for a post.
 */
function crumbs_get_like_count( $post ): int {
	return (int) get_post_meta( crumbs_resolve_post_id( $post ), '_crumbs_like_count', true );
}

/**
 * Check if the current visitor has already liked this post.
 */
function crumbs_has_liked( $post ): bool {
	$post_id = crumbs_resolve_post_id( $post );
	if ( is_user_logged_in() ) {
		$liked = (array) get_user_meta( get_current_user_id(), '_crumbs_liked_posts', true );
		return in_array( $post_id, array_map( 'intval', $liked ), true );
	}
	$cookie = 'crumbs_liked_' . $post_id;
	return isset( $_COOKIE[ $cookie ] );
}

/**
 * Shared toggle logic behind both the REST route and the legacy AJAX action.
 */
function crumbs_toggle_like_request( int $post_id ) {
	if ( ! crumbs_rate_limit_check( 'like', 30, MINUTE_IN_SECONDS ) ) {
		return new WP_Error( 'crumbs_rate_limited', esc_html__( 'Slow down.', 'crumbs' ), array( 'status' => 429 ) );
	}

	if ( $post_id <= 0 || 'publish' !== get_post_status( $post_id ) ) {
		return new WP_Error( 'crumbs_invalid_post', esc_html__( 'Invalid post.', 'crumbs' ), array( 'status' => 400 ) );
	}

	$action = is_user_logged_in()
		? crumbs_toggle_like_for_user( $post_id, (int) get_current_user_id() )
		: crumbs_toggle_like_for_guest( $post_id );

	$count = crumbs_apply_like_delta( $post_id, 'liked' === $action ? 1 : -1 );

	return (array) apply_filters(
		'crumbs_like_response',
		array(
			'count'  => $count,
			'action' => $action,
		),
		$post_id
	);
}

/**
 * REST handler: POST /crumbs/v1/like.
 */
function crumbs_rest_toggle_like( WP_REST_Request $request ) {
	if ( ! crumbs_verify_action_nonce( $request->get_param( 'nonce' ), 'crumbs_like' ) ) {
		return new WP_Error( 'crumbs_bad_nonce', esc_html__( 'Expired session. Reload and try again.', 'crumbs' ), array( 'status' => 403 ) );
	}

	$result = crumbs_toggle_like_request( (int) $request->get_param( 'post_id' ) );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	return new WP_REST_Response( array( 'success' => true, 'data' => $result ) );
}

/**
 * Register the like route.
 */
function crumbs_register_like_route(): void {
	register_rest_route(
		'crumbs/v1',
		'/like',
		array(
			'methods'             => 'POST',
			'callback'            => 'crumbs_rest_toggle_like',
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
add_action( 'rest_api_init', 'crumbs_register_like_route' );

/**
 * Legacy admin-ajax handler. Kept so third-party code and cached pages built
 * before the REST route existed keep working; new requests use REST.
 */
function crumbs_ajax_toggle_like(): void {
	check_ajax_referer( 'crumbs_like', 'nonce' );

	$result = crumbs_toggle_like_request( isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0 );

	if ( is_wp_error( $result ) ) {
		$status = (int) ( $result->get_error_data()['status'] ?? 400 );
		wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
	}

	wp_send_json_success( $result );
}

add_action( 'wp_ajax_crumbs_toggle_like', 'crumbs_ajax_toggle_like' );
add_action( 'wp_ajax_nopriv_crumbs_toggle_like', 'crumbs_ajax_toggle_like' );

/**
 * Cap on stored liked-post IDs per user. Most recent wins.
 */
const CRUMBS_USER_LIKED_CAP = 500;

/**
 * Toggle a logged-in user's "liked" set. Returns 'liked' | 'unliked'.
 */
function crumbs_toggle_like_for_user( int $post_id, int $user_id ): string {
	$liked = array_map( 'intval', (array) get_user_meta( $user_id, '_crumbs_liked_posts', true ) );

	if ( in_array( $post_id, $liked, true ) ) {
		$liked = array_values( array_diff( $liked, array( $post_id ) ) );
		update_user_meta( $user_id, '_crumbs_liked_posts', $liked );
		return 'unliked';
	}

	$liked[] = $post_id;

	$cap = (int) apply_filters( 'crumbs_user_liked_cap', CRUMBS_USER_LIKED_CAP );
	if ( $cap > 0 && count( $liked ) > $cap ) {
		$liked = array_slice( $liked, -$cap );
	}

	update_user_meta( $user_id, '_crumbs_liked_posts', $liked );
	return 'liked';
}

/**
 * Toggle a guest's like cookie for a post. Returns 'liked' | 'unliked'.
 */
function crumbs_toggle_like_for_guest( int $post_id ): string {
	$cookie = 'crumbs_liked_' . $post_id;

	if ( isset( $_COOKIE[ $cookie ] ) ) {
		setcookie( $cookie, '', time() - 3600, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
		return 'unliked';
	}

	setcookie( $cookie, '1', time() + YEAR_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true );
	return 'liked';
}

/**
 * Apply a delta to the post's like counter.
 */
function crumbs_apply_like_delta( int $post_id, int $delta ): int {
	global $wpdb;
	$meta_key = '_crumbs_like_count';

	add_post_meta( $post_id, $meta_key, 0, true );

	if ( $delta >= 0 ) {
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS SIGNED) + %d WHERE post_id = %d AND meta_key = %s",
				$delta,
				$post_id,
				$meta_key
			)
		);
	} else {
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = GREATEST(CAST(meta_value AS SIGNED) + %d, 0) WHERE post_id = %d AND meta_key = %s",
				$delta,
				$post_id,
				$meta_key
			)
		);
	}

	wp_cache_delete( $post_id, 'post_meta' );

	return max( 0, (int) get_post_meta( $post_id, $meta_key, true ) );
}

/**
 * Render the heart button.
 */
function crumbs_the_like_button( $post = 0 ): void {
	$post_id = crumbs_resolve_post_id( $post );
	$count   = crumbs_get_like_count( $post_id );
	$liked   = is_user_logged_in() && crumbs_has_liked( $post_id );
	?>
	<button
		type="button"
		class="crumbs-like-btn reaction-btn inline-flex items-center gap-1.5 h-8 rounded-[10px] border border-[#EAEAEA] px-3 text-[12px] font-semibold text-[#464646]<?php echo $liked ? ' is-liked' : ''; ?>"
		data-post-id="<?php echo (int) $post_id; ?>"
		data-liked="<?php echo $liked ? '1' : '0'; ?>"
		data-hydrate-liked="<?php echo is_user_logged_in() ? '0' : '1'; ?>"
		aria-pressed="<?php echo $liked ? 'true' : 'false'; ?>"
		aria-label="<?php esc_attr_e( 'Like this post', 'crumbs' ); ?>"
	>
		<svg width="14" height="14" viewBox="0 0 16 16" fill="none">
			<path
				d="M1.33 6.09c0 3.24 2.68 4.97 4.64 6.52.69.55 1.36 1.06 2.03 1.06s1.33-.51 2.02-1.06c1.96-1.55 4.64-3.28 4.64-6.52C14.66 2.85 11 .55 8 3.67 5 .55 1.33 2.85 1.33 6.09z"
				fill="<?php echo $liked ? '#ff5959' : 'currentColor'; ?>"
			/>
		</svg>
		<span class="crumbs-like-count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
	</button>
	<?php
}
