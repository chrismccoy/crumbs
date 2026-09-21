<?php
/**
 * Comments template
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( post_password_required() ) {
	return;
}

$comments_count = (int) get_comments_number();
?>

<section id="comments" class="mt-16">

	<div class="mb-5">
		<div class="text-[11px] uppercase tracking-[0.2em] text-[#9F9FA9]"><?php esc_html_e( 'Conversation', 'crumbs' ); ?></div>
		<h2 class="font-serif text-2xl font-bold mt-1 tracking-tight">
			<?php esc_html_e( 'Comments', 'crumbs' ); ?>
			<span class="text-[#9F9FA9] font-normal">· <?php echo esc_html( number_format_i18n( $comments_count ) ); ?></span>
		</h2>
	</div>

	<?php
	if ( comments_open() ) {
		$current_user = wp_get_current_user();

		if ( $current_user->exists() ) {
			?>
			<div class="mb-2 text-[12px] text-[#71717B]">
				<?php
				printf(
					esc_html__( 'Posting as %s', 'crumbs' ),
					'<span class="font-semibold text-[#1f1f1f]">' . esc_html( $current_user->display_name ) . '</span>'
				);
				?>
				· <a href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>" class="hover:text-[#1f1f1f]"><?php esc_html_e( 'Sign out', 'crumbs' ); ?></a>
			</div>
			<?php
		} else {
			?>
			<div class="mb-2 text-[12px] text-[#71717B]">
				<?php esc_html_e( 'Posting as guest ·', 'crumbs' ); ?>
				<a href="<?php echo esc_url( wp_login_url( get_permalink() ) ); ?>" class="font-semibold text-[#1f1f1f] hover:underline">
					<?php esc_html_e( 'Sign in', 'crumbs' ); ?>
				</a>
			</div>
			<?php
		}

		comment_form( crumbs_comment_form_args() );
	} else {
		?>
		<p class="rounded-2xl border border-[#EAEAEA] bg-white p-4 text-[13px] text-[#71717B]">
			<?php esc_html_e( 'Comments are closed.', 'crumbs' ); ?>
		</p>
		<?php
	}
	?>

	<?php if ( have_comments() ) : ?>
		<ol class="space-y-8 list-none p-0 mt-8">
			<?php
			wp_list_comments(
				array(
					'walker'    => new Crumbs_Comment_Walker(),
					'max_depth' => (int) apply_filters( 'crumbs_comment_max_depth', (int) get_option( 'thread_comments_depth', 5 ) ),
					'style'     => 'ol',
				)
			);
			?>
		</ol>

		<?php
		the_comments_pagination(
			array(
				'mid_size'  => 1,
				'prev_text' => esc_html__( '← Previous', 'crumbs' ),
				'next_text' => esc_html__( 'Next →', 'crumbs' ),
				'class'     => 'mt-8 flex justify-center gap-2 text-[12px]',
			)
		);
		?>
	<?php endif; ?>

</section>
