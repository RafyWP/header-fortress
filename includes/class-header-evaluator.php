<?php
/**
 * Compares expected and actual HTTP headers.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates header scan results.
 */
class Header_Evaluator {
	/**
	 * Builds scan checks from expected and actual headers.
	 *
	 * @param array<string, string> $expected_headers Expected header set.
	 * @param array<string, string> $actual_headers   Actual header set.
	 * @return array<int, array<string, mixed>>
	 */
	public function evaluate( array $expected_headers, array $actual_headers ) {
		$checks = array();

		foreach ( $expected_headers as $name => $value ) {
			$header_key = strtolower( $name );
			$actual     = isset( $actual_headers[ $header_key ] ) ? $actual_headers[ $header_key ] : '';

			$checks[] = array(
				'header'   => $name,
				'expected' => $value,
				'actual'   => $actual,
				'present'  => '' !== $actual,
				'matches'  => $this->matches( $name, $value, $actual ),
			);
		}

		return $checks;
	}

	/**
	 * Determines whether the actual header value matches the expected one.
	 *
	 * @param string $header_name Header name.
	 * @param string $expected    Expected value.
	 * @param string $actual      Actual value.
	 * @return bool
	 */
	private function matches( $header_name, $expected, $actual ) {
		if ( '' === $actual ) {
			return false;
		}

		if ( 0 === stripos( $header_name, 'Content-Security-Policy' ) ) {
			return $this->normalize_nonce_value( $expected ) === $this->normalize_nonce_value( $actual );
		}

		if ( in_array( $header_name, array( 'Report-To', 'NEL' ), true ) ) {
			return $this->normalize_json_value( $expected ) === $this->normalize_json_value( $actual );
		}

		return trim( $expected ) === trim( $actual );
	}

	/**
	 * Replaces runtime nonce values with a placeholder for comparisons.
	 *
	 * @param string $value Header value.
	 * @return string
	 */
	private function normalize_nonce_value( $value ) {
		$normalized_value = preg_replace( "/'nonce-[^']+'/", "'nonce-{dynamic}'", trim( (string) $value ) );

		return is_string( $normalized_value ) ? $normalized_value : trim( (string) $value );
	}

	/**
	 * Normalizes JSON-like header values for stable comparisons.
	 *
	 * @param string $value Header value.
	 * @return string
	 */
	private function normalize_json_value( $value ) {
		$decoded = json_decode( (string) $value, true );

		if ( ! is_array( $decoded ) ) {
			return trim( (string) $value );
		}

		$decoded = $this->sort_array_recursively( $decoded );

		return (string) wp_json_encode( $decoded );
	}

	/**
	 * Sorts associative arrays recursively.
	 *
	 * @param mixed $value Value to normalize.
	 * @return mixed
	 */
	private function sort_array_recursively( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( $value as $key => $item ) {
			$value[ $key ] = $this->sort_array_recursively( $item );
		}

		if ( array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
			ksort( $value );
		}

		return $value;
	}
}
