<?php
/**
 * Static page template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();
	?>

<div class="flex gap-2 p-4 pb-0">
	<?php get_sidebar(); ?>

	<article id="post-<?php the_ID(); ?>" <?php post_class( 'min-w-0 flex-1 pb-20' ); ?>>

		<?php crumbs_the_breadcrumb( 'pill' ); ?>

		<header class="max-w-3xl mx-auto px-1 mb-10">
			<div class="text-[11px] uppercase tracking-[0.2em] text-[#9F9FA9]"><?php esc_html_e( 'Page', 'crumbs' ); ?></div>
			<h1 class="font-serif text-4xl sm:text-5xl font-bold tracking-tight mt-2 leading-[1.05] text-[#1f1f1f]">
				<?php the_title(); ?>
			</h1>
			<?php if ( has_excerpt() ) : ?>
				<p class="mt-4 max-w-2xl text-[15px] leading-relaxed text-[#5C5C5C]">
					<?php echo esc_html( get_the_excerpt() ); ?>
				</p>
			<?php endif; ?>
			<div class="mt-5 flex items-center gap-3 text-[12px] text-[#71717B]">
				<?php crumbs_last_updated(); ?>
			</div>
		</header>

		<div class="prose max-w-3xl mx-auto px-1">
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

		<?php
		if ( comments_open() || get_comments_number() ) {
			echo '<div class="max-w-3xl mx-auto px-1 mt-12">';
			comments_template();
			echo '</div>';
		}
		?>

	</article>
</div>

	<?php
endwhile;

get_footer();
