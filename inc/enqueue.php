<?php
/**
 * Enqueue stylesheets and scripts.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resource hints: preconnect to font/CDN hosts so the browser opens
 * TLS sockets in parallel with the HTML download.
 */
function crumbs_resource_hints( array $urls, string $relation_type ): array {
	if ( 'preconnect' !== $relation_type ) {
		return $urls;
	}

	$urls[] = array( 'href' => 'https://fonts.googleapis.com' );
	$urls[] = array(
		'href'        => 'https://fonts.gstatic.com',
		'crossorigin' => 'anonymous',
	);

	// Only worth a socket when something actually loads from cdnjs: Font
	// Awesome (unless self-hosted) or Prism on code posts.
	$fontawesome = crumbs_fontawesome_source();
	if ( empty( $fontawesome['local'] ) || crumbs_post_needs_prism() ) {
		$urls[] = array(
			'href'        => 'https://cdnjs.cloudflare.com',
			'crossorigin' => 'anonymous',
		);
	}

	return $urls;
}
add_filter( 'wp_resource_hints', 'crumbs_resource_hints', 10, 2 );

/**
 * True if the given content contains a Prism-targetable code sample.
 */
function crumbs_content_needs_prism( string $content, $post = null ): bool {
	if ( '' === $content ) {
		return (bool) apply_filters( 'crumbs_force_prism', false, $post );
	}
	if ( has_shortcode( $content, 'code_window' ) ) {
		return true;
	}
	if ( false !== strpos( $content, 'wp-block-code' ) ) {
		return true;
	}
	if ( preg_match( '/<pre[^>]*>\s*<code/i', $content ) ) {
		return true;
	}
	if ( preg_match( '/class=["\'][^"\']*language-[a-z0-9_-]+/i', $content ) ) {
		return true;
	}
	return (bool) apply_filters( 'crumbs_force_prism', false, $post );
}

/**
 * True if the current single post needs Prism.
 */
function crumbs_post_needs_prism(): bool {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_post();
	if ( ! $post ) {
		return false;
	}

	$flag = get_post_meta( $post->ID, '_crumbs_needs_prism', true );
	if ( '' !== $flag && null !== $flag ) {
		return (bool) apply_filters( 'crumbs_force_prism', (bool) (int) $flag, $post );
	}

	return crumbs_content_needs_prism( (string) $post->post_content, $post );
}

/**
 * Font Awesome stylesheet URL and version.
 */
function crumbs_fontawesome_source(): array {
	$local_rel = 'assets/vendor/fontawesome/css/all.min.css';

	if ( file_exists( get_theme_file_path( $local_rel ) ) ) {
		$source = array(
			'url'     => get_theme_file_uri( $local_rel ),
			'version' => crumbs_asset_version( $local_rel ),
			'local'   => true,
		);
	} else {
		$source = array(
			'url'     => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css',
			'version' => '6.5.2',
			'local'   => false,
		);
	}

	return (array) apply_filters( 'crumbs_fontawesome_source', $source );
}

/**
 * Handles loaded without blocking the first paint. See
 * crumbs_async_style_tag() for the rel=preload swap.
 *
 * @return string[]
 */
function crumbs_async_style_handles(): array {
	return (array) apply_filters(
		'crumbs_async_style_handles',
		array( 'crumbs-fontawesome', 'crumbs-prism', 'crumbs-prism-line-numbers' )
	);
}

/**
 * Turn the listed stylesheets into non-blocking loads.
 */
function crumbs_async_style_tag( string $html, string $handle ): string {
	if ( is_admin() || ! in_array( $handle, crumbs_async_style_handles(), true ) ) {
		return $html;
	}
	if ( false === strpos( $html, "rel='stylesheet'" ) && false === strpos( $html, 'rel="stylesheet"' ) ) {
		return $html;
	}

	$onload = "this.onload=null;this.rel='stylesheet'";

	$async = str_replace(
		array( "rel='stylesheet'", 'rel="stylesheet"' ),
		array(
			"rel='preload' as='style' data-crumbs-async='1' onload=\"" . $onload . '"',
			'rel="preload" as="style" data-crumbs-async="1" onload="' . esc_attr( $onload ) . '"',
		),
		$html
	);

	return $async . '<noscript>' . $html . '</noscript>' . "\n";
}
add_filter( 'style_loader_tag', 'crumbs_async_style_tag', 10, 2 );

