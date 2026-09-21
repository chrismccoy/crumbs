<?php
/**
 * Theme activation / deactivation
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Flush rewrites + schedule view-flush cron on theme activation.
 */
function crumbs_flush_rewrites_on_activate(): void {
	if ( function_exists( 'crumbs_register_search_rewrite' ) ) {
		crumbs_register_search_rewrite();
	}
	flush_rewrite_rules();

	if ( defined( 'CRUMBS_VIEW_FLUSH_HOOK' ) && ! wp_next_scheduled( CRUMBS_VIEW_FLUSH_HOOK ) ) {
		wp_schedule_event( time() + 60, 'crumbs_five_minutes', CRUMBS_VIEW_FLUSH_HOOK );
	}
}
add_action( 'after_switch_theme', 'crumbs_flush_rewrites_on_activate' );

/**
 * Clear scheduled cron when switching away from the theme.
 */
function crumbs_clear_schedule_on_deactivate(): void {
	if ( ! defined( 'CRUMBS_VIEW_FLUSH_HOOK' ) ) {
		return;
	}
	$ts = wp_next_scheduled( CRUMBS_VIEW_FLUSH_HOOK );
	if ( $ts ) {
		wp_unschedule_event( $ts, CRUMBS_VIEW_FLUSH_HOOK );
	}
}
add_action( 'switch_theme', 'crumbs_clear_schedule_on_deactivate' );
