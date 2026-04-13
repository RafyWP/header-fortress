<?php
/**
 * Plugin Name:       Header Fortress
 * Plugin URI:        https://spotren.com/gutenboy-files/
 * Description:       Manages security headers, dynamic nonce-based CSP, and WordPress admin settings.
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Rafa Santos
 * Author URI:        https://www.linkedin.com/in/rafy-co/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       header-fortress
 * Domain Path:       /languages
 *
 * @package HeaderFortress
 */

defined( 'ABSPATH' ) || exit;

define( 'HEADER_FORTRESS_VERSION', '2.0.0' );
define( 'HEADER_FORTRESS_PLUGIN_FILE', __FILE__ );
define( 'HEADER_FORTRESS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'HEADER_FORTRESS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-settings.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-request-rules.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-admin-page.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-csp-manager.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-header-manager.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-header-evaluator.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-report-manager.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-scanner.php';
require_once HEADER_FORTRESS_PLUGIN_DIR . 'includes/class-plugin.php';

\HeaderFortress\SecurityHeaders\Plugin::boot();

if ( ! function_exists( 'header_fortress_csp_nonce' ) ) {
	/**
	 * Gets the nonce generated for the current request.
	 *
	 * @return string
	 */
	function header_fortress_csp_nonce() {
		return \HeaderFortress\SecurityHeaders\Plugin::boot()->get_csp_nonce();
	}
}
