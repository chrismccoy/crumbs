<?php
/**
 * Customizer settings for brand, footer, social.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register Customizer settings.
 */
function crumbs_customize_register( $wp_customize ): void {
	$wp_customize->add_panel(
		'crumbs_options',
		array(
			'title'    => esc_html__( 'Crumbs Options', 'crumbs' ),
			'priority' => 30,
		)
	);

	$wp_customize->add_section(
		'crumbs_brand',
		array(
			'title' => esc_html__( 'Brand', 'crumbs' ),
			'panel' => 'crumbs_options',
		)
	);

	$wp_customize->add_setting(
		'crumbs_brand_letter',
		array(
			'default'           => 'C',
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
	$wp_customize->add_control(
		'crumbs_brand_letter',
		array(
			'label'       => esc_html__( 'Brand letter', 'crumbs' ),
			'description' => esc_html__( 'Single letter shown in the logo tile (e.g. "C").', 'crumbs' ),
			'section'     => 'crumbs_brand',
			'type'        => 'text',
		)
	);

	$wp_customize->add_setting(
		'crumbs_brand_text',
		array(
			'default'           => get_bloginfo( 'name' ),
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
	$wp_customize->add_control(
		'crumbs_brand_text',
		array(
			'label'   => esc_html__( 'Brand text', 'crumbs' ),
			'section' => 'crumbs_brand',
			'type'    => 'text',
		)
	);

	$wp_customize->add_setting(
		'crumbs_tagline',
		array(
			'default'           => esc_html__( 'Daily inspiration since 2015.', 'crumbs' ),
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
	$wp_customize->add_control(
		'crumbs_tagline',
		array(
			'label'   => esc_html__( 'Sidebar tagline', 'crumbs' ),
			'section' => 'crumbs_brand',
			'type'    => 'text',
		)
	);

	$wp_customize->add_section(
		'crumbs_footer',
		array(
			'title' => esc_html__( 'Footer', 'crumbs' ),
			'panel' => 'crumbs_options',
		)
	);

	$wp_customize->add_setting(
		'crumbs_footer_blurb',
		array(
			'default'           => '',
			'sanitize_callback' => 'wp_kses_post',
		)
	);
	$wp_customize->add_control(
		'crumbs_footer_blurb',
		array(
			'label'   => esc_html__( 'Footer blurb', 'crumbs' ),
			'section' => 'crumbs_footer',
			'type'    => 'textarea',
		)
	);

	$wp_customize->add_setting(
		'crumbs_footer_copyright',
		array(
			'default'           => esc_html(
				sprintf(
					__( '© %s. All rights reserved.', 'crumbs' ),
					get_bloginfo( 'name' )
				)
			),
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
	$wp_customize->add_control(
		'crumbs_footer_copyright',
		array(
			'label'   => esc_html__( 'Copyright line', 'crumbs' ),
			'section' => 'crumbs_footer',
			'type'    => 'text',
		)
	);

	$wp_customize->add_setting(
		'crumbs_footer_credit',
		array(
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
	$wp_customize->add_control(
		'crumbs_footer_credit',
		array(
			'label'       => esc_html__( 'Credit line (right side)', 'crumbs' ),
			'description' => esc_html__( 'Plain text. Optional.', 'crumbs' ),
			'section'     => 'crumbs_footer',
			'type'        => 'text',
		)
	);

	foreach ( array( 'explore', 'community', 'about' ) as $col ) {
		$wp_customize->add_setting(
			"crumbs_footer_heading_{$col}",
			array(
				'default'           => ucfirst( $col ),
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
		$wp_customize->add_control(
			"crumbs_footer_heading_{$col}",
			array(
				'label'   => sprintf(
					esc_html__( 'Footer column heading: %s', 'crumbs' ),
					ucfirst( $col )
				),
				'section' => 'crumbs_footer',
				'type'    => 'text',
			)
		);
	}

	$wp_customize->add_section(
		'crumbs_social',
		array(
			'title' => esc_html__( 'Social Links', 'crumbs' ),
			'panel' => 'crumbs_options',
		)
	);

	$social_fields = array(
		'twitter'   => array( 'X / Twitter', 'fa-x-twitter' ),
		'instagram' => array( 'Instagram', 'fa-instagram' ),
		'dribbble'  => array( 'Dribbble', 'fa-dribbble' ),
		'github'    => array( 'GitHub', 'fa-github' ),
		'rss'       => array( 'RSS', 'fa-rss' ),
	);

	foreach ( $social_fields as $key => list( $label, $icon ) ) {
		$wp_customize->add_setting(
			"crumbs_social_{$key}",
			array(
				'default'           => '',
				'sanitize_callback' => 'esc_url_raw',
			)
		);
		$wp_customize->add_control(
			"crumbs_social_{$key}",
			array(
				'label'   => $label,
				'section' => 'crumbs_social',
				'type'    => 'url',
			)
		);
	}
}
add_action( 'customize_register', 'crumbs_customize_register' );

/**
 * Get the social links map: [ key => [ url, icon, label ] ] for non-empty entries.
 */
function crumbs_get_social_links(): array {
	$defs = array(
		'twitter'   => array( esc_html__( 'X / Twitter', 'crumbs' ), 'fa-x-twitter', 'fa-brands' ),
		'instagram' => array( esc_html__( 'Instagram', 'crumbs' ), 'fa-instagram', 'fa-brands' ),
		'dribbble'  => array( esc_html__( 'Dribbble', 'crumbs' ), 'fa-dribbble', 'fa-brands' ),
		'github'    => array( esc_html__( 'GitHub', 'crumbs' ), 'fa-github', 'fa-brands' ),
		'rss'       => array( esc_html__( 'RSS', 'crumbs' ), 'fa-rss', 'fa-solid' ),
	);

	$out = array();
	foreach ( $defs as $key => list( $label, $icon, $style ) ) {
		$url = get_theme_mod( "crumbs_social_{$key}", '' );
		if ( ! empty( $url ) ) {
			$out[ $key ] = array(
				'url'   => esc_url( $url ),
				'icon'  => $icon,
				'style' => $style,
				'label' => $label,
			);
		}
	}
	return $out;
}
