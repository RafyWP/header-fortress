<?php
/**
 * Runtime security header management.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends security headers.
 */
class Header_Manager {
	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * CSP manager.
	 *
	 * @var CSP_Manager
	 */
	private $csp_manager;

	/**
	 * Reporting manager.
	 *
	 * @var Report_Manager
	 */
	private $report_manager;

	/**
	 * Request rules helper.
	 *
	 * @var Request_Rules
	 */
	private $request_rules;

	/**
	 * Constructor.
	 *
	 * @param Settings       $settings       Settings service.
	 * @param CSP_Manager    $csp_manager    CSP manager.
	 * @param Report_Manager $report_manager Reporting manager.
	 * @param Request_Rules  $request_rules  Request rules helper.
	 */
	public function __construct( Settings $settings, CSP_Manager $csp_manager, Report_Manager $report_manager, Request_Rules $request_rules ) {
		$this->settings       = $settings;
		$this->csp_manager    = $csp_manager;
		$this->report_manager = $report_manager;
		$this->request_rules  = $request_rules;
	}

	/**
	 * Registers runtime hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'send_headers', array( $this, 'send_headers' ) );
	}

	/**
	 * Sends the managed headers for the current request.
	 *
	 * @return void
	 */
	public function send_headers() {
		if ( headers_sent() || ! $this->request_rules->should_send_headers() ) {
			return;
		}

		foreach ( $this->get_runtime_headers() as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}

			header( $name . ': ' . $value, true );
		}
	}

	/**
	 * Gets the headers expected for the current request runtime.
	 *
	 * @return array<string, string>
	 */
	public function get_runtime_headers() {
		return $this->build_headers_for_scheme( is_ssl() ? 'https' : 'http' );
	}

	/**
	 * Gets the headers expected for a scanned URL.
	 *
	 * @param string $url Effective scanned URL.
	 * @return array<string, string>
	 */
	public function get_expected_headers_for_url( $url ) {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			$scheme = 'http';
		}

		return $this->build_headers_for_scheme( $scheme );
	}

	/**
	 * Builds the header map for a given scheme.
	 *
	 * @param string $scheme Request scheme.
	 * @return array<string, string>
	 */
	private function build_headers_for_scheme( $scheme ) {
		$options = $this->settings->get_options();
		$headers = array();

		if ( empty( $options['enabled'] ) ) {
			return $headers;
		}

		if ( ! empty( $options['enable_csp'] ) && ! empty( $options['csp_policy'] ) ) {
			$header_name             = ! empty( $options['csp_report_only'] ) ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
			$headers[ $header_name ] = $this->build_csp_policy( $options );
		}

		if ( ! empty( $options['enable_hsts'] ) && 'https' === $scheme ) {
			$hsts = 'max-age=' . absint( $options['hsts_max_age'] );

			if ( ! empty( $options['hsts_include_subdomains'] ) ) {
				$hsts .= '; includeSubDomains';
			}

			if ( ! empty( $options['hsts_preload'] ) ) {
				$hsts .= '; preload';
			}

			$headers['Strict-Transport-Security'] = $hsts;
		}

		if ( ! empty( $options['enable_x_frame_options'] ) ) {
			$headers['X-Frame-Options'] = $options['x_frame_options'];
		}

		if ( ! empty( $options['enable_x_content_type'] ) ) {
			$headers['X-Content-Type-Options'] = $options['x_content_type_options'];
		}

		if ( ! empty( $options['enable_referrer_policy'] ) ) {
			$headers['Referrer-Policy'] = $options['referrer_policy'];
		}

		if ( ! empty( $options['enable_permissions_policy'] ) && ! empty( $options['permissions_policy'] ) ) {
			$headers['Permissions-Policy'] = $options['permissions_policy'];
		}

		if ( ! empty( $options['enable_cross_origin_opener_policy'] ) ) {
			$headers['Cross-Origin-Opener-Policy'] = $options['cross_origin_opener_policy'];
		}

		if ( ! empty( $options['enable_cross_origin_embedder_policy'] ) ) {
			$headers['Cross-Origin-Embedder-Policy'] = $options['cross_origin_embedder_policy'];
		}

		if ( ! empty( $options['enable_cross_origin_resource_policy'] ) ) {
			$headers['Cross-Origin-Resource-Policy'] = $options['cross_origin_resource_policy'];
		}

		if ( ! empty( $options['enable_clear_site_data'] ) && ! empty( $options['clear_site_data'] ) ) {
			$headers['Clear-Site-Data'] = $options['clear_site_data'];
		}

		if ( $this->should_send_report_to( $options ) ) {
			$headers['Report-To'] = wp_json_encode(
				array(
					'group'     => $options['report_to_group'],
					'max_age'   => absint( $options['report_to_max_age'] ),
					'endpoints' => array(
						array(
							'url' => $this->report_manager->get_endpoint_url(),
						),
					),
				)
			);
		}

		if ( ! empty( $options['enable_nel'] ) ) {
			$nel = array(
				'report_to' => $options['report_to_group'],
				'max_age'   => absint( $options['nel_max_age'] ),
			);

			if ( ! empty( $options['nel_include_subdomains'] ) ) {
				$nel['include_subdomains'] = true;
			}

			$headers['NEL'] = wp_json_encode( $nel );
		}

		return $headers;
	}

	/**
	 * Builds the final CSP policy string.
	 *
	 * @param array<string, mixed> $options Settings array.
	 * @return string
	 */
	private function build_csp_policy( array $options ) {
		$policy = $this->csp_manager->prepare_policy( $options['csp_policy'] );

		if ( empty( $options['enable_csp_reporting'] ) ) {
			return $policy;
		}

		$directives = array(
			'report-uri ' . esc_url_raw( $this->report_manager->get_endpoint_url() ),
		);

		if ( ! empty( $options['enable_report_to'] ) ) {
			$directives[] = 'report-to ' . $options['report_to_group'];
		}

		return $policy . '; ' . implode( '; ', $directives );
	}

	/**
	 * Determines whether the Report-To header should be emitted.
	 *
	 * @param array<string, mixed> $options Settings array.
	 * @return bool
	 */
	private function should_send_report_to( array $options ) {
		return ! empty( $options['enable_report_to'] ) || ! empty( $options['enable_nel'] );
	}
}
