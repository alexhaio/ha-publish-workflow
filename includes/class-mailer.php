<?php
/**
 * Deferred review email notification engine for REST API and Classic Editor.
 *
 * @package HA_Publish_Workflow
 */

namespace ha\publish_workflow;

defined( 'ABSPATH' ) || exit;

/**
 * Handles review email notifications after taxonomy terms are persisted.
 */
class Mailer {

	/**
	 * Post meta key tracking term IDs already notified during the current pending cycle.
	 */
	const NOTIFIED_TERMS_META = '_ha_pw_notified_terms';

	/**
	 * Status transitions recorded during the current request, keyed by post ID.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $transitions = array();

	/**
	 * Register WordPress hooks.
	 */
	public function register() {
		add_action( 'transition_post_status', array( $this, 'record_status_transition' ), 10, 3 );
		add_action( 'wp_after_insert_post', array( $this, 'handle_after_insert_post' ), 20, 4 );
		add_action( 'init', array( $this, 'register_rest_post_hooks' ), 99 );
	}

	/**
	 * Register rest_after_insert_{$post_type} hooks for all REST-enabled post types.
	 */
	public function register_rest_post_hooks() {
		$post_types = get_post_types(
			array(
				'show_in_rest' => true,
			),
			'names'
		);

		foreach ( $post_types as $post_type ) {
			add_action( "rest_after_insert_{$post_type}", array( $this, 'handle_rest_after_insert' ), 20, 3 );
		}
	}

	/**
	 * Record status transitions so notification logic knows old_status -> new_status.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Previous post status.
	 * @param \WP_Post $post       Post object.
	 */
	public function record_status_transition( $new_status, $old_status, $post ) {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}

