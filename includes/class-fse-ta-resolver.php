<?php
/**
 * Prepends chosen block template slugs to the template hierarchy (FSE-compatible).
 *
 * Free scope: page + post singular rules only (post_ids / post_type).
 *
 * @package FSE_Template_Assigner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves which extra template slug applies for the current request.
 */
class FSE_TA_Resolver {

	/**
	 * Per-request memo for get_resolved_template_slug_for_post() (REST may read twice).
	 *
	 * @var array<int, string|null>
	 */
	private $singular_resolve_cache = array();

	public function __construct() {
		if ( ! class_exists( 'FSE_TA_License', false ) || ! FSE_TA_License::can_run_template_rules() ) {
			return;
		}

		// One read of the rules. Nothing saved means do not walk the template hierarchy.
		if ( self::option_has_enabled_rules( FSE_TA_OPTION ) ) {
			// Late priority so these rules beat other hierarchy tweaks.
			add_filter( 'page_template_hierarchy', array( $this, 'filter_page_hierarchy' ), 999 );
			add_filter( 'single_template_hierarchy', array( $this, 'filter_single_hierarchy' ), 999 );
		}

		add_action( 'save_post', array( $this, 'sync_template_post_meta' ), 20, 3 );
		$post_types = apply_filters( 'fse_ta_rest_prepare_post_types', array( 'post', 'page' ) );
		if ( is_array( $post_types ) ) {
			foreach ( array_unique( array_map( 'sanitize_key', $post_types ) ) as $pt ) {
				if ( $pt !== '' ) {
					add_filter( "rest_prepare_{$pt}", array( $this, 'filter_rest_prepare_singular' ), 10, 3 );
				}
			}
		}
		add_action( 'rest_api_init', array( $this, 'register_fse_ta_rest_field' ), 5 );

		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_notice_script' ) );
	}

	/**
	 * Expose editor flags on singular REST types (same types as rest_prepare filter).
	 */
	public function register_fse_ta_rest_field() {
		$post_types = apply_filters( 'fse_ta_rest_prepare_post_types', array( 'post', 'page' ) );
		if ( ! is_array( $post_types ) ) {
			return;
		}
		foreach ( array_unique( array_map( 'sanitize_key', $post_types ) ) as $pt ) {
			if ( $pt === '' ) {
				continue;
			}
			register_rest_field(
				$pt,
				'fse_ta',
				array(
					'get_callback' => array( $this, 'rest_get_fse_ta_field' ),
					'schema'       => array(
						'description' => __( 'Flags from Insight Templates & Elements.', 'insight-templates-elements' ),
						'type'        => 'object',
						'context'     => array( 'view', 'edit' ),
						'properties'  => array(
							'template_assigned' => array(
								'description' => __( 'True when a template is applied by plugin rules for this post.', 'insight-templates-elements' ),
								'type'        => 'boolean',
							),
							'header_override'   => array(
								'description' => __( 'True when a header template part override applies to this post on the front end.', 'insight-templates-elements' ),
								'type'        => 'boolean',
							),
							'footer_override'   => array(
								'description' => __( 'True when a footer template part override applies to this post on the front end.', 'insight-templates-elements' ),
								'type'        => 'boolean',
							),
						),
					),
				)
			);
		}
	}

