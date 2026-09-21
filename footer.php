<?php
/**
 * Footer: 4-column nav, social row, copyright.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$brand_letter   = get_theme_mod( 'crumbs_brand_letter', 'C' );
$brand_text     = get_theme_mod( 'crumbs_brand_text', get_bloginfo( 'name' ) );
$footer_blurb   = get_theme_mod( 'crumbs_footer_blurb', '' );
$copyright_line = get_theme_mod(
	'crumbs_footer_copyright',
	sprintf( '© %s. All rights reserved.', get_bloginfo( 'name' ) )
);
$credit_line    = get_theme_mod( 'crumbs_footer_credit', '' );
$socials        = crumbs_get_social_links();

$col_headings = array(
	'explore'   => get_theme_mod( 'crumbs_footer_heading_explore', __( 'Explore', 'crumbs' ) ),
	'community' => get_theme_mod( 'crumbs_footer_heading_community', __( 'Community', 'crumbs' ) ),
	'about'     => get_theme_mod( 'crumbs_footer_heading_about', __( 'About', 'crumbs' ) ),
);
$col_locations = array(
	'explore'   => 'footer-explore',
	'community' => 'footer-community',
	'about'     => 'footer-about',
);
?>

	</main>

	<footer class="mt-16 border-t border-[#eee] bg-[#fafafa]">
		<div class="mx-auto max-w-7xl px-6 py-12">
			<div class="grid grid-cols-2 gap-8 md:grid-cols-4">

				<div class="col-span-2 md:col-span-1">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="flex items-center gap-2" rel="home">
						<?php if ( has_custom_logo() ) : ?>
							<?php echo crumbs_custom_logo_image( 'custom-logo h-10 w-auto' ); ?>
						<?php else : ?>
							<div class="grid h-10 w-10 place-items-center rounded-xl bg-neutral-900 text-white font-bold">
								<?php echo esc_html( $brand_letter ); ?>
							</div>
						<?php endif; ?>
						<span class="font-semibold tracking-tight text-[15px]"><?php echo esc_html( $brand_text ); ?></span>
					</a>

					<?php if ( ! empty( $footer_blurb ) ) : ?>
						<div class="mt-3 text-[13px] leading-relaxed text-[#71717B]">
							<?php echo wp_kses_post( wpautop( $footer_blurb ) ); ?>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $socials ) ) : ?>
						<div class="mt-4 flex items-center gap-3 text-[14px] text-[#71717B]">
							<?php foreach ( $socials as $key => $s ) : ?>
								<a
									href="<?php echo esc_url( $s['url'] ); ?>"
									aria-label="<?php echo esc_attr( $s['label'] ); ?>"
									class="hover:text-[#1f1f1f]"
									target="_blank"
									rel="<?php echo esc_attr( crumbs_external_link_rel( '_blank' ) ); ?>"
								>
									<i class="<?php echo esc_attr( $s['style'] ); ?> <?php echo esc_attr( $s['icon'] ); ?>" aria-hidden="true"></i>
								</a>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<?php foreach ( $col_headings as $key => $heading ) : ?>
					<div>
						<h3 class="text-[11px] font-semibold uppercase tracking-wider text-[#9F9FA9]"><?php echo esc_html( $heading ); ?></h3>
						<?php
						if ( has_nav_menu( $col_locations[ $key ] ) ) {
							crumbs_nav_menu(
								array(
									'theme_location' => $col_locations[ $key ],
									'container'      => false,
									'menu_class'     => 'mt-3 space-y-2 text-[13px] text-[#5C5C5C] list-none p-0 footer-nav',
									'depth'          => 1,
									'walker'         => new Crumbs_Walker_Nav_Menu(),
									'link_class'     => 'inline-flex items-center gap-2 hover:text-[#1f1f1f]',
									'fallback_cb'    => 'crumbs_render_nav_fallback',
								)
							);
						} else {
							crumbs_render_nav_fallback( array( 'theme_location' => $col_locations[ $key ] ) );
						}
						?>
					</div>
				<?php endforeach; ?>

			</div>

			<div
				class="mt-10 flex flex-col items-start justify-between gap-3 border-t border-[#eee] pt-6 text-[12px] text-[#9F9FA9] sm:flex-row sm:items-center"
			>
				<p><?php echo esc_html( $copyright_line ); ?></p>
				<?php if ( ! empty( $credit_line ) ) : ?>
					<p><?php echo esc_html( $credit_line ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	</footer>
</div>

<?php wp_footer(); ?>
</body>
</html>
