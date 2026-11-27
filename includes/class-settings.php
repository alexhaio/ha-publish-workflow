<?php
/**
 * Admin settings page and rule sanitization.
 *
 * @package HA_Publish_Workflow
 */

namespace ha\publish_workflow;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the plugin settings page, option registration, and sanitization.
 */
class Settings {

	/**
	 * Option name for stored workflow rules.
	 */
	const OPTION_NAME = 'ha_pw_rules';

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'ha-publish-workflow';

	/**
	 * Register WordPress hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( HA_PUBLISH_WORKFLOW_FILE ), array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Add a direct Settings link on the WordPress Plugins overview page.
	 *
	 * @param string[] $links Existing plugin action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( $links ) {
		$cap = apply_filters( 'ha_pw_settings_capability', 'manage_options' );
		if ( ! current_user_can( $cap ) ) {
			return $links;
		}

		$settings_url  = admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $settings_url ),
			esc_html__( 'Settings', 'ha-publish-workflow' )
		);

		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Retrieve normalized workflow rules from options.
	 *
	 * Automatically normalizes legacy 'role' rules to 'capability'.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_rules() {
		$raw_rules = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $raw_rules ) ) {
			return array();
		}

		$normalized = array();
		foreach ( $raw_rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['term_id'] ) ) {
				continue;
			}

			$capability = Capabilities::get_rule_capability( $rule );
			if ( '' === $capability ) {
				continue;
			}

			$normalized[] = array(
				'term_id'    => absint( $rule['term_id'] ),
				'capability' => $capability,
				'email'      => isset( $rule['email'] ) ? sanitize_email( (string) $rule['email'] ) : '',
			);
		}

		return $normalized;
	}

	/**
	 * Add options page under Settings menu.
	 */
	public function add_settings_page() {
		/**
		 * Filters the capability required to manage Publish Workflow settings.
		 *
		 * @param string $capability Capability slug.
		 */
		$cap = apply_filters( 'ha_pw_settings_capability', 'manage_options' );

		add_options_page(
			__( 'Publish Workflow', 'ha-publish-workflow' ),
			__( 'Publish Workflow', 'ha-publish-workflow' ),
			$cap,
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register plugin settings with sanitize callback.
	 */
	public function register_settings() {
		register_setting(
			'ha_pw_options_group',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_rules' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Enqueue settings page CSS and JavaScript only on the plugin settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'ha-pw-admin-settings',
			HA_PUBLISH_WORKFLOW_URL . 'assets/css/admin-settings.css',
			array(),
			HA_PUBLISH_WORKFLOW_VERSION
		);

		wp_enqueue_script(
			'ha-pw-admin-settings',
			HA_PUBLISH_WORKFLOW_URL . 'assets/js/admin-settings.js',
			array(),
			HA_PUBLISH_WORKFLOW_VERSION,
			true
		);

		wp_localize_script(
			'ha-pw-admin-settings',
			'haPwSettingsData',
			array(
				'termGroups'       => $this->get_term_groups_for_js(),
				'capabilityGroups' => $this->get_capability_groups_for_js(),
				'i18n'             => array(
					'selectTerm'         => __( 'Select a term...', 'ha-publish-workflow' ),
					'searchTerms'        => __( 'Search terms or taxonomy...', 'ha-publish-workflow' ),
					'selectCapability'   => __( 'Select a capability...', 'ha-publish-workflow' ),
					'searchCapabilities' => __( 'Search capabilities...', 'ha-publish-workflow' ),
					'noMatches'          => __( 'No matches found.', 'ha-publish-workflow' ),
					'clearSelection'     => __( 'Clear selection', 'ha-publish-workflow' ),
					'requiredField'      => __( 'Please select a value.', 'ha-publish-workflow' ),
					/* translators: %d: number of active rules (singular) */
					'ruleCountSingle'    => __( '%d active rule', 'ha-publish-workflow' ),
					/* translators: %d: number of active rules (plural) */
					'ruleCountPlural'    => __( '%d active rules', 'ha-publish-workflow' ),
					'emptyState'         => __( 'No rules configured yet. Click "Add New Rule" to restrict a category or term.', 'ha-publish-workflow' ),
				),
			)
		);
	}

	/**
	 * Sanitize and validate submitted rules before saving.
	 *
	 * @param mixed $input Raw submitted option value.
	 * @return array<int, array<string, mixed>>
	 */
	public function sanitize_rules( $input ) {
		$sanitized_rules = array();

		if ( ! is_array( $input ) ) {
			return $sanitized_rules;
		}

		$available_caps = Capabilities::get_available_capabilities();

		foreach ( $input as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$term_id    = isset( $rule['term_id'] ) ? absint( $rule['term_id'] ) : 0;
			$capability = Capabilities::get_rule_capability( $rule );
			$raw_email  = isset( $rule['email'] ) ? trim( (string) $rule['email'] ) : '';
			$email      = '';

			if ( $term_id <= 0 || '' === $capability ) {
				continue;
			}

			if ( ! isset( $available_caps[ $capability ] ) ) {
				add_settings_error(
					self::OPTION_NAME,
					'ha_pw_invalid_capability',
					sprintf(
						/* translators: %s: capability slug */
						__( 'Unknown capability "%s" was ignored.', 'ha-publish-workflow' ),
						esc_html( $capability )
					),
					'warning'
				);
				continue;
			}

			if ( '' !== $raw_email ) {
				$sanitized_email = sanitize_email( $raw_email );
				if ( '' === $sanitized_email || ! is_email( $sanitized_email ) ) {
					add_settings_error(
						self::OPTION_NAME,
						'ha_pw_invalid_email',
						sprintf(
							/* translators: %s: invalid email address */
							__( 'Invalid email address "%s" was cleared.', 'ha-publish-workflow' ),
							esc_html( $raw_email )
						),
						'warning'
					);
				} else {
					$email = $sanitized_email;
				}
			}

			$sanitized_rules[] = array(
				'term_id'    => $term_id,
				'capability' => $capability,
				'email'      => $email,
			);
		}

		return $sanitized_rules;
	}

	/**
	 * Render the plugin settings page.
	 */
	public function render_settings_page() {
		$cap = apply_filters( 'ha_pw_settings_capability', 'manage_options' );
		if ( ! current_user_can( $cap ) ) {
			return;
		}

		$rules     = self::get_rules();
		$row_count = count( $rules );
		?>
		<div class="wrap ha-pw-settings-wrap">
			<h1><?php esc_html_e( 'Publish Workflow Settings', 'ha-publish-workflow' ); ?></h1>
			<p class="ha-pw-intro">
				<?php esc_html_e( 'Define which capability is required to publish specific categories or taxonomy terms. If a user without the required capability selects a restricted term, the post is set to "Pending Review" and a notification email is sent.', 'ha-publish-workflow' ); ?>
			</p>

			<form method="post" action="options.php" id="ha-pw-settings-form" novalidate>
				<?php settings_fields( 'ha_pw_options_group' ); ?>

				<div class="ha-pw-toolbar">
					<button type="button" class="button button-secondary" id="ha-pw-add-row">
						+ <?php esc_html_e( 'Add New Rule', 'ha-publish-workflow' ); ?>
					</button>
					<span class="ha-pw-rule-count" id="ha-pw-rule-count"></span>
				</div>

				<table class="wp-list-table widefat fixed striped ha-pw-table">
					<thead>
						<tr>
							<th class="ha-pw-col-term"><?php esc_html_e( 'Term (Category / Taxonomy)', 'ha-publish-workflow' ); ?></th>
							<th class="ha-pw-col-cap"><?php esc_html_e( 'Required Capability', 'ha-publish-workflow' ); ?></th>
							<th class="ha-pw-col-email"><?php esc_html_e( 'Primary Email (Optional)', 'ha-publish-workflow' ); ?></th>
							<th class="ha-pw-col-actions"><?php esc_html_e( 'Actions', 'ha-publish-workflow' ); ?></th>
						</tr>
					</thead>
					<tbody id="ha-pw-rules-body" data-row-count="<?php echo esc_attr( (string) $row_count ); ?>">
						<?php
						foreach ( $rules as $index => $rule ) {
							$this->render_row( $index, $rule );
						}
						?>
					</tbody>
				</table>

				<?php submit_button(); ?>
			</form>

			<table style="display:none;" aria-hidden="true">
				<tbody id="ha-pw-template-row">
					<?php $this->render_row( '__INDEX__', array() ); ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Build grouped taxonomy terms array for the searchable JS combobox.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_term_groups_for_js() {
		$groups     = array();
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );

		foreach ( $taxonomies as $tax ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => false,
				)
			);

			if ( empty( $terms ) || is_wp_error( $terms ) ) {
				continue;
			}

			$items = array();
			foreach ( $terms as $term ) {
				$items[] = array(
					'value' => (string) $term->term_id,
					'label' => $term->name,
					'meta'  => sprintf( 'ID: %d', (int) $term->term_id ),
				);
			}

			$groups[] = array(
				'label' => $tax->label,
				'items' => $items,
			);
		}

		return $groups;
	}

