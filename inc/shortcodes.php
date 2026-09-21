<?php
/**
 * Custom shortcodes.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render a macOS-style code window.
 *
 * Usage:
 *   [code_window lang="js" title="routine.js" status_lang="JavaScript" icon="fa-js" meta="UTF-8 · LF · 7 lines"]
 *   while (alive) {
 *     brief = today.prompt();
 *     ship(brief);
 *   }
 *   [/code_window]
 *
 * Attributes:
 *   lang          Prism language slug (js, php, css, bash, json, html, tsx, python, go, rust, sql, …). Default "" → no highlighting.
 *   title         Filename / label shown in header (e.g. "routine.js"). Default "".
 *   header        "true"|"false". Show traffic-lights + title + copy button. Default "true".
 *   copy          "true"|"false". Show copy-to-clipboard button. Default "true".
 *   line_numbers  "true"|"false". Add Prism line-numbers class. Default "false".
 *   status        "true"|"false". Show bottom status bar. Default "false".
 *   status_lang   Status bar language label (e.g. "JavaScript"). Default "".
 *   icon          Status bar FA brand icon (e.g. "fa-js"). Default "".
 *   meta          Status bar meta text. Items separated by "·". Default "".
 */
function crumbs_shortcode_code_window( $atts, $content = null ): string {
	$atts = shortcode_atts(
		array(
			'lang'         => '',
			'title'        => '',
			'header'       => 'true',
			'copy'         => 'true',
			'line_numbers' => 'false',
			'status'       => 'false',
			'status_lang'  => '',
			'icon'         => '',
			'meta'         => '',
		),
		$atts,
		'code_window'
	);

	$show_header  = filter_var( $atts['header'], FILTER_VALIDATE_BOOLEAN );
	$show_copy    = filter_var( $atts['copy'], FILTER_VALIDATE_BOOLEAN );
	$line_numbers = filter_var( $atts['line_numbers'], FILTER_VALIDATE_BOOLEAN );
	$show_status  = filter_var( $atts['status'], FILTER_VALIDATE_BOOLEAN );

	$code = (string) $content;
	$code = preg_replace( '#<br\s*/?>\n?#i', "\n", $code );
	$code = preg_replace( '#</p>\s*<p[^>]*>#i', "\n\n", $code );
	$code = preg_replace( '#</?p[^>]*>#i', '', $code );
	$code = (string) $code;
	$code = trim( $code, "\n\r" );
	$code = html_entity_decode( $code, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	$lang_slug  = sanitize_key( (string) $atts['lang'] );
	$lang_class = '' !== $lang_slug ? 'language-' . $lang_slug : 'language-none';
	$pre_class  = $line_numbers ? 'line-numbers' : '';

	ob_start();
	?>
	<div class="code-window not-prose">

		<?php if ( $show_header ) : ?>
			<div class="code-window-header">
				<div class="traffic-lights" aria-hidden="true">
					<span class="tl-red"></span>
					<span class="tl-yellow"></span>
					<span class="tl-green"></span>
				</div>
				<?php if ( '' !== $atts['title'] ) : ?>
					<div class="code-window-title"><?php echo esc_html( $atts['title'] ); ?></div>
				<?php else : ?>
					<div class="code-window-title"></div>
				<?php endif; ?>
				<?php if ( $show_copy ) : ?>
					<button type="button" class="code-copy" aria-label="<?php esc_attr_e( 'Copy code', 'crumbs' ); ?>">
						<i class="fa-regular fa-copy" aria-hidden="true"></i>
						<span><?php esc_html_e( 'Copy', 'crumbs' ); ?></span>
					</button>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<pre class="<?php echo esc_attr( $pre_class ); ?>"><code class="<?php echo esc_attr( $lang_class ); ?>"><?php echo esc_html( $code ); ?></code></pre>

		<?php if ( $show_status && ( '' !== $atts['status_lang'] || '' !== $atts['meta'] ) ) : ?>
			<div class="code-window-status">
				<?php if ( '' !== $atts['status_lang'] ) : ?>
					<span class="status-lang">
						<?php
						$icon = crumbs_sanitize_fa_icon( (string) $atts['icon'] );
						if ( '' !== $icon ) :
							?>
							<i class="fa-brands <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></i>
						<?php endif; ?>
						<?php echo esc_html( $atts['status_lang'] ); ?>
					</span>
				<?php else : ?>
					<span class="status-lang"></span>
				<?php endif; ?>

				<?php if ( '' !== $atts['meta'] ) : ?>
					<span class="status-meta">
						<?php
						$pieces = array_map( 'trim', explode( '·', (string) $atts['meta'] ) );
						$last   = count( $pieces ) - 1;
						foreach ( $pieces as $i => $piece ) {
							echo '<span>' . esc_html( $piece ) . '</span>';
							if ( $i < $last ) {
								echo '<span>·</span>';
							}
						}
						?>
						<span class="status-dot" aria-hidden="true"></span>
					</span>
				<?php endif; ?>
			</div>
		<?php endif; ?>

	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'code_window', 'crumbs_shortcode_code_window' );

/**
 * Prevent wptexturize() from converting "..." to "…" etc. inside the code body.
 */
function crumbs_no_texturize_code_window( array $shortcodes ): array {
	$shortcodes[] = 'code_window';
	return $shortcodes;
}
add_filter( 'no_texturize_shortcodes', 'crumbs_no_texturize_code_window' );
