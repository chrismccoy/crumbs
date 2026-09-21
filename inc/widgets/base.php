<?php
/**
 * Shared base class for Crumbs sidebar widgets.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract base. Subclasses implement render_body() and supply default_title().
 */
abstract class Crumbs_Widget_Base extends WP_Widget {

	/**
	 * Default widget title when none is configured.
	 */
	abstract protected function default_title(): string;

	/**
	 * Render the widget body (everything between before_title/after_widget).
	 */
	abstract protected function render_body( array $instance ): void;

	/**
	 * Boilerplate WP_Widget entry point. Subclasses don't override this.
	 */
	public function widget( $args, $instance ) {
		$title = ! empty( $instance['title'] ) ? (string) $instance['title'] : $this->default_title();

		echo $args['before_widget'];
		if ( '' !== $title ) {
			echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $title ) ) . $args['after_title'];
		}

		$this->render_body( (array) $instance );

		echo $args['after_widget'];
	}

	/**
	 * Cache group this widget's payload is stamped against. Subclasses
	 * override so a post save doesn't invalidate unrelated widgets — see
	 * inc/widgets/cache.php.
	 */
	protected function cache_group(): string {
		return 'widgets';
	}

	/**
	 * Cache fetch, keyed against this widget's cache group stamp.
	 */
	protected function remember( string $key, callable $producer, int $ttl = HOUR_IN_SECONDS ) {
		return crumbs_cache_remember( $key, $this->cache_group(), $producer, $ttl );
	}

	/**
	 * Common form field: text input.
	 */
	protected function field_text( string $key, string $label, string $value ): void {
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
			<input class="widefat" type="text"
				id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>"
				value="<?php echo esc_attr( $value ); ?>" />
		</p>
		<?php
	}

	/**
	 * Common form field: number input.
	 */
	protected function field_number( string $key, string $label, int $value, int $min = 1, int $max = 100 ): void {
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $label ); ?></label>
			<input class="tiny-text" type="number"
				min="<?php echo (int) $min; ?>" max="<?php echo (int) $max; ?>" step="1"
				id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
				name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>"
				value="<?php echo esc_attr( (string) $value ); ?>" />
		</p>
		<?php
	}
}

/**
 * Render a sidebar list row used by the Categories and Archive Years widgets.
 */
function crumbs_render_sidebar_row( string $href, string $icon_class, string $label, int $count ): void {
	printf(
		'<a href="%s" class="sb-cat-row"><i class="fa-solid %s sb-cat-icon" aria-hidden="true"></i><span class="flex-1 truncate">%s</span><span class="text-[11px] text-[#9F9FA9]">%s</span></a>',
		esc_url( $href ),
		esc_attr( $icon_class ),
		esc_html( $label ),
		esc_html( number_format_i18n( $count ) )
	);
}
