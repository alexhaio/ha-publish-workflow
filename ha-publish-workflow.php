<?php
/**
 * Plugin Name:       HA Publish Workflow
 * Plugin URI:        https://github.com/alexhaio/ha-publish-workflow
 * Description:       Capability-based publish workflow that restricts specific categories/terms and triggers review notification emails.
 * Version:           1.7.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Alexander Hacker
 * Author URI:        https://seo-hacker.de
 * Text Domain:       ha-publish-workflow
 * Domain Path:       /languages
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.txt
 *
 * @package HA_Publish_Workflow
 */

namespace ha\publish_workflow;

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'HA_PUBLISH_WORKFLOW_VERSION' ) ) {
	define( 'HA_PUBLISH_WORKFLOW_VERSION', '1.7.0' );
}

if ( ! defined( 'HA_PUBLISH_WORKFLOW_FILE' ) ) {
	define( 'HA_PUBLISH_WORKFLOW_FILE', __FILE__ );
}

if ( ! defined( 'HA_PUBLISH_WORKFLOW_DIR' ) ) {
	define( 'HA_PUBLISH_WORKFLOW_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'HA_PUBLISH_WORKFLOW_URL' ) ) {
	define( 'HA_PUBLISH_WORKFLOW_URL', plugin_dir_url( __FILE__ ) );
}

require_once HA_PUBLISH_WORKFLOW_DIR . 'includes/class-capabilities.php';
require_once HA_PUBLISH_WORKFLOW_DIR . 'includes/class-settings.php';
require_once HA_PUBLISH_WORKFLOW_DIR . 'includes/class-workflow.php';
require_once HA_PUBLISH_WORKFLOW_DIR . 'includes/class-mailer.php';
require_once HA_PUBLISH_WORKFLOW_DIR . 'includes/class-plugin.php';

add_action(
	'plugins_loaded',
	static function () {
		Plugin::init_updater();
		Plugin::instance();
	}
);
