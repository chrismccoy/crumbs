<?php
/**
 * Related posts query + render. Transient cached 1h.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get related post IDs for a post (same category, exclude self).
 */
function crumbs_get_related_post_ids( $post, int $limit = 3 ): array {
	$post_id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
	if ( $post_id <= 0 ) {
		return array();
	}

	$ids = crumbs_cache_remember(
		"crumbs_related_{$post_id}_{$limit}",
		'related',
		static function () use ( $post_id, $limit ) {
			$cats = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );
			if ( empty( $cats ) ) {
				return array();
			}

			$q = new WP_Query(
				array(
					'category__in'        => $cats,
					'post__not_in'        => array( $post_id ),
					'posts_per_page'      => $limit,
					'ignore_sticky_posts' => true,
					'no_found_rows'       => true,
					'orderby'             => 'date',
					'order'               => 'DESC',
					'post_status'         => 'publish',
					'fields'              => 'ids',
				)
			);

			return array_map( 'intval', (array) $q->posts );
		},
		HOUR_IN_SECONDS
	);

	return is_array( $ids ) ? $ids : array();
}

/**
 * Most recent published post IDs, cached.
 */
function crumbs_get_recent_post_ids( int $limit = 4 ): array {
	$limit = max( 1, min( 20, $limit ) );

	$ids = crumbs_cache_remember(
		"crumbs_recent_{$limit}",
		'related',
		static function () use ( $limit ) {
			$q = new WP_Query(
				array(
					'posts_per_page'         => $limit,
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'post_status'            => 'publish',
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'fields'                 => 'ids',
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			return array_map( 'intval', (array) $q->posts );
		},
		HOUR_IN_SECONDS
	);

	return is_array( $ids ) ? $ids : array();
}

/**
 * Bust related-posts cache when any post is saved or deleted.
 */
function crumbs_related_cache_bust( int $post_id ): void {
	crumbs_bump_cache_group( 'related' );
}
add_action( 'save_post', 'crumbs_related_cache_bust' );
add_action( 'deleted_post', 'crumbs_related_cache_bust' );
