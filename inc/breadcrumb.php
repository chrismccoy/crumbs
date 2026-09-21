<?php
/**
 * Breadcrumb trails.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build the breadcrumb items for the current request.
 */
function crumbs_get_breadcrumb_items(): array {
	$items = array(
		array(
			'label' => esc_html__( 'Home', 'crumbs' ),
			'url'   => home_url( '/' ),
		),
	);

	if ( is_singular( 'post' ) ) {
		$cats = get_the_category();
		if ( ! empty( $cats ) ) {
			$cat     = $cats[0];
			$items[] = array(
				'label' => $cat->name,
				'url'   => get_category_link( $cat->term_id ),
			);
		}
		$items[] = array(
			'label' => get_the_title(),
			'url'   => '',
		);
	} elseif ( is_page() ) {
		$ancestors = array_reverse( get_post_ancestors( get_the_ID() ) );
		foreach ( $ancestors as $ancestor_id ) {
			$items[] = array(
				'label' => get_the_title( $ancestor_id ),
				'url'   => get_permalink( $ancestor_id ),
			);
		}
		$items[] = array(
			'label' => get_the_title(),
			'url'   => '',
		);
	} elseif ( is_category() || is_tag() ) {
		$items[] = array(
			'label' => is_category() ? esc_html__( 'Category', 'crumbs' ) : esc_html__( 'Tag', 'crumbs' ),
			'url'   => '',
		);
	} elseif ( is_search() ) {
		$items[] = array(
			'label' => esc_html__( 'Search', 'crumbs' ),
			'url'   => '',
		);
	} elseif ( is_404() ) {
		$items[] = array(
			'label' => esc_html__( '404', 'crumbs' ),
			'url'   => '',
		);
	}

	return apply_filters( 'crumbs_breadcrumb_items', $items );
}

/**
 * Render the pill-style breadcrumb (used by single/page).
 */
function crumbs_render_breadcrumb_pill(): void {
	$items = crumbs_get_breadcrumb_items();
	if ( count( $items ) < 2 ) {
		return;
	}
	?>
	<nav
		class="mb-10 mt-2 inline-flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-full bg-[#f5f6f8] px-4 py-2 text-[11px] font-medium uppercase tracking-[0.2em] text-[#9F9FA9]"
		aria-label="<?php esc_attr_e( 'Breadcrumb', 'crumbs' ); ?>"
	>
		<?php crumbs_render_breadcrumb_items( $items, 'pill' ); ?>
	</nav>
	<?php
}

/**
 * Render the minimal breadcrumb (used by archive hero).
 */
function crumbs_render_breadcrumb_minimal(): void {
	$items = crumbs_get_breadcrumb_items();
	if ( count( $items ) < 2 ) {
		return;
	}
	?>
	<nav class="mb-4 flex items-center gap-2 text-[11px] text-[#71717B]" aria-label="<?php esc_attr_e( 'Breadcrumb', 'crumbs' ); ?>">
		<?php crumbs_render_breadcrumb_items( $items, 'minimal' ); ?>
	</nav>
	<?php
}

/**
 * Internal item-loop renderer used by both pill and minimal variants.
 */
function crumbs_render_breadcrumb_items( array $items, string $variant ): void {
	$last_index = count( $items ) - 1;

	$sep_class = 'pill' === $variant
		? 'fa-solid fa-chevron-right text-[8px] text-[#464646]'
		: 'fa-solid fa-chevron-right text-[8px] text-[#D4D4D8]';

	$current_format = 'pill' === $variant
		? '<span class="normal-case tracking-normal text-[12px] font-medium text-[#5C5C5C] truncate">%s</span>'
		: '<span class="text-[#1f1f1f]">%s</span>';

	$link_format = '<a href="%s" class="hover:text-[#1f1f1f]">%s</a>';

	foreach ( $items as $i => $item ) {
		if ( $i > 0 ) {
			printf( '<i class="%s" aria-hidden="true"></i>', esc_attr( $sep_class ) );
		}
		if ( $i === $last_index || '' === $item['url'] ) {
			printf( $current_format, esc_html( $item['label'] ) );
		} else {
			printf( $link_format, esc_url( $item['url'] ), esc_html( $item['label'] ) );
		}
	}
}

/**
 * Echo the breadcrumb trail.
 */
function crumbs_the_breadcrumb( string $variant = 'pill', ?callable $renderer = null ): void {
	$renderer = apply_filters( 'crumbs_breadcrumb_renderer', $renderer, $variant );

	if ( is_callable( $renderer ) ) {
		$items = crumbs_get_breadcrumb_items();
		if ( count( $items ) < 2 ) {
			return;
		}
		$renderer( $items );
		return;
	}

	if ( 'pill' === $variant ) {
		crumbs_render_breadcrumb_pill();
	} else {
		crumbs_render_breadcrumb_minimal();
	}
}

/**
 * Deprecated alias for crumbs_the_breadcrumb().
 */
function crumbs_breadcrumb( string $variant = 'pill', ?callable $renderer = null ): void {
	crumbs_the_breadcrumb( $variant, $renderer );
}
