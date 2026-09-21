<?php
/**
 * Single post card. Used by index, archive, category, tag, search, related.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$meta      = crumbs_post_card_meta();
$first_cat = $meta['first_cat'];
$cat_icon  = $meta['cat_icon'];
$tags      = $meta['tags'];

$card_index    = isset( $args['index'] ) ? (int) $args['index'] : null;
$eager_cards   = (int) apply_filters( 'crumbs_eager_card_count', 2 );
$is_eager_card = null !== $card_index && $card_index < $eager_cards;

$thumb_attr = array(
	'class'   => 'h-full w-full object-cover transition-transform duration-300 group-hover:scale-105',
	'loading' => $is_eager_card ? 'eager' : 'lazy',
	'alt'     => esc_attr( get_the_title() ),
);

if ( 0 === $card_index ) {
	$thumb_attr['fetchpriority'] = 'high';
}
?>
<article <?php post_class( 'crumbs-card group' ); ?>>
	<div class="relative aspect-[16/10] w-full overflow-hidden bg-[#f5f6f8]">
		<a
			href="<?php the_permalink(); ?>"
			class="block h-full w-full"
			aria-label="<?php echo esc_attr( sprintf( __( 'Read: %s', 'crumbs' ), get_the_title() ) ); ?>"
		>
			<?php if ( has_post_thumbnail() ) : ?>
				<?php the_post_thumbnail( 'crumbs-card', $thumb_attr ); ?>
			<?php else : ?>
				<div class="h-full w-full bg-gradient-to-br from-indigo-300 via-fuchsia-200 to-amber-200 grid place-items-center text-[#1f1f1f]/40 font-serif text-3xl">
					<?php echo esc_html( mb_substr( get_the_title(), 0, 1 ) ); ?>
				</div>
			<?php endif; ?>
		</a>

		<?php if ( $first_cat ) : ?>
			<a
				href="<?php echo esc_url( get_category_link( $first_cat->term_id ) ); ?>"
				class="absolute left-3 top-3 inline-flex items-center gap-1 rounded-full bg-white/95 backdrop-blur px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-[#1f1f1f] shadow-sm hover:bg-white"
			>
				<i class="fa-solid <?php echo esc_attr( $cat_icon ); ?> text-[9px]" aria-hidden="true"></i>
				<?php echo esc_html( $first_cat->name ); ?>
			</a>
		<?php endif; ?>
	</div>

	<div class="flex flex-1 flex-col p-4">
		<h3 class="font-serif text-[17px] font-bold leading-snug line-clamp-2">
			<a href="<?php the_permalink(); ?>" class="text-[#1f1f1f] hover:text-black"><?php the_title(); ?></a>
		</h3>

		<?php if ( has_excerpt() || get_the_excerpt() ) : ?>
			<p class="mt-1.5 text-[13px] leading-relaxed text-[#5C5C5C] line-clamp-2">
				<?php echo esc_html( wp_trim_words( get_the_excerpt(), 22, '…' ) ); ?>
			</p>
		<?php endif; ?>

		<div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-[#71717B]">
			<span class="inline-flex items-center gap-1">
				<i class="fa-regular fa-calendar" aria-hidden="true"></i>
				<?php echo esc_html( get_the_date() ); ?>
			</span>
			<span class="inline-flex items-center gap-1">
				<i class="fa-regular fa-clock" aria-hidden="true"></i>
				<?php crumbs_the_reading_time(); ?>
			</span>
			<?php crumbs_the_views(); ?>

			<?php if ( ! empty( $tags ) ) : ?>
				<span class="inline-flex items-center gap-1.5">
					<i class="fa-solid fa-tags text-[10px]" aria-hidden="true"></i>
					<?php
					$shown = array_slice( $tags, 0, 2 );
					foreach ( $shown as $tag ) {
						printf(
							'<a href="%s" class="hover:text-[#1f1f1f]">%s</a>',
							esc_url( get_tag_link( $tag->term_id ) ),
							esc_html( $tag->name )
						);
					}
					?>
				</span>
			<?php endif; ?>
		</div>
	</div>
</article>
