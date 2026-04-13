<?php
/**
 * CSP reporting storage and endpoint handling.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Stores recent CSP reports received by the REST endpoint.
 */
class Report_Manager {
	/**
	 * Option key for stored reports.
	 */
	const OPTION_KEY = 'header_fortress_csp_reports';

	/**
	 * Option key for stored report fingerprints.
	 */
	const FINGERPRINT_OPTION_KEY = 'header_fortress_csp_report_fingerprints';

	/**
	 * Maximum number of reports to retain.
	 */
	const MAX_REPORTS = 50;

	/**
	 * Maximum serialized payload size in bytes.
	 */
	const MAX_REPORT_BYTES = 8192;

	/**
	 * Prefix used for short-lived report deduplication.
	 */
	const DEDUP_TRANSIENT_PREFIX = 'header_fortress_csp_report_';

	/**
	 * Deduplication window in seconds.
	 */
	const DEDUP_WINDOW = 120;

	/**
	 * Prefix used for short-lived per-IP rate limiting.
	 */
	const RATE_LIMIT_TRANSIENT_PREFIX = 'header_fortress_csp_rate_';

	/**
	 * Rate limit window in seconds.
	 */
	const RATE_LIMIT_WINDOW = 60;

	/**
	 * Maximum number of reports accepted from one IP within the rate limit window.
	 */
	const MAX_REQUESTS_PER_WINDOW = 30;

	/**
	 * Registers reporting hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the public CSP reporting endpoint.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'header-fortress/v1',
			'/csp-report',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_csp_report' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Gets the reporting endpoint URL.
	 *
	 * @return string
	 */
	public function get_endpoint_url() {
		return rest_url( 'header-fortress/v1/csp-report' );
	}

	/**
	 * Gets the stored reports.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_reports() {
		$reports = get_option( self::OPTION_KEY, array() );

		return is_array( $reports ) ? $reports : array();
	}

	/**
	 * Clears stored reports.
	 *
	 * @return void
	 */
	public function clear_reports() {
		$fingerprints = get_option( self::FINGERPRINT_OPTION_KEY, array() );

		if ( is_array( $fingerprints ) ) {
			foreach ( $fingerprints as $fingerprint ) {
				delete_transient( $this->get_dedup_transient_key( $fingerprint ) );
			}
		}

		delete_option( self::OPTION_KEY );
		delete_option( self::FINGERPRINT_OPTION_KEY );
	}

	/**
	 * Handles an incoming CSP report payload.
	 *
	 * @param \WP_REST_Request $request REST request instance.
	 * @return \WP_REST_Response
	 */
	public function handle_csp_report( \WP_REST_Request $request ) {
		$remote_ip = $this->get_remote_ip();

		if ( $this->is_rate_limited( $remote_ip ) ) {
			return new \WP_REST_Response( array( 'stored' => false ), 202 );
		}

		$payload = $request->get_json_params();

		if ( empty( $payload ) ) {
			$payload = json_decode( $request->get_body(), true );
		}

		if ( ! is_array( $payload ) ) {
			$payload = array(
				'raw_body' => $request->get_body(),
			);
		}

		$normalized_payload = $this->normalize_payload( $payload );
		$fingerprint        = $this->get_report_fingerprint( $normalized_payload );

		if ( $this->is_duplicate_report( $fingerprint ) ) {
			return new \WP_REST_Response( array( 'stored' => true ), 202 );
		}

		$entry = array(
			'time'    => current_time( 'mysql' ),
			'ip'      => $remote_ip,
			'payload' => $normalized_payload,
		);

		$reports   = $this->get_reports();
		$reports[] = $entry;
		$reports   = array_slice( $reports, - self::MAX_REPORTS );

		update_option( self::OPTION_KEY, $reports, false );
		set_transient( $this->get_dedup_transient_key( $fingerprint ), 1, self::DEDUP_WINDOW );
		$this->remember_fingerprint( $fingerprint );
		$this->remember_request( $remote_ip );

		return new \WP_REST_Response( array( 'stored' => true ), 202 );
	}

	/**
	 * Normalizes a report payload for storage and hashing.
	 *
	 * @param array<string, mixed> $payload Raw payload.
	 * @return array<string, mixed>
	 */
	private function normalize_payload( array $payload ) {
		$payload = $this->sort_array_recursively( $payload );
		$json    = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );

