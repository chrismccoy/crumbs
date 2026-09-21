<?php
/**
 * Template tags: breadcrumb, reading time, last-updated, share buttons, byline.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve the per-post metadata shared by single.php and the card partial.
 */
function crumbs_post_card_meta( $post = 0 ): array {
	$post_id = crumbs_resolve_post_id( $post );

	$cats      = (array) get_the_category( $post_id );
	$first_cat = ! empty( $cats ) ? $cats[0] : null;
	$cat_icon  = $first_cat ? crumbs_get_term_icon( $first_cat, 'fa-folder' ) : 'fa-folder';

	$tags = get_the_tags( $post_id );
	if ( ! is_array( $tags ) ) {
		$tags = array();
	}

	return array(
		'cats'      => $cats,
		'first_cat' => $first_cat,
		'cat_icon'  => $cat_icon,
		'tags'      => $tags,
	);
}

/**
 * External-link rel value. Emits the noopener+noreferrer pair when a link
 * opens in a new tab; otherwise returns ''.
 */
function crumbs_external_link_rel( string $target ): string {
	return '_blank' === $target ? 'noopener noreferrer' : '';
}

/**
 * Render the primary nav menu (desktop or mobile variant).
 */
function crumbs_render_primary_nav( string $variant = 'desktop' ): void {
	$is_mobile = 'mobile' === $variant;

	$args = array(
		'theme_location'  => 'primary',
		'container'       => 'nav',
		'container_class' => $is_mobile ? 'header-nav-mobile flex flex-col gap-1' : 'header-nav flex items-center gap-1',
		'menu_class'      => $is_mobile ? 'flex flex-col gap-1 list-none p-0 m-0' : 'flex items-center gap-1 list-none p-0 m-0',
		'depth'           => 1,
		'walker'          => new Crumbs_Walker_Nav_Menu(),
		'link_class'      => $is_mobile
			? 'font-geist inline-flex h-9 items-center gap-2 rounded-[10px] px-3 text-[13px] font-semibold text-[#464646] hover:bg-[#f5f6f8]'
			: 'font-geist inline-flex h-8 items-center gap-1.5 rounded-[10px] px-3 text-[12px] font-semibold tracking-[-0.12px] text-[#464646] transition-colors bg-[#F5F6F8] hover:bg-[#e5e6eb]',
		'fallback_cb'     => 'crumbs_render_nav_fallback',
	);

	crumbs_nav_menu( apply_filters( 'crumbs_primary_nav_args', $args, $variant ) );
}

/**
 * Word count for a post. Cached on save_post
 */
function crumbs_word_count( $post = 0 ): int {
	$post_id = crumbs_resolve_post_id( $post );
	if ( $post_id <= 0 ) {
		return 0;
	}

	$cached = get_post_meta( $post_id, '_crumbs_word_count', true );
	if ( '' !== $cached && null !== $cached ) {
		return (int) $cached;
	}

	$cache_key = 'crumbs_word_count_' . $post_id;
	$fallback  = crumbs_cache_get( $cache_key, 'crumbs' );
	if ( false !== $fallback ) {
		return (int) $fallback;
	}

	$count = crumbs_compute_word_count( $post_id );
	crumbs_cache_set( $cache_key, $count, 'crumbs', DAY_IN_SECONDS );

	return $count;
}

/**
 * Compute word count by stripping tags + shortcodes from post_content.
 */
function crumbs_compute_word_count( int $post_id ): int {
	$content = (string) get_post_field( 'post_content', $post_id );
	$content = wp_strip_all_tags( strip_shortcodes( $content ) );
	$words   = preg_split( '/\s+/u', trim( $content ) );
	return is_array( $words ) ? count( array_filter( $words ) ) : 0;
}

/**
 * Reading time in minutes for a post.
 */
function crumbs_reading_time( $post = 0 ): int {
	$count   = crumbs_word_count( $post );
	$wpm     = max( 1, (int) apply_filters( 'crumbs_reading_wpm', 200 ) );
	$minutes = (int) ceil( $count / $wpm );
	return max( 1, $minutes );
}

/**
 * Render "X min read" pill.
 */
function crumbs_the_reading_time( $post = 0 ): void {
	$minutes = crumbs_reading_time( $post );
	printf(
		esc_html( _n( '%d min read', '%d min read', $minutes, 'crumbs' ) ),
		(int) $minutes
	);
}

/**
 * Render "Last updated" date if the post was modified > 1h after publication.
 */
function crumbs_last_updated( $post = 0 ): void {
	$post_id = crumbs_resolve_post_id( $post );
	$pub     = (int) get_post_time( 'U', true, $post_id );
	$mod = (int) get_post_modified_time( 'U', true, $post_id );
	if ( ( $mod - $pub ) < HOUR_IN_SECONDS ) {
		return;
	}
	?>
	<span class="inline-flex items-center gap-1.5">
		<i class="fa-regular fa-clock" aria-hidden="true"></i>
		<?php esc_html_e( 'Last updated', 'crumbs' ); ?>
		<time datetime="<?php echo esc_attr( get_the_modified_date( 'c', $post_id ) ); ?>" class="font-medium text-[#1f1f1f]">
			<?php echo esc_html( get_the_modified_date( '', $post_id ) ); ?>
		</time>
	</span>
	<?php
}

/**
 * Share buttons: X/Twitter intent + copy-link.
 */
function crumbs_share_buttons(): void {
	$url   = get_permalink();
	$title = get_the_title();

	$twitter_url = 'https://x.com/intent/post?' . http_build_query(
		array(
			'url'  => $url,
			'text' => $title,
		)
	);
	?>
	<div class="flex items-center gap-1.5 text-[11px] text-[#71717B]">
		<span class="hidden sm:block"><?php esc_html_e( 'Share', 'crumbs' ); ?></span>
		<a
			href="<?php echo esc_url( $twitter_url ); ?>"
			target="_blank"
			rel="<?php echo esc_attr( crumbs_external_link_rel( '_blank' ) ); ?>"
			class="reaction-btn inline-flex items-center justify-center h-8 w-8 rounded-[10px] border border-[#EAEAEA] text-[#464646]"
			aria-label="<?php esc_attr_e( 'Share on X / Twitter', 'crumbs' ); ?>"
		>
			<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
		</a>
		<button
			type="button"
			class="reaction-btn inline-flex items-center justify-center h-8 w-8 rounded-[10px] border border-[#EAEAEA] text-[#464646]"
			data-crumbs-copy-link="<?php echo esc_attr( $url ); ?>"
			aria-label="<?php esc_attr_e( 'Copy link', 'crumbs' ); ?>"
		>
			<svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round">
				<path d="M6.5 9.5a3 3 0 0 0 4.24 0L13 7.24a3 3 0 0 0-4.24-4.24L8 3.76"/>
				<path d="M9.5 6.5a3 3 0 0 0-4.24 0L3 8.76a3 3 0 0 0 4.24 4.24L8 12.24"/>
			</svg>
		</button>
	</div>
	<?php
}
