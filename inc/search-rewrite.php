<?php
/**
 * Pretty search URLs
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the rewrite rule on init.
 */
function crumbs_register_search_rewrite(): void {
	add_rewrite_rule(
		'^search/([^/]+)/?$',
		'index.php?s=$matches[1]',
		'top'
	);
}
add_action( 'init', 'crumbs_register_search_rewrite' );

/**
 * Redirect ?s=foo to /search/foo/ for canonical URLs.
 */
function crumbs_canonical_search_redirect(): void {
	if ( is_admin() || wp_doing_ajax() ) {
		return;
	}
	if ( ! isset( $_GET['s'] ) ) {
		return;
	}
	$query = trim( (string) wp_unslash( $_GET['s'] ) );
	if ( '' === $query ) {
		return;
	}

	$request_path = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	if ( str_starts_with( $request_path, '/search/' ) ) {
		return;
	}

	$target = home_url( '/search/' . rawurlencode( $query ) . '/' );
	wp_safe_redirect( $target, 301 );
	exit;
}
add_action( 'template_redirect', 'crumbs_canonical_search_redirect', 1 );
