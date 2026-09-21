<?php
/**
 * Frontend session endpoint (nonce issuing) and nonce verification.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verify a nonce submitted by the frontend for a write action.
 */
function crumbs_verify_action_nonce( $nonce, string $action ): bool {
	if ( ! is_string( $nonce ) || '' === $nonce ) {
		return false;
	}
	return (bool) wp_verify_nonce( $nonce, $action );
}

/**
 * URL the frontend calls to obtain nonces.
 */
function crumbs_session_url(): string {
	return add_query_arg( 'action', 'crumbs_session', admin_url( 'admin-ajax.php' ) );
}

/**
 * True when the request did not come from another site.
 */
function crumbs_request_is_same_origin(): bool {
	$fetch_site = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? sanitize_key( (string) $_SERVER['HTTP_SEC_FETCH_SITE'] ) : '';
	if ( '' !== $fetch_site && ! in_array( $fetch_site, array( 'same-origin', 'none' ), true ) ) {
		return false;
	}

	$origin = get_http_origin();
	if ( $origin && ! is_allowed_http_origin( $origin ) ) {
		return false;
	}

	return true;
}

/**
 * Build the session payload: nonces bound to whoever the cookies say this is.
 */
function crumbs_session_payload(): array {
	return array(
		'likeNonce'    => wp_create_nonce( 'crumbs_like' ),
		'commentNonce' => wp_create_nonce( 'crumbs_comment' ),
		'restNonce'    => wp_create_nonce( 'wp_rest' ),
		'loggedIn'     => is_user_logged_in(),
	);
}

/**
 * admin-ajax handler: GET admin-ajax.php?action=crumbs_session.
 */
function crumbs_ajax_session(): void {
	if ( ! crumbs_request_is_same_origin() ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Bad origin.', 'crumbs' ) ), 403 );
	}

	if ( ! crumbs_rate_limit_check( 'session', 30, MINUTE_IN_SECONDS ) ) {
		wp_send_json_error( array( 'message' => esc_html__( 'Slow down.', 'crumbs' ) ), 429 );
	}

	nocache_headers();

	wp_send_json_success( crumbs_session_payload() );
}
add_action( 'wp_ajax_crumbs_session', 'crumbs_ajax_session' );
add_action( 'wp_ajax_nopriv_crumbs_session', 'crumbs_ajax_session' );

/**
 * REST fallback: GET /crumbs/v1/session.
 */
function crumbs_rest_session( WP_REST_Request $request ) {
	unset( $request );

	if ( ! crumbs_request_is_same_origin() ) {
		return new WP_Error( 'crumbs_bad_origin', esc_html__( 'Bad origin.', 'crumbs' ), array( 'status' => 403 ) );
	}

	if ( ! crumbs_rate_limit_check( 'session', 30, MINUTE_IN_SECONDS ) ) {
		return new WP_Error( 'crumbs_rate_limited', esc_html__( 'Slow down.', 'crumbs' ), array( 'status' => 429 ) );
	}

	if ( ! is_user_logged_in() ) {
		$cookie_user_id = (int) wp_validate_auth_cookie( '', 'logged_in' );
		if ( $cookie_user_id > 0 ) {
			wp_set_current_user( $cookie_user_id );
		}
	}

	$response = new WP_REST_Response( array( 'success' => true, 'data' => crumbs_session_payload() ) );
	$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
	$response->header( 'Vary', 'Origin, Cookie' );

	return $response;
}

/**
 * Register the fallback session route.
 */
function crumbs_register_session_route(): void {
	register_rest_route(
		'crumbs/v1',
		'/session',
		array(
			'methods'             => 'GET',
			'callback'            => 'crumbs_rest_session',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'crumbs_register_session_route' );
