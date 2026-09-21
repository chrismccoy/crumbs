<?php
/**
 * Theme setup: text domain, supports, menus, image sizes.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register theme supports, menus, image sizes.
 */
function crumbs_setup(): void {
	load_theme_textdomain( 'crumbs', CRUMBS_DIR . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support(
		'html5',
		array(
			'comment-list',
			'comment-form',
			'search-form',
			'gallery',
			'caption',
			'style',
			'script',
			'navigation-widgets',
		)
	);
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 48,
			'width'       => 48,
			'flex-width'  => true,
			'flex-height' => true,
		)
	);

	$sizes = apply_filters(
		'crumbs_image_sizes',
		array(
			'card'    => array( 800, 500, true ),
			'related' => array( 600, 375, true ),
			'thumb'   => array( 120, 75, true ),
		)
	);

	set_post_thumbnail_size( $sizes['card'][0], $sizes['card'][1], $sizes['card'][2] );
	foreach ( $sizes as $key => $dims ) {
		add_image_size( "crumbs-{$key}", (int) $dims[0], (int) $dims[1], (bool) ( $dims[2] ?? true ) );
	}

	register_nav_menus(
		array(
			'primary'          => esc_html__( 'Primary (header)', 'crumbs' ),
			'sidebar-nav'      => esc_html__( 'Sidebar Nav (quick links)', 'crumbs' ),
			'footer-explore'   => esc_html__( 'Footer: Explore', 'crumbs' ),
			'footer-community' => esc_html__( 'Footer: Community', 'crumbs' ),
			'footer-about'     => esc_html__( 'Footer: About', 'crumbs' ),
		)
	);
}
add_action( 'after_setup_theme', 'crumbs_setup' );

/**
 * Set the content width for embeds.
 */
function crumbs_content_width(): void {
	$GLOBALS['content_width'] = apply_filters( 'crumbs_content_width', 768 );
}
add_action( 'after_setup_theme', 'crumbs_content_width', 0 );
