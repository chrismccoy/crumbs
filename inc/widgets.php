<?php
/**
 * Widget loader.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CRUMBS_DIR . '/inc/widgets/base.php';
require_once CRUMBS_DIR . '/inc/widgets/cache.php';
require_once CRUMBS_DIR . '/inc/widgets/categories.php';
require_once CRUMBS_DIR . '/inc/widgets/archive-years.php';
require_once CRUMBS_DIR . '/inc/widgets/random-posts.php';
require_once CRUMBS_DIR . '/inc/widgets/tag-cloud.php';
require_once CRUMBS_DIR . '/inc/widgets/registration.php';
