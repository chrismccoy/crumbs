<?php
/**
 * Category / tag "Font Awesome icon" admin field + saver.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the icon field on the Add Term screen.
 */
function crumbs_term_icon_field_add(): void {
	?>
	<div class="form-field term-crumbs-icon-wrap">
		<label for="crumbs-icon">
			<?php esc_html_e( 'Font Awesome icon', 'crumbs' ); ?>
		</label>
		<input type="text" id="crumbs-icon" name="crumbs_icon" value="" placeholder="fa-folder" />
		<p class="description">
			<?php esc_html_e( 'Use a Font Awesome class like fa-pen-ruler. Leave blank for default.', 'crumbs' ); ?>
		</p>
	</div>
	<?php
}

/**
 * Render the icon field on the Edit Term screen.
 */
function crumbs_term_icon_field_edit( $term ): void {
	$icon = (string) get_term_meta( $term->term_id, 'crumbs_icon', true );
	?>
	<tr class="form-field term-crumbs-icon-wrap">
		<th scope="row"><label for="crumbs-icon"><?php esc_html_e( 'Font Awesome icon', 'crumbs' ); ?></label></th>
		<td>
			<input type="text" id="crumbs-icon" name="crumbs_icon" value="<?php echo esc_attr( $icon ); ?>" placeholder="fa-folder" />
			<p class="description">
				<?php esc_html_e( 'Use a Font Awesome class like fa-pen-ruler. Leave blank for default.', 'crumbs' ); ?>
			</p>
		</td>
	</tr>
	<?php
}

/**
 * Save the icon term meta.
 */
function crumbs_save_term_icon( $term_id ): void {
	if ( ! isset( $_POST['crumbs_icon'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_categories' ) ) {
		return;
	}

	$action      = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( (string) $_POST['action'] ) ) : '';
	$nonce_valid = false;

	if ( 'editedtag' === $action ) {
		$nonce_valid = (bool) check_admin_referer( 'update-tag_' . (int) $term_id );
	} elseif ( 'add-tag' === $action ) {
		$nonce_valid = (bool) check_admin_referer( 'add-tag', '_wpnonce_add-tag' );
	}

	if ( ! $nonce_valid ) {
		return;
	}

	$raw  = wp_unslash( (string) $_POST['crumbs_icon'] );
	$icon = crumbs_sanitize_fa_icon( $raw );

	if ( '' === $icon ) {
		delete_term_meta( $term_id, 'crumbs_icon' );
	} else {
		update_term_meta( $term_id, 'crumbs_icon', $icon );
	}
}

foreach ( array( 'category', 'post_tag' ) as $tax ) {
	add_action( "{$tax}_add_form_fields", 'crumbs_term_icon_field_add' );
	add_action( "{$tax}_edit_form_fields", 'crumbs_term_icon_field_edit' );
	add_action( "created_{$tax}", 'crumbs_save_term_icon' );
	add_action( "edited_{$tax}", 'crumbs_save_term_icon' );
}
