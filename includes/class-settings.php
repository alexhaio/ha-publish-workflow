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
	 * Enqueue settings page JavaScript only on the plugin settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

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
				'filterPlaceholder' => __( 'Filter terms...', 'ha-publish-workflow' ),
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

		$rules          = self::get_rules();
		$capabilities   = Capabilities::get_available_capabilities();
		$grouped_terms  = $this->get_grouped_terms();
		$row_count      = ! empty( $rules ) ? count( $rules ) : 1;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Publish Workflow Settings', 'ha-publish-workflow' ); ?></h1>
			<p><?php esc_html_e( 'Define which capability is required to publish specific categories or taxonomy terms. If a user without the required capability selects a restricted term, the post is set to "Pending Review" and a notification email is sent.', 'ha-publish-workflow' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'ha_pw_options_group' ); ?>

				<table class="wp-list-table widefat fixed striped" style="margin-top: 20px; max-width: 1050px;">
					<thead>
						<tr>
							<th style="width: 34%;"><?php esc_html_e( 'Term (Category / Taxonomy)', 'ha-publish-workflow' ); ?></th>
							<th style="width: 26%;"><?php esc_html_e( 'Required Capability', 'ha-publish-workflow' ); ?></th>
							<th style="width: 28%;"><?php esc_html_e( 'Primary Email (Optional)', 'ha-publish-workflow' ); ?></th>
							<th style="width: 12%;"><?php esc_html_e( 'Actions', 'ha-publish-workflow' ); ?></th>
						</tr>
					</thead>
					<tbody id="ha-pw-rules-body" data-row-count="<?php echo esc_attr( (string) $row_count ); ?>">
						<?php
						if ( ! empty( $rules ) ) {
							foreach ( $rules as $index => $rule ) {
								$this->render_row( $index, $rule, $capabilities, $grouped_terms );
							}
						} else {
							$this->render_row( 0, array(), $capabilities, $grouped_terms );
						}
						?>
					</tbody>
				</table>

				<p>
					<button type="button" class="button button-secondary" id="ha-pw-add-row" style="margin-top: 10px;">
						<?php esc_html_e( 'Add New Rule', 'ha-publish-workflow' ); ?>
					</button>
				</p>

				<?php submit_button(); ?>
			</form>

			<table style="display:none;" aria-hidden="true">
				<tbody id="ha-pw-template-row">
					<?php $this->render_row( '__INDEX__', array(), $capabilities, $grouped_terms ); ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Fetch all public taxonomy terms grouped by taxonomy label.
	 *
	 * @return array<string, \WP_Term[]>
	 */
	private function get_grouped_terms() {
		$grouped_terms = array();
		$taxonomies    = get_taxonomies( array( 'public' => true ), 'objects' );

		foreach ( $taxonomies as $tax ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $tax->name,
					'hide_empty' => false,
				)
			);

			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				$grouped_terms[ $tax->label ] = $terms;
			}
		}

		return $grouped_terms;
	}

	/**
	 * Render a single rule row.
	 *
	 * @param int|string                  $index         Row index or placeholder.
	 * @param array<string, mixed>        $rule          Rule data.
	 * @param array<string, string>       $capabilities  Available capabilities.
	 * @param array<string, \WP_Term[]>   $grouped_terms Grouped taxonomy terms.
	 */
	private function render_row( $index, $rule, $capabilities, $grouped_terms ) {
		$term_id    = isset( $rule['term_id'] ) ? (string) $rule['term_id'] : '';
		$capability = isset( $rule['capability'] ) ? (string) $rule['capability'] : '';
		$email      = isset( $rule['email'] ) ? (string) $rule['email'] : '';
		?>
		<tr>
			<td>
				<select name="ha_pw_rules[<?php echo esc_attr( (string) $index ); ?>][term_id]" class="ha-pw-term-select" style="width: 100%;" required>
					<option value=""><?php esc_html_e( 'Select a term...', 'ha-publish-workflow' ); ?></option>
					<?php foreach ( $grouped_terms as $tax_label => $terms ) : ?>
						<optgroup label="<?php echo esc_attr( $tax_label ); ?>">
							<?php foreach ( $terms as $term ) : ?>
								<option value="<?php echo esc_attr( (string) $term->term_id ); ?>" <?php selected( $term_id, (string) $term->term_id ); ?>>
									<?php
									printf(
										'%s (ID: %d)',
										esc_html( $term->name ),
										(int) $term->term_id
									);
									?>
								</option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<select name="ha_pw_rules[<?php echo esc_attr( (string) $index ); ?>][capability]" style="width: 100%;" required>
					<option value=""><?php esc_html_e( 'Select a capability...', 'ha-publish-workflow' ); ?></option>
					<?php foreach ( $capabilities as $cap_slug => $cap_label ) : ?>
						<option value="<?php echo esc_attr( $cap_slug ); ?>" <?php selected( $capability, $cap_slug ); ?>>
							<?php echo esc_html( $cap_label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</td>
			<td>
				<input type="email" name="ha_pw_rules[<?php echo esc_attr( (string) $index ); ?>][email]" value="<?php echo esc_attr( $email ); ?>" placeholder="workflow@domain.com" style="width: 100%;" />
			</td>
			<td>
				<button type="button" class="button ha-pw-remove-row"><?php esc_html_e( 'Remove', 'ha-publish-workflow' ); ?></button>
			</td>
		</tr>
		<?php
	}
}