		$this->transitions[ $post->ID ] = array(
			'old_status' => $old_status,
			'new_status' => $new_status,
		);
	}

	/**
	 * Handle non-REST saves after wp_insert_post() and save_post have completed.
	 *
	 * @param int           $post_id     Post ID.
	 * @param \WP_Post      $post        Post object.
	 * @param bool          $update      Whether this is an existing post being updated.
	 * @param \WP_Post|null $post_before Post object before the update.
	 */
	public function handle_after_insert_post( $post_id, $post, $update, $post_before ) {
		unset( $update, $post_before );

		// REST requests have not run handle_terms() yet; wait for rest_after_insert_{$post_type}.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$this->process_post_notification( $post );
	}

	/**
	 * Handle REST API saves AFTER handle_terms() has persisted taxonomy terms.
	 *
	 * @param \WP_Post         $post     Inserted or updated post object.
	 * @param \WP_REST_Request $request  Request object.
	 * @param bool             $creating True when creating, false when updating.
	 */
	public function handle_rest_after_insert( $post, $request, $creating ) {
		unset( $request, $creating );

		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		// Re-fetch post in case Workflow::enforce_rest_publish_restriction() updated its status.
		$fresh_post = get_post( $post->ID );
		if ( $fresh_post instanceof \WP_Post ) {
			$this->process_post_notification( $fresh_post );
		}
	}

	/**
	 * Evaluate whether a post needs review notification(s) and send grouped emails.
	 *
	 * @param \WP_Post $post Post object.
	 */
	public function process_post_notification( $post ) {
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}

		// Clear notified-terms cache once a post leaves 'pending' (e.g., published or back to draft).
		if ( 'pending' !== $post->post_status ) {
			delete_post_meta( $post->ID, self::NOTIFIED_TERMS_META );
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

		$terms          = array_map( 'intval', $terms );
		$notified_terms = get_post_meta( $post->ID, self::NOTIFIED_TERMS_META, true );
		$notified_terms = is_array( $notified_terms ) ? array_map( 'intval', $notified_terms ) : array();

		$transition     = isset( $this->transitions[ $post->ID ] ) ? $this->transitions[ $post->ID ] : null;
		$is_new_pending = $transition && 'pending' === $transition['new_status'] && 'pending' !== $transition['old_status'];

		$matched_rules = array();
		foreach ( $rules as $rule ) {
			$term_id = (int) $rule['term_id'];
			if ( ! in_array( $term_id, $terms, true ) ) {
				continue;
			}
			if ( Capabilities::user_can_bypass_rule( $rule ) ) {
				continue;
			}
			// Notify if transitioning into pending OR if this specific term was not yet notified.
			if ( $is_new_pending || ! in_array( $term_id, $notified_terms, true ) ) {
				$matched_rules[] = $rule;
			}
		}

		if ( empty( $matched_rules ) ) {
			return;
		}

		$this->send_grouped_emails( $post, $matched_rules );

		$newly_notified = array_map(
			static function ( $rule ) {
				return (int) $rule['term_id'];
			},
			$matched_rules
		);

		update_post_meta(
			$post->ID,
			self::NOTIFIED_TERMS_META,
			array_values( array_unique( array_merge( $notified_terms, $newly_notified ) ) )
		);
	}

	/**
	 * Group matched rules by recipient email address and send one email per unique recipient set.
	 *
	 * @param \WP_Post                         $post          Post object.
	 * @param array<int, array<string, mixed>> $matched_rules Matched rules requiring notification.
	 */
	private function send_grouped_emails( $post, $matched_rules ) {
		$recipient_groups = array();

		foreach ( $matched_rules as $rule ) {
			$recipients = $this->resolve_rule_recipients( $rule );
			if ( empty( $recipients ) ) {
				continue;
			}

			foreach ( $recipients as $email ) {
				if ( ! isset( $recipient_groups[ $email ] ) ) {
					$recipient_groups[ $email ] = array();
				}
				$recipient_groups[ $email ][] = $rule;
			}
		}

		if ( empty( $recipient_groups ) ) {
			return;
		}

		// Group recipients that share the exact same set of matched term IDs to minimize emails.
		$batches = array();
		foreach ( $recipient_groups as $email => $rules_for_email ) {
			$term_ids = array_unique(
				array_map(
					static function ( $r ) {
						return (int) $r['term_id'];
					},
					$rules_for_email
				)
			);
			sort( $term_ids );
			$batch_key = implode( ',', $term_ids );

			if ( ! isset( $batches[ $batch_key ] ) ) {
				$batches[ $batch_key ] = array(
					'recipients' => array(),
					'term_ids'   => $term_ids,
				);
			}
			$batches[ $batch_key ]['recipients'][] = $email;
		}

		foreach ( $batches as $batch ) {
			$this->execute_email( $post, $batch['recipients'], $batch['term_ids'] );
		}
	}

	/**
	 * Resolve recipient email addresses for a single rule.
	 *
	 * @param array<string, mixed> $rule Rule configuration.
	 * @return string[]
	 */
	public function resolve_rule_recipients( $rule ) {
		if ( ! empty( $rule['email'] ) && is_email( $rule['email'] ) ) {
			return array( $rule['email'] );
		}

		$capability = Capabilities::get_rule_capability( $rule );
		return Capabilities::get_user_emails_with_capability( $capability );
	}

	/**
	 * Build and send a single review notification email via wp_mail().
	 *
	 * @param \WP_Post $post       Post object.
	 * @param string[] $recipients Recipient email addresses.
	 * @param int[]    $term_ids   Restricted term IDs triggering this email.
	 * @return bool Whether wp_mail() succeeded.
	 */
	private function execute_email( $post, $recipients, $term_ids ) {
		$recipients = array_values( array_unique( array_filter( $recipients, 'is_email' ) ) );
		if ( empty( $recipients ) ) {
			return false;
		}

		$author_name = get_the_author_meta( 'display_name', (int) $post->post_author );
		$edit_link   = get_edit_post_link( $post->ID, 'raw' );
		if ( empty( $edit_link ) ) {
			$edit_link = admin_url( 'post.php?post=' . $post->ID . '&action=edit' );
		}

		$raw_title  = get_the_title( $post->ID );
		$post_title = html_entity_decode( wp_strip_all_tags( (string) $raw_title ), ENT_QUOTES, 'UTF-8' );
		if ( '' === trim( $post_title ) ) {
			$post_title = __( '(No Title)', 'ha-publish-workflow' );
		}

		$term_names = array();
		foreach ( $term_ids as $term_id ) {
			$term_obj     = get_term( $term_id );
			$term_names[] = ( $term_obj && ! is_wp_error( $term_obj ) ) ? $term_obj->name : sprintf( 'ID %d', $term_id );
		}

		$subject = sprintf(
			/* translators: %s: post title */
			__( 'Review Required: %s', 'ha-publish-workflow' ),
			$post_title
		);

		$message  = __( 'A post requires your approval before publishing.', 'ha-publish-workflow' ) . "\n\n";
		/* translators: %s: post title */
		$message .= sprintf( __( 'Title: %s', 'ha-publish-workflow' ), $post_title ) . "\n";
		/* translators: %s: author display name */
		$message .= sprintf( __( 'Author: %s', 'ha-publish-workflow' ), $author_name ) . "\n";
		/* translators: %s: post type slug */
		$message .= sprintf( __( 'Post Type: %s', 'ha-publish-workflow' ), $post->post_type ) . "\n";
		if ( ! empty( $term_names ) ) {
			/* translators: %s: comma-separated list of restricted term names */
			$message .= sprintf( __( 'Restricted Terms: %s', 'ha-publish-workflow' ), implode( ', ', $term_names ) ) . "\n";
		}
		$message .= "\n" . __( 'You can review and publish the post here:', 'ha-publish-workflow' ) . "\n";
		$message .= esc_url_raw( $edit_link ) . "\n";

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		/**
		 * Filters the review email arguments before calling wp_mail().
		 *
		 * @param array<string, mixed> $args     Email arguments (to, subject, message, headers).
		 * @param \WP_Post             $post     Post object.
		 * @param int[]                $term_ids Restricted term IDs.
		 */
		$mail_args = apply_filters(
			'ha_pw_review_email_args',
			array(
				'to'      => $recipients,
				'subject' => $subject,
				'message' => $message,
				'headers' => $headers,
			),
			$post,
			$term_ids
		);

		$sent = wp_mail(
			$mail_args['to'],
			$mail_args['subject'],
			$mail_args['message'],
			$mail_args['headers']
		);

		if ( $sent ) {
			/**
			 * Fires after a review notification email was sent.
			 *
			 * @param string[] $recipients Recipient email addresses.
			 * @param \WP_Post $post       Post object.
			 * @param int[]    $term_ids   Restricted term IDs.
			 */
			do_action( 'ha_pw_mail_sent', $mail_args['to'], $post, $term_ids );
		} else {
			/**
			 * Fires when wp_mail() fails to send a review notification email.
			 *
			 * @param string[] $recipients Recipient email addresses.
			 * @param \WP_Post $post       Post object.
			 * @param int[]    $term_ids   Restricted term IDs.
			 */
			do_action( 'ha_pw_mail_failed', $mail_args['to'], $post, $term_ids );
		}

		return (bool) $sent;
	}
}
