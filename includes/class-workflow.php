<?php
/**
 * Publish workflow enforcement for Classic Editor, Gutenberg, and REST API.
 *
 * @package HA_Publish_Workflow
 */

namespace ha\publish_workflow;

defined( 'ABSPATH' ) || exit;

/**
 * Enforces capability-based publish restrictions across editor and REST contexts.
 */
class Workflow {

	/**
	 * Guard flag to prevent recursive wp_update_post() loops.
	 *
	 * @var bool
	 */
	private $is_reverting_status = false;

	/**
	 * Register WordPress hooks.
	 */
	public function register() {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_gutenberg_script' ) );
		add_filter( 'wp_insert_post_data', array( $this, 'intercept_classic_publish' ), 10, 2 );
		add_action( 'init', array( $this, 'register_rest_post_hooks' ), 99 );
	}

	/**
	 * Register rest_after_insert_{$post_type} hooks for all public REST-enabled post types.
	 */
	public function register_rest_post_hooks() {
		$post_types = get_post_types(
			array(
				'show_in_rest' => true,
			),
			'names'
		);

		foreach ( $post_types as $post_type ) {
			add_action( "rest_after_insert_{$post_type}", array( $this, 'enforce_rest_publish_restriction' ), 5, 3 );
		}
	}

	/**
	 * Enqueue the Gutenberg block editor script with restricted term data.
	 */
	public function enqueue_gutenberg_script() {
		$rules = Settings::get_rules();
		if ( empty( $rules ) ) {
			return;
		}

		$restricted_terms_data = array();
		foreach ( $rules as $rule ) {
			if ( ! Capabilities::user_can_bypass_rule( $rule ) ) {
				$term_obj  = get_term( $rule['term_id'] );
				$term_name = ( $term_obj && ! is_wp_error( $term_obj ) )
					? $term_obj->name
					: sprintf( 'ID %d', $rule['term_id'] );

				$restricted_terms_data[ $rule['term_id'] ] = array(
					'termName'   => $term_name,
					'capability' => $rule['capability'],
				);
			}
		}

		if ( empty( $restricted_terms_data ) ) {
			return;
		}

		wp_enqueue_script(
			'ha-pw-gutenberg-workflow',
			HA_PUBLISH_WORKFLOW_URL . 'assets/js/gutenberg-workflow.js',
			array( 'wp-data', 'wp-editor', 'wp-notices' ),
			HA_PUBLISH_WORKFLOW_VERSION,
			true
		);

		wp_localize_script(
			'ha-pw-gutenberg-workflow',
			'haPwWorkflowData',
			array(
				'restrictedTerms' => $restricted_terms_data,
				'noticePrefix'    => __( 'Notice: Due to the selected category/term(s), this post will be submitted for review upon saving:', 'ha-publish-workflow' ),
				/* translators: 1: term name, 2: required capability name */
				'itemFormat'      => __( '"%1$s" (requires capability "%2$s")', 'ha-publish-workflow' ),
			)
		);
	}

	/**
	 * Intercept publish/future status in Classic Editor / wp_insert_post() saves.
	 *
	 * @param array<string, mixed> $data    Slashed, sanitized, and processed post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return array<string, mixed>
	 */
	public function intercept_classic_publish( $data, $postarr ) {
		if ( $this->is_reverting_status ) {
			return $data;
		}

		if ( empty( $data['post_status'] ) || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
			return $data;
		}

		// Bypass review loop if the post is already published.
		if ( ! empty( $postarr['ID'] ) ) {
			$old_post = get_post( (int) $postarr['ID'] );
			if ( $old_post && 'publish' === $old_post->post_status ) {
				return $data;
			}
		}

		$rules = Settings::get_rules();
		if ( empty( $rules ) ) {
			return $data;
		}

		$saving_terms = $this->collect_terms_from_postarr( $data, $postarr );
		if ( $this->terms_require_review( $saving_terms, $rules ) ) {
			$data['post_status'] = 'pending';
		}

		return $data;
	}

	/**
	 * Server-side enforcement for REST API requests AFTER handle_terms() has saved terms.
	 *
	 * @param \WP_Post         $post     Inserted or updated post object.
	 * @param \WP_REST_Request $request  Request object.
	 * @param bool             $creating True when creating a post, false when updating.
	 */
	public function enforce_rest_publish_restriction( $post, $request, $creating ) {
		unset( $request, $creating );

		if ( $this->is_reverting_status ) {
			return;
		}

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
			return;
		}

		$rules = Settings::get_rules();
		if ( empty( $rules ) ) {
			return;
		}

		$taxonomies = get_object_taxonomies( $post->post_type );
		$terms      = wp_get_object_terms( $post->ID, $taxonomies, array( 'fields' => 'ids' ) );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return;
		}

		if ( $this->terms_require_review( $terms, $rules ) ) {
			$this->is_reverting_status = true;
			wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => 'pending',
				)
			);
			$this->is_reverting_status = false;
		}
	}

	/**
	 * Collect term IDs from Classic Editor / wp_insert_post() payload and existing DB terms.
	 *
	 * @param array<string, mixed> $data    Processed post data.
	 * @param array<string, mixed> $postarr Raw post array.
	 * @return int[]
	 */
	private function collect_terms_from_postarr( $data, $postarr ) {
		$saving_terms = array();

		if ( isset( $postarr['post_category'] ) && is_array( $postarr['post_category'] ) ) {
			$saving_terms = array_merge( $saving_terms, $postarr['post_category'] );
		}

		if ( isset( $postarr['tax_input'] ) && is_array( $postarr['tax_input'] ) ) {
			foreach ( $postarr['tax_input'] as $terms ) {
				if ( is_array( $terms ) ) {
					$saving_terms = array_merge( $saving_terms, $terms );
				}
			}
		}

		if ( ! empty( $postarr['ID'] ) && ! empty( $data['post_type'] ) ) {
			$existing_terms = wp_get_object_terms(
				(int) $postarr['ID'],
				get_object_taxonomies( (string) $data['post_type'] ),
				array( 'fields' => 'ids' )
			);

			if ( ! is_wp_error( $existing_terms ) ) {
				$saving_terms = array_merge( $saving_terms, $existing_terms );
			}
		}

		return array_values( array_unique( array_map( 'intval', $saving_terms ) ) );
	}

	/**
	 * Check whether any term ID in the list triggers a review for the current user.
	 *
	 * @param int[]                        $term_ids Term IDs assigned to the post.
	 * @param array<int, array<string, mixed>> $rules    Workflow rules.
	 * @return bool
	 */
	public function terms_require_review( $term_ids, $rules ) {
		$term_ids = array_map( 'intval', $term_ids );

		foreach ( $rules as $rule ) {
			$rule_term_id = (int) $rule['term_id'];
			if ( in_array( $rule_term_id, $term_ids, true ) && ! Capabilities::user_can_bypass_rule( $rule ) ) {
				return true;
			}
		}

		return false;
	}
}
