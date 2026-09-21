<?php
/**
 * Custom nav walker with per menu item Font Awesome icon support.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders nav items with optional FA icon read from menu-item meta.
 */
class Crumbs_Walker_Nav_Menu extends Walker_Nav_Menu {

	/**
	 * Start the element output.
	 */
	public function start_el( &$output, $item, $depth = 0, $args = null, $id = 0 ) {
		$classes   = empty( $item->classes ) ? array() : (array) $item->classes;
		$classes[] = 'menu-item-' . $item->ID;

		$class_names = implode( ' ', apply_filters( 'nav_menu_css_class', array_filter( $classes ), $item, $args, $depth ) );
		$class_attr  = '' !== $class_names ? ' class="' . esc_attr( $class_names ) . '"' : '';
		$id_attr     = 'menu-item-' . $item->ID;

		$output .= '<li id="' . esc_attr( $id_attr ) . '"' . $class_attr . '>';

		$atts           = array();
		$atts['title']  = ! empty( $item->attr_title ) ? $item->attr_title : '';
		$atts['target'] = ! empty( $item->target ) ? $item->target : '';
		$atts['rel']    = crumbs_external_link_rel( (string) $atts['target'] );
		if ( '' === $atts['rel'] && ! empty( $item->xfn ) ) {
			$atts['rel'] = $item->xfn;
		}
		$atts['href']  = ! empty( $item->url ) ? $item->url : '';
		$atts['class'] = ! empty( $args->link_class ) ? $args->link_class : '';
		$atts          = apply_filters( 'nav_menu_link_attributes', $atts, $item, $args, $depth );

		$attributes = '';
		foreach ( $atts as $attr_name => $attr_value ) {
			if ( '' !== $attr_value ) {
				$attr_value  = ( 'href' === $attr_name ) ? esc_url( $attr_value ) : esc_attr( $attr_value );
				$attributes .= ' ' . $attr_name . '="' . $attr_value . '"';
			}
		}

		$icon_raw = (string) get_post_meta( $item->ID, '_crumbs_menu_icon', true );
		$icon     = crumbs_sanitize_fa_icon( $icon_raw );

		$title = apply_filters( 'the_title', $item->title, $item->ID );
		$title = apply_filters( 'nav_menu_item_title', $title, $item, $args, $depth );

		$icon_html = '';
		if ( '' !== $icon ) {
			$default_icon = '<i class="fa-solid ' . esc_attr( $icon ) . '" aria-hidden="true"></i>';
			$icon_html    = (string) apply_filters( 'crumbs_nav_menu_icon_html', $default_icon, $icon, $item, $args, $depth );
		}

		$item_output  = $args->before ?? '';
		$item_output .= '<a' . $attributes . '>';
		$item_output .= $args->link_before ?? '';
		$item_output .= $icon_html;
		$item_output .= '<span>' . $title . '</span>';
		$item_output .= $args->link_after ?? '';
		$item_output .= '</a>';
		$item_output .= $args->after ?? '';

		$output .= apply_filters( 'walker_nav_menu_start_el', $item_output, $item, $depth, $args );
	}

	/**
	 * Fallback when no menu is assigned.
	 */
	public static function fallback( $args = array() ): void {
		crumbs_render_nav_fallback( (array) $args );
	}
}

/**
 * Render a nav menu, caching the produced HTML.
 */
function crumbs_nav_menu( array $args ): void {
	$location = isset( $args['theme_location'] ) ? (string) $args['theme_location'] : '';

	if ( '' === $location || ! has_nav_menu( $location ) || ! apply_filters( 'crumbs_cache_nav_menus', true, $args ) ) {
		wp_nav_menu( $args );
		return;
	}

	$signature = array_filter( $args, 'is_scalar' );
	$signature['_logged_in'] = is_user_logged_in();
	$signature['_locale']    = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();

	$signature = apply_filters( 'crumbs_nav_menu_cache_signature', $signature, $args );

	$cache_key = 'crumbs_nav_' . $location . '_' . md5( (string) wp_json_encode( $signature ) );

	$html = crumbs_cache_remember(
		$cache_key,
		'nav',
		static function () use ( $args ) {
			$args['echo'] = false;
			return crumbs_strip_current_menu_classes( (string) wp_nav_menu( $args ) );
		},
		DAY_IN_SECONDS
	);

	echo is_string( $html ) ? $html : '';
}

/**
 * Remove the classes wp_nav_menu() derives from the current request, so one
 * cached copy of a menu is correct on every URL.
 */
function crumbs_strip_current_menu_classes( string $html ): string {
	return (string) preg_replace(
		'/\s*\bcurrent[-_](?:menu|page)[-_a-z]*\b/',
		'',
		$html
	);
}

/**
 * Invalidate cached nav menu markup.
 */
function crumbs_bust_nav_menu_cache(): void {
	crumbs_bump_cache_group( 'nav' );
}
add_action( 'wp_update_nav_menu', 'crumbs_bust_nav_menu_cache' );
add_action( 'wp_update_nav_menu_item', 'crumbs_bust_nav_menu_cache', 99 );
add_action( 'wp_delete_nav_menu', 'crumbs_bust_nav_menu_cache' );
add_action( 'after_switch_theme', 'crumbs_bust_nav_menu_cache' );
add_action( 'customize_save_after', 'crumbs_bust_nav_menu_cache' );

/**
 * Render the "no menu assigned" admin prompt.
 */
function crumbs_render_nav_fallback( array $args = array() ): void {
	unset( $args );
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	printf(
		'<a href="%s" class="text-[12px] text-[#71717B] hover:text-[#1f1f1f] underline">%s</a>',
		esc_url( admin_url( 'nav-menus.php' ) ),
		esc_html__( 'Assign a menu in Appearance → Menus', 'crumbs' )
	);
}

