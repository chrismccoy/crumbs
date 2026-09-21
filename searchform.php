<?php
/**
 * Search form
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$field_id = wp_unique_id( 'crumbs-search-' );
?>
<form
	role="search"
	method="get"
	data-crumbs-search
	class="w-full max-w-xs"
	action="<?php echo esc_url( home_url( '/' ) ); ?>"
>
	<div
		class="relative flex h-8 items-center rounded-[10px] bg-[#f5f6f8] transition-colors focus-within:bg-white focus-within:ring-1 focus-within:ring-[#e5e6eb]"
	>
		<svg
			class="pointer-events-none absolute left-2.5"
			width="14" height="14" viewBox="0 0 16 16" fill="none"
			stroke="#9F9FA9" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
			aria-hidden="true"
		>
			<circle cx="7" cy="7" r="4.5" />
			<path d="m10.5 10.5 3 3" />
		</svg>
		<label class="sr-only" for="<?php echo esc_attr( $field_id ); ?>">
			<?php esc_html_e( 'Search', 'crumbs' ); ?>
		</label>
		<input
			id="<?php echo esc_attr( $field_id ); ?>"
			type="search"
			name="s"
			value="<?php echo esc_attr( get_search_query() ); ?>"
			placeholder="<?php esc_attr_e( 'Search…', 'crumbs' ); ?>"
			aria-label="<?php esc_attr_e( 'Search', 'crumbs' ); ?>"
			class="font-geist h-full w-full bg-transparent pl-8 pr-14 text-[12px] font-medium text-[#464646] placeholder:text-[#9F9FA9] outline-none"
			required
		/>
		<kbd
			aria-hidden="true"
			class="pointer-events-none absolute right-2 inline-flex h-5 items-center gap-0.5 rounded border border-[#e5e6eb] bg-white px-1.5 font-geist text-[10px] font-semibold text-[#9F9FA9]"
		>
			<span>⌘</span><span>K</span>
		</kbd>
		<button type="submit" class="sr-only"><?php esc_html_e( 'Search', 'crumbs' ); ?></button>
	</div>
</form>
