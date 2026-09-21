<?php
/**
 * 404 template.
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

		<div class="mt-8 mx-auto max-w-md">
			<h2 class="font-serif text-xl font-bold mb-3"><?php esc_html_e( 'Try a search', 'crumbs' ); ?></h2>
			<?php get_search_form(); ?>
		</div>

		<?php
		$recent_ids = crumbs_get_recent_post_ids( 4 );

		if ( ! empty( $recent_ids ) ) :
			crumbs_prime_posts( $recent_ids );
			?>
			<section class="mt-12">
				<div class="mb-4">
					<div class="text-[11px] uppercase tracking-[0.2em] text-[#9F9FA9]"><?php esc_html_e( 'Or browse', 'crumbs' ); ?></div>
					<h2 class="font-serif text-2xl font-bold mt-1 tracking-tight"><?php esc_html_e( 'Recent posts', 'crumbs' ); ?></h2>
				</div>
				<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 md:grid-cols-3">
					<?php
					foreach ( $recent_ids as $recent_id ) {
						$GLOBALS['post'] = get_post( $recent_id );
						setup_postdata( $GLOBALS['post'] );
						get_template_part( 'template-parts/card-post' );
					}
					wp_reset_postdata();
					?>
				</div>
			</section>
		<?php endif; ?>

	</div>
</div>

<?php
get_footer();
