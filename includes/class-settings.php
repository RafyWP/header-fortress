<?php
/**
 * Plugin settings management.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and sanitizes plugin settings.
 */
class Settings {
	/**
	 * Main option key.
	 */
	const OPTION_KEY = 'header_fortress_options';

	/**
	 * Internal Report-To group identifier.
	 */
	const REPORT_TO_GROUP = 'header-fortress-endpoint';

	/**
	 * Settings API group.
	 */
	const SETTINGS_GROUP = 'header_fortress_settings_group';

	/**
	 * Registers settings hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Gets the default plugin options.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'enabled'                             => 1,
			'frontend_only'                       => 1,
			'exclude_paths'                       => '',
			'enable_csp'                          => 1,
			'csp_report_only'                     => 0,
			'enable_nonce_injection'              => 1,
			'enable_csp_reporting'                => 0,
			'csp_policy'                          => self::get_default_csp_policy(),
			'enable_hsts'                         => 1,
			'hsts_max_age'                        => 31536000,
			'hsts_include_subdomains'             => 1,
			'hsts_preload'                        => 0,
			'enable_x_frame_options'              => 1,
			'x_frame_options'                     => 'SAMEORIGIN',
			'enable_x_content_type'               => 1,
			'x_content_type_options'              => 'nosniff',
			'enable_referrer_policy'              => 1,
			'referrer_policy'                     => 'strict-origin-when-cross-origin',
			'enable_permissions_policy'           => 0,
			'permissions_policy'                  => self::get_default_permissions_policy(),
			'enable_cross_origin_opener_policy'   => 0,
			'cross_origin_opener_policy'          => 'same-origin',
			'enable_cross_origin_embedder_policy' => 0,
			'cross_origin_embedder_policy'        => 'require-corp',
			'enable_cross_origin_resource_policy' => 0,
			'cross_origin_resource_policy'        => 'same-origin',
			'enable_clear_site_data'              => 0,
			'clear_site_data'                     => '"cache", "cookies", "storage"',
			'enable_report_to'                    => 0,
			'report_to_group'                     => self::REPORT_TO_GROUP,
			'report_to_max_age'                   => 10886400,
			'enable_nel'                          => 0,
			'nel_max_age'                         => 10886400,
			'nel_include_subdomains'              => 0,
		);
	}

	/**
	 * Gets the default CSP policy.
	 *
	 * @return string
	 */
	public static function get_default_csp_policy() {
		return implode(
			'; ',
			array(
				"default-src 'self'",
				"script-src 'strict-dynamic' 'nonce-{nonce}' https: 'unsafe-inline'",
				"object-src 'none'",
				"base-uri 'self'",
				"style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
				"font-src 'self' https://fonts.gstatic.com data:",
				"img-src 'self' data: https:",
				"connect-src 'self' https:",
				'frame-src https:',
				"frame-ancestors 'self'",
				'upgrade-insecure-requests',
			)
		);
	}

	/**
	 * Gets the default permissions policy.
	 *
	 * @return string
	 */
	public static function get_default_permissions_policy() {
		return implode(
			', ',
			array(
				'accelerometer=()',
				'autoplay=()',
				'camera=()',
				'fullscreen=(self)',
				'geolocation=()',
				'microphone=()',
				'payment=()',
			)
		);
	}

