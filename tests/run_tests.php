<?php
/**
 * Standalone Automated Test Suite for HA Publish Workflow.
 *
 * @package HA_Publish_Workflow
 */

declare(strict_types=1);

namespace {
	if ( ! defined( 'ABSPATH' ) ) {
		define( 'ABSPATH', dirname( __DIR__ ) . '/' );
	}

	$GLOBALS['wp_test_options']       = array();
	$GLOBALS['wp_test_filters']       = array();
	$GLOBALS['wp_test_actions']       = array();
	$GLOBALS['wp_test_posts']         = array();
	$GLOBALS['wp_test_post_terms']    = array();
	$GLOBALS['wp_test_post_meta']     = array();
	$GLOBALS['wp_test_terms']         = array();
	$GLOBALS['wp_test_users']         = array();
	$GLOBALS['wp_test_current_caps']  = array();
	$GLOBALS['wp_test_sent_emails']   = array();
	$GLOBALS['wp_test_settings_errs'] = array();
	$GLOBALS['wp_test_roles']         = null;

	class WP_Post {
		public $ID = 0;
		public $post_status = 'draft';
		public $post_type = 'post';
		public $post_title = '';
		public $post_author = 1;
		public function __construct( array $data = array() ) {
			foreach ( $data as $k => $v ) {
				$this->$k = $v;
			}
		}
	}

	class WP_Term {
		public $term_id = 0;
		public $name = '';
		public $taxonomy = 'category';
		public function __construct( int $id, string $name, string $taxonomy = 'category' ) {
			$this->term_id  = $id;
			$this->name     = $name;
			$this->taxonomy = $taxonomy;
		}
	}

	class WP_Error {
		public $message = '';
		public function __construct( string $code = '', string $message = '' ) {
			$this->message = $message;
		}
	}

	class WP_Roles {
		public $roles = array(
			'administrator' => array(
				'name'         => 'Administrator',
				'capabilities' => array(
					'manage_options'    => true,
					'edit_others_posts' => true,
					'publish_pages'     => true,
					'publish_posts'     => true,
					'edit_posts'        => true,
					'read'              => true,
				),
			),
			'editor' => array(
				'name'         => 'Editor',
				'capabilities' => array(
					'edit_others_posts' => true,
					'publish_pages'     => true,
					'publish_posts'     => true,
					'edit_posts'        => true,
					'read'              => true,
				),
			),
			'author' => array(
				'name'         => 'Author',
				'capabilities' => array(
					'publish_posts' => true,
					'edit_posts'    => true,
					'read'          => true,
				),
			),
			'contributor' => array(
				'name'         => 'Contributor',
				'capabilities' => array(
					'edit_posts' => true,
					'read'       => true,
				),
			),
		);
	}

	function wp_roles() {
		if ( null === $GLOBALS['wp_test_roles'] ) {
			$GLOBALS['wp_test_roles'] = new WP_Roles();
		}
		return $GLOBALS['wp_test_roles'];
	}

	function get_role( $role ) {
		$roles = wp_roles()->roles;
		if ( ! isset( $roles[ $role ] ) ) {
			return null;
		}
		$obj               = new stdClass();
		$obj->capabilities = $roles[ $role ]['capabilities'];
		return $obj;
	}

	function plugin_dir_path( $file ) {
		return rtrim( dirname( $file ), '/\\' ) . '/';
	}

