<?php
/**
 * Settings page URLs and UI tab visibility for Insight Templates & Elements (Free).
 *
 * @package FSE_Template_Assigner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu and URL helpers.
 */
class FSE_TA_Admin_Menu {

	const PAGE_SLUG = 'insight-templates-elements';

	const UI_OPTION = 'fse_ta_ui_settings';

	/**
	 * Tabs the user may hide (Settings + Guide always stay on).
	 *
	 * @return array<string, string> slug => label
	 */
	public static function get_toggleable_tabs() {
		return array(
			'rules' => __( 'FSE template rules', 'insight-templates-elements' ),
			'copy'  => __( 'Copy FSE templates', 'insight-templates-elements' ),
		);
	}

	/**
	 * Always-visible tabs (not hideable).
	 *
	 * @return array<string, string> slug => label
	 */
	public static function get_always_on_tabs() {
		return array(
			'guide'   => __( 'Guide', 'insight-templates-elements' ),
			'license' => __( 'Settings', 'insight-templates-elements' ),
		);
	}

	/**
	 * Tabs that may be chosen as the start tab — only ones that are actually visible.
	 *
	 * @return array<string, string> slug => label
	 */
	public static function get_start_tab_choices() {
		$choices = self::get_always_on_tabs();
		$ui      = self::get_ui_settings();
		foreach ( self::get_toggleable_tabs() as $slug => $label ) {
			if ( ! empty( $ui['tabs'][ $slug ] ) ) {
				$choices[ $slug ] = $label;
			}
		}
		return $choices;
	}

	/**
	 * @return array{tabs:array<string,bool>,default_tab:string}
	 */
	public static function get_ui_settings() {
		$stored = get_option( self::UI_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$tabs_in    = isset( $stored['tabs'] ) && is_array( $stored['tabs'] ) ? $stored['tabs'] : array();
		$tabs_empty = empty( $tabs_in );
		$tabs       = array();
		foreach ( array_keys( self::get_toggleable_tabs() ) as $slug ) {
			if ( $tabs_empty || ! array_key_exists( $slug, $tabs_in ) ) {
				$tabs[ $slug ] = true;
			} else {
				$tabs[ $slug ] = ! empty( $tabs_in[ $slug ] );
			}
		}

		$default_tab = isset( $stored['default_tab'] ) ? sanitize_key( (string) $stored['default_tab'] ) : 'guide';
		if ( '' === $default_tab ) {
			$default_tab = 'guide';
		}
		$allowed = array_merge( array_keys( self::get_always_on_tabs() ), array_keys( array_filter( $tabs ) ) );
		if ( ! in_array( $default_tab, $allowed, true ) ) {
			$default_tab = 'guide';
		}

		return array(
			'tabs'        => $tabs,
			'default_tab' => $default_tab,
		);
	}

	/**
	 * @param array<string, mixed> $raw Raw POST/settings.
	 * @return array{tabs:array<string,bool>,default_tab:string}
	 */
	public static function sanitize_ui_settings( $raw ) {
		$tabs_in = array();
		if ( is_array( $raw ) && isset( $raw['tabs'] ) && is_array( $raw['tabs'] ) ) {
			$tabs_in = $raw['tabs'];
		}
		$tabs = array();
		foreach ( array_keys( self::get_toggleable_tabs() ) as $slug ) {
			$tabs[ $slug ] = ! empty( $tabs_in[ $slug ] );
		}

		$default_tab = 'guide';
		if ( is_array( $raw ) && isset( $raw['default_tab'] ) ) {
			$default_tab = sanitize_key( (string) $raw['default_tab'] );
		}
		$allowed = array_merge( array_keys( self::get_always_on_tabs() ), array_keys( array_filter( $tabs ) ) );
		if ( ! in_array( $default_tab, $allowed, true ) ) {
			$default_tab = 'guide';
		}

		return array(
			'tabs'        => $tabs,
			'default_tab' => $default_tab,
		);
	}

	/**
	 * Whether a settings tab should be shown / reachable.
	 *
	 * @param string $tab Tab slug.
	 * @return bool
	 */
	public static function is_tab_enabled( $tab ) {
		$tab = sanitize_key( (string) $tab );
		if ( 'guide' === $tab || 'license' === $tab || 'settings' === $tab || '' === $tab ) {
			return true;
		}
		$ui = self::get_ui_settings();
		return ! empty( $ui['tabs'][ $tab ] );
	}

	/**
	 * Default tab when opening settings (no ?fse_ta_tab= in the URL).
	 *
	 * @return string
	 */
	public static function get_default_tab() {
		$ui  = self::get_ui_settings();
		$tab = isset( $ui['default_tab'] ) ? sanitize_key( (string) $ui['default_tab'] ) : 'guide';
		if ( ! self::is_tab_enabled( $tab ) ) {
			return 'license';
		}
		return $tab;
	}

	/**
	 * Settings screen URL.
	 *
	 * @param string $tab Optional tab slug (guide, license, rules, copy).
	 * @return string
	 */
	public static function get_page_url( $tab = '' ) {
		$args = array();
		$tab  = sanitize_key( (string) $tab );
		if ( '' === $tab ) {
			$tab = self::get_default_tab();
		}
		if ( '' !== $tab ) {
			$args['fse_ta_tab'] = $tab;
		}

		return add_query_arg(
			array_merge(
				array( 'page' => self::PAGE_SLUG ),
				$args
			),
			admin_url( 'options-general.php' )
		);
	}
}
