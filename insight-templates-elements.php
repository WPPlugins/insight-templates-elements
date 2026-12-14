<?php
/**
 * Plugin Name:       Insight Templates & Elements
 * Description:       Assign block templates to pages and posts by ID or post type. Guide and template copy included.
 * Version:           1.0.18
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            WPinsight.eu - Bas Buis
 * Author URI:        https://wpinsight.eu/
 * License:           GPL-2.0-or-later
 * Text Domain:       insight-templates-elements
 *
 * @package FSE_Template_Assigner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prefer Pro when both are activated: do not load Free classes.
 *
 * @return bool
 */
function fse_ta_pro_plugin_active() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$pro_basenames = array(
		'insight-templates-elements-pro/fse-template-assigner.php',
		// Transition: singular-slug Pro folder.
		'insight-template-elements-pro/fse-template-assigner.php',
		// Transition: old Pro install folder (pre-rename).
		'dynamic-templates-elements/fse-template-assigner.php',
		'dynamic-templates-elements/insight-template-elements.php',
	);
	foreach ( $pro_basenames as $basename ) {
		if ( is_plugin_active( $basename ) ) {
			return true;
		}
	}
	return false;
}

if ( fse_ta_pro_plugin_active() ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__(
				'Insight Templates & Elements Pro is active. The free plugin stays inactive while Pro is loaded. Deactivate Pro only if you want to use the free plugin alone.',
				'insight-templates-elements'
			);
			echo '</p></div>';
		}
	);
	return;
}

/**
 * Mutual exclusion if Pro (or another copy) already defined the shared bootstrap.
 */
if ( defined( 'FSE_TA_VERSION' ) || class_exists( 'FSE_TA_Plugin', false ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__(
				'Another Insight Templates & Elements copy is already loaded. Deactivate duplicate installs so only one copy runs.',
				'insight-templates-elements'
			);
			echo '</p></div>';
		}
	);
	return;
}

define( 'FSE_TA_VERSION', '1.0.18' );
define( 'FSE_TA_OPTION', 'fse_ta_rules' );
define( 'FSE_TA_FILE', __FILE__ );
define( 'FSE_TA_PLUGIN_SLUG', 'insight-templates-elements' );

if ( ! defined( 'FSE_TA_TESTED_UP_TO' ) ) {
	define( 'FSE_TA_TESTED_UP_TO', '7.2' );
}

if ( ! defined( 'FSE_TA_SUPPORT_URL' ) ) {
	define( 'FSE_TA_SUPPORT_URL', 'https://wpinsight.eu/support/' );
}

if ( ! defined( 'FSE_TA_PURCHASE_URL' ) ) {
	define( 'FSE_TA_PURCHASE_URL', 'https://wpinsight.eu/fse-template-assigner-plugin/' );
}

require_once __DIR__ . '/includes/class-fse-ta-admin-menu.php';
require_once __DIR__ . '/includes/class-fse-ta-capabilities.php';
require_once __DIR__ . '/includes/class-fse-ta-plugin.php';

FSE_TA_Plugin::instance();

require_once __DIR__ . '/includes/class-wpinsight-plugin-list.php';
WPinsight_Plugin_List::register( __FILE__, 'insight-templates-elements', '' );
