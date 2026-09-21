<?php
/**
 * Sidebar: nav menu + widget area + tagline.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tagline      = get_theme_mod( 'crumbs_tagline', __( 'Daily inspiration since 2015.', 'crumbs' ) );
$brand_text   = get_theme_mod( 'crumbs_brand_text', get_bloginfo( 'name' ) );
?>

<aside class="hidden w-48 flex-shrink-0 md:block" aria-label="<?php esc_attr_e( 'Sidebar', 'crumbs' ); ?>">
	<div class="sidebar-scroll sticky top-20 max-h-[calc(100vh-5rem)] w-full overflow-y-scroll pr-2 pb-4">

		<?php if ( has_nav_menu( 'sidebar-nav' ) ) : ?>
			<div class="mb-6">
				<?php
				crumbs_nav_menu(
					array(
						'theme_location' => 'sidebar-nav',
						'container'      => false,
						'menu_class'     => 'sidebar-nav space-y-1 list-none p-0 m-0',
						'depth'          => 1,
						'walker'         => new Crumbs_Walker_Nav_Menu(),
						'link_class'     => 'flex w-full items-center gap-2 rounded-lg px-2 py-1 text-left text-sm text-[#5C5C5C] hover:bg-gray-50',
						'fallback_cb'    => array( 'Crumbs_Walker_Nav_Menu', 'fallback' ),
					)
				);
				?>
			</div>
		<?php endif; ?>

		<?php
		if ( is_active_sidebar( 'crumbs-sidebar' ) ) {
			dynamic_sidebar( 'crumbs-sidebar' );
		}
		?>

		<div class="px-2 pt-2 border-t border-[#eee] text-[11px] text-[#9F9FA9] leading-relaxed">
			© <?php echo esc_html( (string) gmdate( 'Y' ) ); ?> <?php echo esc_html( $brand_text ); ?><br />
			<?php echo esc_html( $tagline ); ?>
		</div>
	</div>
</aside>