	/**
	 * Gets built-in security presets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_presets() {
		$minimum       = self::get_defaults();
		$balanced      = self::get_defaults();
		$compatibility = self::get_defaults();
		$privacy       = self::get_defaults();
		$strict        = self::get_defaults();
		$report        = self::get_defaults();

		$minimum['enable_nonce_injection']    = 0;
		$minimum['enable_permissions_policy'] = 0;
		$minimum['hsts_preload']              = 0;

		$balanced['enable_permissions_policy'] = 1;

		$compatibility['enable_nonce_injection']              = 0;
		$compatibility['enable_permissions_policy']           = 1;
		$compatibility['enable_cross_origin_opener_policy']   = 0;
		$compatibility['enable_cross_origin_embedder_policy'] = 0;
		$compatibility['enable_cross_origin_resource_policy'] = 0;
		$compatibility['enable_report_to']                    = 0;
		$compatibility['enable_nel']                          = 0;
		$compatibility['enable_csp_reporting']                = 0;
		$compatibility['csp_policy']                          = implode(
			'; ',
			array(
				"default-src 'self' https:",
				"script-src 'self' 'unsafe-inline' 'unsafe-eval' https:",
				"style-src 'self' 'unsafe-inline' https:",
				"img-src 'self' data: https:",
				"font-src 'self' data: https:",
				"connect-src 'self' https:",
				'frame-src https:',
				"object-src 'none'",
				"base-uri 'self'",
				"frame-ancestors 'self'",
			)
		);

		$privacy['enable_permissions_policy'] = 1;
		$privacy['permissions_policy']        = implode(
			', ',
			array(
				'accelerometer=()',
				'autoplay=()',
				'camera=()',
				'display-capture=()',
				'fullscreen=(self)',
				'geolocation=()',
				'gyroscope=()',
				'microphone=()',
				'payment=()',
				'usb=()',
			)
		);
		$privacy['referrer_policy']           = 'no-referrer';
		$privacy['x_frame_options']           = 'DENY';
		$privacy['enable_report_to']          = 0;
		$privacy['enable_nel']                = 0;
		$privacy['enable_csp_reporting']      = 0;

		$strict['enable_report_to']                    = 1;
		$strict['enable_nel']                          = 1;
		$strict['enable_csp_reporting']                = 1;
		$strict['enable_permissions_policy']           = 1;
		$strict['enable_hsts']                         = 1;
		$strict['hsts_preload']                        = 1;
		$strict['enable_cross_origin_opener_policy']   = 1;
		$strict['enable_cross_origin_embedder_policy'] = 1;
		$strict['enable_cross_origin_resource_policy'] = 1;
		$strict['permissions_policy']                  = implode(
			', ',
			array(
				'accelerometer=()',
				'autoplay=()',
				'camera=()',
				'display-capture=()',
				'fullscreen=(self)',
				'geolocation=()',
				'gyroscope=()',
				'microphone=()',
				'payment=()',
				'usb=()',
			)
		);
		$strict['csp_policy']                          = implode(
			'; ',
			array(
				"default-src 'self'",
				"script-src 'strict-dynamic' 'nonce-{nonce}' https:",
				"object-src 'none'",
				"base-uri 'self'",
				"style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
				"font-src 'self' https://fonts.gstatic.com data:",
				"img-src 'self' data: https:",
				"connect-src 'self' https:",
				"frame-ancestors 'none'",
				'upgrade-insecure-requests',
			)
		);

		$report['csp_report_only']           = 1;
		$report['enable_report_to']          = 1;
		$report['enable_nel']                = 1;
		$report['enable_csp_reporting']      = 1;
		$report['enable_permissions_policy'] = 1;

		return array(
			'minimum'       => array(
				'label'       => __( 'Minimum', 'header-fortress' ),
				'description' => __( 'Essential baseline with the lowest expected compatibility impact.', 'header-fortress' ),
				'options'     => $minimum,
			),
			'balanced'      => array(
				'label'       => __( 'Balanced', 'header-fortress' ),
				'description' => __( 'Recommended default for most WordPress sites, balancing protection and compatibility.', 'header-fortress' ),
				'options'     => $balanced,
			),
			'compatibility' => array(
				'label'       => __( 'Compatibility-first', 'header-fortress' ),
				'description' => __( 'Keeps protection conservative for sites that depend on many third-party scripts, embeds, and legacy integrations.', 'header-fortress' ),
				'options'     => $compatibility,
			),
			'privacy'       => array(
				'label'       => __( 'Privacy-focused', 'header-fortress' ),
				'description' => __( 'Reduces metadata leakage and browser feature exposure without going fully strict on isolation.', 'header-fortress' ),
				'options'     => $privacy,
			),
			'report_only'   => array(
				'label'       => __( 'Report-Only rollout', 'header-fortress' ),
				'description' => __( 'Keeps protections conservative while enabling reporting for CSP rollout and tuning.', 'header-fortress' ),
				'options'     => $report,
			),
			'strict'        => array(
				'label'       => __( 'Strict', 'header-fortress' ),
				'description' => __( 'Turns on stronger isolation and reporting. Review carefully before production use.', 'header-fortress' ),
				'options'     => $strict,
			),
		);
	}

	/**
	 * Registers plugin settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => self::get_defaults(),
			)
		);
	}

	/**
	 * Gets merged options with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function get_options() {
		$options = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $options ) ) {
			$options = array();
		}

		return wp_parse_args( $options, self::get_defaults() );
	}

	/**
	 * Sanitizes submitted plugin options.
	 *
	 * @param mixed $input Submitted value from WordPress Settings API.
	 * @return array<string, mixed>
	 */
	public function sanitize_options( $input ) {
		$defaults       = self::get_defaults();
		$current        = $this->get_options();
		$input          = is_array( $input ) ? $input : array();
		$present_fields = $this->get_present_fields();
		$output         = $current;

		$checkbox_keys = array(
			'enabled',
			'frontend_only',
			'enable_csp',
			'csp_report_only',
			'enable_nonce_injection',
			'enable_csp_reporting',
			'enable_hsts',
			'hsts_include_subdomains',
			'hsts_preload',
			'enable_x_frame_options',
			'enable_x_content_type',
			'enable_referrer_policy',
			'enable_permissions_policy',
			'enable_cross_origin_opener_policy',
			'enable_cross_origin_embedder_policy',
			'enable_cross_origin_resource_policy',
			'enable_clear_site_data',
			'enable_report_to',
			'enable_nel',
			'nel_include_subdomains',
		);

		foreach ( $checkbox_keys as $key ) {
			if ( ! in_array( $key, $present_fields, true ) ) {
				continue;
			}

			$output[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		$text_sanitizers = array(
			'exclude_paths'                => array( $this, 'sanitize_multiline_text' ),
			'csp_policy'                   => array( $this, 'sanitize_policy_text' ),
			'hsts_max_age'                 => 'absint',
			'x_frame_options'              => 'sanitize_text_field',
			'x_content_type_options'       => 'sanitize_text_field',
			'referrer_policy'              => 'sanitize_text_field',
			'permissions_policy'           => array( $this, 'sanitize_policy_text' ),
			'cross_origin_opener_policy'   => 'sanitize_text_field',
			'cross_origin_embedder_policy' => 'sanitize_text_field',
			'cross_origin_resource_policy' => 'sanitize_text_field',
			'clear_site_data'              => array( $this, 'sanitize_clear_site_data' ),
			'report_to_group'              => 'sanitize_key',
			'report_to_max_age'            => 'absint',
			'nel_max_age'                  => 'absint',
		);

		foreach ( $text_sanitizers as $key => $sanitizer ) {
			if ( ! in_array( $key, $present_fields, true ) || ! isset( $input[ $key ] ) ) {
				continue;
			}

			$value = is_callable( $sanitizer ) ? call_user_func( $sanitizer, $input[ $key ] ) : $input[ $key ];

			if ( in_array( $key, array( 'hsts_max_age', 'report_to_max_age', 'nel_max_age' ), true ) ) {
				$value = max( 0, absint( $value ) );
			}

			$output[ $key ] = $value;
		}

		if ( 'nosniff' !== $output['x_content_type_options'] ) {
			$output['x_content_type_options'] = 'nosniff';
		}

		$output['x_frame_options']              = $this->sanitize_enum( $output['x_frame_options'], array( 'SAMEORIGIN', 'DENY' ), $defaults['x_frame_options'] );
		$output['referrer_policy']              = $this->sanitize_enum( $output['referrer_policy'], array( 'no-referrer', 'no-referrer-when-downgrade', 'origin', 'origin-when-cross-origin', 'same-origin', 'strict-origin', 'strict-origin-when-cross-origin', 'unsafe-url' ), $defaults['referrer_policy'] );
		$output['cross_origin_opener_policy']   = $this->sanitize_enum( $output['cross_origin_opener_policy'], array( 'unsafe-none', 'same-origin', 'same-origin-allow-popups' ), $defaults['cross_origin_opener_policy'] );
		$output['cross_origin_embedder_policy'] = $this->sanitize_enum( $output['cross_origin_embedder_policy'], array( 'unsafe-none', 'require-corp', 'credentialless' ), $defaults['cross_origin_embedder_policy'] );
		$output['cross_origin_resource_policy'] = $this->sanitize_enum( $output['cross_origin_resource_policy'], array( 'same-origin', 'same-site', 'cross-origin' ), $defaults['cross_origin_resource_policy'] );

		if ( empty( $output['report_to_group'] ) ) {
			$output['report_to_group'] = $defaults['report_to_group'];
		}

		return $output;
	}

	/**
	 * Gets the option keys present in the current submitted settings form.
	 *
	 * @return array<int, string>
	 */
	private function get_present_fields() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Settings API nonce is verified before sanitize_callback runs.
		$raw_fields = isset( $_POST['header_fortress_present_fields'] ) ? sanitize_text_field( wp_unslash( $_POST['header_fortress_present_fields'] ) ) : '';

		if ( ! is_string( $raw_fields ) || '' === $raw_fields ) {
			return array_keys( self::get_defaults() );
		}

		$fields = array_map( 'sanitize_key', explode( ',', $raw_fields ) );
		$fields = array_filter( $fields, 'strlen' );

		return array_values( array_unique( $fields ) );
	}

	/**
	 * Sanitizes newline-delimited text.
	 *
	 * @param mixed $value Raw input value.
	 * @return string
	 */
	private function sanitize_multiline_text( $value ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $value );
		$lines = array_map( 'trim', $lines );
		$lines = array_filter( $lines, 'strlen' );

		return implode( "\n", $lines );
	}

