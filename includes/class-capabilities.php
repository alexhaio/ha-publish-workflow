<?php
/**
 * Capability helpers and legacy role-to-capability mapping.
 *
 * @package HA_Publish_Workflow
 */

namespace ha\publish_workflow;

defined( 'ABSPATH' ) || exit;

/**
 * Handles capability resolution, legacy role migration, and user lookups.
 */
class Capabilities {

	/**
	 * Map legacy WordPress role slugs to equivalent capabilities.
	 *
	 * @return array<string, string>
	 */
	public static function get_legacy_role_map() {
		$map = array(
			'administrator' => 'manage_options',
			'editor'        => 'edit_others_posts',
			'author'        => 'publish_posts',
			'contributor'   => 'edit_posts',
			'subscriber'    => 'read',
		);

		/**
		 * Filters the mapping from legacy role slugs to capabilities.
		 *
		 * @param array<string, string> $map Role slug => capability name.
		 */
		return apply_filters( 'ha_pw_legacy_role_capability_map', $map );
	}

	/**
	 * Resolve the required capability for a rule, supporting legacy 'role' rules.
	 *
	 * @param array<string, mixed> $rule Rule configuration array.
	 * @return string Capability name, or empty string if invalid.
	 */
	public static function get_rule_capability( $rule ) {
		if ( ! empty( $rule['capability'] ) ) {
			return sanitize_key( (string) $rule['capability'] );
		}

		if ( ! empty( $rule['role'] ) ) {
			$role = sanitize_key( (string) $rule['role'] );
			$map  = self::get_legacy_role_map();

			if ( isset( $map[ $role ] ) ) {
				return $map[ $role ];
			}

			// Attempt to infer a capability from a custom role if registered.
			$role_obj = function_exists( 'get_role' ) ? get_role( $role ) : null;
			if ( $role_obj && ! empty( $role_obj->capabilities ) ) {
				foreach ( array( 'manage_options', 'edit_others_posts', 'publish_posts', 'edit_posts' ) as $cap ) {
					if ( ! empty( $role_obj->capabilities[ $cap ] ) ) {
						return $cap;
					}
				}
			}

			return 'manage_options';
		}

		return '';
	}

	/**
	 * Check whether a user (or current user) satisfies a rule's capability requirement.
	 *
	 * @param array<string, mixed> $rule    Rule configuration array.
	 * @param int|null             $user_id Optional user ID. Defaults to current user.
	 * @return bool
	 */
	public static function user_can_bypass_rule( $rule, $user_id = null ) {
		$capability = self::get_rule_capability( $rule );
		if ( '' === $capability ) {
			return true;
		}

		if ( null === $user_id ) {
			return current_user_can( $capability );
		}

		return user_can( (int) $user_id, $capability );
	}

	/**
	 * Collect all available capabilities across registered WordPress roles.
	 *
	 * @return array<string, string> Capability slug => display label.
	 */
	public static function get_available_capabilities() {
		$wp_roles = wp_roles();
		$caps     = array();

		$recommended = array(
			'manage_options'    => __( 'manage_options (Administrators)', 'ha-publish-workflow' ),
			'edit_others_posts' => __( 'edit_others_posts (Editors & Administrators)', 'ha-publish-workflow' ),
			'publish_pages'     => __( 'publish_pages (Editors & Administrators)', 'ha-publish-workflow' ),
			'publish_posts'     => __( 'publish_posts (Authors, Editors & Administrators)', 'ha-publish-workflow' ),
			'edit_posts'        => __( 'edit_posts (Contributors & above)', 'ha-publish-workflow' ),
		);

		foreach ( $recommended as $cap => $label ) {
			$caps[ $cap ] = $label;
		}

		if ( $wp_roles && ! empty( $wp_roles->roles ) ) {
			foreach ( $wp_roles->roles as $role_data ) {
				if ( empty( $role_data['capabilities'] ) || ! is_array( $role_data['capabilities'] ) ) {
					continue;
				}
				foreach ( $role_data['capabilities'] as $cap => $granted ) {
					if ( $granted && ! isset( $caps[ $cap ] ) && 0 !== strpos( $cap, 'level_' ) ) {
						$caps[ $cap ] = $cap;
					}
				}
			}
		}

		/**
		 * Filters the list of selectable capabilities in the Publish Workflow settings.
		 *
		 * @param array<string, string> $caps Capability slug => label.
		 */
		return apply_filters( 'ha_pw_available_capabilities', $caps );
	}

	/**
	 * Find all valid email addresses of users who possess a given capability.
	 *
	 * @param string $capability Capability name.
	 * @return string[] List of unique valid email addresses.
	 */
	public static function get_user_emails_with_capability( $capability ) {
		if ( '' === $capability ) {
			return array();
		}

		$wp_roles       = wp_roles();
		$matching_roles = array();

		if ( $wp_roles && ! empty( $wp_roles->roles ) ) {
			foreach ( $wp_roles->roles as $role_slug => $role_data ) {
				if ( ! empty( $role_data['capabilities'][ $capability ] ) ) {
					$matching_roles[] = $role_slug;
				}
			}
		}

		$emails = array();

		if ( ! empty( $matching_roles ) ) {
			$users = get_users(
				array(
					'role__in' => $matching_roles,
					'fields'   => array( 'ID', 'user_email' ),
				)
			);

			foreach ( $users as $user ) {
				if ( ! empty( $user->user_email ) && is_email( $user->user_email ) ) {
					$emails[] = $user->user_email;
				}
			}
		}

		// Fallback: if capability is granted per-user rather than via a role.
		if ( empty( $matching_roles ) ) {
			$all_users = get_users( array( 'fields' => array( 'ID', 'user_email' ) ) );
			foreach ( $all_users as $user ) {
				if ( user_can( (int) $user->ID, $capability ) && ! empty( $user->user_email ) && is_email( $user->user_email ) ) {
					$emails[] = $user->user_email;
				}
			}
		}

		return array_values( array_unique( $emails ) );
	}
}
