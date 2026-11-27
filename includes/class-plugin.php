<?php
/**
 * Main plugin bootstrapper.
 *
 * @package HA_Publish_Workflow
 */

namespace ha\publish_workflow;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates plugin initialization and module registration.
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings module.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Workflow module.
	 *
	 * @var Workflow
	 */
	private $workflow;

	/**
	 * Mailer module.
	 *
	 * @var Mailer
	 */
	private $mailer;

	/**
	 * Get singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize modules and register hooks.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ), 1 );

		$this->settings = new Settings();
		$this->workflow = new Workflow();
		$this->mailer   = new Mailer();

		$this->settings->register();
		$this->workflow->register();
		$this->mailer->register();
	}

	/**
	 * Load plugin textdomain from bundled /languages directory.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'ha-publish-workflow',
			false,
			dirname( plugin_basename( HA_PUBLISH_WORKFLOW_FILE ) ) . '/languages'
		);
	}

	/**
	 * Initialize GitHub auto-updater via PluginUpdateChecker.
	 *
	 * @return \YahnisElsts\PluginUpdateChecker\v5\Vcs\PluginUpdateChecker|null
	 */
	public static function init_updater() {
		static $update_checker = null;
		if ( null !== $update_checker ) {
			return $update_checker;
		}

		$puc_file = HA_PUBLISH_WORKFLOW_DIR . 'vendor/plugin-update-checker/plugin-update-checker.php';
		if ( ! file_exists( $puc_file ) ) {
			return null;
		}

		require_once $puc_file;

		$update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
			'https://github.com/alexhaio/ha-publish-workflow/',
			HA_PUBLISH_WORKFLOW_FILE,
			'ha-publish-workflow'
		);

		$update_checker->setBranch( 'main' );

		$token = defined( 'HA_GITHUB_UPDATE_TOKEN' ) ? HA_GITHUB_UPDATE_TOKEN : '';
		if ( empty( $token ) && defined( 'GITHUB_ACCESS_TOKEN' ) ) {
			$token = GITHUB_ACCESS_TOKEN;
		}
		$token = apply_filters( 'ha_github_update_token', $token, 'ha-publish-workflow' );

		if ( ! empty( $token ) ) {
			$update_checker->setAuthentication( $token );
		}

		return $update_checker;
	}
}
