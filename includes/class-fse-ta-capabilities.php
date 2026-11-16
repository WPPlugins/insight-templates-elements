<?php
/**
 * Free product capabilities (no remote license API, no feature lock).
 *
 * Class name stays FSE_TA_License so Admin + Resolver call sites stay stable.
 * This plugin edits Page and Post template rules. Other stored rules, and
 * header/footer or Element options, are left untouched for a later Pro install.
 *
 * @package FSE_Template_Assigner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local helpers (no network calls, no unlock-by-key).
 */
class FSE_TA_License {

	/** Allowed template rule types in Free. */
	const FREE_RULE_TYPES = array( 'post_ids', 'post_type' );

	/** Allowed post types for post_type rules. */
	const FREE_POST_TYPES = array( 'page', 'post' );

	/**
	 * No-op: Free product does not register remote license hooks.
	 */
	public static function register_hooks() {}

	/**
	 * @return bool
	 */
	public static function can_run_template_rules() {
		return true;
	}

	/**
	 * Free has no header/footer runner. Returning true does not invent one,
	 * and does not turn a stored header/footer option off.
	 *
	 * @return bool
	 */
	public static function can_run_header_footer_rules() {
		return true;
	}

	/**
	 * Free has no Elements runner. Returning true does not invent one,
	 * and does not turn stored Element options off.
	 *
	 * @return bool
	 */
	public static function can_run_elements() {
		return true;
	}

	/**
	 * No license check. Features that exist in this plugin are not disabled.
	 *
	 * @return bool
	 */
	public static function is_valid() {
		return true;
	}

	/**
	 * No license check. Features that exist in this plugin are not disabled.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		return true;
	}

	/**
	 * @return string[]
	 */
	public static function get_free_rule_types() {
		return self::FREE_RULE_TYPES;
	}

	/**
	 * @param string $rule_type Rule type slug.
	 * @return bool
	 */
	public static function is_free_rule_type( $rule_type ) {
		return in_array( sanitize_key( $rule_type ), self::FREE_RULE_TYPES, true );
	}

	/**
	 * Short product notice (Guide / About). No artificial caps.
	 *
	 * @return string HTML fragment.
	 */
	public static function get_free_tier_notice_message() {
		$url = defined( 'FSE_TA_PURCHASE_URL' ) ? FSE_TA_PURCHASE_URL : 'https://wpinsight.eu/fse-template-assigner-plugin/';
		return sprintf(
			/* translators: %s: Pro plugin URL */
			__(
				'This plugin assigns templates for <strong>Pages</strong> and <strong>Posts</strong>. Need more (archives, other post types, header and footer, overlay elements)? That is a separate plugin: <a href="%s" target="_blank" rel="noopener noreferrer">Insight Templates &amp; Elements Pro</a>.',
				'insight-templates-elements'
			),
			esc_url( $url )
		);
	}

