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
		add_filter( 'lang_dir_for_domain', array( $this, 'filter_lang_dir_for_domain' ), 10, 3 );

		$this->settings = new Settings();
		$this->workflow = new Workflow();
		$this->mailer   = new Mailer();

		$this->settings->register();
		$this->workflow->register();
		$this->mailer->register();
	}

	/**
	 * Point WordPress 6.6+ JIT translation loader to the bundled /languages directory.
	 *
	 * @param string|false $path   Resolved language directory path or false.
	 * @param string       $domain Text domain.
	 * @param string       $locale Locale slug.
	 * @return string|false
	 */
	public function filter_lang_dir_for_domain( $path, $domain, $locale ) {
		unset( $locale );

		if ( 'ha-publish-workflow' === $domain ) {
			return HA_PUBLISH_WORKFLOW_DIR . 'languages/';
		}

		return $path;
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