	/**
	 * Build grouped capabilities array for the searchable JS combobox.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function get_capability_groups_for_js() {
		$all_caps    = Capabilities::get_available_capabilities();
		$recommended = array( 'manage_options', 'edit_others_posts', 'publish_pages', 'publish_posts', 'edit_posts' );

		$rec_items   = array();
		$other_items = array();

		foreach ( $all_caps as $slug => $label ) {
			$entry = array(
				'value' => $slug,
				'label' => $label,
				'meta'  => ( $label !== $slug ) ? $slug : '',
			);

			if ( in_array( $slug, $recommended, true ) ) {
				$rec_items[] = $entry;
			} else {
				$other_items[] = $entry;
			}
		}

		$groups = array();
		if ( ! empty( $rec_items ) ) {
			$groups[] = array(
				'label' => __( 'Recommended Capabilities', 'ha-publish-workflow' ),
				'items' => $rec_items,
			);
		}
		if ( ! empty( $other_items ) ) {
			$groups[] = array(
				'label' => __( 'All Capabilities', 'ha-publish-workflow' ),
				'items' => $other_items,
			);
		}

		return $groups;
	}

	/**
	 * Render a single rule row.
	 *
	 * @param int|string           $index Row index or placeholder.
	 * @param array<string, mixed> $rule  Rule data.
	 */
	private function render_row( $index, $rule ) {
		$term_id    = isset( $rule['term_id'] ) ? (string) $rule['term_id'] : '';
		$capability = isset( $rule['capability'] ) ? (string) $rule['capability'] : '';
		$email      = isset( $rule['email'] ) ? (string) $rule['email'] : '';
		?>
		<tr class="ha-pw-rule-row">
			<td class="ha-pw-col-term">
				<div class="ha-pw-term-field">
					<input type="hidden" name="ha_pw_rules[<?php echo esc_attr( (string) $index ); ?>][term_id]" value="<?php echo esc_attr( $term_id ); ?>" />
				</div>
			</td>
			<td class="ha-pw-col-cap">
				<div class="ha-pw-cap-field">
					<input type="hidden" name="ha_pw_rules[<?php echo esc_attr( (string) $index ); ?>][capability]" value="<?php echo esc_attr( $capability ); ?>" />
				</div>
			</td>
			<td class="ha-pw-col-email">
				<input type="email" class="ha-pw-email-input" name="ha_pw_rules[<?php echo esc_attr( (string) $index ); ?>][email]" value="<?php echo esc_attr( $email ); ?>" placeholder="workflow@domain.com" />
				<p class="ha-pw-field-hint"><?php esc_html_e( 'Leave empty to notify all users with the selected capability.', 'ha-publish-workflow' ); ?></p>
			</td>
			<td class="ha-pw-col-actions">
				<button type="button" class="button ha-pw-remove-row"><?php esc_html_e( 'Remove', 'ha-publish-workflow' ); ?></button>
			</td>
		</tr>
		<?php
	}
}
