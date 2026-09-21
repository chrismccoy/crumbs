<?php
/**
 * Header Template
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<?php wp_head(); ?>
</head>

<body <?php body_class( 'bg-white' ); ?>>
<?php wp_body_open(); ?>

<a class="crumbs-skip-link" href="#main">
	<?php esc_html_e( 'Skip to content', 'crumbs' ); ?>
</a>

<div class="flex min-h-screen flex-col">

	<header
		id="main-header"
		class="sticky top-0 z-50 w-full py-2 transition-all duration-200 border-b border-[#eee] bg-white"
	>
		<div class="px-4">
			<div class="flex items-center gap-2 sm:gap-4">

				<div class="flex min-w-0 flex-1 items-center gap-2">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="shrink-0 flex items-center gap-2" rel="home">
						<?php
						$brand_letter = get_theme_mod( 'crumbs_brand_letter', 'C' );
						$brand_text   = get_theme_mod( 'crumbs_brand_text', get_bloginfo( 'name' ) );

						if ( has_custom_logo() ) {
							echo crumbs_custom_logo_image( 'custom-logo h-12 w-auto' );
						} else {
							printf(
								'<div class="h-12 w-12 grid place-items-center rounded-xl bg-neutral-900 text-white font-bold">%s</div>',
								esc_html( $brand_letter )
							);
						}
						?>
						<span class="hidden sm:block font-semibold tracking-tight text-[15px]">
							<?php echo esc_html( $brand_text ); ?>
						</span>
					</a>
					<div class="flex-1"></div>
					<div class="flex items-center gap-2">
						<button type="button" class="crumbs-menu-toggle flex h-12 items-center gap-2 rounded-[16px] bg-[#f5f6f8] px-4 md:hidden" aria-expanded="false" aria-controls="crumbs-mobile-menu">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
								<path d="M3 12h18M3 6h18M3 18h18" />
							</svg>
							<span class="font-geist text-[16px] font-semibold text-[#464646]"><?php esc_html_e( 'Menu', 'crumbs' ); ?></span>
						</button>
					</div>
				</div>

				<div class="hidden flex-1 justify-center md:flex">
					<?php crumbs_render_primary_nav( 'desktop' ); ?>
				</div>

				<div class="hidden flex-1 items-center justify-end gap-2 sm:gap-3 md:flex">
					<?php get_search_form(); ?>
				</div>

			</div>
		</div>

		<div id="crumbs-mobile-menu" class="md:hidden hidden border-t border-[#eee] mt-2 pt-3 pb-2 px-4">
			<?php crumbs_render_primary_nav( 'mobile' ); ?>
			<div class="mt-3"><?php get_search_form(); ?></div>
		</div>
	</header>

	<main id="main" class="min-w-0 flex-1">
