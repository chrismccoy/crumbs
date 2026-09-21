<?php
/**
 * Sidebar Categories widget.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Crumbs_Widget_Categories extends Crumbs_Widget_Base {

	public function __construct() {
		parent::__construct(
			'crumbs_categories',
			esc_html__( 'Crumbs: Categories', 'crumbs' ),
			array( 'description' => esc_html__( 'Top categories by post count, with FA icons and counts.', 'crumbs' ) )
		);
	}

	protected function default_title(): string {
		return esc_html__( 'Categories', 'crumbs' );
	}

	protected function cache_group(): string {
		return 'widgets_terms';
	}

	protected function render_body( array $instance ): void {
		$default_max = (int) apply_filters( 'crumbs_widget_categories_default_max', 24 );
		$max         = ! empty( $instance['max_categories'] ) ? (int) $instance['max_categories'] : $default_max;

		$rows = $this->remember(
			'crumbs_widget_categories_rows_' . $max,
			static function () use ( $max ) {
				$cats = get_categories(
					array(
						'orderby'    => 'count',
						'order'      => 'DESC',
						'hide_empty' => true,
						'number'     => $max,
					)
				);

				$rows = array();
				foreach ( (array) $cats as $cat ) {
					$rows[] = array(
						'url'   => get_category_link( $cat->term_id ),
						'icon'  => crumbs_get_term_icon( $cat, 'fa-folder' ),
						'name'  => $cat->name,
						'count' => (int) $cat->count,
					);
				}
				return $rows;
			}
		);

		echo '<div class="space-y-0.5">';
		foreach ( (array) $rows as $row ) {
			crumbs_render_sidebar_row( (string) $row['url'], (string) $row['icon'], (string) $row['name'], (int) $row['count'] );
		}
		echo '</div>';
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title'          => sanitize_text_field( $new_instance['title'] ?? '' ),
			'max_categories' => max( 1, min( 100, (int) ( $new_instance['max_categories'] ?? (int) apply_filters( 'crumbs_widget_categories_default_max', 24 ) ) ) ),
		);
	}

	public function form( $instance ) {
		$this->field_text( 'title', esc_html__( 'Title:', 'crumbs' ), (string) ( $instance['title'] ?? esc_html__( 'Categories', 'crumbs' ) ) );
		$this->field_number( 'max_categories', esc_html__( 'Maximum categories:', 'crumbs' ), (int) ( $instance['max_categories'] ?? (int) apply_filters( 'crumbs_widget_categories_default_max', 24 ) ), 1, 100 );
	}
}
