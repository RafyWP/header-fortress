<?php
/**
 * Uninstall routine for Header Fortress.
 *
 * @package HeaderFortress
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'header_fortress_options' );
delete_option( 'header_fortress_csp_reports' );
delete_option( 'header_fortress_csp_report_fingerprints' );

delete_transient( 'header_fortress_scanner_result' );

global $wpdb;

if ( isset( $wpdb->options ) ) {
	$patterns = array(
		'_transient_header_fortress_csp_report_%',
		'_transient_timeout_header_fortress_csp_report_%',
		'_transient_header_fortress_csp_rate_%',
		'_transient_timeout_header_fortress_csp_rate_%',
	);

	foreach ( $patterns as $pattern ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Wildcard cleanup of plugin-owned transients during uninstall.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$pattern
			)
		);
	}
}
