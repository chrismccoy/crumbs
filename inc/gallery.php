<?php
/**
 * Custom [gallery] shortcode output
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gallery Shortcode Custom Markup
 */
function crumbs_post_gallery_filter( $output, $attr, $instance = 0 ): string {
	if ( ! is_array( $attr ) ) {
		$attr = array();
	}

	$post    = get_post();
	$post_id = $post instanceof WP_Post ? (int) $post->ID : 0;

	$atts = shortcode_atts(
		array(
			'order'    => 'ASC',
			'orderby'  => 'menu_order ID',
			'id'       => $post_id,
			'ids'      => '',
			'size'     => 'large',
			'link'     => 'file',
			'include'  => '',
			'exclude'  => '',
			'columns'  => 4,
			'max'      => 8,
			'heading'  => __( 'Gallery', 'crumbs' ),
			'eyebrow'  => __( 'From the post', 'crumbs' ),
		),
		$attr,
		'gallery'
	);

	$max          = max( 1, (int) $atts['max'] );
	$exclude_ids  = ! empty( $atts['exclude'] )
		? array_filter( array_map( 'intval', explode( ',', (string) $atts['exclude'] ) ) )
		: array();
	$fetch_limit  = (int) apply_filters( 'crumbs_gallery_fetch_limit', $max + count( $exclude_ids ) + 1, $max );

	$query = array(
		'post_status'         => 'inherit',
		'post_type'           => 'attachment',
		'post_mime_type'      => 'image',
		'order'               => 'ASC' === strtoupper( (string) $atts['order'] ) ? 'ASC' : 'DESC',
		'orderby'             => sanitize_sql_orderby( (string) $atts['orderby'] ) ?: 'menu_order ID',
		'posts_per_page'      => $fetch_limit,
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	);

	if ( ! empty( $atts['include'] ) ) {
		$query['include'] = $atts['include'];
		$attachments      = get_posts( $query );
	} elseif ( ! empty( $atts['ids'] ) ) {
		$ids = array_filter( array_map( 'intval', explode( ',', (string) $atts['ids'] ) ) );
		if ( empty( $ids ) ) {
			return '';
		}
		$query['post__in'] = $ids;
		$query['orderby']  = 'post__in';
		$attachments       = get_posts( $query );
	} else {
		if ( empty( $atts['id'] ) ) {
			return '';
		}
		$query['post_parent'] = (int) $atts['id'];
		$attachments          = get_posts( $query );
	}

	if ( ! empty( $exclude_ids ) ) {
		$attachments = array_filter(
			$attachments,
			static function ( $att ) use ( $exclude_ids ) {
				return ! in_array( (int) $att->ID, $exclude_ids, true );
			}
		);
		$attachments = array_values( $attachments );
	}

	if ( empty( $attachments ) ) {
		return '';
	}

	$total = count( $attachments );
	if ( $total > $max ) {
		$all_ids = get_posts( array_merge( $query, array( 'fields' => 'ids', 'posts_per_page' => -1 ) ) );
		$total   = count( array_diff( array_map( 'intval', $all_ids ), $exclude_ids ) );
	}

	$visible = array_slice( $attachments, 0, min( $total, $max ) );
	$extra   = max( 0, $total - count( $visible ) );

	$columns = max( 1, min( 6, (int) $atts['columns'] ) );
	$grid_cols_map = array(
		1 => 'grid-cols-1',
		2 => 'grid-cols-1 sm:grid-cols-2',
		3 => 'grid-cols-2 sm:grid-cols-3',
		4 => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4',
		5 => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-5',
		6 => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-6',
	);
	$grid_cls = $grid_cols_map[ $columns ];

	$size      = (string) $atts['size'];
	$link_mode = (string) $atts['link'];

	ob_start();
	?>
	<section class="not-prose max-w-3xl mx-auto px-1 mt-12 crumbs-gallery" data-gallery-instance="<?php echo (int) $instance; ?>">
		<?php if ( ! empty( $atts['heading'] ) || ! empty( $atts['eyebrow'] ) ) : ?>
			<div class="mb-4">
				<?php if ( ! empty( $atts['eyebrow'] ) ) : ?>
					<div class="text-[11px] uppercase tracking-[0.2em] text-[#9F9FA9]">
						<?php echo esc_html( (string) $atts['eyebrow'] ); ?>
					</div>
				<?php endif; ?>
				<?php if ( ! empty( $atts['heading'] ) ) : ?>
					<h2 class="font-serif text-2xl font-bold mt-1 tracking-tight">
						<?php echo esc_html( (string) $atts['heading'] ); ?>
					</h2>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="grid <?php echo esc_attr( $grid_cls ); ?> gap-2 sm:gap-3">
			<?php
			$last_index = count( $visible ) - 1;
			foreach ( $visible as $i => $att ) {
				crumbs_render_gallery_item( (int) $att->ID, $i, $last_index, $extra, $size, $link_mode );
			}
			?>
		</div>
	</section>
	<?php

	return (string) ob_get_clean();
}
add_filter( 'post_gallery', 'crumbs_post_gallery_filter', 10, 3 );

