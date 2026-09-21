<?php
/**
 * Single post hero: featured image, or a gradient card when there is none.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$first_cat = $args['first_cat'] ?? ( $first_cat ?? null );
?>
<figure class="mt-9 -mx-1 sm:mx-0">
	<?php if ( has_post_thumbnail() ) : ?>
		<div class="aspect-[16/9] rounded-xl overflow-hidden bg-[#f5f6f8]">
			<?php
			the_post_thumbnail(
				'large',
				array(
					'class'         => 'h-full w-full object-cover',
					'loading'       => 'eager',
					'fetchpriority' => 'high',
				)
			);
			?>
		</div>
	<?php else : ?>
		<div class="aspect-[16/9] rounded-xl grid place-items-center p-4 bg-gradient-to-br from-indigo-300 via-fuchsia-200 to-amber-200">
			<div class="bg-white/95 backdrop-blur rounded-3xl shadow-2xl px-6 py-8 sm:px-10 sm:py-12 max-w-md text-center">
				<div class="text-[10px] uppercase tracking-[0.3em] text-neutral-400">
					<?php
					printf(
						esc_html__( 'Filed under %s', 'crumbs' ),
						$first_cat ? esc_html( $first_cat->name ) : esc_html__( 'Journal', 'crumbs' )
					);
					?>
				</div>
				<div class="font-serif text-2xl sm:text-3xl font-black mt-3 tracking-tight"><?php echo esc_html( get_the_title() ); ?></div>
				<div class="text-xs text-neutral-500 mt-2"><?php echo esc_html( get_the_date() ); ?></div>
			</div>
		</div>
	<?php endif; ?>
</figure>
