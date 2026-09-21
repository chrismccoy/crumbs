<?php
/**
 * Archive hero block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$hero = crumbs_archive_hero_data();
?>
<header
	class="mb-8 overflow-hidden rounded-2xl border border-[#EAEAEA] bg-gradient-to-br from-[#fafafa] to-white p-6 sm:p-8"
>
	<?php crumbs_render_breadcrumb_minimal(); ?>

	<div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
		<div class="flex min-w-0 items-center gap-4">
			<div class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-[#1f1f1f] text-white">
				<i class="fa-solid <?php echo esc_attr( $hero['icon'] ); ?> text-[20px]" aria-hidden="true"></i>
			</div>
			<div class="min-w-0">
				<?php if ( ! empty( $hero['eyebrow'] ) ) : ?>
					<div class="text-[11px] uppercase tracking-[0.2em] text-[#9F9FA9]"><?php echo esc_html( $hero['eyebrow'] ); ?></div>
				<?php endif; ?>
				<h1 class="mt-0.5 truncate font-serif text-3xl font-bold tracking-tight text-[#1f1f1f] sm:text-4xl">
					<?php echo esc_html( $hero['title'] ); ?>
				</h1>
			</div>
		</div>

		<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[12px] text-[#71717B] sm:shrink-0">
			<span class="inline-flex items-center gap-1.5">
				<i class="fa-regular fa-file-lines" aria-hidden="true"></i>
				<span class="font-semibold text-[#1f1f1f]"><?php echo esc_html( number_format_i18n( $hero['count'] ) ); ?></span>
				<?php echo esc_html( _n( 'post', 'posts', $hero['count'], 'crumbs' ) ); ?>
			</span>
		</div>
	</div>

	<?php if ( ! empty( $hero['description'] ) ) : ?>
		<p class="mt-5 max-w-2xl text-[13.5px] leading-relaxed text-[#5C5C5C]">
			<?php echo wp_kses_post( $hero['description'] ); ?>
		</p>
	<?php endif; ?>

	<?php if ( is_search() ) : ?>
		<div class="mt-5 max-w-md">
			<?php get_search_form(); ?>
		</div>
	<?php endif; ?>
</header>
