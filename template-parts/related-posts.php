<?php
/**
 * Related posts block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$related_ids = crumbs_get_related_post_ids( (int) get_the_ID(), 3 );

if ( empty( $related_ids ) ) {
	return;
}

crumbs_prime_posts( $related_ids );
?>
<section class="mt-14">
	<div class="flex items-end justify-between mb-4 px-1">
		<div>
			<div class="text-[11px] uppercase tracking-[0.2em] text-[#9F9FA9]"><?php esc_html_e( 'Continue reading', 'crumbs' ); ?></div>
			<h2 class="font-serif text-2xl font-bold mt-1 tracking-tight"><?php esc_html_e( 'Related posts', 'crumbs' ); ?></h2>
		</div>
		<?php
		$blog_url = get_post_type_archive_link( 'post' );
		if ( ! $blog_url ) {
			$blog_url = home_url( '/' );
		}
		?>
		<a
			href="<?php echo esc_url( $blog_url ); ?>"
			class="inline-flex items-center gap-1 h-8 rounded-[10px] bg-[#f5f6f8] px-3 text-[12px] font-semibold text-[#464646] hover:bg-gray-200"
		>
			<?php esc_html_e( 'All posts', 'crumbs' ); ?>
			<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
				<path d="M5 12h14M13 5l7 7-7 7"/>
			</svg>
		</a>
	</div>

	<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3">
		<?php
		$saved_post = $GLOBALS['post'] ?? null;
		try {
			foreach ( $related_ids as $rid ) {
				$GLOBALS['post'] = get_post( $rid );
				setup_postdata( $GLOBALS['post'] );
				get_template_part( 'template-parts/card-post' );
			}
		} finally {
			if ( $saved_post ) {
				$GLOBALS['post'] = $saved_post;
				setup_postdata( $GLOBALS['post'] );
			} else {
				wp_reset_postdata();
			}
		}
		?>
	</div>
</section>
