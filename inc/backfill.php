<?php
/**
 * One-time backfill of the per-post caches the frontend reads.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const CRUMBS_BACKFILL_HOOK          = 'crumbs_backfill_batch';
const CRUMBS_BACKFILL_STATE_OPTION  = 'crumbs_backfill_state';
const CRUMBS_BACKFILL_BATCH_SIZE    = 50;

/**
 * Read the backfill state: { version: string, cursor: int, done: bool }.
 */
function crumbs_backfill_state(): array {
	$state = get_option( CRUMBS_BACKFILL_STATE_OPTION, array() );
	if ( ! is_array( $state ) ) {
		$state = array();
	}

	return array(
		'version' => isset( $state['version'] ) ? (string) $state['version'] : '',
		'cursor'  => isset( $state['cursor'] ) ? (int) $state['cursor'] : 0,
		'done'    => ! empty( $state['done'] ),
	);
}

/**
 * Persist the backfill state.
 */
function crumbs_backfill_save_state( array $state ): void {
	update_option(
		CRUMBS_BACKFILL_STATE_OPTION,
		array(
			'version' => CRUMBS_VERSION,
			'cursor'  => (int) ( $state['cursor'] ?? 0 ),
			'done'    => ! empty( $state['done'] ),
		),
		true
	);
}

/**
 * True when the backfill still has work to do for this theme version.
 */
function crumbs_backfill_pending(): bool {
	$state = crumbs_backfill_state();
	return ! ( $state['done'] && CRUMBS_VERSION === $state['version'] );
}

/**
 * Process one batch. Returns the number of posts precomputed.
 */
function crumbs_backfill_run_batch( int $batch_size = CRUMBS_BACKFILL_BATCH_SIZE ): int {
	$state = crumbs_backfill_state();

	if ( CRUMBS_VERSION !== $state['version'] ) {
		$state = array(
			'version' => CRUMBS_VERSION,
			'cursor'  => 0,
			'done'    => false,
		);
	}

	if ( $state['done'] ) {
		return 0;
	}

	global $wpdb;

	$cursor = (int) $state['cursor'];
	$limit  = max( 1, $batch_size );

	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_type = 'post'
			   AND post_status IN ( 'publish', 'draft' )
			   AND ID > %d
			 ORDER BY ID ASC
			 LIMIT %d",
			$cursor,
			$limit
		)
	);

	$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );

	if ( empty( $ids ) ) {
		$state['done'] = true;
		crumbs_backfill_save_state( $state );
		return 0;
	}

	crumbs_prime_posts( $ids );

	$processed = 0;
	foreach ( $ids as $id ) {
		$state['cursor'] = max( (int) $state['cursor'], $id );

		// Already current — skip the rebuild, keep walking.
		if ( CRUMBS_VERSION === (string) get_post_meta( $id, '_crumbs_cache_version', true ) ) {
			continue;
		}

		if ( crumbs_precompute_post_caches( $id ) ) {
			++$processed;
		}
	}

	crumbs_backfill_save_state( $state );

	return $processed;
}

/**
 * Cron callback: run a batch, then reschedule until the queue drains.
 */
function crumbs_backfill_cron(): void {
	crumbs_backfill_run_batch();

	if ( crumbs_backfill_pending() && ! wp_next_scheduled( CRUMBS_BACKFILL_HOOK ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, CRUMBS_BACKFILL_HOOK );
	}
}
add_action( CRUMBS_BACKFILL_HOOK, 'crumbs_backfill_cron' );

/**
 * Kick the backfill off after activation, and keep it scheduled while work
 * remains. Only checked in admin/cron context so frontend requests don't pay
 * for the option read plus cron lookup.
 */
function crumbs_backfill_ensure_scheduled(): void {
	if ( ! is_admin() && ! wp_doing_cron() ) {
		return;
	}
	if ( ! crumbs_backfill_pending() ) {
		return;
	}
	if ( wp_next_scheduled( CRUMBS_BACKFILL_HOOK ) ) {
		return;
	}
	wp_schedule_single_event( time() + 30, CRUMBS_BACKFILL_HOOK );
}
add_action( 'admin_init', 'crumbs_backfill_ensure_scheduled' );
add_action( 'after_switch_theme', 'crumbs_backfill_ensure_scheduled' );

/**
 * Drop the scheduled batch when switching away from the theme.
 */
function crumbs_backfill_unschedule(): void {
	$timestamp = wp_next_scheduled( CRUMBS_BACKFILL_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, CRUMBS_BACKFILL_HOOK );
	}
}
add_action( 'switch_theme', 'crumbs_backfill_unschedule' );

/**
 * WP-CLI: `wp crumbs backfill` — run the whole thing now instead of waiting
 * for cron.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'crumbs backfill',
		static function ( $args, $assoc_args ) {
			unset( $args );

			$batch_size = isset( $assoc_args['batch-size'] ) ? (int) $assoc_args['batch-size'] : CRUMBS_BACKFILL_BATCH_SIZE;
			$total      = 0;

			while ( crumbs_backfill_pending() ) {
				$processed = crumbs_backfill_run_batch( $batch_size );
				$total    += $processed;
				if ( $processed > 0 ) {
					WP_CLI::log( sprintf( 'Precomputed %d posts (%d total).', $processed, $total ) );
				}
			}

			WP_CLI::success( sprintf( 'Backfill complete. %d posts precomputed.', $total ) );
		},
		array(
			'shortdesc' => 'Precompute Crumbs word counts, Prism flags, and Article schema for existing posts.',
			'synopsis'  => array(
				array(
					'type'        => 'assoc',
					'name'        => 'batch-size',
					'optional'    => true,
					'description' => 'Posts per batch. Default 50.',
				),
			),
		)
	);
}
