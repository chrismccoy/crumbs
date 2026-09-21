<?php
/**
 * Sidebar registration, default-widget cleanup, and widget class registration.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the sidebar widget area.
 */
function crumbs_register_sidebars(): void {
	register_sidebar(
		array(
			'name'          => esc_html__( 'Sidebar', 'crumbs' ),
			'id'            => 'crumbs-sidebar',
			'description'   => esc_html__( 'Shown on archive, single, and page templates beside the main content.', 'crumbs' ),
			'before_widget' => '<div id="%1$s" class="crumbs-widget %2$s mb-6">',
			'after_widget'  => '</div>',
			'before_title'  => '<div class="crumbs-widget-title px-2 mb-2 text-[11px] font-semibold uppercase tracking-wider text-[#9F9FA9]">',
			'after_title'   => '</div>',
		)
	);
}
add_action( 'widgets_init', 'crumbs_register_sidebars' );

/**
 * Unregister all default core WordPress widgets.
 */
function crumbs_unregister_default_widgets(): void {
	$defaults = array(
		'WP_Widget_Pages',
		'WP_Widget_Calendar',
		'WP_Widget_Archives',
		'WP_Widget_Media_Audio',
		'WP_Widget_Media_Image',
		'WP_Widget_Media_Gallery',
		'WP_Widget_Media_Video',
		'WP_Widget_Meta',
		'WP_Widget_Search',
		'WP_Widget_Text',
		'WP_Widget_Categories',
		'WP_Widget_Recent_Posts',
		'WP_Widget_Recent_Comments',
		'WP_Widget_RSS',
		'WP_Widget_Tag_Cloud',
		'WP_Nav_Menu_Widget',
		'WP_Widget_Custom_HTML',
		'WP_Widget_Block',
	);
	foreach ( $defaults as $w ) {
		unregister_widget( $w );
	}
}
add_action( 'widgets_init', 'crumbs_unregister_default_widgets', 11 );

/**
 * Register the 4 Crumbs widgets.
 */
function crumbs_register_widgets(): void {
	register_widget( 'Crumbs_Widget_Categories' );
	register_widget( 'Crumbs_Widget_Archive_Years' );
	register_widget( 'Crumbs_Widget_Random_Posts' );
	register_widget( 'Crumbs_Widget_Tag_Cloud' );
}
add_action( 'widgets_init', 'crumbs_register_widgets' );
