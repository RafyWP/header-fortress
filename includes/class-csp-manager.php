<?php
/**
 * CSP nonce handling and injection.
 *
 * @package HeaderFortress
 */

namespace HeaderFortress\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Manages CSP nonce generation and HTML injection.
 */
class CSP_Manager {
	/**
	 * Current request nonce.
	 *
	 * @var string|null
	 */
	private $nonce;

	/**
	 * Whether output buffering has started.
	 *
	 * @var bool
	 */
	private $buffer_started = false;

	/**
	 * Request rules helper.
	 *
	 * @var Request_Rules
	 */
	private $request_rules;

	/**
	 * Constructor.
	 *
	 * @param Request_Rules $request_rules Request rules helper.
	 */
	public function __construct( Request_Rules $request_rules ) {
		$this->request_rules = $request_rules;
		$this->nonce         = null;
	}

	/**
	 * Registers runtime hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'template_redirect', array( $this, 'maybe_start_buffer' ), 0 );
		add_filter( 'script_loader_tag', array( $this, 'add_nonce_to_script_tag' ), 10, 3 );
	}

	/**
	 * Starts buffering so script tags can receive the runtime nonce.
	 *
	 * @return void
	 */
	public function maybe_start_buffer() {
		if ( ! $this->should_inject_nonce() || $this->buffer_started || headers_sent() ) {
			return;
		}

		$this->buffer_started = true;
		ob_start( array( $this, 'inject_nonce_into_html' ) );
	}

	/**
	 * Determines whether nonce injection is enabled for the current request.
	 *
	 * @return bool
	 */
	public function should_inject_nonce() {
		return $this->request_rules->should_inject_nonce();
	}

	/**
	 * Gets the request nonce, generating it lazily.
	 *
	 * @return string
	 */
	public function get_nonce() {
		if ( null === $this->nonce ) {
			$this->nonce = bin2hex( random_bytes( 16 ) );
		}

		return $this->nonce;
	}

	/**
	 * Replaces the policy nonce placeholder with the current request nonce.
	 *
	 * @param string $policy Raw policy string.
	 * @return string
	 */
	public function prepare_policy( $policy ) {
		if ( false === strpos( $policy, '{nonce}' ) ) {
			return $policy;
		}

		return str_replace( '{nonce}', $this->get_nonce(), $policy );
	}

	/**
	 * Injects a nonce attribute into inline script tags.
	 *
	 * @param string $html Buffered HTML.
	 * @return string
	 */
	public function inject_nonce_into_html( $html ) {
		if ( ! $this->should_inject_nonce() || empty( $html ) ) {
			return $html;
		}

		$nonce = $this->get_nonce();
		$html  = preg_replace_callback(
			'#<script(?![^>]*\bnonce=)([^>]*)>#is',
			static function ( $matches ) use ( $nonce ) {
				return '<script nonce="' . esc_attr( $nonce ) . '"' . $matches[1] . '>';
			},
			$html
		);

		return is_string( $html ) ? $html : '';
	}

	/**
	 * Adds the nonce attribute to WordPress-generated script tags.
	 *
	 * @param string $tag     Script tag HTML.
	 * @param string $_handle Script handle. Unused but required by the hook.
	 * @param string $_src    Script source URL. Unused but required by the hook.
	 * @return string
	 */
	public function add_nonce_to_script_tag( $tag, $_handle, $_src ) {
		unset( $_handle, $_src );

		if ( ! $this->should_inject_nonce() || false !== stripos( $tag, ' nonce=' ) ) {
			return $tag;
		}

		$updated_tag = preg_replace( '/<script\b/i', '<script nonce="' . esc_attr( $this->get_nonce() ) . '"', $tag, 1 );

		return is_string( $updated_tag ) ? $updated_tag : $tag;
	}
}
