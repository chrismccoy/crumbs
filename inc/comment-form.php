<?php
/**
 * Comment form configuration.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the configured args array for comment_form().
 */
function crumbs_comment_form_args(): array {
	return apply_filters(
		'crumbs_comment_form_args',
		array(
			'logged_in_as'         => '',
			'title_reply'          => '',
			'title_reply_before'   => '',
			'title_reply_after'    => '',
			'comment_notes_before' => '',
			'comment_notes_after'  => '',
			'class_form'           => 'crumbs-comment-form mb-10 rounded-2xl border border-[#EAEAEA] bg-white p-3 sm:p-4',
			'class_submit'         => 'inline-flex items-center h-8 rounded-[10px] bg-[#1f1f1f] text-white px-4 text-[12px] font-semibold hover:bg-[#2f2f2f]',
			'label_submit'         => esc_html__( 'Post comment', 'crumbs' ),
			'comment_field'        => crumbs_comment_field_textarea(),
			'fields'               => crumbs_comment_form_fields(),
			'submit_field'         => '<div class="mt-2 flex flex-wrap items-center justify-between gap-3">%2$s %1$s</div>',
		)
	);
}

/**
 * Render the main <textarea> field for the comment body.
 */
function crumbs_comment_field_textarea(): string {
	return sprintf(
		'<label class="block"><span class="sr-only">%s</span><textarea name="comment" rows="3" required placeholder="%s" class="w-full resize-none rounded-xl border border-[#EAEAEA] bg-[#FAFAFA] px-3 py-2.5 text-[14px] leading-relaxed text-[#1f1f1f] placeholder:text-[#9F9FA9] focus:outline-none focus:bg-white focus:border-[#1f1f1f] transition-colors"></textarea></label>',
		esc_html__( 'Comment', 'crumbs' ),
		esc_attr__( 'Add to the conversation. Be kind. Be specific.', 'crumbs' )
	);
}

/**
 * Render the per-field array passed to comment_form( 'fields' ).
 */
function crumbs_comment_form_fields(): array {
	return array(
		'author'  => crumbs_comment_text_field( 'author', esc_html__( 'Name', 'crumbs' ), esc_attr__( 'Name *', 'crumbs' ), 'name', true ),
		'email'   => crumbs_comment_text_field( 'email', esc_html__( 'Email', 'crumbs' ), esc_attr__( 'Email * (not published)', 'crumbs' ), 'email', true, 'email' ),
		'url'     => crumbs_comment_text_field( 'url', esc_html__( 'Website', 'crumbs' ), esc_attr__( 'Website (optional)', 'crumbs' ), 'url', false, 'url', 'block mt-2' ),
		'cookies' => sprintf(
			'<label class="flex items-center gap-2 text-[12px] text-[#71717B] cursor-pointer select-none"><input type="checkbox" name="wp-comment-cookies-consent" value="yes" class="h-3.5 w-3.5 rounded border-[#D4D4D8] text-[#1f1f1f] focus:ring-0" /><span>%s</span></label>',
			esc_html__( 'Save my name, email, and website for next time.', 'crumbs' )
		),
	);
}

/**
 * Compose a single text-input field.
 */
function crumbs_comment_text_field(
	string $name,
	string $sr_label,
	string $placeholder,
	string $autocomplete,
	bool $required = false,
	string $type = 'text',
	string $wrap_class = 'block'
): string {
	return sprintf(
		'<label class="%s"><span class="sr-only">%s</span><input type="%s" name="%s" %s autocomplete="%s" placeholder="%s" class="w-full rounded-xl border border-[#EAEAEA] bg-[#FAFAFA] px-3 py-2 text-[13px] text-[#1f1f1f] placeholder:text-[#9F9FA9] focus:outline-none focus:bg-white focus:border-[#1f1f1f] transition-colors" /></label>',
		esc_attr( $wrap_class ),
		esc_html( $sr_label ),
		esc_attr( $type ),
		esc_attr( $name ),
		$required ? 'required' : '',
		esc_attr( $autocomplete ),
		esc_attr( $placeholder )
	);
}