	function plugin_dir_url( $file ) {
		return 'https://example.com/wp-content/plugins/' . basename( dirname( $file ) ) . '/';
	}

	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['wp_test_actions'][ $tag ][] = compact( 'callback', 'priority', 'accepted_args' );
	}

	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['wp_test_filters'][ $tag ][] = compact( 'callback', 'priority', 'accepted_args' );
	}

	function do_action( $tag, ...$args ) {
		if ( empty( $GLOBALS['wp_test_actions'][ $tag ] ) ) {
			return;
		}
		foreach ( $GLOBALS['wp_test_actions'][ $tag ] as $hook ) {
			call_user_func_array( $hook['callback'], array_slice( $args, 0, $hook['accepted_args'] ) );
		}
	}

	function apply_filters( $tag, $value, ...$args ) {
		if ( empty( $GLOBALS['wp_test_filters'][ $tag ] ) ) {
			return $value;
		}
		foreach ( $GLOBALS['wp_test_filters'][ $tag ] as $hook ) {
			$value = call_user_func_array( $hook['callback'], array_merge( array( $value ), array_slice( $args, 0, $hook['accepted_args'] - 1 ) ) );
		}
		return $value;
	}

	function get_option( $name, $default = false ) {
		return $GLOBALS['wp_test_options'][ $name ] ?? $default;
	}

	function update_option( $name, $value ) {
		$GLOBALS['wp_test_options'][ $name ] = $value;
		return true;
	}

	function delete_option( $name ) {
		unset( $GLOBALS['wp_test_options'][ $name ] );
		return true;
	}

	function __( $text, $domain = 'default' ) {
		unset( $domain );
		return $text;
	}

	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	function esc_url_raw( $url ) {
		return (string) $url;
	}

	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}

	function sanitize_email( $email ) {
		$email = trim( (string) $email );
		return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}

	function is_email( $email ) {
		return (bool) filter_var( (string) $email, FILTER_VALIDATE_EMAIL );
	}

	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}

	function wp_strip_all_tags( $text ) {
		return strip_tags( (string) $text );
	}

	function current_user_can( $cap ) {
		return ! empty( $GLOBALS['wp_test_current_caps'][ $cap ] );
	}

	function user_can( $user_id, $cap ) {
		if ( isset( $GLOBALS['wp_test_users'][ $user_id ] ) ) {
			return ! empty( $GLOBALS['wp_test_users'][ $user_id ]->caps[ $cap ] );
		}
		return false;
	}

	function get_users( $args = array() ) {
		$results = array();
		foreach ( $GLOBALS['wp_test_users'] as $u ) {
			if ( ! empty( $args['role__in'] ) ) {
				if ( array_intersect( $u->roles, $args['role__in'] ) ) {
					$results[] = $u;
				}
			} else {
				$results[] = $u;
			}
		}
		return $results;
	}

	function get_post( $post_id ) {
		return $GLOBALS['wp_test_posts'][ (int) $post_id ] ?? null;
	}

	function wp_update_post( $postarr ) {
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( isset( $GLOBALS['wp_test_posts'][ $id ] ) ) {
			foreach ( $postarr as $k => $v ) {
				$GLOBALS['wp_test_posts'][ $id ]->$k = $v;
			}
		}
		return $id;
	}

	function wp_is_post_revision( $post_id ) {
		unset( $post_id );
		return false;
	}

	function wp_is_post_autosave( $post_id ) {
		unset( $post_id );
		return false;
	}

	function get_object_taxonomies( $post_type ) {
		unset( $post_type );
		return array( 'category' );
	}

	function wp_get_object_terms( $object_id, $taxonomies, $args = array() ) {
		unset( $taxonomies, $args );
		return $GLOBALS['wp_test_post_terms'][ (int) $object_id ] ?? array();
	}

	function get_term( $term_id ) {
		return $GLOBALS['wp_test_terms'][ (int) $term_id ] ?? null;
	}

	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}

	function get_post_meta( $post_id, $key, $single = false ) {
		unset( $single );
		return $GLOBALS['wp_test_post_meta'][ (int) $post_id ][ $key ] ?? '';
	}

	function update_post_meta( $post_id, $key, $value ) {
		$GLOBALS['wp_test_post_meta'][ (int) $post_id ][ $key ] = $value;
		return true;
	}

	function delete_post_meta( $post_id, $key ) {
		unset( $GLOBALS['wp_test_post_meta'][ (int) $post_id ][ $key ] );
		return true;
	}

	function get_the_author_meta( $field, $user_id ) {
		unset( $field );
		return $GLOBALS['wp_test_users'][ (int) $user_id ]->display_name ?? 'Author';
	}

	function get_edit_post_link( $post_id, $context = 'display' ) {
		unset( $context );
		return 'https://example.com/wp-admin/post.php?post=' . (int) $post_id . '&action=edit';
	}

	function admin_url( $path = '' ) {
		return 'https://example.com/wp-admin/' . ltrim( (string) $path, '/' );
	}

	function get_the_title( $post_id ) {
		return $GLOBALS['wp_test_posts'][ (int) $post_id ]->post_title ?? '';
	}

	function wp_mail( $to, $subject, $message, $headers = array() ) {
		$GLOBALS['wp_test_sent_emails'][] = compact( 'to', 'subject', 'message', 'headers' );
		return true;
	}

	function add_settings_error( $setting, $code, $message, $type = 'error' ) {
		$GLOBALS['wp_test_settings_errs'][] = compact( 'setting', 'code', 'message', 'type' );
	}

	function get_post_types( $args = array(), $output = 'names' ) {
		unset( $args, $output );
		return array( 'post', 'page' );
	}

	require_once dirname( __DIR__ ) . '/ha-publish-workflow.php';
}

namespace {
	use ha\publish_workflow\Capabilities;
	use ha\publish_workflow\Settings;
	use ha\publish_workflow\Workflow;
	use ha\publish_workflow\Mailer;

	$passed = 0;
	$failed = 0;

	function assert_true( bool $condition, string $label ) {
		global $passed, $failed;
		if ( $condition ) {
			$passed++;
			echo "  [PASS] {$label}\n";
		} else {
			$failed++;
			echo "  [FAIL] {$label}\n";
		}
	}

