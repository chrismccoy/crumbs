<?php
/**
 * AJAX comment submission.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate and store a submitted comment. Shared by the REST route and the
 * legacy admin-ajax action.
 */
function crumbs_submit_comment_request( array $input ) {
	if ( ! crumbs_rate_limit_check( 'comment', 5, MINUTE_IN_SECONDS ) ) {
		return new WP_Error( 'crumbs_rate_limited', esc_html__( 'Too many comments. Slow down.', 'crumbs' ), array( 'status' => 429 ) );
	}

	$post_id         = isset( $input['comment_post_ID'] ) ? (int) $input['comment_post_ID'] : 0;
	$comment_parent  = isset( $input['comment_parent'] ) ? (int) $input['comment_parent'] : 0;
	$author          = isset( $input['author'] ) ? sanitize_text_field( wp_unslash( (string) $input['author'] ) ) : '';
	$email           = isset( $input['email'] ) ? sanitize_email( wp_unslash( (string) $input['email'] ) ) : '';
	$url             = isset( $input['url'] ) ? esc_url_raw( wp_unslash( (string) $input['url'] ) ) : '';
	$comment_content = isset( $input['comment'] ) ? trim( wp_unslash( (string) $input['comment'] ) ) : '';
	$cookies_consent = ! empty( $input['wp-comment-cookies-consent'] );

	if ( $post_id <= 0 || '' === $comment_content ) {
		return new WP_Error( 'crumbs_missing_fields', esc_html__( 'Missing required fields.', 'crumbs' ), array( 'status' => 400 ) );
	}

	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || ! comments_open( $post_id ) ) {
		return new WP_Error( 'crumbs_comments_closed', esc_html__( 'Comments are closed.', 'crumbs' ), array( 'status' => 403 ) );
	}

	$comment_data = wp_handle_comment_submission(
		array(
			'comment_post_ID' => $post_id,
			'author'          => $author,
			'email'           => $email,
			'url'             => $url,
			'comment'         => $comment_content,
			'comment_parent'  => $comment_parent,
		)
	);

	if ( is_wp_error( $comment_data ) ) {
		return new WP_Error( $comment_data->get_error_code(), $comment_data->get_error_message(), array( 'status' => 400 ) );
	}

	$user = wp_get_current_user();
	do_action( 'set_comment_cookies', $comment_data, $user, $cookies_consent );

	return (array) apply_filters(
		'crumbs_comment_response',
		array(
			'comment_id'       => (int) $comment_data->comment_ID,
			'comment_parent'   => (int) $comment_data->comment_parent,
			'comment_approved' => (string) $comment_data->comment_approved,
			'html'             => crumbs_render_ajax_comment_html( $comment_data ),
			'message'          => '1' === (string) $comment_data->comment_approved
				? esc_html__( 'Comment posted.', 'crumbs' )
				: esc_html__( 'Comment posted — awaiting moderation.', 'crumbs' ),
		),
		$comment_data
	);
}

/**
 * REST handler: POST /crumbs/v1/comment.
 */
function crumbs_rest_submit_comment( WP_REST_Request $request ) {
	if ( ! crumbs_verify_action_nonce( $request->get_param( 'nonce' ), 'crumbs_comment' ) ) {
		return new WP_Error( 'crumbs_bad_nonce', esc_html__( 'Expired session. Reload and try again.', 'crumbs' ), array( 'status' => 403 ) );
	}

	$result = crumbs_submit_comment_request( wp_slash( (array) $request->get_params() ) );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	return new WP_REST_Response( array( 'success' => true, 'data' => $result ) );
}

/**
 * Register the comment route.
 */
function crumbs_register_comment_route(): void {
	register_rest_route(
		'crumbs/v1',
		'/comment',
		array(
			'methods'             => 'POST',
			'callback'            => 'crumbs_rest_submit_comment',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'crumbs_register_comment_route' );

/**
 * Legacy admin-ajax handler, kept for cached pages and third-party callers
 * built against it. New requests go through the REST route above.
 */
function crumbs_handle_ajax_comment(): void {
	check_ajax_referer( 'crumbs_comment', 'nonce' );

	$result = crumbs_submit_comment_request( (array) $_POST );

	if ( is_wp_error( $result ) ) {
		$status = (int) ( $result->get_error_data()['status'] ?? 400 );
		wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
	}

	wp_send_json_success( $result );
}

/**
 * Render a single comment using Crumbs_Comment_Walker so AJAX inserts content
 */
function crumbs_render_ajax_comment_html( $comment ): string {
	if ( ! class_exists( 'Crumbs_Comment_Walker' ) ) {
		require_once CRUMBS_DIR . '/inc/comment-walker.php';
	}

	$walker = new Crumbs_Comment_Walker();
	$depth  = max( 1, (int) $comment->comment_parent > 0
		? (int) get_comment_depth( $comment )
		: 1 );

	$args = array(
		'walker'      => $walker,
		'max_depth'   => (int) apply_filters( 'crumbs_comment_max_depth', (int) get_option( 'thread_comments_depth', 5 ) ),
		'style'       => 'ol',
		'avatar_size' => 36,
		'reply_text'  => esc_html__( 'Reply', 'crumbs' ),
	);

	$output = '';
	$walker->start_el( $output, $comment, $depth, $args );
	$walker->end_el( $output, $comment, $depth, $args );

	return $output;
}

/**
 * Shim for get_comment_depth() — WP doesn't ship a public helper
 */
if ( ! function_exists( 'get_comment_depth' ) ) {
	function get_comment_depth( $comment ): int {
		$depth = 1;
		$pid   = (int) $comment->comment_parent;
		while ( $pid > 0 && $depth < 10 ) {
			$parent = get_comment( $pid );
			if ( ! $parent ) {
				break;
			}
			$pid = (int) $parent->comment_parent;
			$depth++;
		}
		return $depth;
	}
}
add_action( 'wp_ajax_crumbs_submit_comment', 'crumbs_handle_ajax_comment' );
add_action( 'wp_ajax_nopriv_crumbs_submit_comment', 'crumbs_handle_ajax_comment' );