/**
 * Render a single gallery item (attachment image inside its grid cell).
 */
function crumbs_render_gallery_item( int $att_id, int $index, int $last_index, int $extra, string $size, string $link_mode ): void {
	$thumb_url = wp_get_attachment_image_url( $att_id, $size );
	$full_url  = wp_get_attachment_image_url( $att_id, 'full' );

	$alt = (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true );
	if ( '' === $alt ) {
		$alt = wp_strip_all_tags( get_the_title( $att_id ) );
	}

	$href = match ( $link_mode ) {
		'none'  => '',
		'post'  => get_attachment_link( $att_id ),
		default => $full_url,
	};

	$is_overlay = ( $index === $last_index && $extra > 0 );
	$wrap_class = 'group block aspect-[4/3] overflow-hidden rounded-xl bg-[#f5f6f8]';
	if ( $is_overlay ) {
		$wrap_class .= ' relative';
	}

	crumbs_render_gallery_wrap_open( (string) $href, $wrap_class, $is_overlay, $extra );

	printf(
		'<img src="%s" alt="%s" loading="%s" class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105" />',
		esc_url( (string) $thumb_url ),
		esc_attr( $alt ),
		0 === $index ? 'eager' : 'lazy'
	);

	if ( $is_overlay ) {
		crumbs_render_gallery_overlay( $extra );
	}

	echo '' !== $href ? '</a>' : '</div>';
}

/**
 * Emit the opening anchor/div for a gallery cell.
 */
function crumbs_render_gallery_wrap_open( string $href, string $wrap_class, bool $is_overlay, int $extra ): void {
	if ( '' === $href ) {
		printf( '<div class="%s">', esc_attr( $wrap_class ) );
		return;
	}

	$aria = '';
	if ( $is_overlay ) {
		$aria = ' aria-label="' . esc_attr(
			sprintf(
				_n( 'See all gallery photos (+%d more)', 'See all gallery photos (+%d more)', $extra, 'crumbs' ),
				$extra
			)
		) . '"';
	}

	printf( '<a href="%s" class="%s"%s>', esc_url( $href ), esc_attr( $wrap_class ), $aria ); 
}

/**
 * Print the "+N more" overlay placed on the last visible gallery cell.
 */
function crumbs_render_gallery_overlay( int $extra ): void {
	echo '<span class="absolute inset-0 grid place-items-center bg-black/55 text-[13px] font-semibold text-white backdrop-blur-sm transition-opacity group-hover:bg-black/65">';
	echo '<span class="flex items-center gap-1.5">';
	echo '<i class="fa-solid fa-images" aria-hidden="true"></i>';
	printf(
		esc_html__( '+%d more', 'crumbs' ),
		(int) $extra
	);
	echo '</span>';
	echo '</span>';
}