	function assert_same( $expected, $actual, string $label ) {
		global $passed, $failed;
		if ( $expected === $actual ) {
			$passed++;
			echo "  [PASS] {$label}\n";
		} else {
			$failed++;
			echo "  [FAIL] {$label} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n";
		}
	}

	echo "Running HA Publish Workflow Test Suite...\n";

	// 1. Version consistency
	echo "\n1. Version Consistency\n";
	$main_file   = file_get_contents( dirname( __DIR__ ) . '/ha-publish-workflow.php' );
	$readme_file = file_get_contents( dirname( __DIR__ ) . '/readme.txt' );
	preg_match( '/^\s*\*\s*Version:\s*([^\s]+)/m', $main_file, $m_header );
	preg_match( '/^Stable tag:\s*([^\s]+)/m', $readme_file, $m_readme );
	assert_same( HA_PUBLISH_WORKFLOW_VERSION, $m_header[1] ?? '', 'Plugin header version matches constant' );
	assert_same( HA_PUBLISH_WORKFLOW_VERSION, $m_readme[1] ?? '', 'readme.txt Stable tag matches constant' );

	// 2. Capabilities & Legacy Role Migration
	echo "\n2. Capabilities & Legacy Role Migration\n";
	assert_same( 'edit_others_posts', Capabilities::get_rule_capability( array( 'role' => 'editor' ) ), 'Legacy editor role maps to edit_others_posts' );
	assert_same( 'manage_options', Capabilities::get_rule_capability( array( 'role' => 'administrator' ) ), 'Legacy administrator role maps to manage_options' );
	assert_same( 'publish_pages', Capabilities::get_rule_capability( array( 'capability' => 'publish_pages', 'role' => 'editor' ) ), 'Explicit capability takes precedence over legacy role' );

	// Administrator (has edit_others_posts + manage_options) bypasses editor rule!
	$GLOBALS['wp_test_current_caps'] = array( 'manage_options' => true, 'edit_others_posts' => true );
	assert_true( Capabilities::user_can_bypass_rule( array( 'role' => 'editor' ) ), 'Administrator bypasses legacy editor rule via capabilities' );
	$GLOBALS['wp_test_current_caps'] = array( 'edit_posts' => true );
	assert_true( ! Capabilities::user_can_bypass_rule( array( 'capability' => 'edit_others_posts' ) ), 'Contributor cannot bypass edit_others_posts rule' );

	// 3. Settings Sanitization
	echo "\n3. Settings Sanitization\n";
	$settings = new Settings();
	$GLOBALS['wp_test_settings_errs'] = array();
	$sanitized = $settings->sanitize_rules(
		array(
			array( 'term_id' => '12', 'capability' => 'edit_others_posts', 'email' => 'reviewer@example.com' ),
			array( 'term_id' => '15', 'capability' => 'manage_options', 'email' => 'not-an-email' ),
			array( 'term_id' => '18', 'capability' => 'nonexistent_cap', 'email' => '' ),
			array( 'term_id' => '0', 'capability' => 'manage_options', 'email' => '' ),
		)
	);
	assert_same( 2, count( $sanitized ), 'Invalid capability and empty term_id rows are dropped' );
	assert_same( 'reviewer@example.com', $sanitized[0]['email'], 'Valid email is preserved' );
	assert_same( '', $sanitized[1]['email'], 'Invalid email is cleared' );
	assert_same( 2, count( $GLOBALS['wp_test_settings_errs'] ), 'Settings errors are reported for invalid email & capability' );

	// 4. Classic & REST Publish Interception
	echo "\n4. Classic & REST Publish Interception\n";
	update_option(
		Settings::OPTION_NAME,
		array(
			array( 'term_id' => 10, 'capability' => 'edit_others_posts', 'email' => 'editor@example.com' ),
		)
	);
	$workflow = new Workflow();
	$GLOBALS['wp_test_current_caps'] = array( 'edit_posts' => true );
	$intercepted = $workflow->intercept_classic_publish(
		array( 'post_status' => 'publish', 'post_type' => 'post' ),
		array( 'post_category' => array( 10 ) )
	);
	assert_same( 'pending', $intercepted['post_status'], 'Classic publish with restricted term is forced to pending' );

	$GLOBALS['wp_test_current_caps'] = array( 'manage_options' => true, 'edit_others_posts' => true );
	$allowed = $workflow->intercept_classic_publish(
		array( 'post_status' => 'publish', 'post_type' => 'post' ),
		array( 'post_category' => array( 10 ) )
	);
	assert_same( 'publish', $allowed['post_status'], 'Capable user (Admin) can publish restricted term directly' );

