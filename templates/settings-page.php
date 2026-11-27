<?php
/**
 * Admin settings page template.
 *
 * @package HA_Publish_Workflow
 *
 * @var int                           $row_count Number of configured rules.
 * @var array<int, array<string,mixed>> $rules     Normalized workflow rules.
 */

defined( 'ABSPATH' ) || exit;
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
