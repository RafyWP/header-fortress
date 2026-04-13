<?php
/**
 * Main plugin bootstrap.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Boots and wires plugin services.
 */
class Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Shared request rules.
	 *
	 * @var Request_Rules
	 */
	private $request_rules;

	/**
	 * CSP manager.
	 *
	 * @var CSP_Manager
	 */
	private $csp_manager;

	/**
	 * Header manager.
	 *
	 * @var Header_Manager
	 */
	private $header_manager;

	/**
	 * Reporting manager.
	 *
	 * @var Report_Manager
	 */
	private $report_manager;

	/**
	 * Scanner service.
	 *
	 * @var Scanner
	 */
	private $scanner;

	/**
	 * Admin page controller.
	 *
	 * @var Admin_Page
	 */
	private $admin_page;

	/**
	 * Boots the singleton.
	 *
	 * @return Plugin
	 */
	public static function boot() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->settings       = new Settings();
		$this->request_rules  = new Request_Rules( $this->settings );
		$this->csp_manager    = new CSP_Manager( $this->request_rules );
		$this->report_manager = new Report_Manager();
		$this->header_manager = new Header_Manager( $this->settings, $this->csp_manager, $this->report_manager, $this->request_rules );
		$this->scanner        = new Scanner( $this->header_manager );
		$this->admin_page     = new Admin_Page( $this->settings, $this->scanner, $this->report_manager );

		add_action( 'plugins_loaded', array( $this, 'init' ) );
		register_activation_hook( HEADER_FORTRESS_PLUGIN_FILE, array( __CLASS__, 'activate' ) );
	}

	/**
	 * Initializes the plugin services.
	 *
	 * @return void
	 */
	public function init() {
		load_plugin_textdomain(
			'header-fortress',
			false,
			dirname( plugin_basename( HEADER_FORTRESS_PLUGIN_FILE ) ) . '/languages'
		);

		$this->settings->register();
		$this->admin_page->register();
		$this->csp_manager->register();
		$this->header_manager->register();
		$this->report_manager->register();
		$this->scanner->register();
	}

	/**
	 * Gets the runtime CSP nonce.
	 *
	 * @return string
	 */
	public function get_csp_nonce() {
		return $this->csp_manager->get_nonce();
	}

	/**
	 * Activation routine.
	 *
	 * @return void
	 */
	public static function activate() {
		$defaults = Settings::get_defaults();
		$options  = get_option( Settings::OPTION_KEY, array() );

		if ( ! is_array( $options ) ) {
			$options = array();
		}

		update_option( Settings::OPTION_KEY, wp_parse_args( $options, $defaults ) );
	}
}