	// REST API enforcement after handle_terms()
	$GLOBALS['wp_test_current_caps'] = array( 'edit_posts' => true );
	$GLOBALS['wp_test_posts'][101] = new WP_Post( array( 'ID' => 101, 'post_status' => 'publish', 'post_type' => 'post' ) );
	$GLOBALS['wp_test_post_terms'][101] = array( 10 );
	$workflow->enforce_rest_publish_restriction( $GLOBALS['wp_test_posts'][101], new stdClass(), true );
	assert_same( 'pending', $GLOBALS['wp_test_posts'][101]->post_status, 'REST enforcement reverts publish to pending after handle_terms()' );

	// 5. Mailing: Gutenberg REST deferred timing + Multi-rule + HTML entity decoding
	echo "\n5. Mailing (Gutenberg REST Timing, Multi-Rule, Deduplication)\n";
	$GLOBALS['wp_test_sent_emails'] = array();
	$GLOBALS['wp_test_post_meta']   = array();
	$GLOBALS['wp_test_terms'][10]   = new WP_Term( 10, 'News' );
	$GLOBALS['wp_test_terms'][20]   = new WP_Term( 20, 'Press' );
	$GLOBALS['wp_test_users'][1]    = (object) array( 'ID' => 1, 'display_name' => 'Max Mustermann', 'user_email' => 'author@example.com', 'roles' => array( 'author' ), 'caps' => array( 'publish_posts' => true ) );
	$GLOBALS['wp_test_users'][2]    = (object) array( 'ID' => 2, 'display_name' => 'Admin', 'user_email' => 'admin@example.com', 'roles' => array( 'administrator' ), 'caps' => array( 'manage_options' => true, 'edit_others_posts' => true ) );

	update_option(
		Settings::OPTION_NAME,
		array(
			array( 'term_id' => 10, 'capability' => 'edit_others_posts', 'email' => 'reviewer1@example.com' ),
			array( 'term_id' => 20, 'capability' => 'manage_options', 'email' => 'reviewer2@example.com' ),
		)
	);

	$mailer = new Mailer();
	$post   = new WP_Post(
		array(
			'ID'          => 202,
			'post_status' => 'pending',
			'post_type'   => 'post',
			'post_title'  => 'Breaking &amp; Important &#8211; Update',
			'post_author' => 1,
		)
	);
	$GLOBALS['wp_test_posts'][202] = $post;

	// Simulate Gutenberg sequence:
	// Step A: transition_post_status fires BEFORE terms exist in DB!
	$GLOBALS['wp_test_post_terms'][202] = array();
	$mailer->record_status_transition( 'pending', 'auto-draft', $post );
	// Step B: handle_terms() saves terms AFTER wp_insert_post()
	$GLOBALS['wp_test_post_terms'][202] = array( 10, 20 );
	// Step C: rest_after_insert_post fires
	$mailer->handle_rest_after_insert( $post, new stdClass(), true );

	assert_same( 2, count( $GLOBALS['wp_test_sent_emails'] ), 'Both matched rules receive review emails after REST handle_terms()' );
	assert_same( 'Review Required: Breaking & Important – Update', $GLOBALS['wp_test_sent_emails'][0]['subject'], 'HTML entities are decoded in email subject' );

	// Re-saving same pending post without new restricted terms should NOT spam
	$GLOBALS['wp_test_sent_emails'] = array();
	$mailer->record_status_transition( 'pending', 'pending', $post );
	$mailer->handle_rest_after_insert( $post, new stdClass(), false );
	assert_same( 0, count( $GLOBALS['wp_test_sent_emails'] ), 'Repeated save of pending post with same terms does not send duplicate emails' );

	// 6. Localization files integrity
	echo "\n6. Localization Files Integrity\n";
	$lang_dir = dirname( __DIR__ ) . '/languages';
	assert_true( file_exists( $lang_dir . '/ha-publish-workflow.pot' ), 'POT template exists' );
	foreach ( array( 'de_DE', 'de_DE_formal' ) as $locale ) {
		assert_true( file_exists( $lang_dir . "/ha-publish-workflow-{$locale}.po" ), "{$locale} .po exists" );
		assert_true( file_exists( $lang_dir . "/ha-publish-workflow-{$locale}.mo" ), "{$locale} .mo exists" );
		$l10n_file = $lang_dir . "/ha-publish-workflow-{$locale}.l10n.php";
		assert_true( file_exists( $l10n_file ), "{$locale} .l10n.php exists" );
		if ( file_exists( $l10n_file ) ) {
			$l10n = include $l10n_file;
			assert_true( is_array( $l10n ) && ! empty( $l10n['messages'] ) && count( $l10n['messages'] ) >= 40, "{$locale} .l10n.php contains all translated messages" );
		}
	}

	echo "\nSummary: {$passed} passed, {$failed} failed.\n";
	exit( $failed > 0 ? 1 : 0 );
}
