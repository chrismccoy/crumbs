<?php
/**
 * Sidebar Tag Cloud widget.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Crumbs_Widget_Tag_Cloud extends Crumbs_Widget_Base {

	public function __construct() {
		parent::__construct(
			'crumbs_tag_cloud',
			esc_html__( 'Crumbs: Tag Cloud', 'crumbs' ),
			array( 'description' => esc_html__( 'Top tags by post count, with fa-hashtag icon and counts.', 'crumbs' ) )
		);
	}

	protected function default_title(): string {
		return esc_html__( 'Tags', 'crumbs' );
	}

	protected function cache_group(): string {
		return 'widgets_terms';
	}

	protected function render_body( array $instance ): void {
		$max_tags = max( 1, min( 100, (int) ( $instance['max_tags'] ?? (int) apply_filters( 'crumbs_widget_tag_cloud_default_max', 30 ) ) ) );

		$rows = $this->remember(
			'crumbs_widget_tag_cloud_rows_' . $max_tags,
			static function () use ( $max_tags ) {
				$tags = get_tags(
					array(
						'orderby'    => 'count',
						'order'      => 'DESC',
						'hide_empty' => true,
						'number'     => $max_tags,
					)
				);

				$rows = array();
				foreach ( (array) $tags as $tag ) {
					$rows[] = array(
						'url'   => get_tag_link( $tag->term_id ),
						'name'  => $tag->name,
						'count' => (int) $tag->count,
					);
				}
				return $rows;
			}
		);

		echo '<div class="flex flex-wrap gap-1.5 px-2">';
		foreach ( (array) $rows as $row ) {
			printf(
				'<a href="%s" class="inline-flex items-center gap-1 h-7 rounded-full bg-[#f5f6f8] px-2.5 text-[11px] font-medium text-[#464646] hover:bg-gray-200"><i class="fa-solid fa-hashtag text-[9px]" aria-hidden="true"></i><span>%s</span><span class="text-[#9F9FA9]">%s</span></a>',
				esc_url( (string) $row['url'] ),
				esc_html( (string) $row['name'] ),
				esc_html( number_format_i18n( (int) $row['count'] ) )
			);
		}
		echo '</div>';
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title'    => sanitize_text_field( $new_instance['title'] ?? '' ),
			'max_tags' => max( 1, min( 100, (int) ( $new_instance['max_tags'] ?? 30 ) ) ),
		);
	}

	public function form( $instance ) {
		$this->field_text( 'title', esc_html__( 'Title:', 'crumbs' ), (string) ( $instance['title'] ?? esc_html__( 'Tags', 'crumbs' ) ) );
		$this->field_number( 'max_tags', esc_html__( 'Maximum tags:', 'crumbs' ), (int) ( $instance['max_tags'] ?? (int) apply_filters( 'crumbs_widget_tag_cloud_default_max', 30 ) ), 1, 100 );
	}
}
