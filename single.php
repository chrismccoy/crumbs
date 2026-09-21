<?php
/**
 * Single post template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();

	$meta      = crumbs_post_card_meta();
	$first_cat = $meta['first_cat'];
	$tags      = $meta['tags'];
	$author_id = (int) get_post_field( 'post_author', get_the_ID() );
	?>

<div class="flex gap-2 p-4 pb-0">
	<?php get_sidebar(); ?>

	<article id="post-<?php the_ID(); ?>" <?php post_class( 'min-w-0 flex-1 pb-20' ); ?>>

		<?php crumbs_the_breadcrumb( 'pill' ); ?>

		<header class="max-w-3xl mx-auto px-1">
			<?php if ( $first_cat ) : ?>
				<a
					href="<?php echo esc_url( get_category_link( $first_cat->term_id ) ); ?>"
					class="inline-flex items-center gap-1.5 h-7 rounded-full bg-[#f5f6f8] px-3 text-[11px] font-semibold tracking-[-0.11px] text-[#464646]"
				>
					<span class="h-1.5 w-1.5 rounded-full bg-[#ff5959]"></span>
					<?php echo esc_html( $first_cat->name ); ?>
				</a>
			<?php endif; ?>

			<h1 class="font-serif text-4xl sm:text-5xl lg:text-6xl font-black leading-[1.02] tracking-[-0.025em] mt-5">
				<?php the_title(); ?>
			</h1>

			<div class="mt-7 flex flex-wrap items-center gap-x-5 gap-y-2 text-[13px] text-[#5C5C5C]">
				<a href="<?php echo esc_url( get_author_posts_url( $author_id ) ); ?>" class="flex items-center gap-2 group">
					<?php
					// Byline avatar sits above the fold, so it isn't lazy.
					echo get_avatar(
						$author_id,
						28,
						'',
						'',
						array(
							'class'   => 'h-7 w-7 rounded-full',
							'loading' => 'eager',
						)
					);
					?>
					<span class="font-medium text-[#1f1f1f] group-hover:underline"><?php echo esc_html( get_the_author() ); ?></span>
				</a>

				<div class="flex items-center gap-1.5">
					<i class="fa-regular fa-calendar" aria-hidden="true"></i>
					<time datetime="<?php echo esc_attr( get_the_date( 'c' ) ); ?>"><?php echo esc_html( get_the_date() ); ?></time>
				</div>

				<div class="flex items-center gap-1.5">
					<i class="fa-regular fa-clock" aria-hidden="true"></i>
					<span><?php crumbs_the_reading_time(); ?></span>
				</div>

				<div class="flex items-center gap-1.5">
					<?php crumbs_the_views(); ?>
				</div>

				<?php crumbs_last_updated(); ?>

				<?php if ( ! empty( $tags ) ) : ?>
					<div class="flex items-center gap-1.5">
						<i class="fa-solid fa-tag text-[11px]" aria-hidden="true"></i>
						<?php
						$shown   = array_slice( $tags, 0, 4 );
						$pieces  = array();
						foreach ( $shown as $tag ) {
							$pieces[] = sprintf(
								'<a href="%s" class="hover:text-[#1f1f1f]">%s</a>',
								esc_url( get_tag_link( $tag->term_id ) ),
								esc_html( $tag->name )
							);
						}
						echo implode( '<span class="text-[#D4D4D8]">·</span>', $pieces );
						?>
					</div>
				<?php endif; ?>
			</div>

			<?php get_template_part( 'template-parts/single-hero', null, array( 'first_cat' => $first_cat ) ); ?>
		</header>

		<div class="prose max-w-3xl mx-auto px-1 mt-2">
			<?php the_content(); ?>

			<?php
			wp_link_pages(
				array(
					'before' => '<nav class="my-6 flex flex-wrap items-center gap-2 text-[12px] text-[#71717B]" aria-label="' . esc_attr__( 'Page', 'crumbs' ) . '"><span>' . esc_html__( 'Pages:', 'crumbs' ) . '</span>',
					'after'  => '</nav>',
				)
			);
			?>
		</div>

		<?php get_template_part( 'template-parts/single-tag-pills', null, array( 'tags' => $tags ) ); ?>

		<div class="max-w-3xl mx-auto px-1 mt-6 flex items-center justify-between gap-4 py-4 border-y border-[#eee]">
			<div class="flex items-center gap-2">
				<?php crumbs_the_like_button(); ?>

				<a
					href="#comments"
					class="reaction-btn inline-flex items-center gap-1.5 h-8 rounded-[10px] border border-[#EAEAEA] px-3 text-[12px] font-semibold text-[#464646]"
					aria-label="<?php esc_attr_e( 'Jump to comments', 'crumbs' ); ?>"
				>
					<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true">
						<path d="M2 4c0-1.1.9-2 2-2h8c1.1 0 2 .9 2 2v6c0 1.1-.9 2-2 2H8l-3 2v-2H4c-1.1 0-2-.9-2-2z" />
					</svg>
					<span><?php echo esc_html( number_format_i18n( (int) get_comments_number() ) ); ?></span>
				</a>
			</div>

			<?php crumbs_share_buttons(); ?>
		</div>

		<?php get_template_part( 'template-parts/related-posts' ); ?>

		<div class="max-w-3xl mx-auto px-1">
			<?php
			if ( comments_open() || get_comments_number() ) {
				comments_template();
			}
			?>
		</div>

	</article>
</div>
	
	<?php
endwhile;

get_footer();
