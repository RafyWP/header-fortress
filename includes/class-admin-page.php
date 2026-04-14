<?php
/**
 * Admin settings page rendering and actions.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the plugin settings screen and tools.
 */
class Admin_Page {
	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Scanner service.
	 *
	 * @var Scanner
	 */
	private $scanner;

	/**
	 * Report manager.
	 *
	 * @var Report_Manager
	 */
	private $report_manager;

	/**
	 * Constructor.
	 *
	 * @param Settings       $settings       Settings service.
	 * @param Scanner        $scanner        Scanner service.
	 * @param Report_Manager $report_manager Report manager.
	 */
	public function __construct( Settings $settings, Scanner $scanner, Report_Manager $report_manager ) {
		$this->settings       = $settings;
		$this->scanner        = $scanner;
		$this->report_manager = $report_manager;
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notice' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_header_fortress_reset_settings', array( $this, 'handle_reset_settings' ) );
		add_action( 'admin_post_header_fortress_export_settings', array( $this, 'handle_export_settings' ) );
		add_action( 'admin_post_header_fortress_import_settings', array( $this, 'handle_import_settings' ) );
		add_action( 'admin_post_header_fortress_apply_preset', array( $this, 'handle_apply_preset' ) );
		add_action( 'admin_post_header_fortress_clear_reports', array( $this, 'handle_clear_reports' ) );
		add_action( 'admin_post_header_fortress_refresh_scan', array( $this, 'handle_refresh_scan' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HEADER_FORTRESS_PLUGIN_FILE ), array( $this, 'add_action_links' ) );
	}

	/**
	 * Registers the settings page.
	 *
	 * @return void
	 */
	public function register_admin_page() {
		add_options_page(
			__( 'Header Fortress', 'header-fortress' ),
			__( 'Header Fortress', 'header-fortress' ),
			'manage_options',
			'header-fortress',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Enqueues admin assets for the plugin screen.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_header-fortress' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'header-fortress-admin-screen',
			HEADER_FORTRESS_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			HEADER_FORTRESS_VERSION
		);
	}

	/**
	 * Adds quick action links on the plugins screen.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array
	 */
	public function add_action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=header-fortress' ) ),
				esc_html__( 'Settings', 'header-fortress' )
			)
		);

		return $links;
	}

	/**
	 * Renders the plugin settings page.
	 *
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab     = $this->get_active_tab();
		$options = $this->settings->get_options();
		?>
		<div class="wrap hf-wrap">
			<h1><?php esc_html_e( 'Header Fortress', 'header-fortress' ); ?></h1>
			<p><?php esc_html_e( 'Configure security headers, CSP, reporting, and operational checks from one place.', 'header-fortress' ); ?></p>
			<?php $this->render_summary_cards(); ?>
			<?php $this->render_tabs( $tab ); ?>

			<?php if ( 'scanner' === $tab ) : ?>
				<?php $this->render_scanner_tab(); ?>
			<?php elseif ( 'reports' === $tab ) : ?>
				<?php $this->render_reports_tab(); ?>
			<?php elseif ( 'tools' === $tab ) : ?>
				<?php $this->render_tools_panel(); ?>
			<?php else : ?>
				<form class="hf-settings-form" action="options.php" method="post">
					<?php settings_fields( Settings::SETTINGS_GROUP ); ?>
					<input type="hidden" name="header_fortress_present_fields" value="<?php echo esc_attr( implode( ',', $this->get_tab_field_keys( $tab ) ) ); ?>" />
					<?php if ( 'general' === $tab ) : ?>
						<?php $this->render_general_tab( $options ); ?>
					<?php else : ?>
						<?php $this->render_advanced_tab( $options ); ?>
					<?php endif; ?>
					<?php submit_button(); ?>
				</form>
			<?php endif; ?>
			<?php $this->render_admin_script(); ?>
		</div>
		<?php
	}

	/**
	 * Resets plugin settings to defaults.
	 *
	 * @return void
	 */
	public function handle_reset_settings() {
		$this->assert_admin_action( 'header_fortress_reset_settings' );
		update_option( Settings::OPTION_KEY, Settings::get_defaults() );
		wp_safe_redirect( $this->get_admin_url( 'general', array( 'header_fortress_notice' => 'reset' ) ) );
		exit;
	}

	/**
	 * Exports the current settings as JSON.
	 *
	 * @return void
	 */
	public function handle_export_settings() {
		$this->assert_admin_action( 'header_fortress_export_settings' );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=header-fortress-settings.json' );

		$payload = wp_json_encode( $this->settings->get_options(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		echo false === $payload ? '{}' : $payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Imports settings from a JSON blob.
	 *
	 * @return void
	 */
	public function handle_import_settings() {
		$this->assert_admin_action( 'header_fortress_import_settings' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce and capability are verified in assert_admin_action().
		$payload = isset( $_POST['header_fortress_import_payload'] ) ? wp_unslash( $_POST['header_fortress_import_payload'] ) : '';
		$decoded = json_decode( $payload, true );

		if ( ! is_array( $decoded ) ) {
			wp_safe_redirect( $this->get_admin_url( 'general', array( 'header_fortress_notice' => 'import_error' ) ) );
			exit;
		}

		update_option( Settings::OPTION_KEY, $this->settings->sanitize_options( $decoded ) );
		wp_safe_redirect( $this->get_admin_url( 'general', array( 'header_fortress_notice' => 'imported' ) ) );
		exit;
	}

	/**
	 * Applies a built-in preset.
	 *
	 * @return void
	 */
	public function handle_apply_preset() {
		$this->assert_admin_action( 'header_fortress_apply_preset' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce and capability are verified in assert_admin_action().
		$preset  = isset( $_POST['header_fortress_preset'] ) ? sanitize_key( wp_unslash( $_POST['header_fortress_preset'] ) ) : '';
		$presets = Settings::get_presets();

		if ( ! isset( $presets[ $preset ] ) ) {
			wp_safe_redirect( $this->get_admin_url( 'general', array( 'header_fortress_notice' => 'preset_error' ) ) );
			exit;
		}

		update_option( Settings::OPTION_KEY, $presets[ $preset ]['options'] );
		$this->scanner->clear_cache();
		wp_safe_redirect( $this->get_admin_url( 'general', array( 'header_fortress_notice' => 'preset_applied' ) ) );
		exit;
	}

	/**
	 * Clears stored reports.
	 *
	 * @return void
	 */
	public function handle_clear_reports() {
		$this->assert_admin_action( 'header_fortress_clear_reports' );
		$this->report_manager->clear_reports();
		wp_safe_redirect( $this->get_admin_url( 'reports', array( 'header_fortress_notice' => 'reports_cleared' ) ) );
		exit;
	}

	/**
	 * Refreshes the scanner cache.
	 *
	 * @return void
	 */
	public function handle_refresh_scan() {
		$this->assert_admin_action( 'header_fortress_refresh_scan' );
		$this->scanner->clear_cache();
		wp_safe_redirect( $this->get_admin_url( 'scanner', array( 'header_fortress_notice' => 'scan_refreshed' ) ) );
		exit;
	}

	/**
	 * Renders page-level admin notices for tool actions.
	 *
	 * @return void
	 */
	public function render_admin_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading query args for admin notice routing only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading query args for admin notice routing only.
		$notice = isset( $_GET['header_fortress_notice'] ) ? sanitize_key( wp_unslash( $_GET['header_fortress_notice'] ) ) : '';

		if ( 'header-fortress' !== $page || '' === $notice ) {
			return;
		}

		$map = array(
			'reset'           => array( 'success', __( 'Settings reset to defaults.', 'header-fortress' ) ),
			'imported'        => array( 'success', __( 'Settings imported successfully.', 'header-fortress' ) ),
			'import_error'    => array( 'error', __( 'The imported JSON could not be parsed.', 'header-fortress' ) ),
			'preset_applied'  => array( 'success', __( 'Preset applied successfully.', 'header-fortress' ) ),
			'preset_error'    => array( 'error', __( 'The selected preset is invalid.', 'header-fortress' ) ),
			'reports_cleared' => array( 'success', __( 'Stored reports were cleared.', 'header-fortress' ) ),
			'scan_refreshed'  => array( 'success', __( 'Scanner cache refreshed.', 'header-fortress' ) ),
		);

		if ( ! isset( $map[ $notice ] ) ) {
			return;
		}

		list( $type, $message ) = $map[ $notice ];
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Renders the general settings tab.
	 *
	 * @param array<string, mixed> $options Current settings.
	 * @return void
	 */
	private function render_general_tab( array $options ) {
		?>
		<h2><?php esc_html_e( 'Plugin Behavior', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enabled', __( 'Plugin', 'header-fortress' ), __( 'Enables or disables all headers managed by this plugin.', 'header-fortress' ), $options ); ?>
				<?php $this->render_checkbox_row( 'frontend_only', __( 'Frontend only', 'header-fortress' ), __( 'Prevents headers from being sent in wp-admin and internal WordPress screens.', 'header-fortress' ), $options ); ?>
				<?php $this->render_textarea_row( 'exclude_paths', __( 'Excluded paths', 'header-fortress' ), __( 'List the request paths where Header Fortress should stay inactive, such as endpoints, callbacks, or areas that need custom handling.', 'header-fortress' ), $options, 4 ); ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Content Security Policy', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_csp', __( 'Content Security Policy (CSP)', 'header-fortress' ), __( 'Sends the CSP policy on frontend requests.', 'header-fortress' ), $options ); ?>
				<?php $this->render_checkbox_row( 'csp_report_only', __( 'Report-Only mode', 'header-fortress' ), __( 'Uses Content-Security-Policy-Report-Only so you can validate changes without blocking.', 'header-fortress' ), $options ); ?>
				<?php $this->render_checkbox_row( 'enable_nonce_injection', __( 'Inject nonce into scripts', 'header-fortress' ), __( 'Adds a unique nonce to script tags so your CSP can allow trusted inline and enqueued scripts without opening broader script execution.', 'header-fortress' ), $options ); ?>
				<?php $this->render_textarea_row( 'csp_policy', __( 'CSP policy', 'header-fortress' ), __( 'Define the Content Security Policy sent by the plugin. If nonce injection is enabled, place {nonce} in the script directive where the runtime nonce should appear.', 'header-fortress' ), $options, 8, 'enable_csp' ); ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Strict-Transport-Security (HSTS)', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_hsts', __( 'HSTS', 'header-fortress' ), __( 'Only sent when the current request is using HTTPS.', 'header-fortress' ), $options ); ?>
				<?php $this->render_number_row( 'hsts_max_age', __( 'HSTS max-age', 'header-fortress' ), __( 'Defines how long browsers should remember to use HTTPS only for this site after the header is received.', 'header-fortress' ), $options, 'enable_hsts' ); ?>
				<?php $this->render_checkbox_row( 'hsts_include_subdomains', __( 'HSTS includeSubDomains', 'header-fortress' ), __( 'Extends HSTS protection to all subdomains under the current domain.', 'header-fortress' ), $options, 'enable_hsts' ); ?>
				<?php $this->render_checkbox_row( 'hsts_preload', __( 'HSTS preload', 'header-fortress' ), __( 'Enable only if the domain meets preload list requirements.', 'header-fortress' ), $options, 'enable_hsts' ); ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'X-Frame-Options', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_x_frame_options', __( 'X-Frame-Options', 'header-fortress' ), __( 'Controls whether other sites are allowed to embed your pages in frames.', 'header-fortress' ), $options ); ?>
				<?php
				$this->render_select_row(
					'x_frame_options',
					__( 'Behavior', 'header-fortress' ),
					__( 'Choose whether pages from this site can be embedded in frames and, if allowed, who is permitted to do it.', 'header-fortress' ),
					$options,
					array(
						'SAMEORIGIN' => __( 'Same origin only', 'header-fortress' ),
						'DENY'       => __( 'Block all framing', 'header-fortress' ),
					),
					'enable_x_frame_options'
				);
				?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'X-Content-Type-Options', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_x_content_type', __( 'X-Content-Type-Options', 'header-fortress' ), __( 'Prevents browsers from guessing file types differently from what the server declares.', 'header-fortress' ), $options ); ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Referrer-Policy', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_referrer_policy', __( 'Referrer-Policy', 'header-fortress' ), __( 'Controls how much referral information the browser sends when users leave your site.', 'header-fortress' ), $options ); ?>
				<?php
				$this->render_select_row(
					'referrer_policy',
					__( 'Behavior', 'header-fortress' ),
					__( 'Choose how much URL and origin information browsers should share when users navigate away from your site.', 'header-fortress' ),
					$options,
					array(
						'strict-origin-when-cross-origin' => __( 'Balanced privacy', 'header-fortress' ),
						'no-referrer'                     => __( 'No referrer data', 'header-fortress' ),
						'same-origin'                     => __( 'Only same origin', 'header-fortress' ),
						'strict-origin'                   => __( 'Origin only on secure requests', 'header-fortress' ),
						'origin'                          => __( 'Origin only', 'header-fortress' ),
						'origin-when-cross-origin'        => __( 'Full referrer on same origin', 'header-fortress' ),
						'no-referrer-when-downgrade'      => __( 'Legacy browser default', 'header-fortress' ),
						'unsafe-url'                      => __( 'Send full referrer always', 'header-fortress' ),
					),
					'enable_referrer_policy'
				);
				?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Permissions-Policy', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_permissions_policy', __( 'Permissions-Policy', 'header-fortress' ), __( 'Restricts access to browser features such as camera, microphone, and geolocation.', 'header-fortress' ), $options ); ?>
				<?php $this->render_textarea_row( 'permissions_policy', __( 'Rules', 'header-fortress' ), __( 'Set which browser capabilities are allowed or denied for this site and embedded contexts, such as camera, microphone, or geolocation.', 'header-fortress' ), $options, 5, 'enable_permissions_policy' ); ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Renders the advanced settings tab.
	 *
	 * @param array<string, mixed> $options Current settings.
	 * @return void
	 */
	private function render_advanced_tab( array $options ) {
		?>
		<h2><?php esc_html_e( 'Cross-Origin-Opener-Policy (COOP)', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_cross_origin_opener_policy', __( 'COOP', 'header-fortress' ), __( 'Isolates this page from cross-origin windows and popups, which helps reduce risky interactions between browsing contexts.', 'header-fortress' ), $options ); ?>
				<?php
				$this->render_select_row(
					'cross_origin_opener_policy',
					__( 'Behavior', 'header-fortress' ),
					__( 'Choose how isolated this page should be from cross-origin windows and popups opened alongside it.', 'header-fortress' ),
					$options,
					array(
						'same-origin'              => __( 'Strong isolation', 'header-fortress' ),
						'same-origin-allow-popups' => __( 'Isolation with popups allowed', 'header-fortress' ),
						'unsafe-none'              => __( 'No isolation', 'header-fortress' ),
					),
					'enable_cross_origin_opener_policy'
				);
				?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Cross-Origin-Embedder-Policy (COEP)', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_cross_origin_embedder_policy', __( 'COEP', 'header-fortress' ), __( 'Requires explicit permission for cross-origin resources before the browser can embed them in this page.', 'header-fortress' ), $options ); ?>
				<?php
				$this->render_select_row(
					'cross_origin_embedder_policy',
					__( 'Behavior', 'header-fortress' ),
					__( 'Choose whether cross-origin resources need explicit opt-in before the browser is allowed to load them into this page.', 'header-fortress' ),
					$options,
					array(
						'require-corp'   => __( 'Require explicit cross-origin permission', 'header-fortress' ),
						'credentialless' => __( 'Allow credentialless cross-origin loads', 'header-fortress' ),
						'unsafe-none'    => __( 'No embedder protection', 'header-fortress' ),
					),
					'enable_cross_origin_embedder_policy'
				);
				?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Cross-Origin-Resource-Policy (CORP)', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_cross_origin_resource_policy', __( 'CORP', 'header-fortress' ), __( 'Controls which external origins are allowed to load and read resources served by your site.', 'header-fortress' ), $options ); ?>
				<?php
				$this->render_select_row(
					'cross_origin_resource_policy',
					__( 'Behavior', 'header-fortress' ),
					__( 'Choose which origins are allowed to consume resources served by this site, such as scripts, images, and other assets.', 'header-fortress' ),
					$options,
					array(
						'same-origin'  => __( 'Only same origin can read resources', 'header-fortress' ),
						'same-site'    => __( 'Only same site can read resources', 'header-fortress' ),
						'cross-origin' => __( 'Allow any origin to read resources', 'header-fortress' ),
					),
					'enable_cross_origin_resource_policy'
				);
				?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Clear-Site-Data', 'header-fortress' ); ?></h2>
		<table class="form-table" role="presentation">
			<tbody>
				<?php $this->render_checkbox_row( 'enable_clear_site_data', __( 'Clear-Site-Data', 'header-fortress' ), __( 'Use carefully. This header can clear client-side data.', 'header-fortress' ), $options ); ?>
				<?php $this->render_clear_site_data_row( 'clear_site_data', __( 'Clear-Site-Data directives', 'header-fortress' ), __( 'Choose which browser-side data types should be cleared when this header is sent, such as cache, cookies, storage, or execution contexts.', 'header-fortress' ), $options, 'enable_clear_site_data' ); ?>
			</tbody>
		</table>

		<?php
	}

	/**
	 * Renders the scanner tab.
	 *
	 * @return void
	 */
	private function render_scanner_tab() {
		$scan          = $this->scanner->get_scan_results();
		$scan_controls = $this->get_scan_control_results( $scan );
		?>
		<div class="hf-settings-form hf-panel-surface">
			<?php if ( empty( $scan['success'] ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $scan['error'] ); ?></p></div>
			<?php else : ?>
				<?php if ( ! empty( $scan['conflicts'] ) ) : ?>
					<div class="notice notice-warning">
						<p><?php esc_html_e( 'Potential conflicts were detected between Header Fortress and another source of security headers, such as a plugin, the server, or a CDN.', 'header-fortress' ); ?></p>
						<ul>
							<?php foreach ( $scan['conflicts'] as $conflict ) : ?>
								<li><?php echo esc_html( $conflict ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
				<ul class="hf-scan-list">
					<?php foreach ( $scan_controls as $control ) : ?>
						<li class="hf-scan-list__item">
							<div class="hf-scan-list__main">
								<code class="hf-scan-list__label"><?php echo esc_html( $control['label'] ); ?></code>
							</div>
							<div class="hf-scan-list__status">
								<span class="hf-scan-chip hf-scan-chip--<?php echo esc_attr( $control['status_class'] ); ?>">
									<span class="dashicons <?php echo esc_attr( $control['icon_class'] ); ?>" aria-hidden="true"></span>
									<span><?php echo esc_html( $control['status_label'] ); ?></span>
								</span>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<div class="hf-scan-meta">
				<p><strong><?php esc_html_e( 'Target URL:', 'header-fortress' ); ?></strong> <code><?php echo esc_html( $scan['url'] ); ?></code></p>
				<p><strong><?php esc_html_e( 'Last scan:', 'header-fortress' ); ?></strong> <?php echo esc_html( $scan['scanned_at'] ); ?></p>
				<?php if ( ! empty( $scan['success'] ) ) : ?>
					<p><strong><?php esc_html_e( 'HTTP status:', 'header-fortress' ); ?></strong> <?php echo esc_html( (string) $scan['status'] ); ?></p>
				<?php endif; ?>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=header_fortress_refresh_scan' ), 'header_fortress_refresh_scan' ) ); ?>">
						<?php esc_html_e( 'Refresh scan', 'header-fortress' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the reports tab.
	 *
	 * @return void
	 */
	private function render_reports_tab() {
		$reports = $this->report_manager->get_reports();
		$options = $this->settings->get_options();
		?>
		<div class="hf-panel-surface">
			<form class="hf-settings-form hf-panel-surface" action="options.php" method="post">
				<?php settings_fields( Settings::SETTINGS_GROUP ); ?>
				<input type="hidden" name="header_fortress_present_fields" value="<?php echo esc_attr( implode( ',', $this->get_tab_field_keys( 'reports' ) ) ); ?>" />
				<h2><?php esc_html_e( 'Reporting Controls', 'header-fortress' ); ?></h2>
				<table class="form-table" role="presentation">
					<tbody>
						<?php $this->render_checkbox_row( 'enable_csp_reporting', __( 'CSP reporting directives', 'header-fortress' ), __( 'Appends report-uri and optionally report-to directives to the CSP policy.', 'header-fortress' ), $options ); ?>
						<?php $this->render_checkbox_row( 'enable_report_to', __( 'Report-To', 'header-fortress' ), __( 'Sends a Report-To header pointing to the built-in reporting endpoint.', 'header-fortress' ), $options ); ?>
						<?php $this->render_text_row( 'report_to_group', __( 'Report-To group', 'header-fortress' ), __( 'Sets the reporting group name browsers should use when sending reports to the endpoint configured by this plugin.', 'header-fortress' ), $options, 'enable_report_to' ); ?>
						<?php $this->render_number_row( 'report_to_max_age', __( 'Report-To max-age', 'header-fortress' ), __( 'Defines how long browsers should cache this reporting group before requesting updated instructions.', 'header-fortress' ), $options, 'enable_report_to' ); ?>
						<?php $this->render_checkbox_row( 'enable_nel', __( 'NEL', 'header-fortress' ), __( 'Sends the Network Error Logging header.', 'header-fortress' ), $options ); ?>
						<?php $this->render_number_row( 'nel_max_age', __( 'NEL max-age', 'header-fortress' ), __( 'Defines how long browsers should keep sending network error reports under this NEL policy.', 'header-fortress' ), $options, 'enable_nel' ); ?>
						<?php $this->render_checkbox_row( 'nel_include_subdomains', __( 'NEL include_subdomains', 'header-fortress' ), __( 'Extends network error reporting to subdomains that share this policy.', 'header-fortress' ), $options, 'enable_nel' ); ?>
					</tbody>
				</table>
				<h2><?php esc_html_e( 'Reporting Endpoint', 'header-fortress' ); ?></h2>
				<p><code><?php echo esc_html( $this->report_manager->get_endpoint_url() ); ?></code></p>
				<p class="description"><?php esc_html_e( 'This endpoint stores recent, deduplicated CSP reports inside WordPress so you can review them below.', 'header-fortress' ); ?></p>
				<?php submit_button( __( 'Save reporting settings', 'header-fortress' ) ); ?>
			</form>
			<div class="hf-settings-form hf-panel-surface">
				<h2><?php esc_html_e( 'Stored Reports', 'header-fortress' ); ?></h2>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=header_fortress_clear_reports' ), 'header_fortress_clear_reports' ) ); ?>">
						<?php esc_html_e( 'Clear stored reports', 'header-fortress' ); ?>
					</a>
				</p>
				<p><strong><?php esc_html_e( 'Reporting endpoint:', 'header-fortress' ); ?></strong> <code><?php echo esc_html( $this->report_manager->get_endpoint_url() ); ?></code></p>
				<p class="description"><?php esc_html_e( 'Only recent, deduplicated reports are stored to reduce noise and unnecessary writes.', 'header-fortress' ); ?></p>
				<?php if ( empty( $reports ) ) : ?>
					<p><?php esc_html_e( 'No CSP reports have been stored yet.', 'header-fortress' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Time', 'header-fortress' ); ?></th>
								<th><?php esc_html_e( 'IP', 'header-fortress' ); ?></th>
								<th><?php esc_html_e( 'Payload', 'header-fortress' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( array_reverse( $reports ) as $report ) : ?>
								<?php $report_json = wp_json_encode( $report['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ); ?>
								<tr>
									<td><?php echo esc_html( $report['time'] ); ?></td>
									<td><?php echo esc_html( $report['ip'] ); ?></td>
									<td><pre class="hf-pre"><?php echo esc_html( false === $report_json ? '{}' : $report_json ); ?></pre></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the tools panel shown on the general tab.
	 *
	 * @return void
	 */
	private function render_tools_panel() {
		$presets       = Settings::get_presets();
		$preset_order  = array( 'minimum', 'balanced', 'compatibility', 'privacy', 'report_only', 'strict' );
		$preset_levels = array(
			'minimum'       => __( '1. Least restrictive', 'header-fortress' ),
			'balanced'      => __( '2. Low restriction', 'header-fortress' ),
			'compatibility' => __( '3. Compatibility oriented', 'header-fortress' ),
			'privacy'       => __( '4. Privacy oriented', 'header-fortress' ),
			'report_only'   => __( '5. Medium restriction', 'header-fortress' ),
			'strict'        => __( '6. Most restrictive', 'header-fortress' ),
		);
		?>
		<div class="hf-settings-form hf-panel-surface">
			<h2><?php esc_html_e( 'Tools', 'header-fortress' ); ?></h2>
			<p><?php esc_html_e( 'Export settings, import a JSON configuration, or reset everything back to defaults.', 'header-fortress' ); ?></p>

			<div class="hf-panel">
				<h3><?php esc_html_e( 'Security presets', 'header-fortress' ); ?></h3>
				<p><?php esc_html_e( 'Apply a curated preset as a starting point, then fine-tune the details in the tabs above.', 'header-fortress' ); ?></p>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<?php wp_nonce_field( 'header_fortress_apply_preset' ); ?>
					<input type="hidden" name="action" value="header_fortress_apply_preset" />
					<div class="hf-choice-grid hf-choice-grid--presets" role="radiogroup" aria-label="<?php esc_attr_e( 'Security presets', 'header-fortress' ); ?>">
						<?php foreach ( $preset_order as $key ) : ?>
							<?php if ( empty( $presets[ $key ] ) ) : ?>
								<?php continue; ?>
							<?php endif; ?>
							<?php $preset = $presets[ $key ]; ?>
							<?php $field_id = 'header-fortress-preset-' . sanitize_html_class( $key ); ?>
							<label class="hf-choice-card hf-choice-card--preset" for="<?php echo esc_attr( $field_id ); ?>">
								<input
									id="<?php echo esc_attr( $field_id ); ?>"
									class="hf-choice-card__input"
									type="radio"
									name="header_fortress_preset"
									value="<?php echo esc_attr( $key ); ?>"
								/>
								<span class="hf-choice-card__label"><?php echo esc_html( $preset['label'] ); ?></span>
								<span class="hf-choice-card__description"><?php echo esc_html( $preset['description'] ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<button type="submit" class="button button-secondary" id="header-fortress-apply-preset" disabled><?php esc_html_e( 'Apply preset', 'header-fortress' ); ?></button>
				</form>
				<script>
					document.addEventListener('DOMContentLoaded', function () {
						var presetInputs = document.querySelectorAll('input[name="header_fortress_preset"]');
						var applyButton = document.getElementById('header-fortress-apply-preset');

						if (!presetInputs.length || !applyButton) {
							return;
						}

						var syncPresetButton = function () {
							var hasSelection = Array.prototype.some.call(presetInputs, function (input) {
								return input.checked;
							});

							applyButton.disabled = !hasSelection;
						};

						Array.prototype.forEach.call(presetInputs, function (input) {
							input.addEventListener('change', syncPresetButton);
						});

						syncPresetButton();
					});
				</script>
			</div>

			<p>
				<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=header_fortress_export_settings' ), 'header_fortress_export_settings' ) ); ?>"><?php esc_html_e( 'Export settings', 'header-fortress' ); ?></a>
				<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=header_fortress_reset_settings' ), 'header_fortress_reset_settings' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Reset all Header Fortress settings to defaults?', 'header-fortress' ) ); ?>');"><?php esc_html_e( 'Reset to defaults', 'header-fortress' ); ?></a>
			</p>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<?php wp_nonce_field( 'header_fortress_import_settings' ); ?>
				<input type="hidden" name="action" value="header_fortress_import_settings" />
				<p><label for="header_fortress_import_payload"><strong><?php esc_html_e( 'Import settings JSON', 'header-fortress' ); ?></strong></label></p>
				<textarea class="large-text code" rows="8" id="header_fortress_import_payload" name="header_fortress_import_payload"></textarea>
				<p><button type="submit" class="button button-secondary"><?php esc_html_e( 'Import settings', 'header-fortress' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Renders the tab navigation.
	 *
	 * @param string $active_tab Active tab slug.
	 * @return void
	 */
	private function render_tabs( $active_tab ) {
		$tabs = array(
			'general'  => __( 'General', 'header-fortress' ),
			'advanced' => __( 'Advanced', 'header-fortress' ),
			'tools'    => __( 'Tools', 'header-fortress' ),
			'scanner'  => __( 'Scanner', 'header-fortress' ),
			'reports'  => __( 'Reports', 'header-fortress' ),
		);
		?>
		<nav class="nav-tab-wrapper">
			<?php foreach ( $tabs as $tab => $label ) : ?>
				<a class="nav-tab <?php echo esc_attr( $active_tab === $tab ? 'nav-tab-active' : '' ); ?>" href="<?php echo esc_url( $this->get_admin_url( $tab ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Renders the summary cards above the settings form.
	 *
	 * @return void
	 */
	private function render_summary_cards() {
		$score_summary = $this->build_score_summary();
		$cards         = array(
			array(
				'label'      => __( 'Security grade', 'header-fortress' ),
				'value'      => $score_summary['grade'],
				'meta_lines' => $score_summary['grade_meta_lines'],
				'class'      => 'hf-card--grade ' . $score_summary['grade_class'],
			),
			array(
				'label'      => __( 'Score', 'header-fortress' ),
				'value'      => $score_summary['score_label'],
				'meta_lines' => array(
					__( 'Measures the security headers', 'header-fortress' ),
					__( 'currently delivered in the final', 'header-fortress' ),
					__( 'live response seen by visitors.', 'header-fortress' ),
				),
			),
			array(
				'label'      => __( 'Headers present', 'header-fortress' ),
				'value'      => $score_summary['headers_label'],
				'meta_lines' => array(
					__( 'Counts how many tracked headers', 'header-fortress' ),
					__( 'were found in the latest final', 'header-fortress' ),
					__( 'response returned by the site.', 'header-fortress' ),
				),
			),
			array(
				'label'      => __( 'Conflicts', 'header-fortress' ),
				'value'      => $score_summary['conflicts_label'],
				'meta_lines' => $score_summary['conflict_meta_lines'],
			),
		);
		?>
		<div class="hf-grid">
			<?php foreach ( $cards as $card ) : ?>
				<div class="hf-card<?php echo empty( $card['class'] ) ? '' : ' ' . esc_attr( $card['class'] ); ?>">
					<div class="hf-card__label"><?php echo esc_html( $card['label'] ); ?></div>
					<div class="hf-card__value"><?php echo esc_html( $card['value'] ); ?></div>
					<?php if ( ! empty( $card['meta_lines'] ) ) : ?>
						<div class="hf-card__meta">
							<?php foreach ( $card['meta_lines'] as $meta_line ) : ?>
								<span class="hf-card__meta-line"><?php echo esc_html( $meta_line ); ?></span>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Builds the top-level score summary from the latest scan result.
	 *
	 * @return array<string, mixed>
	 */
	private function build_score_summary() {
		$scan = $this->scanner->get_scan_results();

		if ( empty( $scan['success'] ) ) {
			return array(
				'grade'               => __( 'N/A', 'header-fortress' ),
				'grade_meta_lines'    => array(
					__( 'The grade could not be calculated', 'header-fortress' ),
					__( 'because the scanner could not reach the site.', 'header-fortress' ),
				),
				'grade_class'         => 'hf-card--neutral',
				'score_label'         => __( 'Unavailable', 'header-fortress' ),
				'headers_label'       => __( '0/0', 'header-fortress' ),
				'conflicts_label'     => '0',
				'conflict_meta_lines' => array(
					__( 'No conflict analysis is available', 'header-fortress' ),
					__( 'until the scanner can fetch a valid', 'header-fortress' ),
					__( 'response from the configured site URL.', 'header-fortress' ),
				),
			);
		}

		$score_inventory  = $this->get_score_inventory();
		$total_checks     = count( $score_inventory );
		$present_checks   = 0;
		$conflict_count   = count( $scan['conflicts'] );
		$base_score       = 0;
		$conflict_penalty = min( 30, $conflict_count * 5 );
		$score_controls   = $this->get_scan_control_results( $scan, $score_inventory );

		foreach ( $score_controls as $control ) {
			if ( empty( $control['present'] ) ) {
				continue;
			}

			++$present_checks;
		}

		if ( $total_checks > 0 ) {
			$base_score = (int) round( ( $present_checks / $total_checks ) * 100 );
		}

		$score      = max( 0, $base_score - $conflict_penalty );
		$grade_data = $this->get_score_grade_data( $score );

		return array(
			'grade'               => $grade_data['label'],
			'grade_meta_lines'    => array(
				sprintf(
					/* translators: %d: score percentage */
					__( 'This grade summarizes the current', 'header-fortress' ),
				),
				sprintf(
					/* translators: %d: score percentage */
					__( 'header protection score: %d%%.', 'header-fortress' ),
					$score
				),
			),
			'grade_class'         => 'hf-card--' . $grade_data['class'],
			'score_label'         => sprintf(
				/* translators: %d: score percentage */
				__( '%d%%', 'header-fortress' ),
				$score
			),
			'headers_label'       => sprintf(
				/* translators: 1: matched headers count, 2: total headers count */
				__( '%1$d/%2$d', 'header-fortress' ),
				$present_checks,
				$total_checks
			),
			'conflicts_label'     => (string) $conflict_count,
			'conflict_meta_lines' => array(
				__( 'Flags duplication or suspicious', 'header-fortress' ),
				__( 'rewrites from the server, CDN,', 'header-fortress' ),
				__( 'or another security layer.', 'header-fortress' ),
				sprintf(
					/* translators: %s: scan timestamp */
					__( 'Last scan: %s', 'header-fortress' ),
					$scan['scanned_at']
				),
			),
		);
	}

	/**
	 * Gets the fixed inventory of scored security controls.
	 *
	 * @return array<int, array<int, string>>
	 */
	private function get_score_inventory() {
		return array(
			array(
				'label'   => 'Content-Security-Policy',
				'headers' => array( 'Content-Security-Policy', 'Content-Security-Policy-Report-Only' ),
			),
			array(
				'label'   => 'Strict-Transport-Security',
				'headers' => array( 'Strict-Transport-Security' ),
			),
			array(
				'label'   => 'X-Frame-Options',
				'headers' => array( 'X-Frame-Options' ),
			),
			array(
				'label'   => 'X-Content-Type-Options',
				'headers' => array( 'X-Content-Type-Options' ),
			),
			array(
				'label'   => 'Referrer-Policy',
				'headers' => array( 'Referrer-Policy' ),
			),
			array(
				'label'   => 'Permissions-Policy',
				'headers' => array( 'Permissions-Policy' ),
			),
			array(
				'label'   => 'Cross-Origin-Opener-Policy',
				'headers' => array( 'Cross-Origin-Opener-Policy' ),
			),
			array(
				'label'   => 'Cross-Origin-Embedder-Policy',
				'headers' => array( 'Cross-Origin-Embedder-Policy' ),
			),
			array(
				'label'   => 'Cross-Origin-Resource-Policy',
				'headers' => array( 'Cross-Origin-Resource-Policy' ),
			),
			array(
				'label'   => 'Report-To',
				'headers' => array( 'Report-To' ),
			),
			array(
				'label'   => 'NEL',
				'headers' => array( 'NEL' ),
			),
		);
	}

	/**
	 * Gets the full fixed inventory displayed in the scanner UI.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_scanner_inventory() {
		$inventory   = $this->get_score_inventory();
		$inventory[] = array(
			'label'   => 'Clear-Site-Data',
			'headers' => array( 'Clear-Site-Data' ),
		);

		return $inventory;
	}

	/**
	 * Builds fixed control results from raw scan checks.
	 *
	 * @param array<string, mixed>                  $scan      Raw scan result payload.
	 * @param array<int, array<string, mixed>>|null $inventory Optional control inventory.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_scan_control_results( array $scan, $inventory = null ) {
		$inventory        = is_array( $inventory ) ? $inventory : $this->get_scanner_inventory();
		$checks_by_header = array();
		$headers_by_key   = array();
		$results          = array();

		foreach ( $scan['checks'] as $check ) {
			$checks_by_header[ strtolower( $check['header'] ) ] = $check;
		}

		if ( ! empty( $scan['headers'] ) && is_array( $scan['headers'] ) ) {
			foreach ( $scan['headers'] as $header_key => $value ) {
				$headers_by_key[ strtolower( (string) $header_key ) ] = $value;
			}
		}

		foreach ( $inventory as $control ) {
			$matches_plugin     = false;
			$has_mismatch       = false;
			$present            = false;
			$present_header     = '';
			$present_header_key = '';

			foreach ( $control['headers'] as $header_name ) {
				$header_key = strtolower( $header_name );

				if ( ! empty( $checks_by_header[ $header_key ]['matches'] ) ) {
					$matches_plugin = true;
				}

				if ( ! empty( $checks_by_header[ $header_key ]['present'] ) && empty( $checks_by_header[ $header_key ]['matches'] ) ) {
					$has_mismatch = true;
				}

				if ( ! empty( $checks_by_header[ $header_key ]['present'] ) || isset( $headers_by_key[ $header_key ] ) ) {
					$present = true;

					if ( '' === $present_header_key && isset( $headers_by_key[ $header_key ] ) ) {
						$present_header_key = $header_key;
						$present_header     = (string) $headers_by_key[ $header_key ];
					}
				}
			}

			$status = $this->build_scan_status_result(
				$control,
				$scan,
				$present,
				$matches_plugin,
				$has_mismatch,
				$present_header_key,
				$present_header
			);

			$results[] = array(
				'label'          => $control['label'],
				'present'        => $present,
				'matches_plugin' => $matches_plugin,
				'status_label'   => $status['label'],
				'status_class'   => $status['class'],
				'icon_class'     => $status['icon_class'],
			);
		}

		return $results;
	}

	/**
	 * Builds the visible scanner status for a single header control.
	 *
	 * @param array<string, mixed> $control            Scanner control inventory item.
	 * @param array<string, mixed> $scan               Raw scan payload.
	 * @param bool                 $present            Whether the header is present in the live response.
	 * @param bool                 $matches_plugin     Whether the live value matches Header Fortress.
	 * @param bool                 $has_mismatch       Whether Header Fortress expected a different value.
	 * @param string               $present_header_key Lowercase header key found in the live response.
	 * @param string               $present_header     Raw live header value.
	 * @return array<string, string>
	 */
	private function build_scan_status_result( array $control, array $scan, $present, $matches_plugin, $has_mismatch, $present_header_key, $present_header ) {
		if ( ! $present ) {
			return array(
				'label'      => __( 'Missing', 'header-fortress' ),
				'class'      => 'error',
				'icon_class' => 'dashicons-dismiss hf-scan-status--error',
			);
		}

		if ( $matches_plugin ) {
			return array(
				'label'      => __( 'Received via Header Fortress', 'header-fortress' ),
				'class'      => 'plugin',
				'icon_class' => 'dashicons-yes-alt hf-scan-status--ok',
			);
		}

		if ( $this->is_cloudflare_attributed_header( $control, $scan, $present_header_key, $present_header ) ) {
			return array(
				'label'      => __( 'Received via Cloudflare', 'header-fortress' ),
				'class'      => 'cloudflare',
				'icon_class' => 'dashicons-cloud hf-scan-status--ok',
			);
		}

		if ( $has_mismatch ) {
			return array(
				'label'      => __( 'Received via external source', 'header-fortress' ),
				'class'      => 'external',
				'icon_class' => 'dashicons-admin-site-alt3 hf-scan-status--ok',
			);
		}

		return array(
			'label'      => __( 'Present', 'header-fortress' ),
			'class'      => 'present',
			'icon_class' => 'dashicons-yes-alt hf-scan-status--ok',
		);
	}

	/**
	 * Determines whether a live header most likely comes from Cloudflare.
	 *
	 * Attribution is intentionally conservative. It only identifies Cloudflare
	 * when the response clearly carries Cloudflare markers and the header itself
	 * also looks like a Cloudflare-managed reporting header.
	 *
	 * @param array<string, mixed> $control            Scanner control inventory item.
	 * @param array<string, mixed> $scan               Raw scan payload.
	 * @param string               $present_header_key Lowercase header key found in the live response.
	 * @param string               $present_header     Raw live header value.
	 * @return bool
	 */
	private function is_cloudflare_attributed_header( array $control, array $scan, $present_header_key, $present_header ) {
		if ( ! $this->response_uses_cloudflare( $scan ) ) {
			return false;
		}

		if ( ! in_array( $control['label'], array( 'Report-To', 'NEL' ), true ) ) {
			return false;
		}

		if ( ! in_array( $present_header_key, array( 'report-to', 'nel' ), true ) ) {
			return false;
		}

		return false !== stripos( $present_header, 'cf-nel' );
	}

	/**
	 * Determines whether the live response clearly passed through Cloudflare.
	 *
	 * @param array<string, mixed> $scan Raw scan payload.
	 * @return bool
	 */
	private function response_uses_cloudflare( array $scan ) {
		if ( empty( $scan['headers'] ) || ! is_array( $scan['headers'] ) ) {
			return false;
		}

		$headers = array_change_key_case( $scan['headers'], CASE_LOWER );

		if ( ! empty( $headers['server'] ) && false !== stripos( (string) $headers['server'], 'cloudflare' ) ) {
			return true;
		}

		return isset( $headers['cf-ray'] ) || isset( $headers['cf-cache-status'] );
	}

	/**
	 * Maps a numeric score to a grade label and CSS class.
	 *
	 * @param int $score Numeric score from 0 to 100.
	 * @return array<string, string>
	 */
	private function get_score_grade_data( $score ) {
		if ( $score >= 95 ) {
			return array(
				'label' => 'A+',
				'class' => 'aplus',
			);
		}

		if ( $score >= 90 ) {
			return array(
				'label' => 'A',
				'class' => 'a',
			);
		}

		if ( $score >= 80 ) {
			return array(
				'label' => 'B',
				'class' => 'b',
			);
		}

		if ( $score >= 70 ) {
			return array(
				'label' => 'C',
				'class' => 'c',
			);
		}

		if ( $score >= 60 ) {
			return array(
				'label' => 'D',
				'class' => 'd',
			);
		}

		return array(
			'label' => 'F',
			'class' => 'f',
		);
	}

	/**
	 * Gets the active tab slug.
	 *
	 * @return string
	 */
	private function get_active_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading query args for admin screen state only.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';

		return in_array( $tab, array( 'general', 'advanced', 'tools', 'scanner', 'reports' ), true ) ? $tab : 'general';
	}

	/**
	 * Gets the option keys rendered on a given settings tab.
	 *
	 * @param string $tab Tab slug.
	 * @return array<int, string>
	 */
	private function get_tab_field_keys( $tab ) {
		if ( 'advanced' === $tab ) {
			return array(
				'enable_cross_origin_opener_policy',
				'enable_cross_origin_embedder_policy',
				'enable_cross_origin_resource_policy',
				'cross_origin_opener_policy',
				'cross_origin_embedder_policy',
				'cross_origin_resource_policy',
				'enable_clear_site_data',
				'clear_site_data',
			);
		}

		if ( 'reports' === $tab ) {
			return array(
				'enable_csp_reporting',
				'enable_report_to',
				'report_to_group',
				'report_to_max_age',
				'enable_nel',
				'nel_max_age',
				'nel_include_subdomains',
			);
		}

		return array(
			'enabled',
			'frontend_only',
			'exclude_paths',
			'enable_csp',
			'csp_report_only',
			'enable_nonce_injection',
			'csp_policy',
			'enable_hsts',
			'hsts_preload',
			'enable_x_frame_options',
			'enable_x_content_type',
			'enable_referrer_policy',
			'enable_permissions_policy',
			'hsts_max_age',
			'hsts_include_subdomains',
			'x_frame_options',
			'x_content_type_options',
			'referrer_policy',
			'permissions_policy',
		);
	}

	/**
	 * Gets the admin URL for the plugin page.
	 *
	 * @param string $tab  Target tab slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	private function get_admin_url( $tab = 'general', array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'page' => 'header-fortress',
				'tab'  => $tab,
			)
		);

		return add_query_arg( $args, admin_url( 'options-general.php' ) );
	}

	/**
	 * Verifies admin permissions and nonce for form actions.
	 *
	 * @param string $nonce_action Nonce action name.
	 * @return void
	 */
	private function assert_admin_action( $nonce_action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to perform this action.', 'header-fortress' ) );
		}

		check_admin_referer( $nonce_action );
	}

	/**
	 * Renders a checkbox setting row.
	 *
	 * @param string               $key         Option key.
	 * @param string               $label       Field label.
	 * @param string               $description Field description.
	 * @param array<string, mixed> $options     Current settings.
	 * @param string               $depends_on  Controller option key.
	 * @return void
	 */
	private function render_checkbox_row( $key, $label, $description, array $options, $depends_on = '' ) {
		$is_enabled = ! empty( $options[ $key ] );
		$row_attr   = $this->get_dependent_row_attributes( $depends_on, $options );
		?>
		<tr<?php echo $row_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<?php if ( $description ) : ?>
					<p class="description hf-field-help"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
				<label class="hf-switch" for="<?php echo esc_attr( $key ); ?>">
					<input id="<?php echo esc_attr( $key ); ?>" class="hf-switch__input" type="checkbox" name="<?php echo esc_attr( Settings::OPTION_KEY . '[' . $key . ']' ); ?>" value="1" <?php checked( $is_enabled ); ?> />
					<span class="hf-switch__track" aria-hidden="true">
						<span class="hf-switch__thumb"></span>
					</span>
					<span class="hf-switch__label" data-enabled="<?php esc_attr_e( 'Ativado', 'header-fortress' ); ?>" data-disabled="<?php esc_attr_e( 'Desativado', 'header-fortress' ); ?>"></span>
				</label>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a text input row.
	 *
	 * @param string               $key         Option key.
	 * @param string               $label       Field label.
	 * @param string               $description Field description.
	 * @param array<string, mixed> $options     Current settings.
	 * @param string               $depends_on  Controller option key.
	 * @return void
	 */
	private function render_text_row( $key, $label, $description, array $options, $depends_on = '' ) {
		$row_attr = $this->get_dependent_row_attributes( $depends_on, $options );
		?>
		<tr<?php echo $row_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row"><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( $description ) : ?>
					<p class="description hf-field-help"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
				<input class="regular-text" id="<?php echo esc_attr( $key ); ?>" type="text" name="<?php echo esc_attr( Settings::OPTION_KEY . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $options[ $key ] ); ?>" />
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders the Clear-Site-Data checkbox group row.
	 *
	 * @param string               $key         Option key.
	 * @param string               $label       Field label.
	 * @param string               $description Field description.
	 * @param array<string, mixed> $options     Current settings.
	 * @param string               $depends_on  Controller option key.
	 * @return void
	 */
	private function render_clear_site_data_row( $key, $label, $description, array $options, $depends_on = '' ) {
		$choices  = array(
			'"cache"'             => __( 'Cache', 'header-fortress' ),
			'"cookies"'           => __( 'Cookies', 'header-fortress' ),
			'"storage"'           => __( 'Storage', 'header-fortress' ),
			'"executionContexts"' => __( 'Execution contexts', 'header-fortress' ),
		);
		$selected = array_map( 'trim', explode( ',', (string) $options[ $key ] ) );
		$row_attr = $this->get_dependent_row_attributes( $depends_on, $options );
		?>
		<tr<?php echo $row_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row"><label><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( $description ) : ?>
					<p class="description hf-field-help"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
				<fieldset class="hf-checkbox-list">
					<?php foreach ( $choices as $value => $choice_label ) : ?>
						<label class="hf-checkbox-list__item">
							<input
								type="checkbox"
								name="<?php echo esc_attr( Settings::OPTION_KEY . '[' . $key . '][]' ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								<?php checked( in_array( $value, $selected, true ) ); ?>
							/>
							<span><?php echo esc_html( $choice_label ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a number input row.
	 *
	 * @param string               $key         Option key.
	 * @param string               $label       Field label.
	 * @param string               $description Field description.
	 * @param array<string, mixed> $options     Current settings.
	 * @param string               $depends_on  Controller option key.
	 * @return void
	 */
	private function render_number_row( $key, $label, $description, array $options, $depends_on = '' ) {
		$row_attr = $this->get_dependent_row_attributes( $depends_on, $options );
		?>
		<tr<?php echo $row_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row"><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( $description ) : ?>
					<p class="description hf-field-help"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
				<input class="small-text" min="0" id="<?php echo esc_attr( $key ); ?>" type="number" name="<?php echo esc_attr( Settings::OPTION_KEY . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $options[ $key ] ); ?>" />
			</td>
		</tr>
		<?php
	}

	/**
	 * Renders a textarea input row.
	 *
	 * @param string               $key         Option key.
	 * @param string               $label       Field label.
	 * @param string               $description Field description.
	 * @param array<string, mixed> $options     Current settings.
	 * @param int                  $rows        Textarea rows.
	 * @param string               $depends_on  Controller option key.
	 * @return void
	 */
	private function render_textarea_row( $key, $label, $description, array $options, $rows = 6, $depends_on = '' ) {
		$editor_config = $this->get_textarea_editor_config( $key );
		$row_attr      = $this->get_dependent_row_attributes( $depends_on, $options );
		?>
		<tr<?php echo $row_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row"><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( $description ) : ?>
					<p class="description hf-field-help"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
				<?php if ( is_array( $editor_config ) ) : ?>
					<div
						class="hf-list-editor"
						data-editor-type="<?php echo esc_attr( $editor_config['editor_type'] ); ?>"
						data-split-mode="<?php echo esc_attr( $editor_config['split_mode'] ); ?>"
						data-add-label="<?php echo esc_attr( $editor_config['add_label'] ); ?>"
						data-item-placeholder="<?php echo esc_attr( $editor_config['item_placeholder'] ); ?>"
						data-remove-label="<?php echo esc_attr( $editor_config['remove_label'] ); ?>"
						data-key-placeholder="<?php echo esc_attr( $editor_config['key_placeholder'] ); ?>"
						data-value-placeholder="<?php echo esc_attr( $editor_config['value_placeholder'] ); ?>"
						data-key-label="<?php echo esc_attr( $editor_config['key_label'] ); ?>"
						data-value-label="<?php echo esc_attr( $editor_config['value_label'] ); ?>"
					>
						<div class="hf-list-editor__items"></div>
						<p class="hf-list-editor__actions">
							<button type="button" class="button button-secondary hf-list-editor__add"><?php echo esc_html( $editor_config['add_label'] ); ?></button>
						</p>
						<?php if ( ! empty( $editor_config['presets'] ) && is_array( $editor_config['presets'] ) ) : ?>
							<div class="hf-list-editor__presets">
								<span class="hf-list-editor__presets-label"><?php esc_html_e( 'Common directives', 'header-fortress' ); ?></span>
								<div class="hf-list-editor__preset-grid">
									<?php foreach ( $editor_config['presets'] as $preset ) : ?>
										<button
											type="button"
											class="button-link hf-list-editor__preset"
											data-preset-key="<?php echo esc_attr( $preset['key'] ); ?>"
											data-preset-value="<?php echo esc_attr( $preset['value'] ); ?>"
										>
											<?php echo esc_html( $preset['label'] ); ?>
										</button>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endif; ?>
						<textarea class="large-text code hf-list-editor__source" rows="<?php echo esc_attr( $rows ); ?>" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION_KEY . '[' . $key . ']' ); ?>"><?php echo esc_textarea( $options[ $key ] ); ?></textarea>
					</div>
				<?php else : ?>
					<textarea class="large-text code" rows="<?php echo esc_attr( $rows ); ?>" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION_KEY . '[' . $key . ']' ); ?>"><?php echo esc_textarea( $options[ $key ] ); ?></textarea>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Gets the enhanced editor config for supported textarea fields.
	 *
	 * @param string $key Option key.
	 * @return array<string, string>|null
	 */
	private function get_textarea_editor_config( $key ) {
		$config_map = array(
			'exclude_paths'      => array(
				'editor_type'       => 'single',
				'split_mode'        => 'newline',
				'add_label'         => __( 'Add path', 'header-fortress' ),
				'item_placeholder'  => __( 'Example: /wp-admin/admin-ajax.php', 'header-fortress' ),
				'remove_label'      => __( 'Remove', 'header-fortress' ),
				'key_placeholder'   => '',
				'value_placeholder' => '',
				'key_label'         => '',
				'value_label'       => '',
			),
			'csp_policy'         => array(
				'editor_type'       => 'pair',
				'split_mode'        => 'semicolon',
				'add_label'         => __( 'Add directive', 'header-fortress' ),
				'item_placeholder'  => __( "Example: default-src 'self'", 'header-fortress' ),
				'remove_label'      => __( 'Remove', 'header-fortress' ),
				'key_placeholder'   => __( 'Directive', 'header-fortress' ),
				'value_placeholder' => __( "Value, for example 'self' https: or 'nonce-{nonce}'", 'header-fortress' ),
				'key_label'         => __( 'Directive', 'header-fortress' ),
				'value_label'       => __( 'Value', 'header-fortress' ),
				'presets'           => array(
					array(
						'label' => __( 'Default source', 'header-fortress' ),
						'key'   => 'default-src',
						'value' => "'self'",
					),
					array(
						'label' => __( 'Scripts with nonce', 'header-fortress' ),
						'key'   => 'script-src',
						'value' => "'strict-dynamic' 'nonce-{nonce}' https:",
					),
					array(
						'label' => __( 'Styles and Google Fonts', 'header-fortress' ),
						'key'   => 'style-src',
						'value' => "'self' 'unsafe-inline' https://fonts.googleapis.com",
					),
					array(
						'label' => __( 'Font files', 'header-fortress' ),
						'key'   => 'font-src',
						'value' => "'self' https://fonts.gstatic.com data:",
					),
					array(
						'label' => __( 'Images and data URLs', 'header-fortress' ),
						'key'   => 'img-src',
						'value' => "'self' data: https:",
					),
					array(
						'label' => __( 'AJAX and APIs', 'header-fortress' ),
						'key'   => 'connect-src',
						'value' => "'self' https:",
					),
					array(
						'label' => __( 'Block object embeds', 'header-fortress' ),
						'key'   => 'object-src',
						'value' => "'none'",
					),
					array(
						'label' => __( 'Prevent framing', 'header-fortress' ),
						'key'   => 'frame-ancestors',
						'value' => "'none'",
					),
					array(
						'label' => __( 'Upgrade insecure requests', 'header-fortress' ),
						'key'   => 'upgrade-insecure-requests',
						'value' => '',
					),
				),
			),
			'permissions_policy' => array(
				'editor_type'       => 'pair',
				'split_mode'        => 'comma',
				'add_label'         => __( 'Add rule', 'header-fortress' ),
				'item_placeholder'  => __( 'Example: camera=()', 'header-fortress' ),
				'remove_label'      => __( 'Remove', 'header-fortress' ),
				'key_placeholder'   => __( 'Feature', 'header-fortress' ),
				'value_placeholder' => __( 'Allowed origins, for example () or (self "https://example.com")', 'header-fortress' ),
				'key_label'         => __( 'Feature', 'header-fortress' ),
				'value_label'       => __( 'Allowed origins', 'header-fortress' ),
				'presets'           => array(
					array(
						'label' => __( 'Block camera', 'header-fortress' ),
						'key'   => 'camera',
						'value' => '()',
					),
					array(
						'label' => __( 'Block microphone', 'header-fortress' ),
						'key'   => 'microphone',
						'value' => '()',
					),
					array(
						'label' => __( 'Block geolocation', 'header-fortress' ),
						'key'   => 'geolocation',
						'value' => '()',
					),
					array(
						'label' => __( 'Block payment', 'header-fortress' ),
						'key'   => 'payment',
						'value' => '()',
					),
					array(
						'label' => __( 'Block USB', 'header-fortress' ),
						'key'   => 'usb',
						'value' => '()',
					),
					array(
						'label' => __( 'Block fullscreen', 'header-fortress' ),
						'key'   => 'fullscreen',
						'value' => '()',
					),
					array(
						'label' => __( 'Allow fullscreen on same origin', 'header-fortress' ),
						'key'   => 'fullscreen',
						'value' => '(self)',
					),
				),
			),
		);

		return isset( $config_map[ $key ] ) ? $config_map[ $key ] : null;
	}

	/**
	 * Renders admin-side enhancement script for list editors.
	 *
	 * @return void
	 */
	private function render_admin_script() {
		?>
		<script>
			document.addEventListener('DOMContentLoaded', function () {
				var editors = document.querySelectorAll('.hf-list-editor');
				var dependentRows = document.querySelectorAll('[data-depends-on]');

				var splitValue = function (value, mode) {
					if (!value) {
						return [];
					}

					if ('newline' === mode) {
						return value.split(/\r?\n/).map(function (item) {
							return item.trim();
						}).filter(Boolean);
					}

					if ('comma' === mode) {
						return value.split(/\s*,\s*/).map(function (item) {
							return item.trim();
						}).filter(Boolean);
					}

					return value.split(/\s*;\s*/).map(function (item) {
						return item.trim();
					}).filter(Boolean);
				};

				var joinValue = function (items, mode) {
					if ('newline' === mode) {
						return items.join('\n');
					}

					if ('comma' === mode) {
						return items.join(', ');
					}

					return items.join('; ');
				};

				var parsePair = function (value, mode) {
					var normalized = value.trim();

					if (!normalized) {
						return {key: '', value: ''};
					}

					if ('comma' === mode) {
						var equalsIndex = normalized.indexOf('=');

						if (-1 === equalsIndex) {
							return {key: normalized, value: ''};
						}

						return {
							key: normalized.slice(0, equalsIndex).trim(),
							value: normalized.slice(equalsIndex + 1).trim()
						};
					}

					var spaceIndex = normalized.indexOf(' ');

					if (-1 === spaceIndex) {
						return {key: normalized, value: ''};
					}

					return {
						key: normalized.slice(0, spaceIndex).trim(),
						value: normalized.slice(spaceIndex + 1).trim()
					};
				};

				var stringifyPair = function (pair, mode) {
					if (!pair.key) {
						return '';
					}

					if (!pair.value) {
						return pair.key;
					}

					if ('comma' === mode) {
						return pair.key + '=' + pair.value;
					}

					return pair.key + ' ' + pair.value;
				};

				var syncEditor = function (editor) {
					var editorType = editor.dataset.editorType;
					var mode = editor.dataset.splitMode;
					var source = editor.querySelector('.hf-list-editor__source');
					var values;

					if ('pair' === editorType) {
						var rows = editor.querySelectorAll('.hf-list-editor__row');
						values = Array.prototype.map.call(rows, function (row) {
							var keyInput = row.querySelector('.hf-list-editor__input--key');
							var valueInput = row.querySelector('.hf-list-editor__input--value');

							return stringifyPair(
								{
									key: keyInput ? keyInput.value.trim() : '',
									value: valueInput ? valueInput.value.trim() : ''
								},
								mode
							);
						}).filter(Boolean);
					} else {
						var itemInputs = editor.querySelectorAll('.hf-list-editor__input');
						values = Array.prototype.map.call(itemInputs, function (input) {
							return input.value.trim();
						}).filter(Boolean);
					}

					source.value = joinValue(values, mode);
				};

				var createItem = function (editor, value) {
					var editorType = editor.dataset.editorType;
					var itemsWrap = editor.querySelector('.hf-list-editor__items');
					var row = document.createElement('div');
					var remove = document.createElement('button');
					row.className = 'hf-list-editor__row';
					if ('pair' === editorType) {
						var pair = parsePair(value || '', editor.dataset.splitMode);
						var fields = document.createElement('div');
						var keyWrap = document.createElement('label');
						var keyLabel = document.createElement('span');
						var keyInput = document.createElement('input');
						var valueWrap = document.createElement('label');
						var valueLabel = document.createElement('span');
						var valueInput = document.createElement('input');

						fields.className = 'hf-list-editor__fields';
						keyWrap.className = 'hf-list-editor__field';
						keyLabel.className = 'hf-list-editor__field-label';
						keyLabel.textContent = editor.dataset.keyLabel || '';
						keyInput.className = 'regular-text hf-list-editor__input hf-list-editor__input--key';
						keyInput.type = 'text';
						keyInput.value = pair.key;
						keyInput.placeholder = editor.dataset.keyPlaceholder || '';

						valueWrap.className = 'hf-list-editor__field hf-list-editor__field--wide';
						valueLabel.className = 'hf-list-editor__field-label';
						valueLabel.textContent = editor.dataset.valueLabel || '';
						valueInput.className = 'regular-text hf-list-editor__input hf-list-editor__input--value';
						valueInput.type = 'text';
						valueInput.value = pair.value;
						valueInput.placeholder = editor.dataset.valuePlaceholder || '';

						keyInput.addEventListener('input', function () {
							syncEditor(editor);
						});
						valueInput.addEventListener('input', function () {
							syncEditor(editor);
						});

						keyWrap.appendChild(keyLabel);
						keyWrap.appendChild(keyInput);
						valueWrap.appendChild(valueLabel);
						valueWrap.appendChild(valueInput);
						fields.appendChild(keyWrap);
						fields.appendChild(valueWrap);
						row.appendChild(fields);
					} else {
						var input = document.createElement('input');

						input.className = 'regular-text hf-list-editor__input';
						input.type = 'text';
						input.value = value || '';
						input.placeholder = editor.dataset.itemPlaceholder || '';

						input.addEventListener('input', function () {
							syncEditor(editor);
						});

						row.appendChild(input);
					}

					remove.className = 'button-link-delete hf-list-editor__remove';
					remove.type = 'button';
					remove.setAttribute('aria-label', editor.dataset.removeLabel || 'Remove');
					remove.setAttribute('title', editor.dataset.removeLabel || 'Remove');
					remove.innerHTML = '<span class="dashicons dashicons-trash" aria-hidden="true"></span>';

					remove.addEventListener('click', function () {
						row.remove();
						syncEditor(editor);
					});

					row.appendChild(remove);
					itemsWrap.appendChild(row);
				};

				Array.prototype.forEach.call(editors, function (editor) {
					var mode = editor.dataset.splitMode;
					var source = editor.querySelector('.hf-list-editor__source');
					var addButton = editor.querySelector('.hf-list-editor__add');
					var presetButtons = editor.querySelectorAll('.hf-list-editor__preset');
					var initialItems = splitValue(source.value, mode);

					source.style.display = 'none';

					if (!initialItems.length) {
						createItem(editor, '');
					} else {
						initialItems.forEach(function (item) {
							createItem(editor, item);
						});
					}

					addButton.addEventListener('click', function () {
						createItem(editor, '');
						syncEditor(editor);
					});

					Array.prototype.forEach.call(presetButtons, function (button) {
						button.addEventListener('click', function () {
							createItem(editor, button.dataset.presetKey + ('pair' === editor.dataset.editorType ? ' ' + (button.dataset.presetValue || '') : ''));
							syncEditor(editor);
						});
					});

					if (source.form) {
						source.form.addEventListener('submit', function () {
							syncEditor(editor);
						});
					}
				});

				var syncDependentRow = function (row) {
					var controller = document.getElementById(row.dataset.dependsOn);

					if (!controller) {
						return;
					}

					row.hidden = !controller.checked;
				};

				Array.prototype.forEach.call(dependentRows, function (row) {
					var controller = document.getElementById(row.dataset.dependsOn);

					if (!controller) {
						return;
					}

					syncDependentRow(row);
					controller.addEventListener('change', function () {
						syncDependentRow(row);
					});
				});
			});
		</script>
		<?php
	}

	/**
	 * Renders a radio card group row.
	 *
	 * @param string                $key     Option key.
	 * @param string                $label   Field label.
	 * @param string                $description Field description.
	 * @param array<string, mixed>  $options     Current settings.
	 * @param array<string, string> $choices     Select options.
	 * @param string                $depends_on  Controller option key.
	 * @return void
	 */
	private function render_select_row( $key, $label, $description, array $options, array $choices, $depends_on = '' ) {
		$row_attr = $this->get_dependent_row_attributes( $depends_on, $options );
		?>
		<tr<?php echo $row_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<th scope="row"><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( $description ) : ?>
					<p class="description hf-field-help"><?php echo esc_html( $description ); ?></p>
				<?php endif; ?>
				<div class="hf-choice-grid" role="radiogroup" aria-labelledby="<?php echo esc_attr( $key ); ?>">
					<?php foreach ( $choices as $value => $text ) : ?>
						<?php $field_id = $key . '-' . sanitize_html_class( (string) $value ); ?>
						<label class="hf-choice-card" for="<?php echo esc_attr( $field_id ); ?>">
							<input
								id="<?php echo esc_attr( $field_id ); ?>"
								class="hf-choice-card__input"
								type="radio"
								name="<?php echo esc_attr( Settings::OPTION_KEY . '[' . $key . ']' ); ?>"
								value="<?php echo esc_attr( $value ); ?>"
								<?php checked( $options[ $key ], $value ); ?>
							/>
							<span class="hf-choice-card__label"><?php echo esc_html( $text ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Builds dependency attributes for settings rows controlled by a checkbox.
	 *
	 * @param string               $depends_on Controller option key.
	 * @param array<string, mixed> $options    Current settings.
	 * @return string
	 */
	private function get_dependent_row_attributes( $depends_on, array $options ) {
		if ( '' === $depends_on ) {
			return '';
		}

		$attributes = sprintf(
			' class="hf-dependent-row" data-depends-on="%1$s"%2$s',
			esc_attr( $depends_on ),
			empty( $options[ $depends_on ] ) ? ' hidden' : ''
		);

		return $attributes;
	}
}
