<?php
/**
 * Custom pagination
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render a numeric pagination block for a query (defaults to the main query).
 */
function crumbs_pagination( ?WP_Query $query = null ): void {
	if ( null === $query ) {
		global $wp_query;
		$query = $wp_query;
	}

	$total_pages = isset( $query->max_num_pages ) ? (int) $query->max_num_pages : 0;
	if ( $total_pages < 2 ) {
		return;
	}

	$current = max( 1, (int) get_query_var( 'paged' ) );
	$pages   = crumbs_pagination_page_list( $current, $total_pages );

	$prev_url = $current > 1 ? get_pagenum_link( $current - 1 ) : '';
	$next_url = $current < $total_pages ? get_pagenum_link( $current + 1 ) : '';
	?>
	<nav
		aria-label="<?php esc_attr_e( 'Pagination', 'crumbs' ); ?>"
		class="mt-10 flex flex-wrap items-center justify-center gap-1.5 border-t border-[#eee] pt-6"
	>
		<?php crumbs_pagination_arrow( 'prev', $prev_url ); ?>
		<?php crumbs_pagination_number_list( $pages, $current ); ?>
		<?php crumbs_pagination_arrow( 'next', $next_url ); ?>
	</nav>

	<p class="mt-3 mb-12 text-center text-xs text-[#9F9FA9]">
		<?php
		printf(
			esc_html__( 'Page %1$d of %2$d — showing %3$d of %4$d posts', 'crumbs' ),
			(int) $current,
			(int) $total_pages,
			(int) $query->post_count,
			(int) $query->found_posts
		);
		?>
	</p>
	<?php
}

/**
 * Compute the page numbers to render: always 1 and last, plus a window of size of 2
 */
function crumbs_pagination_page_list( int $current, int $total_pages ): array {
	$pages = array( 1 );

	for ( $i = $current - 2; $i <= $current + 2; $i++ ) {
		if ( $i > 1 && $i < $total_pages ) {
			$pages[] = $i;
		}
	}

	if ( $total_pages > 1 ) {
		$pages[] = $total_pages;
	}

	$pages = array_values( array_unique( $pages ) );
	sort( $pages );
	return $pages;
}

/**
 * Render the numbered page links (with ellipsis when the list has gaps).
 */
function crumbs_pagination_number_list( array $pages, int $current ): void {
	$last_rendered_page = 0;

	foreach ( $pages as $page_num ) {
		$page_num = (int) $page_num;

		if ( $last_rendered_page && $page_num > $last_rendered_page + 1 ) {
			echo '<span aria-hidden="true" class="px-2 text-sm text-neutral-400">…</span>';
		}

		$label    = sprintf( __( 'Page %d', 'crumbs' ), $page_num );
		$page_str = (string) $page_num;

		if ( $page_num === $current ) {
			printf(
				'<span aria-current="page" aria-label="%s" class="grid h-9 min-w-9 place-items-center rounded-lg bg-neutral-900 px-3 text-sm font-semibold text-white">%s</span>',
				esc_attr( $label ),
				esc_html( $page_str )
			);
		} else {
			printf(
				'<a href="%s" aria-label="%s" class="grid h-9 min-w-9 place-items-center rounded-lg px-3 text-sm font-medium text-neutral-700 transition hover:bg-neutral-100">%s</a>',
				esc_url( get_pagenum_link( $page_num ) ),
				esc_attr( $label ),
				esc_html( $page_str )
			);
		}

		$last_rendered_page = $page_num;
	}
}

/**
 * Render the Previous / Next arrow as either an enabled link or a disabled span.
 */
function crumbs_pagination_arrow( string $direction, string $url ): void {
	$is_prev = 'prev' === $direction;
	$icon    = $is_prev
		? '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M10 12 6 8l4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>'
		: '<svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m6 4 4 4-4 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$label   = $is_prev ? esc_html__( 'Previous', 'crumbs' ) : esc_html__( 'Next', 'crumbs' );
	$aria    = $is_prev ? esc_attr__( 'Previous page', 'crumbs' ) : esc_attr__( 'Next page', 'crumbs' );

	$body = $is_prev
		? $icon . '<span>' . $label . '</span>'
		: '<span>' . $label . '</span>' . $icon;

	if ( '' === $url ) {
		printf(
			'<span aria-disabled="true" class="pointer-events-none flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-medium text-neutral-300">%s</span>',
			$body
		);
		return;
	}

	printf(
		'<a href="%s" rel="%s" aria-label="%s" class="flex h-9 items-center gap-1.5 rounded-lg px-3 text-sm font-medium text-neutral-700 transition hover:bg-neutral-100">%s</a>',
		esc_url( $url ),
		esc_attr( $direction ),
		$aria,
		$body
	);
}
