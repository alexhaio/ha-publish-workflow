=== HA Publish Workflow ===
Contributors: alexhaio
Tags: workflow, editorial, publishing, capabilities, notifications
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.7.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.txt

Capability-based publish workflow that restricts specific categories or taxonomy terms and sends review notification emails.

== Description ==

HA Publish Workflow lets site administrators define rules for specific categories or public taxonomy terms. When a user without the required WordPress capability attempts to publish a post containing a restricted term, the post is automatically set to Pending Review and reviewers are notified via email.

Features:
* Capability-based permission checks (no strict role lock-out for Administrators or custom roles)
* Automatic migration/compatibility for legacy role-based rules
* Works reliably in Gutenberg (Block Editor / REST API) and Classic Editor
* Deferred notification engine that runs after taxonomy terms are saved
* Multi-rule email grouping to avoid duplicate notifications
* GDPR-friendly with zero external runtime dependencies and clean uninstall

== Installation ==

1. Upload the `ha-publish-workflow` folder to `/wp-content/plugins/`.
2. Activate the plugin through the 'Plugins' menu in WordPress.
3. Configure rules under Settings -> Publish Workflow.

== Changelog ==

= 1.7.3 =
* Refactor: Raise minimum WordPress version to 6.6 and replace `load_plugin_textdomain()` with the `lang_dir_for_domain` filter for JIT translation loading without Plugin Check warnings.

= 1.7.2 =
* Enhancement: Add direct Settings action link on the WordPress Plugins overview page (`plugin_action_links`).
* Enhancement: Load bundled textdomain on `init` and include complete German (`de_DE` & `de_DE_formal`) `.po`, `.mo`, and `.l10n.php` translations.

= 1.7.1 =
* Enhancement: Replace plain select dropdowns in Publish Workflow Settings with searchable, keyboard-accessible comboboxes for both Terms and Capabilities.
* Enhancement: Add empty-state handling, live rule counter, inline validation, and helper hints on the settings screen.

= 1.7.0 =
* Fix: Defer review email notifications until after REST API `handle_terms()` completes so Gutenberg saves reliably trigger emails.
* Fix: Notify all matching rules instead of stopping after the first match, grouping recipients cleanly.
* Fix: Prevent duplicate emails on repeated edits while still notifying when new restricted terms are added to a pending post.
* Enhancement: Replace strict role checks with WordPress capability checks (`current_user_can()`), with seamless fallback for legacy role rules.
* Enhancement: Add server-side REST API publish enforcement via `rest_after_insert_{$post_type}`.
* Enhancement: Refactor into modular OOP classes, enqueue scripts properly, add `uninstall.php`, i18n support, and CI test suite.

= 1.6.0 =
* Updated GitHub URLs and references to `alexhaio`.