/**
 * Enqueue frontend assets.
 */
function crumbs_enqueue_assets(): void {
	wp_enqueue_style(
		'crumbs-google-fonts',
		'https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&family=Fraunces:opsz,wght@9..144,400;9..144,600;9..144,700;9..144,900&display=swap',
		array(),
		null
	);

	$fontawesome = crumbs_fontawesome_source();
	wp_enqueue_style(
		'crumbs-fontawesome',
		$fontawesome['url'],
		array(),
		$fontawesome['version']
	);

	wp_enqueue_style(
		'crumbs-theme',
		get_theme_file_uri( 'assets/css/theme.css' ),
		array(),
		crumbs_asset_version( 'assets/css/theme.css' )
	);

	if ( crumbs_post_needs_prism() ) {
		wp_enqueue_style(
			'crumbs-prism',
			'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-tomorrow.min.css',
			array(),
			'1.29.0'
		);
		wp_enqueue_style(
			'crumbs-prism-line-numbers',
			'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-numbers/prism-line-numbers.min.css',
			array( 'crumbs-prism' ),
			'1.29.0'
		);

		wp_enqueue_script(
			'crumbs-prism',
			'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js',
			array(),
			'1.29.0',
			array( 'in_footer' => true, 'strategy' => 'defer' )
		);
		wp_enqueue_script(
			'crumbs-prism-autoloader',
			'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/autoloader/prism-autoloader.min.js',
			array( 'crumbs-prism' ),
			'1.29.0',
			array( 'in_footer' => true, 'strategy' => 'defer' )
		);
		wp_enqueue_script(
			'crumbs-prism-line-numbers',
			'https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/line-numbers/prism-line-numbers.min.js',
			array( 'crumbs-prism' ),
			'1.29.0',
			array( 'in_footer' => true, 'strategy' => 'defer' )
		);
	}

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}

	wp_enqueue_script(
		'crumbs-main',
		get_theme_file_uri( 'assets/js/crumbs.js' ),
		array(),
		crumbs_asset_version( 'assets/js/crumbs.js' ),
		array( 'in_footer' => true, 'strategy' => 'defer' )
	);

	$is_post = is_singular( 'post' );

	$config = array(
		'sessionUrl'         => esc_url_raw( crumbs_session_url() ),
		'sessionFallbackUrl' => esc_url_raw( rest_url( 'crumbs/v1/session' ) ),
		'likeUrl'            => esc_url_raw( rest_url( 'crumbs/v1/like' ) ),
		'commentUrl'         => esc_url_raw( rest_url( 'crumbs/v1/comment' ) ),
		'searchUrl'          => esc_url_raw( trailingslashit( home_url( '/search' ) ) ),
		'locale'             => str_replace( '_', '-', get_bloginfo( 'language' ) ),
		'i18n'               => array(
			'copied'      => esc_html__( 'Copied!', 'crumbs' ),
			'copyFailed'  => esc_html__( 'Copy failed', 'crumbs' ),
			'liked'       => esc_html__( 'Liked', 'crumbs' ),
			'unliked'     => esc_html__( 'Like', 'crumbs' ),
			'sending'     => esc_html__( 'Sending…', 'crumbs' ),
			'commentSent' => esc_html__( 'Comment posted — awaiting moderation.', 'crumbs' ),
			'commentErr'  => esc_html__( 'Could not post comment. Please try again.', 'crumbs' ),
		),
	);

	if ( $is_post ) {
		$config['isPost']  = true;
		$config['postId']  = (int) get_queried_object_id();
		$config['viewUrl'] = esc_url_raw( rest_url( 'crumbs/v1/view' ) );
	}

	wp_localize_script( 'crumbs-main', 'CrumbsConfig', $config );
}
add_action( 'wp_enqueue_scripts', 'crumbs_enqueue_assets' );
