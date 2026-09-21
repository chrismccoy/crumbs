<?php
/**
 * Search results template.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<div class="flex gap-2 p-4 pb-0">
	<?php get_sidebar(); ?>

	<div class="min-w-0 flex-1">

		<?php get_template_part( 'template-parts/archive-hero' ); ?>

		<?php if ( have_posts() ) : ?>

			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 md:grid-cols-3">
				<?php
				$crumbs_card_index = 0;
				while ( have_posts() ) :
					the_post();
					get_template_part( 'template-parts/card-post', null, array( 'index' => $crumbs_card_index++ ) );
				endwhile;
				?>
			</div>

			<?php crumbs_pagination(); ?>

		<?php else : ?>

			<div class="my-16 text-center">
				<h2 class="font-serif text-2xl font-bold">
					<?php
					printf(
						esc_html__( 'No results for “%s”.', 'crumbs' ),
						esc_html( get_search_query() )
					);
					?>
				</h2>
				<p class="mt-2 text-sm text-[#71717B]"><?php esc_html_e( 'Try a different keyword or check your spelling.', 'crumbs' ); ?></p>
				<div class="mt-6 mx-auto max-w-md"><?php get_search_form(); ?></div>
			</div>

		<?php endif; ?>

	</div>
</div>

<?php
get_footer();