	/**
	 * Rules as stored. Reading does not drop rows this plugin does not apply.
	 *
	 * @param array<int, array<string, mixed>> $rules Stored rules.
	 * @return array<int, array<string, mixed>>
	 */
	public static function filter_template_rules( $rules ) {
		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Page/Post rules this settings screen can edit.
	 *
	 * @param array<int, array<string, mixed>> $rules Stored rules.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rules_for_settings_ui( $rules ) {
		if ( ! is_array( $rules ) ) {
			return array();
		}
		$out = array();
		foreach ( $rules as $rule ) {
			if ( self::free_can_honor_rule( $rule ) ) {
				$out[] = $rule;
			}
		}
		return $out;
	}

	/**
	 * Whether this plugin's resolver applies the rule.
	 *
	 * Other rows stay stored and are not rewritten.
	 *
	 * @param array<string, mixed> $rule Rule row.
	 * @return bool
	 */
	public static function free_can_honor_rule( $rule ) {
		if ( ! is_array( $rule ) ) {
			return false;
		}
		$type = isset( $rule['rule_type'] ) ? sanitize_key( (string) $rule['rule_type'] ) : '';
		if ( 'post_ids' === $type ) {
			return true;
		}
		if ( 'post_type' !== $type ) {
			return false;
		}
		$pt = isset( $rule['post_type'] ) ? sanitize_key( (string) $rule['post_type'] ) : '';
		return in_array( $pt, self::FREE_POST_TYPES, true );
	}

	/**
	 * Sanitize rules posted by this plugin's settings screen.
	 *
	 * Rows this plugin cannot apply are omitted here. The caller puts the
	 * stored copies of those rows back, unchanged.
	 *
	 * @param array<int, array<string, mixed>> $rules Decoded rules from admin.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_template_rules_for_save( $rules ) {
		if ( ! is_array( $rules ) ) {
			return array();
		}

		$out = array();
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || ! self::free_can_honor_rule( $rule ) ) {
				continue;
			}
			$sanitized = self::sanitize_rule_for_tier( $rule );
			if ( null === $sanitized ) {
				continue;
			}
			$out[] = $sanitized;
		}
		return $out;
	}

	/**
	 * Put stored rules this plugin does not edit back into their previous places.
	 *
	 * @param array<int, array<string, mixed>> $edited Sanitized Page/Post rules from the form.
	 * @param array<int, array<string, mixed>> $stored Rules currently in the option.
	 * @return array<int, array<string, mixed>>
	 */
	public static function merge_preserved_rules( $edited, $stored ) {
		if ( ! is_array( $edited ) ) {
			$edited = array();
		}
		if ( ! is_array( $stored ) ) {
			return $edited;
		}
		$result = array_values( $edited );
		foreach ( $stored as $index => $rule ) {
			if ( ! is_array( $rule ) || self::free_can_honor_rule( $rule ) ) {
				continue;
			}
			$at = min( (int) $index, count( $result ) );
			array_splice( $result, $at, 0, array( $rule ) );
		}
		return $result;
	}

	/**
	 * Copy stored keys the settings form does not edit back onto Page/Post rules.
	 *
	 * @param array<int, array<string, mixed>> $edited Sanitized Page/Post rules.
	 * @param array<int, array<string, mixed>> $stored Rules currently in the option.
	 * @return array<int, array<string, mixed>>
	 */
	public static function restore_extra_rule_fields( $edited, $stored ) {
		if ( ! is_array( $edited ) ) {
			return array();
		}
		if ( ! is_array( $stored ) ) {
			return $edited;
		}
		$pool = array();
		foreach ( $stored as $rule ) {
			if ( is_array( $rule ) && self::free_can_honor_rule( $rule ) ) {
				$pool[] = $rule;
			}
		}
		$used = array();
		foreach ( $edited as $n => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			foreach ( $pool as $i => $rule ) {
				if ( isset( $used[ $i ] ) ) {
					continue;
				}
				$same_type = isset( $entry['rule_type'], $rule['rule_type'] ) && (string) $entry['rule_type'] === (string) $rule['rule_type'];
				$same_tpl  = isset( $entry['template_slug'], $rule['template_slug'] ) && (string) $entry['template_slug'] === (string) $rule['template_slug'];
				$same_pt   = (string) ( isset( $entry['post_type'] ) ? $entry['post_type'] : '' ) === (string) ( isset( $rule['post_type'] ) ? $rule['post_type'] : '' );
				$same_ids  = self::normalize_post_ids_list( isset( $entry['post_ids'] ) ? $entry['post_ids'] : '' ) === self::normalize_post_ids_list( isset( $rule['post_ids'] ) ? $rule['post_ids'] : '' );
				if ( ! $same_type || ! $same_tpl || ! $same_pt || ! $same_ids ) {
					continue;
				}
				$used[ $i ] = true;
				foreach ( $rule as $key => $value ) {
					if ( ! array_key_exists( $key, $entry ) ) {
						$edited[ $n ][ $key ] = $value;
					}
				}
				break;
			}
		}
		return $edited;
	}

	/**
	 * @param array<string, mixed> $rule Rule row.
	 * @return array<string, mixed>|null
	 */
	private static function sanitize_rule_for_tier( $rule ) {
		$type = isset( $rule['rule_type'] ) ? sanitize_key( (string) $rule['rule_type'] ) : '';
		if ( ! self::free_can_honor_rule( $rule ) ) {
			return null;
		}

		$entry = array(
			'rule_type'        => $type,
			'template_slug'    => isset( $rule['template_slug'] ) ? sanitize_title( (string) $rule['template_slug'] ) : '',
			'enabled'          => ! empty( $rule['enabled'] ),
			'post_type'        => isset( $rule['post_type'] ) ? sanitize_key( (string) $rule['post_type'] ) : '',
			'post_ids'         => isset( $rule['post_ids'] ) ? self::normalize_post_ids_list( $rule['post_ids'] ) : '',
			'term_ids'         => isset( $rule['term_ids'] ) ? sanitize_text_field( (string) $rule['term_ids'] ) : '',
			'taxonomy'         => isset( $rule['taxonomy'] ) ? sanitize_key( (string) $rule['taxonomy'] ) : '',
			'exclude_post_ids' => isset( $rule['exclude_post_ids'] ) ? sanitize_text_field( (string) $rule['exclude_post_ids'] ) : '',
			'exclude_taxonomy' => isset( $rule['exclude_taxonomy'] ) ? sanitize_key( (string) $rule['exclude_taxonomy'] ) : '',
			'exclude_term_ids' => isset( $rule['exclude_term_ids'] ) ? sanitize_text_field( (string) $rule['exclude_term_ids'] ) : '',
			'visible_for'      => isset( $rule['visible_for'] ) ? sanitize_key( (string) $rule['visible_for'] ) : '',
		);

		if ( '' === $entry['template_slug'] ) {
			return null;
		}

		foreach ( $rule as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || array_key_exists( $key, $entry ) || ! is_scalar( $value ) ) {
				continue;
			}
			$entry[ $key ] = sanitize_text_field( (string) $value );
		}

		return $entry;
	}

	/**
	 * Unlimited ID list (no artificial cap).
	 *
	 * @param mixed $raw Comma-separated post IDs.
	 * @return string
	 */
	public static function normalize_post_ids_list( $raw ) {
		if ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			$parts = preg_split( '/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		}
		$out = array();
		foreach ( $parts as $p ) {
			$n = absint( $p );
			if ( $n > 0 ) {
				$out[] = (string) $n;
			}
		}
		return implode( ', ', array_values( array_unique( $out ) ) );
	}

	/**
	 * Free-product config for admin scripts.
	 *
	 * maxRules / maxPostIds are 0 when unlimited is true (admin.js skips caps).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_admin_tier_config() {
		return array(
			'isPro'         => self::is_pro(),
			'unlimited'     => true,
			'maxRules'      => 0,
			'maxPostIds'    => 0,
			'freeRuleTypes' => self::FREE_RULE_TYPES,
			'freePostTypes' => self::FREE_POST_TYPES,
			'purchaseUrl'   => defined( 'FSE_TA_PURCHASE_URL' ) ? FSE_TA_PURCHASE_URL : 'https://wpinsight.eu/fse-template-assigner-plugin/',
			'licenseUrl'    => FSE_TA_Admin_Menu::get_page_url( 'license' ),
		);
	}
}