		if ( false === $json ) {
			return array(
				'truncated' => true,
				'preview'   => 'Payload could not be encoded.',
			);
		}

		if ( strlen( $json ) > self::MAX_REPORT_BYTES ) {
			return array(
				'truncated' => true,
				'preview'   => substr( $json, 0, self::MAX_REPORT_BYTES ),
				'size'      => strlen( $json ),
			);
		}

		return $payload;
	}

	/**
	 * Sorts associative arrays recursively for stable hashing.
	 *
	 * @param mixed $value Value to sort.
	 * @return mixed
	 */
	private function sort_array_recursively( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = $this->sort_array_recursively( $item );
		}

		if ( $this->is_assoc_array( $value ) ) {
			ksort( $value );
		}

		return $value;
	}

	/**
	 * Determines whether the given array is associative.
	 *
	 * @param array<mixed> $value Array to inspect.
	 * @return bool
	 */
	private function is_assoc_array( array $value ) {
		return array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}

	/**
	 * Gets a stable fingerprint for a normalized payload.
	 *
	 * @param array<string, mixed> $payload Normalized payload.
	 * @return string
	 */
	private function get_report_fingerprint( array $payload ) {
		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );

		return md5( is_string( $json ) ? $json : 'encoding-error' );
	}

	/**
	 * Determines whether a report fingerprint was seen recently.
	 *
	 * @param string $fingerprint Report fingerprint hash.
	 * @return bool
	 */
	private function is_duplicate_report( $fingerprint ) {
		return false !== get_transient( $this->get_dedup_transient_key( $fingerprint ) );
	}

	/**
	 * Gets the transient key used for deduplication.
	 *
	 * @param string $fingerprint Report fingerprint hash.
	 * @return string
	 */
	private function get_dedup_transient_key( $fingerprint ) {
		return self::DEDUP_TRANSIENT_PREFIX . $fingerprint;
	}

	/**
	 * Gets the client IP used for report bookkeeping.
	 *
	 * @return string
	 */
	private function get_remote_ip() {
		if ( empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}

	/**
	 * Determines whether the current sender exceeded the report rate limit.
	 *
	 * @param string $remote_ip Sanitized client IP.
	 * @return bool
	 */
	private function is_rate_limited( $remote_ip ) {
		if ( '' === $remote_ip ) {
			return false;
		}

		$count = get_transient( $this->get_rate_limit_transient_key( $remote_ip ) );

		return is_numeric( $count ) && (int) $count >= self::MAX_REQUESTS_PER_WINDOW;
	}

	/**
	 * Records a report receipt for the given IP within the rate limit window.
	 *
	 * @param string $remote_ip Sanitized client IP.
	 * @return void
	 */
	private function remember_request( $remote_ip ) {
		if ( '' === $remote_ip ) {
			return;
		}

		$transient_key = $this->get_rate_limit_transient_key( $remote_ip );
		$count         = get_transient( $transient_key );
		$count         = is_numeric( $count ) ? (int) $count + 1 : 1;

		set_transient( $transient_key, $count, self::RATE_LIMIT_WINDOW );
	}

	/**
	 * Gets the transient key used for per-IP rate limiting.
	 *
	 * @param string $remote_ip Sanitized client IP.
	 * @return string
	 */
	private function get_rate_limit_transient_key( $remote_ip ) {
		return self::RATE_LIMIT_TRANSIENT_PREFIX . md5( $remote_ip );
	}

	/**
	 * Stores a fingerprint so all deduplication transients can be cleared later.
	 *
	 * @param string $fingerprint Report fingerprint hash.
	 * @return void
	 */
	private function remember_fingerprint( $fingerprint ) {
		$fingerprints = get_option( self::FINGERPRINT_OPTION_KEY, array() );

		if ( ! is_array( $fingerprints ) ) {
			$fingerprints = array();
		}

		if ( ! in_array( $fingerprint, $fingerprints, true ) ) {
			$fingerprints[] = $fingerprint;
			update_option( self::FINGERPRINT_OPTION_KEY, $fingerprints, false );
		}
	}
}
