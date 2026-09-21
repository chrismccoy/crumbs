<?php
/**
 * Bottom of post tag pills.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tags = $args['tags'] ?? ( $tags ?? array() );

if ( empty( $tags ) ) {
	return;
}
?>
<div class="max-w-3xl mx-auto px-1 mt-12 flex flex-wrap gap-2">
	<?php foreach ( $tags as $tag ) : ?>
		<a href="<?php echo esc_url( get_tag_link( $tag->term_id ) ); ?>" class="crumbs-pill">
			<i class="fa-solid fa-hashtag text-[9px]" aria-hidden="true"></i>
			<?php echo esc_html( $tag->name ); ?>
		</a>
	<?php endforeach; ?>
</div>
