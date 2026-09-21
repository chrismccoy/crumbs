<?php
/**
 * Block WordPress.org from offering updates for this theme. The slug "crumbs"
 * collides with a public theme repo entry
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme slug to suppress.
 */
const CRUMBS_THEME_SLUG = 'crumbs';

/**
 * Drop our theme from the cached "themes that have updates"
 */
function crumbs_block_theme_update_check( $value ) {
	if ( ! is_object( $value ) ) {
		return $value;
	}
	if ( isset( $value->response ) && is_array( $value->response ) ) {
		unset( $value->response[ CRUMBS_THEME_SLUG ] );
	}
	if ( isset( $value->no_update ) && is_array( $value->no_update ) ) {
		unset( $value->no_update[ CRUMBS_THEME_SLUG ] );
	}
	return $value;
}
add_filter( 'site_transient_update_themes', 'crumbs_block_theme_update_check' );
add_filter( 'transient_update_themes', 'crumbs_block_theme_update_check' );

/**
 * Remove our theme from the list of themes WP sends to api.wordpress.org
 */
function crumbs_strip_from_update_request( $args, $url ) {
	if ( false === strpos( (string) $url, '//api.wordpress.org/themes/update-check/' ) ) {
		return $args;
	}
	if ( empty( $args['body']['themes'] ) ) {
		return $args;
	}

	$payload = json_decode( (string) $args['body']['themes'], true );
	if ( ! is_array( $payload ) ) {
		return $args;
	}

	if ( isset( $payload['themes'][ CRUMBS_THEME_SLUG ] ) ) {
		unset( $payload['themes'][ CRUMBS_THEME_SLUG ] );
	}
	if ( isset( $payload['active'] ) && CRUMBS_THEME_SLUG === $payload['active'] ) {
		$payload['active'] = '';
	}

	$args['body']['themes'] = wp_json_encode( $payload );
	return $args;
}
add_filter( 'http_request_args', 'crumbs_strip_from_update_request', 10, 2 );
