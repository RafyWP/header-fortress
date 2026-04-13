<?php
/**
 * Header scanner for the configured site URL.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Retrieves and caches a runtime scan of the site's headers.
 */
class Scanner {
	/**
	 * Transient key used for cached scan results.
	 */
	const TRANSIENT_KEY = 'header_fortress_scanner_result';

	/**
	 * Header manager.
	 *
	 * @var Header_Manager
	 */
	private $header_manager;

	/**
	 * Header evaluator.
	 *
	 * @var Header_Evaluator
	 */
	private $header_evaluator;

	/**
	 * Constructor.
	 *
	 * @param Header_Manager $header_manager Header manager.
	 */
	public function __construct( Header_Manager $header_manager ) {
		$this->header_manager   = $header_manager;
		$this->header_evaluator = new Header_Evaluator();
	}

	/**
	 * Clears the cached scan result.
	 *
	 * @return void
	 */
	public function clear_cache() {
		delete_transient( self::TRANSIENT_KEY );
	}

	/**
	 * Registers cache invalidation hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'update_option_' . Settings::OPTION_KEY, array( $this, 'clear_cache' ), 10, 0 );
	}

	/**
	 * Gets the current scan results, optionally bypassing cache.
	 *
	 * @param bool $force Whether to bypass the transient cache.
	 * @return array<string, mixed>
	 */
	public function get_scan_results( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::TRANSIENT_KEY );

			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$url           = home_url( '/' );
		$response      = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 5,
			)
		);
		$effective_url = $this->get_effective_url( $response, $url );
		$result        = array(
			'url'        => $effective_url,
			'scanned_at' => current_time( 'mysql' ),
			'success'    => ! is_wp_error( $response ),
			'status'     => is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response ),
			'error'      => is_wp_error( $response ) ? $response->get_error_message() : '',
			'headers'    => array(),
			'checks'     => array(),
			'conflicts'  => array(),
		);

		if ( ! is_wp_error( $response ) ) {
			$headers             = array_change_key_case( wp_remote_retrieve_headers( $response )->getAll(), CASE_LOWER );
			$result['conflicts'] = $this->detect_duplicate_header_conflicts( $headers );

			foreach ( $headers as $key => $value ) {
				$result['headers'][ $key ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
			}

			$expected_headers    = $this->header_manager->get_expected_headers_for_url( $effective_url );
			$result['checks']    = $this->header_evaluator->evaluate( $expected_headers, $result['headers'] );
			$result['conflicts'] = array_merge( $result['conflicts'], $this->detect_mismatch_conflicts( $result['checks'] ) );
		}

		set_transient( self::TRANSIENT_KEY, $result, 5 * MINUTE_IN_SECONDS );

		return $result;
	}

	/**
	 * Gets the final URL used by the underlying HTTP client.
	 *
	 * @param array|\WP_Error $response     HTTP API response.
	 * @param string          $fallback_url Original requested URL.
	 * @return string
	 */
	private function get_effective_url( $response, $fallback_url ) {
		if ( is_wp_error( $response ) || empty( $response['http_response'] ) ) {
			return $fallback_url;
		}

		$response_object = $response['http_response']->get_response_object();

		if ( is_object( $response_object ) && ! empty( $response_object->url ) ) {
			return (string) $response_object->url;
		}

		return $fallback_url;
	}

	/**
	 * Detects probable duplicate header conflicts from the raw response.
	 *
	 * @param array<string, string|array<int, string>> $headers Raw response headers.
	 * @return array<int, string>
	 */
	private function detect_duplicate_header_conflicts( array $headers ) {
		$conflicts        = array();
		$critical_headers = $this->get_critical_header_keys();

		foreach ( $headers as $header => $value ) {
			if ( ! in_array( $header, $critical_headers, true ) || ! is_array( $value ) || count( $value ) < 2 ) {
				continue;
			}

			$conflicts[] = sprintf(
				/* translators: %s: header name */
				__( '%s appears multiple times in the response. Another plugin, the server, or a CDN may also be managing this header.', 'header-fortress' ),
				$header
			);
		}

		return $conflicts;
	}

	/**
	 * Detects probable header conflicts based on scan mismatches.
	 *
	 * @param array<int, array<string, mixed>> $checks Evaluated scan checks.
	 * @return array<int, string>
	 */
	private function detect_mismatch_conflicts( array $checks ) {
		$conflicts        = array();
		$critical_headers = $this->get_critical_header_keys();

		foreach ( $checks as $check ) {
			$header_key = strtolower( $check['header'] );

			if ( ! in_array( $header_key, $critical_headers, true ) || ! empty( $check['matches'] ) ) {
				continue;
			}

			if ( empty( $check['present'] ) ) {
				$conflicts[] = sprintf(
					/* translators: %s: header name */
					__( '%s is missing from the response even though the plugin expects to send it. Another plugin, the server, or a CDN may be overriding or bypassing WordPress headers.', 'header-fortress' ),
					$check['header']
				);
				continue;
			}

			$conflicts[] = sprintf(
				/* translators: %s: header name */
				__( '%s differs from the value generated by Header Fortress. Another plugin, the server, or a CDN may be rewriting this header.', 'header-fortress' ),
				$check['header']
			);
		}

		return array_values( array_unique( $conflicts ) );
	}

	/**
	 * Gets the lowercase critical header keys monitored for conflicts.
	 *
	 * @return array<int, string>
	 */
	private function get_critical_header_keys() {
		return array(
			'content-security-policy',
			'content-security-policy-report-only',
			'strict-transport-security',
			'x-frame-options',
			'report-to',
			'nel',
		);
	}
}
