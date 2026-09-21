<?php
/**
 * Sidebar Archive Years widget.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Crumbs_Widget_Archive_Years extends Crumbs_Widget_Base {

	public function __construct() {
		parent::__construct(
			'crumbs_archive_years',
			esc_html__( 'Crumbs: Archive Years', 'crumbs' ),
			array( 'description' => esc_html__( 'Yearly post archive list with counts and one FA icon for all rows.', 'crumbs' ) )
		);
	}

	protected function default_title(): string {
		return esc_html__( 'Archive', 'crumbs' );
	}

	protected function cache_group(): string {
		return 'widgets_years';
	}

	protected function render_body( array $instance ): void {
		$item_icon = crumbs_sanitize_fa_icon( (string) ( $instance['item_icon'] ?? 'fa-calendar' ) );
		if ( '' === $item_icon ) {
			$item_icon = 'fa-calendar';
		}

		$years = $this->remember(
			'crumbs_widget_archive_years_all',
			static function () {
				global $wpdb;
				return $wpdb->get_results(
					"SELECT YEAR(post_date) AS year, COUNT(ID) AS posts
					 FROM {$wpdb->posts}
					 WHERE post_status = 'publish' AND post_type = 'post'
					 GROUP BY year
					 ORDER BY year DESC"
				);
			},
			DAY_IN_SECONDS
		);

		echo '<div class="space-y-0.5">';
		foreach ( (array) $years as $row ) {
			crumbs_render_sidebar_row(
				get_year_link( (int) $row->year ),
				$item_icon,
				(string) $row->year,
				(int) $row->posts
			);
		}
		echo '</div>';
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title'     => sanitize_text_field( $new_instance['title'] ?? '' ),
			'item_icon' => crumbs_sanitize_fa_icon( (string) ( $new_instance['item_icon'] ?? '' ) ),
		);
	}

	public function form( $instance ) {
		$this->field_text( 'title', esc_html__( 'Title:', 'crumbs' ), (string) ( $instance['title'] ?? esc_html__( 'Archive', 'crumbs' ) ) );
		$item_icon = (string) ( $instance['item_icon'] ?? 'fa-calendar' );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'item_icon' ) ); ?>">
				<?php esc_html_e( 'Font Awesome icon for each row (e.g. fa-calendar):', 'crumbs' ); ?>
			</label>
			<input class="widefat code" type="text"
				id="<?php echo esc_attr( $this->get_field_id( 'item_icon' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'item_icon' ) ); ?>"
				value="<?php echo esc_attr( $item_icon ); ?>"
				placeholder="fa-calendar" />
		</p>
		<?php
	}
}