	/**
	 * Sanitizes Clear-Site-Data directive selections.
	 *
	 * @param mixed $value Raw input value.
	 * @return string
	 */
	private function sanitize_clear_site_data( $value ) {
		$allowed = array(
			'"cache"',
			'"cookies"',
			'"storage"',
			'"executionContexts"',
		);

		if ( is_array( $value ) ) {
			$selected = array_map( 'sanitize_text_field', wp_unslash( $value ) );
		} else {
			$selected = array_map( 'trim', explode( ',', (string) $value ) );
		}

		$selected = array_values( array_intersect( $allowed, $selected ) );

		return implode( ', ', $selected );
	}

	/**
	 * Sanitizes policy-like text fields.
	 *
	 * @param mixed $value Raw input value.
	 * @return string
	 */
	private function sanitize_policy_text( $value ) {
		$value = wp_strip_all_tags( (string) $value );
		$value = preg_replace( '/\s+/', ' ', $value );

		return trim( (string) $value );
	}

	/**
	 * Sanitizes an enum field against an allowed list.
	 *
	 * @param string $value   Submitted value.
	 * @param array  $allowed Allowed values.
	 * @param string $default_value Fallback value.
	 * @return string
	 */
	private function sanitize_enum( $value, array $allowed, $default_value ) {
		return in_array( $value, $allowed, true ) ? $value : $default_value;
	}
}
