<?php
/**
 * Schema.org JSON-LD: Article, WebSite, BreadcrumbList.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const CRUMBS_SCHEMA_ARTICLE_META = '_crumbs_schema_article';

/**
 * Output the appropriate JSON-LD schema(s) in <head>.
 */
function crumbs_render_schema(): void {
	$graph = array();

	if ( is_front_page() || is_home() ) {
		$graph[] = crumbs_schema_website();
	}

	if ( is_singular( 'post' ) ) {
		$post_id = (int) get_queried_object_id();

		$cached = get_post_meta( $post_id, CRUMBS_SCHEMA_ARTICLE_META, true );
		if ( ! is_array( $cached ) || empty( $cached ) ) {
			$fallback_key = 'crumbs_schema_article_' . $post_id;
			$cached       = crumbs_cache_get( $fallback_key, 'crumbs' );

			if ( ! is_array( $cached ) || empty( $cached ) ) {
				$cached = crumbs_schema_article( $post_id );
				crumbs_cache_set( $fallback_key, $cached, 'crumbs', DAY_IN_SECONDS );
			}
		}

		if ( ! empty( $cached ) ) {
			$cached['commentCount'] = (int) get_comments_number( $post_id );

			$graph[] = $cached;
		}

		$bc = crumbs_schema_breadcrumb();
		if ( ! empty( $bc ) ) {
			$graph[] = $bc;
		}
	} elseif ( is_page() ) {
		$bc = crumbs_schema_breadcrumb();
		if ( ! empty( $bc ) ) {
			$graph[] = $bc;
		}
	}

	if ( empty( $graph ) ) {
		return;
	}

	$payload = array(
		'@context' => 'https://schema.org',
		'@graph'   => $graph,
	);

	echo "\n<script type=\"application/ld+json\">\n";
	echo wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	echo "\n</script>\n";
}
add_action( 'wp_head', 'crumbs_render_schema', 5 );

/**
 * Hash post_content so we can detect content-only changes and skip
 * recomputing word count + schema on meta-only saves.
 */
function crumbs_post_content_hash( int $post_id ): string {
	return md5( (string) get_post_field( 'post_content', $post_id ) );
}

/**
 * Precompute the per-post caches the frontend reads: word count, Prism flag,
 * and the Article schema node.
 */
function crumbs_precompute_post_caches( int $post_id, $post = null ): bool {
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return false;
	}
	if ( ! ( $post instanceof WP_Post ) ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
	}
	if ( 'post' !== $post->post_type ) {
		return false;
	}
	if ( 'publish' !== $post->post_status && 'draft' !== $post->post_status ) {
		return false;
	}

	$hash      = crumbs_post_content_hash( $post_id );
	$prev_hash = (string) get_post_meta( $post_id, '_crumbs_content_hash', true );

	if ( $hash !== $prev_hash ) {
		update_post_meta( $post_id, '_crumbs_word_count', crumbs_compute_word_count( $post_id ) );
		update_post_meta( $post_id, '_crumbs_needs_prism', crumbs_content_needs_prism( (string) $post->post_content, $post ) ? 1 : 0 );
		update_post_meta( $post_id, '_crumbs_content_hash', $hash );
	}

	update_post_meta( $post_id, CRUMBS_SCHEMA_ARTICLE_META, crumbs_schema_article( $post_id ) );

	update_post_meta( $post_id, '_crumbs_cache_version', CRUMBS_VERSION );

	crumbs_cache_delete( 'crumbs_schema_article_' . $post_id, 'crumbs' );
	crumbs_cache_delete( 'crumbs_word_count_' . $post_id, 'crumbs' );

	return true;
}

/**
 * save_post handler. Kept as a thin wrapper so the precompute can also be
 * driven by the backfill in inc/backfill.php.
 */
function crumbs_cache_post_word_count( int $post_id, $post = null ): void {
	crumbs_precompute_post_caches( $post_id, $post );
}
add_action( 'save_post', 'crumbs_cache_post_word_count', 10, 2 );

/**
 * Build the WebSite schema node.
 */
function crumbs_schema_website(): array {
	return array(
		'@type'           => 'WebSite',
		'@id'             => home_url( '/#website' ),
		'url'             => home_url( '/' ),
		'name'            => get_bloginfo( 'name' ),
		'description'     => get_bloginfo( 'description' ),
		'inLanguage'      => get_bloginfo( 'language' ),
		'potentialAction' => array(
			'@type'       => 'SearchAction',
			'target'      => array(
				'@type'       => 'EntryPoint',
				'urlTemplate' => home_url( '/search/{search_term_string}/' ),
			),
			'query-input' => 'required name=search_term_string',
		),
	);
}

/**
 * Build the Article schema node for a given post. Loop-independent.
 */
function crumbs_schema_article( int $post_id = 0 ): array {
	if ( $post_id <= 0 ) {
		$post_id = (int) get_the_ID();
	}
	if ( $post_id <= 0 ) {
		return array();
	}

	$author = get_user_by( 'id', (int) get_post_field( 'post_author', $post_id ) );

	$node = array(
		'@type'            => 'Article',
		'@id'              => get_permalink( $post_id ) . '#article',
		'url'              => get_permalink( $post_id ),
		'headline'         => get_the_title( $post_id ),
		'datePublished'    => get_the_date( 'c', $post_id ),
		'dateModified'     => get_the_modified_date( 'c', $post_id ),
		'mainEntityOfPage' => array(
			'@type' => 'WebPage',
			'@id'   => get_permalink( $post_id ),
		),
		'publisher'        => array(
			'@type' => 'Organization',
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		),
	);

	if ( $author ) {
		$node['author'] = array(
			'@type' => 'Person',
			'name'  => $author->display_name,
			'url'   => get_author_posts_url( (int) $author->ID ),
		);
	}

	if ( has_excerpt( $post_id ) ) {
		$node['description'] = wp_strip_all_tags( get_the_excerpt( $post_id ) );
	}

	if ( has_post_thumbnail( $post_id ) ) {
		$img = wp_get_attachment_image_src( (int) get_post_thumbnail_id( $post_id ), 'full' );
		if ( $img ) {
			$node['image'] = array(
				'@type'  => 'ImageObject',
				'url'    => $img[0],
				'width'  => $img[1],
				'height' => $img[2],
			);
		}
	}

	$node['wordCount']      = crumbs_word_count( $post_id );
	$node['articleSection'] = wp_get_post_categories( $post_id, array( 'fields' => 'names' ) );
	$node['keywords']       = wp_get_post_tags( $post_id, array( 'fields' => 'names' ) );

	return $node;
}

/**
 * Build the BreadcrumbList schema node from the current request context.
 */
function crumbs_schema_breadcrumb(): array {
	if ( ! function_exists( 'crumbs_get_breadcrumb_items' ) ) {
		return array();
	}

	$items = crumbs_get_breadcrumb_items();
	if ( count( $items ) < 2 ) {
		return array();
	}

	$list = array();
	$pos  = 1;

	foreach ( $items as $i => $item ) {
		$is_last = ( $i === count( $items ) - 1 );
		$url     = '' !== $item['url'] ? $item['url'] : ( $is_last ? ( is_singular() ? get_permalink() : home_url( add_query_arg( null, null ) ) ) : home_url( '/' ) );

		$list[] = array(
			'@type'    => 'ListItem',
			'position' => $pos++,
			'name'     => $item['label'],
			'item'     => $url,
		);
	}

	return array(
		'@type'           => 'BreadcrumbList',
		'itemListElement' => $list,
	);
}