/**
 * Add the icon field to nav menu item admin screen.
 */
function crumbs_nav_menu_item_icon_field( $item_id, $item, $depth, $args ): void {
	$icon          = crumbs_sanitize_fa_icon( (string) get_post_meta( $item_id, '_crumbs_menu_icon', true ) );
	$preview_class = '' !== $icon ? 'fa-solid ' . $icon : '';
	?>
	<p class="field-crumbs-icon description description-wide crumbs-icon-picker-field">
		<label class="crumbs-icon-picker-field-label" for="edit-menu-item-crumbs-icon-<?php echo (int) $item_id; ?>">
			<?php esc_html_e( 'Font Awesome icon (e.g. fa-house, fa-fire)', 'crumbs' ); ?>
		</label>
		<span class="crumbs-icon-picker-row">
			<span class="crumbs-icon-picker-input-wrap<?php echo '' !== $icon ? ' crumbs-icon-picker-has-icon' : ''; ?>">
				<i class="crumbs-icon-picker-input-icon <?php echo esc_attr( $preview_class ); ?>" aria-hidden="true"></i>
				<input
					type="text"
					id="edit-menu-item-crumbs-icon-<?php echo (int) $item_id; ?>"
					class="widefat code edit-menu-item-crumbs-icon crumbs-icon-picker-input"
					name="menu-item-crumbs-icon[<?php echo (int) $item_id; ?>]"
					value="<?php echo esc_attr( $icon ); ?>"
					placeholder="<?php esc_attr_e( 'No icon selected', 'crumbs' ); ?>"
					readonly
				/>
			</span>
			<button type="button" class="button button-primary crumbs-icon-picker-open" data-item-id="<?php echo (int) $item_id; ?>">
				<?php esc_html_e( 'Pick', 'crumbs' ); ?>
			</button>
			<button type="button" class="button crumbs-icon-picker-clear" data-item-id="<?php echo (int) $item_id; ?>">
				<?php esc_html_e( 'Clear', 'crumbs' ); ?>
			</button>
		</span>
	</p>
	<?php
}
add_action( 'wp_nav_menu_item_custom_fields', 'crumbs_nav_menu_item_icon_field', 10, 4 );

/**
 * Save the nav menu item icon.
 */
function crumbs_save_nav_menu_item_icon( $menu_id, $menu_item_db_id ): void {
	if ( ! isset( $_POST['menu-item-crumbs-icon'][ $menu_item_db_id ] ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	check_admin_referer( 'update-nav_menu', 'update-nav-menu-nonce' );

	$raw  = wp_unslash( (string) $_POST['menu-item-crumbs-icon'][ $menu_item_db_id ] );
	$icon = crumbs_sanitize_fa_icon( $raw );

	if ( '' === $icon ) {
		delete_post_meta( $menu_item_db_id, '_crumbs_menu_icon' );
	} else {
		update_post_meta( $menu_item_db_id, '_crumbs_menu_icon', $icon );
	}
}
add_action( 'wp_update_nav_menu_item', 'crumbs_save_nav_menu_item_icon', 10, 2 );

/**
 * Enqueue the icon picker assets on the nav menus screen only.
 */
function crumbs_menu_icon_picker_enqueue( $hook ): void {
	if ( 'nav-menus.php' !== $hook ) {
		return;
	}

	$fontawesome = crumbs_fontawesome_source();
	wp_enqueue_style(
		'crumbs-fontawesome',
		$fontawesome['url'],
		array(),
		$fontawesome['version']
	);

	$css_rel = 'assets/css/menu-icon-picker.css';
	$js_rel  = 'assets/js/menu-icon-picker.js';

	wp_enqueue_style(
		'crumbs-menu-icon-picker',
		get_theme_file_uri( $css_rel ),
		array( 'crumbs-fontawesome' ),
		crumbs_asset_version( $css_rel )
	);

	wp_enqueue_script(
		'crumbs-menu-icon-picker',
		get_theme_file_uri( $js_rel ),
		array( 'jquery' ),
		crumbs_asset_version( $js_rel ),
		true
	);

	wp_localize_script(
		'crumbs-menu-icon-picker',
		'crumbsMenuIconPicker',
		array(
			'i18n' => array(
				'noResults' => esc_html__( 'No icons found.', 'crumbs' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'crumbs_menu_icon_picker_enqueue' );

/**
 * Render the icon picker modal in the nav menus admin footer.
 */
function crumbs_menu_icon_picker_modal(): void {
	?>
	<div id="crumbs-icon-picker-modal" class="crumbs-icon-picker-modal-overlay" style="display:none;">
		<div class="crumbs-icon-picker-modal-box">
			<div class="crumbs-icon-picker-modal-header">
				<h3><?php esc_html_e( 'Select Icon', 'crumbs' ); ?></h3>
				<button type="button" class="crumbs-icon-picker-modal-close" aria-label="<?php esc_attr_e( 'Close', 'crumbs' ); ?>">&times;</button>
			</div>
			<div class="crumbs-icon-picker-modal-search">
				<input type="text" id="crumbs-icon-search-input" placeholder="<?php esc_attr_e( 'Search icons... (e.g. home, user, cart)', 'crumbs' ); ?>">
			</div>
			<div class="crumbs-icon-picker-modal-body">
				<div id="crumbs-icon-grid" class="crumbs-icon-picker-grid"></div>
			</div>
		</div>
	</div>
	<?php
}
add_action( 'admin_footer-nav-menus.php', 'crumbs_menu_icon_picker_modal' );
