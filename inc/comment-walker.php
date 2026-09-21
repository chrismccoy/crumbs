<?php
/**
 * Custom comment walker
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Threaded comment walker with avatar, author badges, reply link.
 */
class Crumbs_Comment_Walker extends Walker_Comment {

	/**
	 * Starting element output.
	 */
	public function start_el( &$output, $comment, $depth = 0, $args = array(), $id = 0 ) {
		$depth++;
		$GLOBALS['comment_depth'] = $depth;
		$GLOBALS['comment']       = $comment;

		ob_start();
		$this->html5_comment( $comment, $depth, $args );
		$output .= ob_get_clean();
	}

	/**
	 * Render an HTML5 comment.
	 */
	protected function html5_comment( $comment, $depth, $args ): void {
		$is_author     = (int) $comment->user_id === (int) get_post_field( 'post_author', $comment->comment_post_ID );
		$avatar_px     = $depth > 1 ? 32 : 36;
		$avatar_sizing = $depth > 1 ? 'h-8 w-8' : 'h-9 w-9';
		?>
		<li id="comment-<?php comment_ID(); ?>" <?php comment_class( 'crumbs-comment list-none' ); ?>>
			<article class="flex gap-3">
				<div class="<?php echo esc_attr( $avatar_sizing ); ?> rounded-full overflow-hidden bg-[#f5f6f8] shrink-0">
					<?php
					echo get_avatar(
						$comment,
						$avatar_px,
						'',
						'',
						array(
							'class'   => 'h-full w-full object-cover',
							'loading' => 'lazy',
						)
					);
					?>
				</div>
				<div class="flex-1 min-w-0">
					<header class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
						<span class="font-semibold text-[14px]">
							<?php echo esc_html( get_comment_author( $comment ) ); ?>
						</span>
						<?php if ( $is_author ) : ?>
							<span class="inline-flex items-center h-5 rounded-full bg-[#1f1f1f] text-white px-2 text-[10px] font-semibold">
								<?php esc_html_e( 'Author', 'crumbs' ); ?>
							</span>
						<?php endif; ?>
						<span class="text-[#D4D4D8]">·</span>
						<time datetime="<?php echo esc_attr( get_comment_time( 'c' ) ); ?>" class="text-[12px] text-[#71717B]">
							<?php
							printf(
								esc_html__( '%s ago', 'crumbs' ),
								esc_html( human_time_diff( (int) get_comment_time( 'U', true ), time() ) )
							);
							?>
						</time>
					</header>

					<?php if ( '0' === $comment->comment_approved ) : ?>
						<p class="mt-1 text-[12px] italic text-[#71717B]">
							<?php esc_html_e( 'Your comment is awaiting moderation.', 'crumbs' ); ?>
						</p>
					<?php endif; ?>

					<div class="mt-1 text-[14.5px] leading-relaxed text-[#2a2a2a]">
						<?php comment_text(); ?>
					</div>

					<footer class="mt-2 flex items-center gap-1 text-[#71717B]">
						<?php
						comment_reply_link(
							array_merge(
								$args,
								array(
									'add_below'  => 'comment',
									'depth'      => $depth,
									'max_depth'  => $args['max_depth'],
									'before'     => '',
									'after'      => '',
									'reply_text' => '<svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M9 4l-5 4 5 4M4 8h8"/></svg><span>' . esc_html__( 'Reply', 'crumbs' ) . '</span>',
								)
							)
						);

						$edit_url = get_edit_comment_link( $comment );
						if ( $edit_url && current_user_can( 'edit_comment', $comment->comment_ID ) ) {
							printf(
								'<a href="%s" class="no-underline inline-flex items-center h-7 rounded-md px-2 text-[12px] font-medium text-[#71717B] hover:text-[#1f1f1f] hover:bg-gray-100">%s</a>',
								esc_url( $edit_url ),
								esc_html__( 'Edit', 'crumbs' )
							);
						}
						?>
					</footer>
				</div>
			</article>
		<?php
	}

	/**
	 * Start the children level: nested <ol> with border-left indent.
	 */
	public function start_lvl( &$output, $depth = 0, $args = array() ) {
		$output .= '<ol class="children list-none p-0 m-0 ml-12 pl-4 border-l-2 border-[#EAEAEA] space-y-5 mt-5">';
	}

	/**
	 * Close the children level.
	 */
	public function end_lvl( &$output, $depth = 0, $args = array() ) {
		$output .= '</ol>';
	}

	/**
	 * End the current comment element.
	 */
	public function end_el( &$output, $comment, $depth = 0, $args = array() ) {
		$output .= '</li>';
	}
}

/**
 * Inject Tailwind utilities into the reply-link anchor that core renders.
 */
function crumbs_style_comment_reply_link( string $link ): string {
	$utilities = 'comment-reply-link no-underline inline-flex items-center gap-1 h-7 rounded-md px-2 text-[12px] font-medium text-[#71717B] hover:text-[#1f1f1f] hover:bg-gray-100';

	return preg_replace(
		"/class=(['\"])comment-reply-link\\1/",
		'class="' . esc_attr( $utilities ) . '"',
		$link,
		1
	);
}
add_filter( 'comment_reply_link', 'crumbs_style_comment_reply_link', 10, 1 );
