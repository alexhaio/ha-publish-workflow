<?php
/**
 * Uninstall handler for HA Publish Workflow.
 *
 * Removes plugin options and post metadata on plugin deletion.
 *
 * @package HA_Publish_Workflow
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ha_pw_rules' );
delete_post_meta_by_key( '_ha_pw_notified_terms' );