	/**
	 * True when the option holds at least one enabled rule. One get_option().
	 *
	 * @param string $option_name Option key.
	 * @return bool
	 */
	public static function option_has_enabled_rules( $option_name ) {
		$rules = get_option( $option_name, array() );
		if ( ! is_array( $rules ) ) {
			return false;
		}
		foreach ( $rules as $rule ) {
			if ( is_array( $rule ) && ! empty( $rule['enabled'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function get_rules() {
		$rules = get_option( FSE_TA_OPTION, array() );
		if ( ! is_array( $rules ) ) {
			return array();
		}
		if ( class_exists( 'FSE_TA_License', false ) ) {
			return FSE_TA_License::filter_template_rules( $rules );
		}
		return $rules;
	}

	/**
	 * Template slug from plugin rules for a post (pages use "page" rules, posts use "single").
	 * Used for front-end hierarchy, REST editor, and _wp_page_template sync.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null Sanitized slug or null if no rule / invalid.
	 */
	public function get_resolved_template_slug_for_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( array_key_exists( $post_id, $this->singular_resolve_cache ) ) {
			return $this->singular_resolve_cache[ $post_id ];
		}
		if ( $post_id < 1 ) {
			$this->singular_resolve_cache[ $post_id ] = null;
			return null;
		}
		$ptype = get_post_type( $post_id );
		if ( ! $ptype || ! in_array( $ptype, array( 'page', 'post' ), true ) ) {
			$this->singular_resolve_cache[ $post_id ] = null;
			return null;
		}
		if ( 'page' === $ptype ) {
			$slug = $this->resolve_singular_rules_for_post( $post_id, 'page' );
		} else {
			$slug = $this->resolve_singular_rules_for_post( $post_id, 'single' );
		}
		if ( null === $slug || '' === $slug ) {
			$this->singular_resolve_cache[ $post_id ] = null;
			return null;
		}
		$slug = sanitize_title( $slug );
		if ( '' === $slug || ! $this->template_exists( $slug ) ) {
			$this->singular_resolve_cache[ $post_id ] = null;
			return null;
		}
		$this->singular_resolve_cache[ $post_id ] = $slug;
		return $slug;
	}

	/**
	 * Flags for the block editor (template rule only; Free has no HF overrides).
	 *
	 * @param int $post_id Post ID.
	 * @return array{template_assigned: bool, header_override: bool, footer_override: bool}
	 */
	public function get_fse_ta_flags_for_post_id( $post_id ) {
		$post_id = (int) $post_id;
		$empty   = array(
			'template_assigned' => false,
			'header_override'   => false,
			'footer_override'   => false,
		);
		if ( $post_id < 1 ) {
			return $empty;
		}
		$ptype = get_post_type( $post_id );
		if ( ! $ptype || ! in_array( $ptype, array( 'page', 'post' ), true ) ) {
			return $empty;
		}
		// Use rule match directly — do not require template_exists(). In REST/admin,
		// get_block_templates() can miss templates that still apply on the front end and in meta.
		if ( 'page' === $ptype ) {
			$rule_slug = $this->resolve_singular_rules_for_post( $post_id, 'page' );
		} else {
			$rule_slug = $this->resolve_singular_rules_for_post( $post_id, 'single' );
		}
		$rule_slug         = ( null !== $rule_slug && '' !== $rule_slug ) ? sanitize_title( (string) $rule_slug ) : '';
		$template_assigned = '' !== $rule_slug;

		return array(
			'template_assigned' => $template_assigned,
			'header_override'   => false,
			'footer_override'   => false,
		);
	}

	/**
	 * Post ID passed to register_rest_field get_callback may be WP_Post or a prepared array.
	 *
	 * @param array<string, mixed>|WP_Post $object Post object or REST data.
	 * @return int
	 */
	private function rest_object_to_post_id( $object ) {
		if ( $object instanceof WP_Post ) {
			return (int) $object->ID;
		}
		if ( is_array( $object ) && isset( $object['id'] ) ) {
			return (int) $object['id'];
		}
		return 0;
	}

	/**
	 * REST field: editor reads this to show a notice when rules assign the template.
	 *
	 * @param array<string, mixed>|WP_Post $object  Post object or prepared data (WordPress varies by version).
	 * @param string                       $attr    Field name (unused).
	 * @param WP_REST_Request|null         $request Request (optional in some code paths).
	 * @return array<string, bool>|null
	 */
	public function rest_get_fse_ta_field( $object, $attr, $request ) {
		$post_id = $this->rest_object_to_post_id( $object );
		if ( $post_id < 1 ) {
			return array(
				'template_assigned' => false,
				'header_override'   => false,
				'footer_override'   => false,
			);
		}
		return $this->get_fse_ta_flags_for_post_id( $post_id );
	}

	/**
	 * Block editor: notice in the template dropdown and “Choose a template” modal when rules apply.
	 */
	public function enqueue_editor_notice_script() {
		$handle = 'fse-ta-editor-notice';
		$url    = plugins_url( 'assets/editor-notice.js', FSE_TA_FILE );
		$path   = dirname( FSE_TA_FILE ) . '/assets/editor-notice.js';
		$ver    = FSE_TA_VERSION;
		if ( is_readable( $path ) ) {
			$ver .= '.' . (string) filemtime( $path );
		}

		$style_url  = plugins_url( 'assets/editor-notice.css', FSE_TA_FILE );
		$style_path = dirname( FSE_TA_FILE ) . '/assets/editor-notice.css';
		$style_ver  = FSE_TA_VERSION;
		if ( is_readable( $style_path ) ) {
			$style_ver .= '.' . (string) filemtime( $style_path );
		}
		wp_enqueue_style( 'fse-ta-editor-notice', $style_url, array(), $style_ver );

		wp_enqueue_script(
			$handle,
			$url,
			array(
				'wp-data',
				'wp-i18n',
				'wp-notices',
			),
			$ver,
			true
		);

		wp_localize_script(
			$handle,
			'fseTaEditor',
			array(
				'settingsUrl'    => FSE_TA_Admin_Menu::get_page_url( 'rules' ),
				'hfSettingsUrl'  => '',
				'canManageRules' => current_user_can( 'edit_theme_options' ),
				'hfTargetSlugs'  => array(),
			)
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( $handle, 'insight-templates-elements', dirname( FSE_TA_FILE ) . '/languages' );
		}
	}

	/**
	 * Keep the editor and template "Edit" link in sync with plugin rules (same meta Core uses).
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post object.
	 */
	public function sync_template_post_meta( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post ) {
			$post = get_post( $post_id );
		}
		if ( ! $post || in_array( $post->post_status, array( 'auto-draft', 'inherit', 'trash' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$slug = $this->get_resolved_template_slug_for_post( $post_id );
		if ( null === $slug ) {
			return;
		}
		$current = get_post_meta( $post_id, '_wp_page_template', true );
		if ( $current !== $slug ) {
			update_post_meta( $post_id, '_wp_page_template', $slug );
		}
	}

	/**
	 * Block editor loads template from REST; override when our rules apply (admin has no main query).
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_Post          $post     Post.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_REST_Response
	 */
	public function filter_rest_prepare_singular( $response, $post, $request ) {
		if ( ! $response instanceof WP_REST_Response || ! $post instanceof WP_Post ) {
			return $response;
		}
		if ( 'GET' !== $request->get_method() ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		$slug = $this->get_resolved_template_slug_for_post( $post->ID );
		if ( null !== $slug && '' !== $slug ) {
			$data['template'] = $slug;
		}
		$data['fse_ta'] = $this->get_fse_ta_flags_for_post_id( $post->ID );
		$response->set_data( $data );
		return $response;
	}

	/**
	 * @param string $slug Template slug (no path, typically no .html).
	 * @return bool
	 */
	public function template_exists( $slug ) {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return false;
		}
		$found = get_block_templates(
			array( 'slug__in' => array( $slug ) ),
			'wp_template'
		);
		return ! empty( $found );
	}

	/**
	 * @param string[] $templates Hierarchy.
	 * @param string   $slug      Template slug.
	 * @return string[]
	 */
	private function prepend_slug( $templates, $slug ) {
		if ( ! $this->template_exists( $slug ) ) {
			return $templates;
		}
		$slug      = sanitize_title( $slug );
		$candidate = $slug . '.html';
		if ( ! in_array( $candidate, $templates, true ) ) {
			array_unshift( $templates, $candidate );
		}
		return $templates;
	}

	/**
	 * First matching rule wins (array order). Front-end only: uses main query.
	 *
	 * @param string $context page|single
	 * @return string|null Template slug.
	 */
	private function resolve_for_singular_context( $context ) {
		if ( 'page' === $context && ! is_page() ) {
			return null;
		}
		if ( 'single' === $context && ( ! is_singular() || is_page() ) ) {
			return null;
		}
		$id = (int) get_queried_object_id();
		if ( $id < 1 ) {
			return null;
		}
		return $this->resolve_singular_rules_for_post( $id, $context );
	}

	/**
	 * Whether a template rule matches a singular post.
	 *
	 * @param array<string, mixed> $rule    Rule row (template rules schema).
	 * @param int                  $post_id Post ID.
	 * @param string               $context page|single
	 * @return bool
	 */
	public function singular_rule_matches_post( $rule, $post_id, $context ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		$ptype = get_post_type( $post_id );
		if ( ! $ptype || ! in_array( $ptype, array( 'page', 'post' ), true ) ) {
			return false;
		}
		if ( 'page' === $context && 'page' !== $ptype ) {
			return false;
		}
		if ( 'single' === $context && 'page' === $ptype ) {
			return false;
		}

		$type = isset( $rule['rule_type'] ) ? (string) $rule['rule_type'] : '';
		switch ( $type ) {
			case 'post_type':
				$pt = isset( $rule['post_type'] ) ? (string) $rule['post_type'] : '';
				if ( '' === $pt || ! in_array( $pt, array( 'page', 'post' ), true ) ) {
					return false;
				}
				if ( 'page' === $context && 'page' === $pt && 'page' === $ptype ) {
					return true;
				}
				if ( 'single' === $context && $ptype === $pt && 'page' !== $ptype ) {
					return true;
				}
				return false;

			case 'post_ids':
				$ids = isset( $rule['post_ids'] ) ? $rule['post_ids'] : '';
				foreach ( $this->parse_id_list( $ids ) as $pid ) {
					if ( $pid === $post_id ) {
						return true;
					}
				}
				return false;

			default:
				return false;
		}
	}

	/**
	 * Same rule logic as the front-end, for a known post ID (REST / save_post / CLI).
	 *
	 * @param int    $post_id Post ID.
	 * @param string $context page|single
	 * @return string|null Raw template slug from rules (existence checked separately).
	 */
	private function resolve_singular_rules_for_post( $post_id, $context ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return null;
		}
		$ptype = get_post_type( $post_id );
		if ( ! $ptype || ! in_array( $ptype, array( 'page', 'post' ), true ) ) {
			return null;
		}
		if ( 'page' === $context && 'page' !== $ptype ) {
			return null;
		}
		if ( 'single' === $context && 'page' === $ptype ) {
			return null;
		}

		foreach ( $this->get_rules() as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			$tpl = isset( $rule['template_slug'] ) ? (string) $rule['template_slug'] : '';
			if ( '' === $tpl ) {
				continue;
			}
			if ( $this->singular_rule_matches_post( $rule, $post_id, $context ) ) {
				return $tpl;
			}
		}
		return null;
	}

	/**
	 * @param mixed $raw Comma-separated IDs or line-based list.
	 * @return int[]
	 */
	private function parse_id_list( $raw ) {
		if ( is_array( $raw ) ) {
			$parts = $raw;
		} else {
			$parts = preg_split( '/[\s,]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		}
		$out = array();
		foreach ( $parts as $p ) {
			$n = absint( $p );
			if ( $n > 0 ) {
				$out[] = $n;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param string[] $templates
	 * @return string[]
	 */
	public function filter_page_hierarchy( $templates ) {
		if ( ! is_page() ) {
			return $templates;
		}
		$slug = $this->resolve_for_singular_context( 'page' );
		return $slug ? $this->prepend_slug( $templates, $slug ) : $templates;
	}

	/**
	 * @param string[] $templates
	 * @return string[]
	 */
	public function filter_single_hierarchy( $templates ) {
		if ( ! is_singular( 'post' ) || is_page() ) {
			return $templates;
		}
		$slug = $this->resolve_for_singular_context( 'single' );
		return $slug ? $this->prepend_slug( $templates, $slug ) : $templates;
	}
}
