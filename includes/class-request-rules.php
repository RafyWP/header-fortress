<?php
/**
 * Request eligibility rules for Header Fortress.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates whether the current request should be handled by the plugin.
 */
class Request_Rules {
	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings service.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Determines whether the current request is eligible for managed headers.
	 *
	 * @return bool
	 */
	public function should_send_headers() {
		$options = $this->settings->get_options();

		if ( empty( $options['enabled'] ) ) {
			return false;
		}

		if ( ! empty( $options['frontend_only'] ) && is_admin() ) {
			return false;
		}

		return ! $this->is_excluded_path( $options['exclude_paths'] );
	}

	/**
	 * Determines whether the current request should receive nonce injection.
	 *
	 * @return bool
	 */
	public function should_inject_nonce() {
		$options = $this->settings->get_options();

		if ( ! $this->should_send_headers() ) {
			return false;
		}

		if ( empty( $options['enable_csp'] ) || empty( $options['enable_nonce_injection'] ) ) {
			return false;
		}

		return false !== strpos( $options['csp_policy'], '{nonce}' );
	}

	/**
	 * Determines whether the current request path is excluded.
	 *
	 * @param string $raw_paths Newline-delimited path list.
	 * @return bool
	 */
	private function is_excluded_path( $raw_paths ) {
		if ( empty( $raw_paths ) ) {
			return false;
		}

		$request_path = '/';

		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$request_uri  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			$request_path = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		}

		$excluded_paths = preg_split( '/\r\n|\r|\n/', (string) $raw_paths );

		foreach ( $excluded_paths as $excluded_path ) {
			$excluded_path = trim( $excluded_path );

			if ( '' === $excluded_path ) {
				continue;
			}

			if ( 0 === strpos( $request_path, $excluded_path ) ) {
				return true;
			}
		}

		return false;
	}
}
