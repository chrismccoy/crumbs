<?php
/**
 * Widget cache invalidation.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache groups used by the sidebar widgets.
 */
const CRUMBS_WIDGET_CACHE_GROUPS = array(
	'widgets_terms',  // Categories + tag cloud: term names, counts, icons.
	'widgets_posts',  // Random posts pool.
	'widgets_years',  // Archive-year aggregate.
);

/**
 * Bump one widget cache group.
 */
function crumbs_widget_cache_bust_group( string $group ): void {
	if ( function_exists( 'crumbs_bump_cache_group' ) ) {
		crumbs_bump_cache_group( $group );
	}
}

/**
 * Bump every widget cache group. Used by the catch-all hooks.
 */
function crumbs_widget_cache_bust(): void {
	foreach ( CRUMBS_WIDGET_CACHE_GROUPS as $group ) {
		crumbs_widget_cache_bust_group( $group );
	}
}

/**
 * Post edits change term counts and the random-post pool. They only change
 * the year aggregate when a post enters or leaves the published set, so that
 * group is handled by crumbs_widget_cache_bust_years() instead.
 */
function crumbs_widget_cache_bust_post_groups(): void {
	crumbs_widget_cache_bust_group( 'widgets_terms' );
	crumbs_widget_cache_bust_group( 'widgets_posts' );
}
add_action( 'save_post', 'crumbs_widget_cache_bust_post_groups' );

/**
 * A deletion touches everything a save does, and can also remove the last
 * post in a year. One handler, so the groups are stamped in a single pass.
 */
function crumbs_widget_cache_bust_on_delete( int $post_id ): void {
	crumbs_widget_cache_bust_post_groups();

	if ( 'post' === get_post_type( $post_id ) ) {
		crumbs_widget_cache_bust_group( 'widgets_years' );
	}
}
add_action( 'deleted_post', 'crumbs_widget_cache_bust_on_delete' );

/**
 * Rebuild the year aggregate only when a post crosses the publish boundary.
 */
function crumbs_widget_cache_bust_years( string $new_status, string $old_status, $post ): void {
	if ( ! ( $post instanceof WP_Post ) || 'post' !== $post->post_type ) {
		return;
	}
	if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
		return;
	}
	if ( $new_status === $old_status ) {
		return;
	}
	crumbs_widget_cache_bust_group( 'widgets_years' );
}
add_action( 'transition_post_status', 'crumbs_widget_cache_bust_years', 10, 3 );

add_action( 'created_term', 'crumbs_widget_cache_bust_terms' );
add_action( 'edited_term', 'crumbs_widget_cache_bust_terms' );
add_action( 'delete_term', 'crumbs_widget_cache_bust_terms' );
add_action( 'added_term_meta', 'crumbs_widget_cache_bust_terms' );
add_action( 'updated_term_meta', 'crumbs_widget_cache_bust_terms' );
add_action( 'deleted_term_meta', 'crumbs_widget_cache_bust_terms' );

/**
 * Term edits (including the Font Awesome icon meta) only affect the term
 * widgets.
 */
function crumbs_widget_cache_bust_terms(): void {
	crumbs_widget_cache_bust_group( 'widgets_terms' );
}
