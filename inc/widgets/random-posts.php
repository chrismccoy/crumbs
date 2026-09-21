<?php
/**
 * Sidebar Random Posts widget. Cached 10 minutes.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Crumbs_Widget_Random_Posts extends Crumbs_Widget_Base {

	public function __construct() {
		parent::__construct(
			'crumbs_random_posts',
			esc_html__( 'Crumbs: Random Posts', 'crumbs' ),
			array( 'description' => esc_html__( 'Randomly selected posts. Cached 10 minutes.', 'crumbs' ) )
		);
	}

	protected function default_title(): string {
		return esc_html__( 'Random Posts', 'crumbs' );
	}

	protected function cache_group(): string {
		return 'widgets_posts';
	}

	protected function render_body( array $instance ): void {
		$count          = max( 1, min( 20, (int) ( $instance['count'] ?? (int) apply_filters( 'crumbs_widget_random_posts_default_count', 5 ) ) ) );
		$show_thumbnail = ! empty( $instance['show_thumbnail'] );

		$key_prefix = 'crumbs_widget_random_posts_' . $count . ( $show_thumbnail ? '_thumb' : '' );

		$post_ids = $this->remember(
			$key_prefix,
			static function () use ( $count ) {
				$pool_size = (int) apply_filters( 'crumbs_widget_random_posts_pool', max( $count * 10, 30 ) );
				$q         = new WP_Query(
					array(
						'orderby'             => 'date',
						'order'               => 'DESC',
						'posts_per_page'      => $pool_size,
						'no_found_rows'       => true,
						'ignore_sticky_posts' => true,
						'post_status'         => 'publish',
						'fields'              => 'ids',
					)
				);
				$pool = array_map( 'intval', (array) $q->posts );
				if ( empty( $pool ) ) {
					return array();
				}
				shuffle( $pool );
				return array_slice( $pool, 0, $count );
			},
			10 * MINUTE_IN_SECONDS
		);

		crumbs_prime_posts( (array) $post_ids );

		echo '<div class="space-y-3">';
		foreach ( (array) $post_ids as $pid ) {
			$this->render_row( (int) $pid, $show_thumbnail );
		}
		echo '</div>';
	}

	private function render_row( int $post_id, bool $show_thumbnail ): void {
		$permalink = get_permalink( $post_id );
		$title     = get_the_title( $post_id );
		$date      = get_the_date( '', $post_id );

		echo '<a href="' . esc_url( $permalink ) . '" class="flex items-start gap-2.5 px-2 py-1 rounded-lg hover:bg-gray-50">';

		if ( $show_thumbnail ) {
			echo '<span class="block h-10 w-14 shrink-0 overflow-hidden rounded-md bg-[#f5f6f8]">';
			if ( has_post_thumbnail( $post_id ) ) {
				echo get_the_post_thumbnail(
					$post_id,
					'crumbs-thumb',
					array(
						'class'   => 'h-full w-full object-cover',
						'loading' => 'lazy',
					)
				);
			} else {
				printf(
					'<span class="grid h-full w-full place-items-center bg-gradient-to-br from-indigo-300 via-fuchsia-200 to-amber-200 font-serif text-[12px] font-bold text-[#1f1f1f]/50">%s</span>',
					esc_html( mb_substr( $title, 0, 1 ) )
				);
			}
			echo '</span>';
		}

		echo '<span class="flex-1 min-w-0">';
		echo '<span class="block text-[13px] font-medium text-[#1f1f1f] line-clamp-2 leading-snug">' . esc_html( $title ) . '</span>';
		echo '<span class="block mt-0.5 text-[11px] text-[#9F9FA9]">' . esc_html( $date ) . '</span>';
		echo '</span>';

		echo '</a>';
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title'          => sanitize_text_field( $new_instance['title'] ?? '' ),
			'count'          => max( 1, min( 20, (int) ( $new_instance['count'] ?? 5 ) ) ),
			'show_thumbnail' => ! empty( $new_instance['show_thumbnail'] ) ? 1 : 0,
		);
	}

	public function form( $instance ) {
		$this->field_text( 'title', esc_html__( 'Title:', 'crumbs' ), (string) ( $instance['title'] ?? esc_html__( 'Random Posts', 'crumbs' ) ) );
		$this->field_number( 'count', esc_html__( 'How many:', 'crumbs' ), (int) ( $instance['count'] ?? (int) apply_filters( 'crumbs_widget_random_posts_default_count', 5 ) ), 1, 20 );
		$show_thumbnail = ! empty( $instance['show_thumbnail'] );
		?>
		<p>
			<input type="checkbox"
				id="<?php echo esc_attr( $this->get_field_id( 'show_thumbnail' ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( 'show_thumbnail' ) ); ?>"
				value="1" <?php checked( $show_thumbnail ); ?> />
			<label for="<?php echo esc_attr( $this->get_field_id( 'show_thumbnail' ) ); ?>">
				<?php esc_html_e( 'Show thumbnail', 'crumbs' ); ?>
			</label>
		</p>
		<?php
	}
}
