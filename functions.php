<?php
/**
 * Crumbs theme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CRUMBS_VERSION', '1.0.0' );
define( 'CRUMBS_DIR', get_template_directory() );
define( 'CRUMBS_URI', get_template_directory_uri() );

require_once CRUMBS_DIR . '/inc/setup.php';
require_once CRUMBS_DIR . '/inc/disable-updates.php';
require_once CRUMBS_DIR . '/inc/enqueue.php';
require_once CRUMBS_DIR . '/inc/customizer.php';
require_once CRUMBS_DIR . '/inc/helpers.php';
require_once CRUMBS_DIR . '/inc/breadcrumb.php';
require_once CRUMBS_DIR . '/inc/pagination.php';
require_once CRUMBS_DIR . '/inc/template-tags.php';
require_once CRUMBS_DIR . '/inc/comment-walker.php';
require_once CRUMBS_DIR . '/inc/nav-walker.php';
require_once CRUMBS_DIR . '/inc/term-meta.php';
require_once CRUMBS_DIR . '/inc/widgets.php';
require_once CRUMBS_DIR . '/inc/related-posts.php';
require_once CRUMBS_DIR . '/inc/schema.php';
require_once CRUMBS_DIR . '/inc/backfill.php';
require_once CRUMBS_DIR . '/inc/rest.php';
require_once CRUMBS_DIR . '/inc/comment-form.php';
require_once CRUMBS_DIR . '/inc/ajax-comments.php';
require_once CRUMBS_DIR . '/inc/likes.php';
require_once CRUMBS_DIR . '/inc/views.php';
require_once CRUMBS_DIR . '/inc/search-rewrite.php';
require_once CRUMBS_DIR . '/inc/activation.php';
require_once CRUMBS_DIR . '/inc/gallery.php';
require_once CRUMBS_DIR . '/inc/shortcodes.php';
