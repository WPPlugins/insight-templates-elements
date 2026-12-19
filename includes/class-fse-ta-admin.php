<?php
/**
 * Settings UI under Settings → Insight Templates & Elements.
 *
 * @package FSE_Template_Assigner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page for managing rules.
 */
class FSE_TA_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( FSE_TA_FILE ), array( $this, 'plugin_action_links' ) );
		add_action( 'admin_init', array( $this, 'handle_ui_settings_save' ) );
		add_action( 'admin_init', array( $this, 'handle_save' ) );
		add_action( 'admin_init', array( $this, 'handle_copy_template' ), 20 );
		add_action( 'admin_init', array( $this, 'handle_copy_template_part' ), 21 );
		add_action( 'admin_init', array( $this, 'handle_export_template' ), 20 );
		add_action( 'admin_init', array( $this, 'handle_import_template' ), 20 );
		add_action( 'admin_init', array( $this, 'handle_export_template_part' ), 21 );
		add_action( 'admin_init', array( $this, 'handle_import_template_part' ), 21 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}


	/**
	 * Scripts must register on admin_enqueue_scripts; enqueuing during render_page is too late (script never prints).
	 *
	 * Registered via add_options_page() → hook is settings_page_{slug}.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! $this->is_settings_screen( $hook_suffix ) ) {
			return;
		}

		$script_url = plugins_url( 'assets/admin.js', FSE_TA_FILE );
		$script_ver = FSE_TA_VERSION;
		$path       = dirname( FSE_TA_FILE ) . '/assets/admin.js';
		if ( is_readable( $path ) ) {
			$script_ver .= '.' . (string) filemtime( $path );
		}

		$style_url = plugins_url( 'assets/admin.css', FSE_TA_FILE );
		$css_path  = dirname( FSE_TA_FILE ) . '/assets/admin.css';
		$style_ver = FSE_TA_VERSION;
		if ( is_readable( $css_path ) ) {
			$style_ver .= '.' . (string) filemtime( $css_path );
		}
		wp_enqueue_style( 'fse-ta-admin', $style_url, array( 'dashicons' ), $style_ver );

		wp_enqueue_script(
			'fse-ta-admin',
			$script_url,
			array(),
			$script_ver,
			true
		);

		$templates  = $this->get_template_choices();
		$post_types = $this->get_post_type_choices();
		$rules      = get_option( FSE_TA_OPTION, array() );
		if ( ! is_array( $rules ) ) {
			$rules = array();
		}
		$rules = FSE_TA_License::rules_for_settings_ui( $rules );

		// wp_localize_script: associative PHP arrays become JSON objects → no .forEach in JS. Always pass numbered arrays.
		wp_localize_script(
			'fse-ta-admin',
			'fseTaAdmin',
			array(
				'rules'          => array_values( $rules ),
				'tier'           => FSE_TA_License::get_admin_tier_config(),
				'templates'      => array_values(
					array_map(
						function ( $t ) {
							return array(
								'slug'    => $t->slug,
								'title'   => isset( $t->title ) ? (string) $t->title : (string) $t->slug,
								'purpose' => $this->get_template_purpose_label( $t ),
							);
						},
						$templates
					)
				),
				'templateSource' => $this->get_template_source_flag(),
				'postTypes'      => array_values(
					array_map(
						static function ( $obj ) {
							return array(
								'name'  => $obj->name,
								'label' => $obj->label,
							);
						},
						$post_types
					)
				),
				'taxonomies'     => array(),
				'i18n'           => array(
					'addRule'             => __( 'Add rule', 'insight-templates-elements' ),
					'remove'              => __( 'Remove', 'insight-templates-elements' ),
					'duplicate'           => __( 'Duplicate', 'insight-templates-elements' ),
					'enabled'             => __( 'Enabled', 'insight-templates-elements' ),
					'template'            => __( 'Template', 'insight-templates-elements' ),
					'ruleType'            => __( 'Rule type', 'insight-templates-elements' ),
					'postType'            => __( 'Post type', 'insight-templates-elements' ),
					'postIds'             => __( 'Post or page IDs (comma-separated)', 'insight-templates-elements' ),
					'types'               => array(
						'post_type' => __( 'Replace post type (singular)', 'insight-templates-elements' ),
						'post_ids'  => __( 'Specific posts or pages (ID)', 'insight-templates-elements' ),
					),
					'helpOrder'           => __( 'The first matching rule wins. Drag rules to change priority.', 'insight-templates-elements' ),
					'ruleHelpLabel'       => __( 'Rule help', 'insight-templates-elements' ),
					'dragHandle'          => __( 'Drag to reorder', 'insight-templates-elements' ),
					'selectTemplate'      => __( 'Select template…', 'insight-templates-elements' ),
					'noTemplates'         => __( 'No block templates found. Use a block theme (FSE) or add templates under Appearance → Editor.', 'insight-templates-elements' ),
					'templateManual'      => __( 'Template slug (manual)', 'insight-templates-elements' ),
					'templateManualHelp'  => __( 'If the list is empty, enter the file name without .html (e.g. single or page-about).', 'insight-templates-elements' ),
					'purposeHint'         => __( 'The displayed target is derived from the theme or the filename. You can intentionally deviate from this in your rules. If you set a different template for a page, the template you set in this plugin prevails.', 'insight-templates-elements' ),
					'proBadge'            => __( 'Pro', 'insight-templates-elements' ),
					'freeMaxRulesReached' => __( 'You can add unlimited rules for Pages and Posts.', 'insight-templates-elements' ),
					'freePostIdsHelp'     => __( 'Comma-separated page or post IDs.', 'insight-templates-elements' ),
					'freePostTypeHelp'    => __( '“Replace post type” applies to Pages and Posts. Custom post types are available in Pro.', 'insight-templates-elements' ),
					'upgradeToPro'        => __( 'Get Pro', 'insight-templates-elements' ),
				),
			)
		);

	}

	private function is_settings_screen( $hook_suffix ) {
		if ( strpos( (string) $hook_suffix, 'insight-templates-elements' ) !== false ) {
			return true;
		}
		return 'insight-templates-elements' === $this->read_admin_query_arg( 'page' );
	}

	/**
	 * Read a display-only admin query argument. These are not form submissions.
	 *
	 * @param string $key  Query key.
	 * @param string $mode key|title.
	 * @return string
	 */
	private function read_admin_query_arg( $key, $mode = 'key' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin query arg, not a form action.
		if ( ! isset( $_GET[ $key ] ) ) {
			return '';
		}
		if ( 'title' === $mode ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin query arg, not a form action.
			$raw = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			return sanitize_title( is_string( $raw ) ? $raw : '' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only admin query arg, not a form action.
		$raw = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		return sanitize_key( is_string( $raw ) ? $raw : '' );
	}

	/**
	 * @return string api|theme_files|merged|none
	 */
	private function get_template_source_flag() {
		$api_count = 0;
		if ( function_exists( 'get_block_templates' ) ) {
			$from_api = get_block_templates( array(), 'wp_template' );
			if ( is_array( $from_api ) ) {
				foreach ( $from_api as $t ) {
					if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
						++$api_count;
					}
				}
			}
		}
		$files = $this->discover_template_slugs_from_theme_files();
		if ( $api_count > 0 && ! empty( $files ) ) {
			return 'merged';
		}
		if ( $api_count > 0 ) {
			return 'api';
		}
		if ( ! empty( $files ) ) {
			return 'theme_files';
		}
		return 'none';
	}

	public function register_menu() {
		add_options_page(
			__( 'Insight Templates & Elements', 'insight-templates-elements' ),
			__( 'Templates & Elements', 'insight-templates-elements' ),
			'edit_theme_options',
			FSE_TA_Admin_Menu::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Links on the Plugins screen (Settings + purchase page).
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function plugin_action_links( $links ) {
		$settings_url = FSE_TA_Admin_Menu::get_page_url();
		$purchase_url = defined( 'FSE_TA_PURCHASE_URL' ) ? FSE_TA_PURCHASE_URL : 'https://wpinsight.eu/fse-template-assigner-plugin/';

		$extra = array(
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $settings_url ),
				esc_html__( 'Settings', 'insight-templates-elements' )
			),
			sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( $purchase_url ),
				esc_html__( 'Get Pro', 'insight-templates-elements' )
			),
		);

		return array_merge( $extra, $links );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function default_rules() {
		return array();
	}


	/**
	 * Save which settings tabs are visible.
	 */
	public function handle_ui_settings_save() {
		if ( ! isset( $_POST['fse_ta_ui_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_ui_settings_nonce'] ) ), 'fse_ta_ui_settings_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$raw_tabs = array();
		if ( isset( $_POST['fse_ta_ui_tabs'] ) && is_array( $_POST['fse_ta_ui_tabs'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- map_deep() applies sanitize_text_field to every value.
			$raw_tabs = map_deep( wp_unslash( $_POST['fse_ta_ui_tabs'] ), 'sanitize_text_field' );
		}
		$default  = isset( $_POST['fse_ta_ui_default_tab'] ) ? sanitize_key( wp_unslash( $_POST['fse_ta_ui_default_tab'] ) ) : 'license';
		$sanitized = FSE_TA_Admin_Menu::sanitize_ui_settings(
			array(
				'tabs'        => $raw_tabs,
				'default_tab' => $default,
			)
		);
		update_option( FSE_TA_Admin_Menu::UI_OPTION, $sanitized, false );

		add_settings_error(
			'fse_ta',
			'fse_ta_ui_ok',
			__( 'Interface settings saved.', 'insight-templates-elements' ),
			'success'
		);
	}




	public function handle_save() {
		if ( ! isset( $_POST['fse_ta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_nonce'] ) ), 'fse_ta_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$raw = isset( $_POST['fse_ta_rules'] ) ? sanitize_textarea_field( wp_unslash( $_POST['fse_ta_rules'] ) ) : '';
		$decoded = json_decode( is_string( $raw ) ? $raw : '', true );
		if ( ! is_array( $decoded ) ) {
			$decoded = $this->default_rules();
		}

		$sanitized = array();
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$type = isset( $row['rule_type'] ) ? sanitize_key( $row['rule_type'] ) : '';
			$tpl  = isset( $row['template_slug'] ) ? sanitize_title( $row['template_slug'] ) : '';
			$tax  = isset( $row['taxonomy'] ) ? sanitize_key( $row['taxonomy'] ) : '';
			$ex_tax = isset( $row['exclude_taxonomy'] ) ? sanitize_key( $row['exclude_taxonomy'] ) : '';
			$visible = isset( $row['visible_for'] ) ? sanitize_key( $row['visible_for'] ) : '';
			$entry   = array(
				'rule_type'         => $type,
				'template_slug'     => $tpl,
				'enabled'           => ! empty( $row['enabled'] ),
				'post_type'         => isset( $row['post_type'] ) ? sanitize_key( $row['post_type'] ) : '',
				'post_ids'          => isset( $row['post_ids'] ) ? sanitize_text_field( $row['post_ids'] ) : '',
				'term_ids'          => isset( $row['term_ids'] ) ? sanitize_text_field( $row['term_ids'] ) : '',
				'taxonomy'          => $tax,
				'exclude_post_ids'  => isset( $row['exclude_post_ids'] ) ? sanitize_text_field( $row['exclude_post_ids'] ) : '',
				'exclude_taxonomy'  => $ex_tax,
				'exclude_term_ids'  => isset( $row['exclude_term_ids'] ) ? sanitize_text_field( $row['exclude_term_ids'] ) : '',
				'visible_for'       => $visible,
			);
			$sanitized[] = $entry;
		}

		$stored    = get_option( FSE_TA_OPTION, array() );
		$stored    = is_array( $stored ) ? $stored : array();
		$sanitized = FSE_TA_License::sanitize_template_rules_for_save( $sanitized );
		$sanitized = FSE_TA_License::restore_extra_rule_fields( $sanitized, $stored );
		$sanitized = FSE_TA_License::merge_preserved_rules( $sanitized, $stored );

		update_option( FSE_TA_OPTION, $sanitized, false );

		$message = __( 'Settings saved.', 'insight-templates-elements' );

		add_settings_error(
			'fse_ta',
			'fse_ta_saved',
			$message,
			'success'
		);
	}

	/**
	 * Create a user template (copy) from the Copy FSE templates tab.
	 */
	public function handle_copy_template() {
		if ( ! isset( $_POST['fse_ta_copy_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['fse_ta_copy_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_copy_nonce'] ) ), 'fse_ta_copy_template' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$source_slug = isset( $_POST['fse_ta_copy_source'] ) ? sanitize_title( wp_unslash( $_POST['fse_ta_copy_source'] ) ) : '';
		$new_title   = isset( $_POST['fse_ta_copy_name'] ) ? sanitize_text_field( wp_unslash( $_POST['fse_ta_copy_name'] ) ) : '';
		$new_desc    = isset( $_POST['fse_ta_copy_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['fse_ta_copy_description'] ) ) : '';

		$allowed = array();
		foreach ( $this->get_template_choices() as $t ) {
			if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
				$allowed[ $t->slug ] = true;
			}
		}

		$redirect_err  = function ( $code ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'fse_ta_copy_msg' => $code,
					),
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		};

		if ( '' === $source_slug || ! isset( $allowed[ $source_slug ] ) ) {
			$redirect_err( 'not_allowed' );
		}
		if ( '' === trim( $new_title ) ) {
			$redirect_err( 'invalid' );
		}

		$stylesheet = get_stylesheet();
		$template   = get_block_template( $stylesheet . '//' . $source_slug, 'wp_template' );
		if ( ! $template instanceof WP_Block_Template || (string) $template->slug === '' ) {
			$redirect_err( 'load_failed' );
		}
		$content = isset( $template->content ) ? (string) $template->content : '';
		if ( '' === $content ) {
			$redirect_err( 'load_failed' );
		}

		$new_slug = sanitize_title( $new_title );
		if ( '' === $new_slug ) {
			$new_slug = $source_slug . '-copy';
		}

		$existing_slugs = array();
		foreach ( $this->get_template_choices() as $t ) {
			if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
				$existing_slugs[ $t->slug ] = true;
			}
		}
		$base = $new_slug;
		$n    = 2;
		while ( isset( $existing_slugs[ $new_slug ] ) ) {
			$new_slug = $base . '-' . $n;
			++$n;
		}

		if ( ! class_exists( 'WP_REST_Request' ) ) {
			$redirect_err( 'rest_error' );
		}

		$request = new WP_REST_Request( 'POST', '/wp/v2/templates' );
		$request->set_param( 'slug', $new_slug );
		$request->set_param( 'title', $new_title );
		$request->set_param( 'content', $content );
		$request->set_param( 'description', $new_desc );

		$response = rest_do_request( $request );
		if ( is_wp_error( $response ) ) {
			$redirect_err( 'rest_error' );
		}
		$status = 200;
		if ( is_object( $response ) && method_exists( $response, 'get_status' ) ) {
			$status = (int) $response->get_status();
		}
		if ( $status < 200 || $status >= 300 ) {
			$redirect_err( 'rest_error' );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'fse_ta_copy_msg' => 'ok',
					'fse_ta_new_slug' => $new_slug,
				),
				FSE_TA_Admin_Menu::get_page_url( 'copy' )
			)
		);
		exit;
	}

	public function handle_copy_template_part() {
		if ( ! isset( $_POST['fse_ta_hf_copy_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['fse_ta_hf_copy_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_hf_copy_nonce'] ) ), 'fse_ta_hf_copy_part' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$source_slug = isset( $_POST['fse_ta_hf_copy_source'] ) ? sanitize_title( wp_unslash( $_POST['fse_ta_hf_copy_source'] ) ) : '';
		$new_title   = isset( $_POST['fse_ta_hf_copy_name'] ) ? sanitize_text_field( wp_unslash( $_POST['fse_ta_hf_copy_name'] ) ) : '';

		$allowed = array();
		foreach ( $this->get_template_part_choices() as $t ) {
			if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
				$allowed[ $t->slug ] = true;
			}
		}

		$redirect_err  = function ( $code ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'fse_ta_hf_copy_msg' => $code,
					),
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		};

		if ( '' === $source_slug || ! isset( $allowed[ $source_slug ] ) ) {
			$redirect_err( 'not_allowed' );
		}
		if ( '' === trim( $new_title ) ) {
			$redirect_err( 'invalid' );
		}

		$stylesheet = get_stylesheet();
		$template   = get_block_template( $stylesheet . '//' . $source_slug, 'wp_template_part' );
		if ( ! $template instanceof WP_Block_Template || (string) $template->slug === '' ) {
			$redirect_err( 'load_failed' );
		}
		$content = isset( $template->content ) ? (string) $template->content : '';
		if ( '' === $content ) {
			$redirect_err( 'load_failed' );
		}

		$new_slug = sanitize_title( $new_title );
		if ( '' === $new_slug ) {
			$new_slug = $source_slug . '-copy';
		}

		$existing_slugs = array();
		foreach ( $this->get_template_part_choices() as $t ) {
			if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
				$existing_slugs[ $t->slug ] = true;
			}
		}
		$base = $new_slug;
		$n    = 2;
		while ( isset( $existing_slugs[ $new_slug ] ) ) {
			$new_slug = $base . '-' . $n;
			++$n;
		}

		$area = $this->infer_template_part_area( $template, $source_slug );

		if ( ! class_exists( 'WP_REST_Request' ) ) {
			$redirect_err( 'rest_error' );
		}

		$request = new WP_REST_Request( 'POST', '/wp/v2/template-parts' );
		$request->set_param( 'slug', $new_slug );
		$request->set_param( 'title', $new_title );
		$request->set_param( 'content', $content );
		$request->set_param( 'area', $area );

		$response = rest_do_request( $request );
		if ( is_wp_error( $response ) ) {
			$redirect_err( 'rest_error' );
		}
		$status = 200;
		if ( is_object( $response ) && method_exists( $response, 'get_status' ) ) {
			$status = (int) $response->get_status();
		}
		if ( $status < 200 || $status >= 300 ) {
			$redirect_err( 'rest_error' );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'fse_ta_hf_copy_msg' => 'ok',
					'fse_ta_hf_new_slug' => $new_slug,
				),
				FSE_TA_Admin_Menu::get_page_url( 'copy' )
			)
		);
		exit;
	}

	/**
	 * Export a block template as JSON (Copy FSE templates tab).
	 */
	public function handle_export_template() {
		if ( ! isset( $_POST['fse_ta_export_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['fse_ta_copy_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_copy_nonce'] ) ), 'fse_ta_copy_template' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$source_slug = isset( $_POST['fse_ta_copy_source'] ) ? sanitize_title( wp_unslash( $_POST['fse_ta_copy_source'] ) ) : '';
		$allowed     = array();
		foreach ( $this->get_template_choices() as $t ) {
			if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
				$allowed[ $t->slug ] = true;
			}
		}
		if ( '' === $source_slug || ! isset( $allowed[ $source_slug ] ) ) {
			wp_safe_redirect(
				add_query_arg(
					'fse_ta_copy_msg',
					'not_allowed',
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		}

		$stylesheet = get_stylesheet();
		$template   = get_block_template( $stylesheet . '//' . $source_slug, 'wp_template' );
		if ( ! $template instanceof WP_Block_Template || (string) $template->slug === '' ) {
			wp_safe_redirect(
				add_query_arg(
					'fse_ta_copy_msg',
					'load_failed',
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		}
		$content = isset( $template->content ) ? (string) $template->content : '';
		if ( '' === $content ) {
			wp_safe_redirect(
				add_query_arg(
					'fse_ta_copy_msg',
					'load_failed',
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		}

		$title = isset( $template->title ) ? (string) $template->title : $source_slug;
		$desc  = isset( $template->description ) ? (string) $template->description : '';
		$this->send_block_template_export_download(
			'wp_template',
			array(
				'slug'        => $source_slug,
				'title'       => $title,
				'description' => $desc,
				'content'     => $content,
			)
		);
	}

	/**
	 * Import a block template from JSON (Copy FSE templates tab).
	 */
	public function handle_import_template() {
		if ( ! isset( $_POST['fse_ta_import_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['fse_ta_import_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_import_nonce'] ) ), 'fse_ta_import_template' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$redirect = function ( $code, $slug = '' ) {
			$args = array( 'fse_ta_copy_msg' => $code );
			if ( '' !== $slug ) {
				$args['fse_ta_new_slug'] = $slug;
			}
			wp_safe_redirect( add_query_arg( $args, FSE_TA_Admin_Menu::get_page_url( 'copy' ) ) );
			exit;
		};

		$item = $this->parse_block_template_import_file( 'wp_template' );
		if ( is_wp_error( $item ) ) {
			$redirect( $item->get_error_code() );
		}

		$created = $this->create_imported_block_template( 'wp_template', $item );
		if ( is_wp_error( $created ) ) {
			$redirect( $created->get_error_code() );
		}
		$redirect( 'imported', (string) $created );
	}

	/**
	 * Export a template part as JSON (Copy FSE templates tab).
	 */
	public function handle_export_template_part() {
		if ( ! isset( $_POST['fse_ta_hf_export_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['fse_ta_hf_copy_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_hf_copy_nonce'] ) ), 'fse_ta_hf_copy_part' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$source_slug = isset( $_POST['fse_ta_hf_copy_source'] ) ? sanitize_title( wp_unslash( $_POST['fse_ta_hf_copy_source'] ) ) : '';
		$allowed     = array();
		foreach ( $this->get_template_part_choices() as $t ) {
			if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
				$allowed[ $t->slug ] = true;
			}
		}
		if ( '' === $source_slug || ! isset( $allowed[ $source_slug ] ) ) {
			wp_safe_redirect(
				add_query_arg(
					'fse_ta_hf_copy_msg',
					'not_allowed',
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		}

		$stylesheet = get_stylesheet();
		$template   = get_block_template( $stylesheet . '//' . $source_slug, 'wp_template_part' );
		if ( ! $template instanceof WP_Block_Template || (string) $template->slug === '' ) {
			wp_safe_redirect(
				add_query_arg(
					'fse_ta_hf_copy_msg',
					'load_failed',
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		}
		$content = isset( $template->content ) ? (string) $template->content : '';
		if ( '' === $content ) {
			wp_safe_redirect(
				add_query_arg(
					'fse_ta_hf_copy_msg',
					'load_failed',
					FSE_TA_Admin_Menu::get_page_url( 'copy' )
				)
			);
			exit;
		}

		$title = isset( $template->title ) ? (string) $template->title : $source_slug;
		$area  = $this->infer_template_part_area( $template, $source_slug );
		$this->send_block_template_export_download(
			'wp_template_part',
			array(
				'slug'    => $source_slug,
				'title'   => $title,
				'content' => $content,
				'area'    => $area,
			)
		);
	}

	/**
	 * Import a template part from JSON (Copy FSE templates tab).
	 */
	public function handle_import_template_part() {
		if ( ! isset( $_POST['fse_ta_hf_import_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['fse_ta_hf_import_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['fse_ta_hf_import_nonce'] ) ), 'fse_ta_hf_import_part' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$redirect = function ( $code, $slug = '' ) {
			$args = array( 'fse_ta_hf_copy_msg' => $code );
			if ( '' !== $slug ) {
				$args['fse_ta_hf_new_slug'] = $slug;
			}
			wp_safe_redirect( add_query_arg( $args, FSE_TA_Admin_Menu::get_page_url( 'copy' ) ) );
			exit;
		};

		$item = $this->parse_block_template_import_file( 'wp_template_part' );
		if ( is_wp_error( $item ) ) {
			$redirect( $item->get_error_code() );
		}

		$created = $this->create_imported_block_template( 'wp_template_part', $item );
		if ( is_wp_error( $created ) ) {
			$redirect( $created->get_error_code() );
		}
		$redirect( 'imported', (string) $created );
	}

	/**
	 * Stream a template / template-part JSON download (exits).
	 *
	 * @param string               $type wp_template|wp_template_part.
	 * @param array<string, mixed> $item Export item.
	 */
	private function send_block_template_export_download( $type, $item ) {
		$payload = array(
			'format'         => 'fse-ta-template',
			'version'        => 1,
			'type'           => $type,
			'exported_at'    => gmdate( 'c' ),
			'plugin_version' => defined( 'FSE_TA_VERSION' ) ? (string) FSE_TA_VERSION : '',
			'item'           => $item,
		);
		$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $json ) || '' === $json ) {
			wp_die( esc_html__( 'Could not build export file.', 'insight-templates-elements' ) );
		}
		$slug     = isset( $item['slug'] ) ? sanitize_title( (string) $item['slug'] ) : 'template';
		$prefix   = ( 'wp_template_part' === $type ) ? 'fse-ta-template-part' : 'fse-ta-template';
		$filename = $prefix . '-' . ( '' !== $slug ? $slug : 'export' ) . '-' . gmdate( 'Y-m-d' ) . '.json';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . (string) strlen( $json ) );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download body.
		exit;
	}

	/**
	 * Parse uploaded template JSON for the given type.
	 *
	 * @param string $expected_type wp_template|wp_template_part.
	 * @return array<string, mixed>|WP_Error
	 */
	private function parse_block_template_import_file( $expected_type ) {
		$is_part      = ( 'wp_template_part' === $expected_type );
		$file_key     = $is_part ? 'fse_ta_hf_import_file' : 'fse_ta_import_file';
		$nonce_key    = $is_part ? 'fse_ta_hf_import_nonce' : 'fse_ta_import_nonce';
		$nonce_action = $is_part ? 'fse_ta_hf_import_part' : 'fse_ta_import_template';
		if ( ! isset( $_POST[ $nonce_key ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_key ] ) ), $nonce_action ) ) {
			return new WP_Error( 'import_fail', 'Bad nonce' );
		}
		if ( empty( $_FILES[ $file_key ]['tmp_name'] ) ) {
			return new WP_Error( 'import_nofile', 'No file' );
		}
		$file = $_FILES[ $file_key ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $file['error'] ) ) {
			return new WP_Error( 'import_fail', 'Upload error' );
		}
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$raw  = ( '' !== $tmp && is_readable( $tmp ) ) ? file_get_contents( $tmp ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = ( is_string( $raw ) && '' !== $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'import_invalid', 'Invalid JSON' );
		}
		if ( isset( $data['format'] ) && 'fse-ta-template' !== (string) $data['format'] ) {
			return new WP_Error( 'import_invalid', 'Wrong format' );
		}
		if ( isset( $data['type'] ) && $expected_type !== (string) $data['type'] ) {
			return new WP_Error( 'import_invalid', 'Wrong type' );
		}
		$item = null;
		if ( isset( $data['item'] ) && is_array( $data['item'] ) ) {
			$item = $data['item'];
		} elseif ( isset( $data['templates'][0] ) && is_array( $data['templates'][0] ) ) {
			$item = $data['templates'][0];
		}
		if ( ! is_array( $item ) ) {
			return new WP_Error( 'import_invalid', 'Missing item' );
		}
		$content = isset( $item['content'] ) ? (string) $item['content'] : '';
		if ( '' === $content ) {
			return new WP_Error( 'import_invalid', 'Empty content' );
		}
		return $item;
	}

	/**
	 * Create a custom template/part from an import payload. Never overwrites existing.
	 *
	 * @param string               $type wp_template|wp_template_part.
	 * @param array<string, mixed> $item Import item.
	 * @return string|WP_Error New slug or error.
	 */
	private function create_imported_block_template( $type, $item ) {
		$title = isset( $item['title'] ) ? sanitize_text_field( (string) $item['title'] ) : '';
		$slug  = isset( $item['slug'] ) ? sanitize_title( (string) $item['slug'] ) : '';
		if ( '' === $title ) {
			$title = '' !== $slug ? $slug : __( 'Imported template', 'insight-templates-elements' );
		}
		if ( '' === $slug ) {
			$slug = sanitize_title( $title );
		}
		if ( '' === $slug ) {
			$slug = 'imported-template';
		}

		$existing_slugs  = array();
		$existing_titles = array();
		$choices         = ( 'wp_template_part' === $type ) ? $this->get_template_part_choices() : $this->get_template_choices();
		foreach ( $choices as $t ) {
			if ( ! $t instanceof WP_Block_Template || $t->slug === '' ) {
				continue;
			}
			$existing_slugs[ $t->slug ] = true;
			$t_title = isset( $t->title ) ? trim( (string) $t->title ) : '';
			if ( '' !== $t_title ) {
				$existing_titles[ strtolower( $t_title ) ] = true;
			}
		}

		if ( isset( $existing_slugs[ $slug ] ) || isset( $existing_titles[ strtolower( $title ) ] ) ) {
			$title = $this->append_copy_suffix( $title, $existing_titles );
			$slug  = sanitize_title( $title );
			if ( '' === $slug ) {
				$slug = 'imported-copy';
			}
		}

		$base = $slug;
		$n    = 2;
		while ( isset( $existing_slugs[ $slug ] ) ) {
			$slug = $base . '-' . $n;
			++$n;
		}

		$content = isset( $item['content'] ) ? (string) $item['content'] : '';
		$desc    = isset( $item['description'] ) ? sanitize_textarea_field( (string) $item['description'] ) : '';
		$area    = '';
		if ( 'wp_template_part' === $type ) {
			$area = isset( $item['area'] ) ? sanitize_key( (string) $item['area'] ) : '';
			if ( ! in_array( $area, array( 'header', 'footer', 'sidebar', 'uncategorized' ), true ) ) {
				$area = 'uncategorized';
			}
		}

		if ( ! class_exists( 'WP_REST_Request' ) ) {
			return new WP_Error( 'rest_error', 'REST unavailable' );
		}

		$path    = ( 'wp_template_part' === $type ) ? '/wp/v2/template-parts' : '/wp/v2/templates';
		$request = new WP_REST_Request( 'POST', $path );
		$request->set_param( 'slug', $slug );
		$request->set_param( 'title', $title );
		$request->set_param( 'content', $content );
		if ( 'wp_template' === $type ) {
			$request->set_param( 'description', $desc );
		} else {
			$request->set_param( 'area', $area );
		}

		$response = rest_do_request( $request );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'rest_error', 'REST error' );
		}
		$status = 200;
		if ( is_object( $response ) && method_exists( $response, 'get_status' ) ) {
			$status = (int) $response->get_status();
		}
		if ( $status < 200 || $status >= 300 ) {
			return new WP_Error( 'rest_error', 'REST status' );
		}
		return $slug;
	}

	/**
	 * Append " COPY" (or " COPY N") so the title is unique among existing titles.
	 *
	 * @param string             $title           Base title.
	 * @param array<string,bool> $existing_titles Lowercased titles map.
	 * @return string
	 */
	private function append_copy_suffix( $title, $existing_titles ) {
		$base = trim( (string) $title );
		if ( '' === $base ) {
			$base = __( 'Imported', 'insight-templates-elements' );
		}
		$candidate = $base . ' COPY';
		if ( ! isset( $existing_titles[ strtolower( $candidate ) ] ) ) {
			return $candidate;
		}
		$n = 2;
		while ( isset( $existing_titles[ strtolower( $base . ' COPY ' . $n ) ] ) ) {
			++$n;
		}
		return $base . ' COPY ' . $n;
	}

	/**
	 * English file picker (browser-native labels follow OS language; this keeps UI English).
	 *
	 * @param string               $name Input name.
	 * @param string               $id   Input id.
	 * @param array<string, mixed> $args Optional: required, disabled.
	 */
	private function render_english_file_input( $name, $id, $args = array() ) {
		$required = ! empty( $args['required'] );
		$disabled = ! empty( $args['disabled'] );
		$empty    = __( 'No file chosen', 'insight-templates-elements' );
		$choose   = __( 'Choose file', 'insight-templates-elements' );
		?>
		<div class="fse-ta-file-picker">
			<input
				type="file"
				class="fse-ta-file-picker__input"
				name="<?php echo esc_attr( $name ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				accept="application/json,.json"
				<?php echo $required ? 'required' : ''; ?>
				<?php disabled( $disabled ); ?>
			/>
			<button type="button" class="button fse-ta-file-picker__btn" <?php disabled( $disabled ); ?>>
				<?php echo esc_html( $choose ); ?>
			</button>
			<span class="fse-ta-file-picker__name" data-empty="<?php echo esc_attr( $empty ); ?>"><?php echo esc_html( $empty ); ?></span>
		</div>
		<?php
	}

	/**
	 * Label for template dropdown (matches assets/admin.js templateOptionLabel).
	 *
	 * @param WP_Block_Template $t Template.
	 * @return string
	 */
	private function get_template_dropdown_label( $t ) {
		if ( ! $t instanceof WP_Block_Template ) {
			return '';
		}
		$title = isset( $t->title ) ? (string) $t->title : (string) $t->slug;
		$note  = $this->get_template_purpose_label( $t );
		if ( '' === $note && $t->slug !== '' ) {
			$note = '(' . $t->slug . ')';
		}
		return '' !== $note ? $title . ' — ' . $note : $title;
	}

	/**
	 * Block templates from Core API, merged with theme `templates/*.html` when needed.
	 *
	 * @return array<int, WP_Block_Template>
	 */
	private function get_template_choices() {
		$out    = array();
		$by_slug = array();

		if ( function_exists( 'get_block_templates' ) ) {
			$from_api = get_block_templates( array(), 'wp_template' );
			if ( is_array( $from_api ) ) {
				foreach ( $from_api as $t ) {
					if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
						$by_slug[ $t->slug ] = $t;
					}
				}
			}
		}

		foreach ( $this->discover_template_slugs_from_theme_files() as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				continue;
			}
			$fake            = new WP_Block_Template();
			$fake->slug      = $slug;
			$fake->title     = $slug;
			$fake->source    = 'theme';
			$fake->theme     = get_stylesheet();
			$by_slug[ $slug ] = $fake;
		}

		foreach ( $by_slug as $t ) {
			$out[] = $t;
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strnatcasecmp( $a->slug, $b->slug );
			}
		);

		/**
		 * Filter the block template list for the admin dropdown (e.g. extra sources).
		 *
		 * @param array<int, WP_Block_Template> $out Templates.
		 */
		return apply_filters( 'fse_ta_template_choices', $out );
	}

	/**
	 * Template parts for admin dropdowns (API + theme `parts/*.html`).
	 *
	 * @return array<int, WP_Block_Template>
	 */
	private function get_template_part_choices() {
		$out     = array();
		$by_slug = array();

		if ( function_exists( 'get_block_templates' ) ) {
			$from_api = get_block_templates( array(), 'wp_template_part' );
			if ( is_array( $from_api ) ) {
				foreach ( $from_api as $t ) {
					if ( $t instanceof WP_Block_Template && $t->slug !== '' ) {
						$by_slug[ $t->slug ] = $t;
					}
				}
			}
		}

		foreach ( $this->discover_template_part_slugs_from_theme_files() as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				continue;
			}
			$fake            = new WP_Block_Template();
			$fake->slug      = $slug;
			$fake->title     = $slug;
			$fake->source    = 'theme';
			$fake->theme     = get_stylesheet();
			$by_slug[ $slug ] = $fake;
		}

		foreach ( $by_slug as $t ) {
			$out[] = $t;
		}

		usort(
			$out,
			static function ( $a, $b ) {
				return strnatcasecmp( $a->slug, $b->slug );
			}
		);

		/**
		 * Filter the template part list for the admin dropdown.
		 *
		 * @param array<int, WP_Block_Template> $out Template parts.
		 */
		return apply_filters( 'fse_ta_template_part_choices', $out );
	}

	/**
	 * Slugs from child/parent theme `parts/*.html`.
	 *
	 * @return string[]
	 */
	private function discover_template_part_slugs_from_theme_files() {
		$dirs = array();
		$child  = get_stylesheet_directory() . '/parts';
		$parent = get_template_directory() . '/parts';
		if ( is_dir( $child ) ) {
			$dirs[] = $child;
		}
		if ( is_dir( $parent ) && $parent !== $child ) {
			$dirs[] = $parent;
		}

		$slugs = array();
		foreach ( $dirs as $dir ) {
			$files = glob( $dir . '/*.html' );
			if ( ! is_array( $files ) ) {
				continue;
			}
			foreach ( $files as $file ) {
				$base = basename( $file, '.html' );
				if ( $base !== '' ) {
					$slugs[ $base ] = true;
				}
			}
		}
		$keys = array_keys( $slugs );
		sort( $keys, SORT_NATURAL | SORT_FLAG_CASE );
		return $keys;
	}

	/**
	 * Area label for template part (header / footer / generic).
	 *
	 * @param WP_Block_Template $t Template part.
	 * @return string
	 */
	private function get_template_part_area_label( $t ) {
		if ( ! $t instanceof WP_Block_Template ) {
			return '';
		}
		if ( isset( $t->area ) && is_string( $t->area ) && $t->area !== '' ) {
			return (string) $t->area;
		}
		$slug = strtolower( (string) $t->slug );
		if ( false !== strpos( $slug, 'footer' ) ) {
			return 'footer';
		}
		if ( false !== strpos( $slug, 'header' ) ) {
			return 'header';
		}
		return '';
	}

	/**
	 * REST `area` when creating a copied template part.
	 *
	 * @param WP_Block_Template $template Source part.
	 * @param string            $source_slug Source slug.
	 * @return string
	 */
	private function infer_template_part_area( $template, $source_slug ) {
		if ( $template instanceof WP_Block_Template && isset( $template->area ) && is_string( $template->area ) && $template->area !== '' ) {
			return (string) $template->area;
		}
		$s = strtolower( (string) $source_slug );
		if ( false !== strpos( $s, 'footer' ) ) {
			return 'footer';
		}
		if ( false !== strpos( $s, 'header' ) ) {
			return 'header';
		}
		return 'uncategorized';
	}

	/**
	 * Short hint for which screen a template is intended for (core data + slug heuristics).
	 *
	 * @param WP_Block_Template $t Template object.
	 * @return string
	 */
	private function get_template_purpose_label( $t ) {
		if ( ! $t instanceof WP_Block_Template ) {
			return '';
		}
		$slug = isset( $t->slug ) ? (string) $t->slug : '';
		if ( $slug === '' ) {
			return '';
		}

		if ( ! empty( $t->post_types ) && is_array( $t->post_types ) ) {
			$labels = array();
			foreach ( $t->post_types as $pt ) {
				$pt = sanitize_key( $pt );
				if ( $pt === '' ) {
					continue;
				}
				$obj = get_post_type_object( $pt );
				$labels[] = $obj ? $obj->labels->singular_name : $pt;
			}
			$labels = array_unique( array_filter( $labels ) );
			if ( ! empty( $labels ) ) {
				$out = sprintf(
					/* translators: %s: list of post type labels */
					__( 'Intended for: %s', 'insight-templates-elements' ),
					implode( ', ', $labels )
				);
				return (string) apply_filters( 'fse_ta_template_purpose_label', $out, $t );
			}
		}

		if ( ! empty( $t->description ) && is_string( $t->description ) ) {
			$desc = trim( wp_strip_all_tags( $t->description ) );
			if ( $desc !== '' ) {
				if ( strlen( $desc ) > 180 ) {
					$desc = substr( $desc, 0, 177 ) . '…';
				}
				return (string) apply_filters( 'fse_ta_template_purpose_label', $desc, $t );
			}
		}

		$inferred = $this->infer_template_purpose_from_slug( $slug );
		return (string) apply_filters( 'fse_ta_template_purpose_label', $inferred, $t );
	}

	/**
	 * Heuristics from common WordPress / WooCommerce template file names.
	 *
	 * @param string $slug Template slug without .html.
	 * @return string
	 */
	private function infer_template_purpose_from_slug( $slug ) {
		$slug = (string) $slug;

		static $map;
		if ( null === $map ) {
			$map = array(
				'404'                    => __( 'Not found (404)', 'insight-templates-elements' ),
				'search'                 => __( 'Search results', 'insight-templates-elements' ),
				'front-page'             => __( 'Front page', 'insight-templates-elements' ),
				'home'                   => __( 'Blog posts index', 'insight-templates-elements' ),
				'index'                  => __( 'Fallback (all views)', 'insight-templates-elements' ),
				'singular'               => __( 'Singular (fallback)', 'insight-templates-elements' ),
				'single'                 => __( 'Single post / CPT (general)', 'insight-templates-elements' ),
				'page'                   => __( 'Static pages', 'insight-templates-elements' ),
				'attachment'             => __( 'Media attachment', 'insight-templates-elements' ),
				'archive'                => __( 'Archives (general)', 'insight-templates-elements' ),
				'author'                 => __( 'Author archive', 'insight-templates-elements' ),
				'date'                   => __( 'Date archive', 'insight-templates-elements' ),
				'category'               => __( 'Category archive', 'insight-templates-elements' ),
				'tag'                    => __( 'Tag archive', 'insight-templates-elements' ),
				'privacy-policy'         => __( 'Privacy policy page', 'insight-templates-elements' ),
				'archive-product'        => __( 'WooCommerce: shop / product archive', 'insight-templates-elements' ),
				'single-product'         => __( 'WooCommerce: single product', 'insight-templates-elements' ),
				'product-search-results' => __( 'WooCommerce: product search results', 'insight-templates-elements' ),
				'order-confirmation'     => __( 'WooCommerce: order confirmation', 'insight-templates-elements' ),
				'cart'                   => __( 'WooCommerce: cart', 'insight-templates-elements' ),
				'checkout'               => __( 'WooCommerce: checkout', 'insight-templates-elements' ),
				'thank-you'              => __( 'WooCommerce: thank you (checkout)', 'insight-templates-elements' ),
			);
		}

		if ( isset( $map[ $slug ] ) ) {
			return $map[ $slug ];
		}

		if ( preg_match( '/^taxonomy-([a-z0-9_-]+)-/i', $slug, $m ) ) {
			$tax = sanitize_key( $m[1] );
			$tx  = get_taxonomy( $tax );
			$lbl = $tx ? $tx->labels->singular_name : $tax;
			return sprintf(
				/* translators: %s: taxonomy name */
				__( 'Archive (specific term in %s)', 'insight-templates-elements' ),
				$lbl
			);
		}

		if ( preg_match( '/^taxonomy-([a-z0-9_-]+)$/i', $slug, $m ) ) {
			$tax = sanitize_key( $m[1] );
			$tx  = get_taxonomy( $tax );
			$lbl = $tx ? $tx->labels->name : $tax;
			return sprintf(
				/* translators: %s: taxonomy name */
				__( 'Taxonomy archive: %s', 'insight-templates-elements' ),
				$lbl
			);
		}

		if ( preg_match( '/^single-([a-z0-9_-]+)-([a-z0-9_-]+)$/i', $slug, $m ) ) {
			$pt = sanitize_key( $m[1] );
			$obj = get_post_type_object( $pt );
			$pn  = $obj ? $obj->labels->singular_name : $pt;
			return sprintf(
				/* translators: 1: post type, 2: post slug fragment */
				__( 'Singular: %1$s with slug “%2$s”', 'insight-templates-elements' ),
				$pn,
				$m[2]
			);
		}

		if ( preg_match( '/^single-([a-z0-9_-]+)$/i', $slug, $m ) ) {
			$pt = sanitize_key( $m[1] );
			$obj = get_post_type_object( $pt );
			if ( $obj ) {
				return sprintf(
					/* translators: %s: post type singular label */
					__( 'Singular: %s', 'insight-templates-elements' ),
					$obj->labels->name
				);
			}
		}

		if ( preg_match( '/^page-([a-z0-9_-]+)$/i', $slug, $m ) ) {
			return sprintf(
				/* translators: %s: page slug */
				__( 'Static page (slug: %s)', 'insight-templates-elements' ),
				$m[1]
			);
		}

		if ( preg_match( '/^author-([a-z0-9_-]+)$/i', $slug, $m ) ) {
			return sprintf(
				/* translators: %s: author nicename */
				__( 'Author archive (author: %s)', 'insight-templates-elements' ),
				$m[1]
			);
		}

		if ( preg_match( '/^(category|tag)-([a-z0-9_-]+)$/i', $slug, $m ) ) {
			return sprintf(
				/* translators: 1: taxonomy, 2: term slug */
				__( '%1$s archive / term slug %2$s', 'insight-templates-elements' ),
				$m[1],
				$m[2]
			);
		}

		return __( 'See theme or Site Editor (non-standard slug)', 'insight-templates-elements' );
	}

	/**
	 * Slugs from child/parent theme `templates/*.html` (block themes).
	 *
	 * @return string[]
	 */
	private function discover_template_slugs_from_theme_files() {
		$dirs = array();
		$child  = get_stylesheet_directory() . '/templates';
		$parent = get_template_directory() . '/templates';
		if ( is_dir( $child ) ) {
			$dirs[] = $child;
		}
		if ( is_dir( $parent ) && $parent !== $child ) {
			$dirs[] = $parent;
		}

		/**
		 * Extra directories containing `*.html` (e.g. custom theme layout or symlink).
		 *
		 * @param string[] $dirs Absolute paden naar mappen.
		 */
		$extra = apply_filters( 'fse_ta_extra_template_html_dirs', array() );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $dir ) {
				$dir = is_string( $dir ) ? wp_normalize_path( $dir ) : '';
				if ( '' === $dir ) {
					continue;
				}
				$dir = untrailingslashit( $dir );
				if ( is_dir( $dir ) && ! in_array( $dir, $dirs, true ) ) {
					$dirs[] = $dir;
				}
			}
		}

		$slugs = array();
		foreach ( $dirs as $dir ) {
			$files = glob( $dir . '/*.html' );
			if ( ! is_array( $files ) ) {
				continue;
			}
			foreach ( $files as $file ) {
				$base = basename( $file, '.html' );
				if ( $base !== '' ) {
					$slugs[ $base ] = true;
				}
			}
		}
		$keys = array_keys( $slugs );
		sort( $keys, SORT_NATURAL | SORT_FLAG_CASE );
		return $keys;
	}

	/**
	 * Free: Pages and Posts only.
	 *
	 * @return array<string, WP_Post_Type>
	 */
	private function get_post_type_choices() {
		$out = array();
		foreach ( array( 'page', 'post' ) as $name ) {
			$obj = get_post_type_object( $name );
			if ( $obj instanceof WP_Post_Type ) {
				$out[ $name ] = $obj;
			}
		}
		return $out;
	}

	/**
	 * Read the first readable file from the plugin root (handles different casings).
	 *
	 * @param string[] $filenames Basenames to try in order.
	 * @return string Raw contents or empty string.
	 */
	private function read_plugin_text_file( $filenames ) {
		$dir = plugin_dir_path( FSE_TA_FILE );
		foreach ( $filenames as $name ) {
			$name = (string) $name;
			if ( $name === '' || strpbrk( $name, "/\\" ) !== false ) {
				continue;
			}
			$path = $dir . $name;
			if ( is_readable( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
				$raw = file_get_contents( $path );
				return is_string( $raw ) ? $raw : '';
			}
		}
		return '';
	}

	/**
	 * Readme body for the About dialog (no plugin header or changelog).
	 *
	 * @return string
	 */
	private function get_readme_about_text() {
		$readme = $this->read_plugin_text_file(
			array(
				'readme.txt',
				'README.txt',
				'README.TXT',
			)
		);
		if ( '' === $readme ) {
			return __( '(readme.txt was not found in the plugin folder.)', 'insight-templates-elements' );
		}

		// Drop WordPress plugin header block (Plugin Name through Text Domain).
		$readme = preg_replace( '/^Plugin Name:.*?(?:\r?\n\r?\n)/s', '', $readme, 1 );

		// Changelog stays in readme.txt but is not shown in About.
		if ( preg_match( '/\r?\n\s*CHANGELOG\s*(?:\r?\n|\z)/i', $readme, $matches, PREG_OFFSET_CAPTURE ) ) {
			$readme = substr( $readme, 0, $matches[0][1] );
		}

		return rtrim( $readme );
	}

	/**
	 * Guide tab: overview of Free features.
	 *
	 * @param string $purchase_url Pro purchase page URL.
	 * @param string $support_url  Support URL.
	 * @return void
	 */
	private function render_guide_tab( $purchase_url, $support_url ) {
		$url_rules = FSE_TA_Admin_Menu::get_page_url( 'rules' );
		$url_copy  = FSE_TA_Admin_Menu::get_page_url( 'copy' );
		?>
		<div class="fse-ta-guide" style="max-width:920px;margin-top:12px;">
			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Getting started', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0;">
					<?php esc_html_e( 'Works with block themes (FSE). Only templates that exist in your theme or the Site Editor can be selected.', 'insight-templates-elements' ); ?>
				</p>
				<p class="description" style="margin:8px 0 0;">
					<?php esc_html_e( 'Assign FSE templates to standard Pages and Posts by post type or by specific IDs. Unlimited rules — no license key required.', 'insight-templates-elements' ); ?>
				</p>
				<p class="description" style="margin:8px 0 0;">
					<?php esc_html_e( 'After you save a rule, matching posts and pages use the assigned template on the front end. The block editor shows a notice when a plugin rule applies.', 'insight-templates-elements' ); ?>
				</p>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Plugin settings', 'insight-templates-elements' ); ?></h2>
				<ol style="margin:0 0 0 18px;list-style:decimal;">
					<li><?php esc_html_e( 'Install and activate the plugin in WordPress.', 'insight-templates-elements' ); ?></li>
					<li><?php echo wp_kses_post( __( 'Go to <strong>Settings → Templates & Elements</strong>.', 'insight-templates-elements' ) ); ?></li>
					<li><?php esc_html_e( 'Use the Guide tab for an overview, then open FSE template rules to create your first rule.', 'insight-templates-elements' ); ?></li>
				</ol>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Setting an FSE template rule', 'insight-templates-elements' ); ?></h2>
				<ol style="margin:0 0 0 18px;list-style:decimal;">
					<li>
						<?php
						echo wp_kses_post(
							sprintf(
								/* translators: %s: link to rules tab */
								__( 'Open the tab <a href="%s">FSE template rules</a>.', 'insight-templates-elements' ),
								esc_url( $url_rules )
							)
						);
						?>
					</li>
					<li><?php esc_html_e( 'Create a rule and choose a template.', 'insight-templates-elements' ); ?></li>
					<li><?php esc_html_e( 'Rule type: Specific posts or pages (by ID), or Replace post type (Pages or Posts).', 'insight-templates-elements' ); ?></li>
					<li><?php esc_html_e( 'You can delete any rule or duplicate it to start from an existing configuration.', 'insight-templates-elements' ); ?></li>
					<li><?php esc_html_e( 'Click Save.', 'insight-templates-elements' ); ?></li>
				</ol>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'What happens when you save rules', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0;">
					<?php esc_html_e( 'After Save, matching views use the assigned template on the front end. When rules conflict, the top rule (highest priority) wins.', 'insight-templates-elements' ); ?>
				</p>
				<p class="description" style="margin:8px 0 0;">
					<?php esc_html_e( 'When you open a matching post in the editor, you will see a notice that a plugin rule applies.', 'insight-templates-elements' ); ?>
				</p>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'FSE template rules', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0 0 8px;">
					<?php esc_html_e( 'Assign a block template by condition. The first matching enabled rule wins — drag rules to change priority.', 'insight-templates-elements' ); ?>
				</p>
				<ul style="margin:0 0 0 18px;list-style:disc;">
					<li><?php esc_html_e( 'Specific posts or pages (by ID) — unlimited IDs', 'insight-templates-elements' ); ?></li>
					<li><?php esc_html_e( 'Replace post type — Pages and Posts only', 'insight-templates-elements' ); ?></li>
				</ul>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Copy FSE templates', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0 0 8px;">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %s: link to copy tab */
							__( 'On the <a href="%s">Copy FSE templates</a> tab, duplicate templates or template parts so you can customize them in the Site Editor without changing the original.', 'insight-templates-elements' ),
							esc_url( $url_copy )
						)
					);
					?>
				</p>
				<p class="description" style="margin:0;">
					<?php esc_html_e( 'Copy mode: pick a source, name the copy, then Create copy — or Export as JSON. Import mode: upload a JSON export to create a new custom template or template part (never overwrites).', 'insight-templates-elements' ); ?>
				</p>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Need more?', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0;">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %s: Pro product URL */
							__( 'For archives, custom post types, header/footer swaps, and overlay elements, see <a href="%s" target="_blank" rel="noopener noreferrer">Insight Templates &amp; Elements Pro</a>. Do not run Free and Pro together.', 'insight-templates-elements' ),
							esc_url( $purchase_url )
						)
					);
					?>
				</p>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Support', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0;">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %s: support URL */
							__( '<a href="%s" target="_blank" rel="noopener noreferrer">WPinsight support</a>', 'insight-templates-elements' ),
							esc_url( $support_url )
						)
					);
					?>
				</p>
			</div>

			<div class="fse-ta-license-box fse-ta-guide-panel" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Deactivating the plugin', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0;">
					<?php esc_html_e( 'Templates assigned by the plugin remain on the target posts — they are stored in the WordPress database according to FSE specifications and do not revert when you deactivate the plugin.', 'insight-templates-elements' ); ?>
				</p>
			</div>
		</div>
		<?php
	}

	public function render_page() {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$templates        = $this->get_template_choices();
		$template_parts   = $this->get_template_part_choices();
		$readme          = $this->get_readme_about_text();
		$license   = $this->read_plugin_text_file(
			array(
				'license.txt',
				'LICENSE.txt',
				'LICENSE.TXT',
			)
		);
		if ( '' === $license ) {
			$license = __( '(license.txt was not found in the plugin folder.)', 'insight-templates-elements' );
		}

		$purchase_url = defined( 'FSE_TA_PURCHASE_URL' ) ? FSE_TA_PURCHASE_URL : 'https://wpinsight.eu/fse-template-assigner-plugin/';
		$support_url  = defined( 'FSE_TA_SUPPORT_URL' ) ? FSE_TA_SUPPORT_URL : 'https://wpinsight.eu/support/';

		$tab = FSE_TA_Admin_Menu::get_default_tab();
		$req_tab = $this->read_admin_query_arg( 'fse_ta_tab' );
		if ( '' !== $req_tab && in_array( $req_tab, array( 'guide', 'license', 'copy', 'rules' ), true ) ) {
			$tab = $req_tab;
		}
		if ( ! FSE_TA_Admin_Menu::is_tab_enabled( $tab ) ) {
			$tab = FSE_TA_Admin_Menu::get_default_tab();
		}
		$ui_settings  = FSE_TA_Admin_Menu::get_ui_settings();
		$url_guide    = FSE_TA_Admin_Menu::get_page_url( 'guide' );
		$url_license  = FSE_TA_Admin_Menu::get_page_url( 'license' );
		$url_rules    = FSE_TA_Admin_Menu::get_page_url( 'rules' );
		$url_copy     = FSE_TA_Admin_Menu::get_page_url( 'copy' );
		$copy_msg      = $this->read_admin_query_arg( 'fse_ta_copy_msg' );
		$copy_new_slug = $this->read_admin_query_arg( 'fse_ta_new_slug', 'title' );
		$hf_copy_msg   = $this->read_admin_query_arg( 'fse_ta_hf_copy_msg' );
		$hf_new_slug   = $this->read_admin_query_arg( 'fse_ta_hf_new_slug', 'title' );
		$stylesheet    = get_stylesheet();
		$copy_edit_url = '';
		if ( '' !== $copy_new_slug ) {
			$copy_edit_url = add_query_arg(
				array(
					'postType' => 'wp_template',
					'postId'   => $stylesheet . '//' . $copy_new_slug,
				),
				admin_url( 'site-editor.php' )
			);
		}
		$hf_edit_url = '';
		if ( '' !== $hf_new_slug ) {
			$hf_edit_url = add_query_arg(
				array(
					'postType' => 'wp_template_part',
					'postId'   => $stylesheet . '//' . $hf_new_slug,
				),
				admin_url( 'site-editor.php' )
			);
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php if ( empty( $templates ) && in_array( $tab, array( 'rules', 'copy' ), true ) ) : ?>
				<div class="notice notice-warning">
					<p>
						<?php esc_html_e( 'No block templates were detected. Activate a block theme (e.g. Twenty Twenty-Five) or create templates under Appearance → Editor. You can also enter a template slug manually below once the interface has loaded.', 'insight-templates-elements' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper fse-ta-nav-tabs wp-clearfix" style="margin-bottom:0;padding-top:4px;">
				<a href="<?php echo esc_url( $url_guide ); ?>" class="nav-tab <?php echo 'guide' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Guide', 'insight-templates-elements' ); ?>
				</a>
				<a href="<?php echo esc_url( $url_license ); ?>" class="nav-tab <?php echo 'license' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Settings', 'insight-templates-elements' ); ?>
				</a>
				<?php if ( FSE_TA_Admin_Menu::is_tab_enabled( 'rules' ) ) : ?>
				<a href="<?php echo esc_url( $url_rules ); ?>" class="nav-tab <?php echo 'rules' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'FSE template rules', 'insight-templates-elements' ); ?>
				</a>
				<?php endif; ?>
				<?php if ( FSE_TA_Admin_Menu::is_tab_enabled( 'copy' ) ) : ?>
				<a href="<?php echo esc_url( $url_copy ); ?>" class="nav-tab <?php echo 'copy' === $tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Copy FSE templates', 'insight-templates-elements' ); ?>
				</a>
				<?php endif; ?>
			</h2>

			<?php if ( 'guide' === $tab ) : ?>
				<?php $this->render_guide_tab( $purchase_url, $support_url ); ?>
			<?php elseif ( 'license' === $tab ) : ?>
			<div class="fse-ta-license-box" style="max-width:920px;margin:12px 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
				<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'About this free plugin', 'insight-templates-elements' ); ?></h2>
				<p class="description" style="margin:0 0 8px;">
					<?php echo wp_kses_post( FSE_TA_License::get_free_tier_notice_message() ); ?>
				</p>
				<p class="description" style="margin:0;">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: 1: purchase URL, 2: support URL */
							__( '<a href="%1$s" target="_blank" rel="noopener noreferrer">Get Pro</a> · <a href="%2$s" target="_blank" rel="noopener noreferrer">Support</a>', 'insight-templates-elements' ),
							esc_url( $purchase_url ),
							esc_url( $support_url )
						)
					);
					?>
				</p>
			</div>

			<form method="post" id="fse-ta-ui-settings-form" style="max-width:920px;margin-top:20px;">
				<?php wp_nonce_field( 'fse_ta_ui_settings_save', 'fse_ta_ui_settings_nonce' ); ?>
				<fieldset class="fse-ta-license-box" style="margin:0 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;">
					<legend style="font-weight:600;padding:0 6px;">
						<?php esc_html_e( 'Interface', 'insight-templates-elements' ); ?>
					</legend>
					<p>
						<label for="fse-ta-ui-default-tab" style="display:block;font-weight:600;margin-bottom:4px;">
							<?php esc_html_e( 'Open settings on tab', 'insight-templates-elements' ); ?>
						</label>
						<select name="fse_ta_ui_default_tab" id="fse-ta-ui-default-tab" class="regular-text" style="max-width:100%;">
							<?php foreach ( FSE_TA_Admin_Menu::get_start_tab_choices() as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $ui_settings['default_tab'], $slug ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="description" style="margin-top:0;">
						<?php esc_html_e( 'Which tab opens when you go to the plugin settings from the menu (without a specific tab in the URL). If that tab is hidden below, Settings is used instead.', 'insight-templates-elements' ); ?>
					</p>
					<hr style="margin:14px 0;border:none;border-top:1px solid #dcdcde;" />
					<p style="font-weight:600;margin:0 0 6px;">
						<?php esc_html_e( 'Visible tabs', 'insight-templates-elements' ); ?>
					</p>
					<p class="description" style="margin-top:0;">
						<?php esc_html_e( 'Hide tabs you do not need (for example FSE template rules on a classic theme). Guide and Settings always stay available.', 'insight-templates-elements' ); ?>
					</p>
					<?php foreach ( FSE_TA_Admin_Menu::get_toggleable_tabs() as $slug => $label ) : ?>
						<label style="display:block;margin:6px 0;">
							<input type="checkbox" name="fse_ta_ui_tabs[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( ! empty( $ui_settings['tabs'][ $slug ] ) ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<?php submit_button( __( 'Save interface settings', 'insight-templates-elements' ) ); ?>
			</form>

			<?php elseif ( 'rules' === $tab ) : ?>
			<form method="post" id="fse-ta-form">
				<?php wp_nonce_field( 'fse_ta_save', 'fse_ta_nonce' ); ?>
				<input type="hidden" name="fse_ta_rules" id="fse-ta-rules-input" value="" />
				<div id="fse-ta-app"></div>
				<?php submit_button( __( 'Save', 'insight-templates-elements' ) ); ?>
			</form>
			<?php elseif ( 'copy' === $tab ) : ?>
				<?php if ( 'ok' === $copy_msg || 'imported' === $copy_msg ) : ?>
					<div class="notice notice-success is-dismissible" style="max-width:920px;margin-top:12px;">
						<p>
							<?php
							echo esc_html(
								'imported' === $copy_msg
									? __( 'Template imported.', 'insight-templates-elements' )
									: __( 'New template created.', 'insight-templates-elements' )
							);
							?>
							<?php if ( '' !== $copy_edit_url ) : ?>
								<a href="<?php echo esc_url( $copy_edit_url ); ?>"><?php esc_html_e( 'Open in Site Editor', 'insight-templates-elements' ); ?></a>
							<?php endif; ?>
						</p>
					</div>
				<?php elseif ( 'invalid' === $copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'Enter a name for the new template.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'not_allowed' === $copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'The selected source template is not valid.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'load_failed' === $copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'Could not load the selected template content. Try again or pick another template.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'rest_error' === $copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'WordPress could not save the new template. Check that your theme supports custom templates and try again.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'import_nofile' === $copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'No import file was selected.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'import_invalid' === $copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'The import file is not a valid template export.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'import_fail' === $copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'Template import failed.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php endif; ?>
								<div class="fse-ta-license-box fse-ta-copy-panel" style="max-width:920px;margin:12px 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;box-sizing:border-box;">
					<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Copy FSE Template', 'insight-templates-elements' ); ?></h2>
					<p class="description" style="margin-top:0;">
						<?php esc_html_e( 'Creates a new custom template in the Site Editor with the same blocks as the template you select. The new slug is derived from the name (and made unique if needed). Export downloads JSON; Import creates a new custom template (never overwrites).', 'insight-templates-elements' ); ?>
					</p>
					<?php if ( empty( $templates ) ) : ?>
						<div class="notice notice-warning inline" style="margin:8px 0 12px;">
							<p style="margin:0.5em 0;">
								<?php esc_html_e( 'No block templates were detected. Activate a block theme or add templates under Appearance → Editor first.', 'insight-templates-elements' ); ?>
							</p>
						</div>
					<?php endif; ?>
					<p class="fse-ta-mode-radios" style="margin:0 0 12px;">
						<label style="margin-right:16px;">
							<input type="radio" name="fse_ta_tpl_mode_ui" value="copy" checked data-fse-ta-mode-group="tpl" />
							<?php esc_html_e( 'Copy', 'insight-templates-elements' ); ?>
						</label>
						<label>
							<input type="radio" name="fse_ta_tpl_mode_ui" value="import" data-fse-ta-mode-group="tpl" />
							<?php esc_html_e( 'Import', 'insight-templates-elements' ); ?>
						</label>
					</p>
					<div id="fse-ta-tpl-copy-panel" data-fse-ta-mode-panel="tpl" data-fse-ta-mode-value="copy">
						<form method="post" id="fse-ta-copy-form" class="fse-ta-copy-form">
							<?php wp_nonce_field( 'fse_ta_copy_template', 'fse_ta_copy_nonce' ); ?>
							<div class="fse-ta-copy-row">
								<p class="fse-ta-copy-row__field">
									<label for="fse-ta-copy-source" style="display:block;font-weight:600;margin-bottom:4px;">
										<?php esc_html_e( 'Template', 'insight-templates-elements' ); ?>
									</label>
									<select name="fse_ta_copy_source" id="fse-ta-copy-source" class="regular-text" style="max-width:100%;width:100%;" <?php disabled( empty( $templates ) ); ?> <?php echo ! empty( $templates ) ? 'required' : ''; ?>>
										<option value=""><?php esc_html_e( 'Select template…', 'insight-templates-elements' ); ?></option>
										<?php foreach ( $templates as $t ) : ?>
											<?php
											if ( ! $t instanceof WP_Block_Template || $t->slug === '' ) {
												continue;
											}
											?>
											<option value="<?php echo esc_attr( $t->slug ); ?>"><?php echo esc_html( $this->get_template_dropdown_label( $t ) ); ?></option>
										<?php endforeach; ?>
									</select>
								</p>
								<p class="fse-ta-copy-row__field">
									<label for="fse-ta-copy-name" style="display:block;font-weight:600;margin-bottom:4px;">
										<?php esc_html_e( 'Name new template', 'insight-templates-elements' ); ?>
									</label>
									<input name="fse_ta_copy_name" id="fse-ta-copy-name" type="text" class="regular-text" style="max-width:100%;width:100%;" value="" autocomplete="off" required />
								</p>
							</div>
							<p>
								<label for="fse-ta-copy-description" style="display:block;font-weight:600;margin-bottom:4px;">
									<?php esc_html_e( 'Description new template', 'insight-templates-elements' ); ?>
								</label>
								<textarea name="fse_ta_copy_description" id="fse-ta-copy-description" class="large-text" rows="3" style="max-width:100%;width:100%;"></textarea>
							</p>
							<p class="fse-ta-copy-actions" style="margin-bottom:0;">
								<?php
								submit_button(
									__( 'Create copy', 'insight-templates-elements' ),
									'primary',
									'fse_ta_copy_submit',
									false
								);
								submit_button(
									__( 'Export', 'insight-templates-elements' ),
									'secondary',
									'fse_ta_export_submit',
									false,
									array( 'formnovalidate' => 'formnovalidate' )
								);
								?>
							</p>
						</form>
					</div>
					<div id="fse-ta-tpl-import-panel" data-fse-ta-mode-panel="tpl" data-fse-ta-mode-value="import" hidden>
						<form method="post" enctype="multipart/form-data" id="fse-ta-import-form" class="fse-ta-import-form">
							<?php wp_nonce_field( 'fse_ta_import_template', 'fse_ta_import_nonce' ); ?>
							<p style="margin-top:0;">
								<label for="fse-ta-import-file" style="display:block;font-weight:600;margin-bottom:4px;">
									<?php esc_html_e( 'Import file', 'insight-templates-elements' ); ?>
								</label>
								<?php $this->render_english_file_input( 'fse_ta_import_file', 'fse-ta-import-file', array( 'required' => true ) ); ?>
							</p>
							<p style="margin-bottom:0;">
								<?php
								submit_button(
									__( 'Import', 'insight-templates-elements' ),
									'secondary',
									'fse_ta_import_submit',
									false
								);
								?>
							</p>
						</form>
					</div>
				</div>
<?php if ( 'ok' === $hf_copy_msg || 'imported' === $hf_copy_msg ) : ?>
					<div class="notice notice-success is-dismissible" style="max-width:920px;margin-top:12px;">
						<p>
							<?php
							echo esc_html(
								'imported' === $hf_copy_msg
									? __( 'Template part imported.', 'insight-templates-elements' )
									: __( 'New template part created.', 'insight-templates-elements' )
							);
							?>
							<?php if ( '' !== $hf_edit_url ) : ?>
								<a href="<?php echo esc_url( $hf_edit_url ); ?>"><?php esc_html_e( 'Open in Site Editor', 'insight-templates-elements' ); ?></a>
							<?php endif; ?>
						</p>
					</div>
				<?php elseif ( 'invalid' === $hf_copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'Enter a name for the new template part.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'not_allowed' === $hf_copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'The selected source template part is not valid.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'load_failed' === $hf_copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'Could not load the selected template part. Try again or pick another part.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'rest_error' === $hf_copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'WordPress could not save the new template part. Check permissions and try again.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'import_nofile' === $hf_copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'No import file was selected.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'import_invalid' === $hf_copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'The import file is not a valid template part export.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php elseif ( 'import_fail' === $hf_copy_msg ) : ?>
					<div class="notice notice-error" style="max-width:920px;margin-top:12px;">
						<p><?php esc_html_e( 'Template part import failed.', 'insight-templates-elements' ); ?></p>
					</div>
				<?php endif; ?>
								<div class="fse-ta-license-box fse-ta-copy-panel" style="max-width:920px;margin:12px 0 16px;padding:12px 14px;border:1px solid #c3c4c7;background:#fff;box-sizing:border-box;">
					<h2 style="margin:0 0 8px;font-size:1.1em;"><?php esc_html_e( 'Copy header or footer template part', 'insight-templates-elements' ); ?></h2>
					<p class="description" style="margin-top:0;">
						<?php esc_html_e( 'Creates a new custom template part in the Site Editor with the same blocks as the part you select. The new slug is derived from the name (and made unique if needed). Export downloads JSON; Import creates a new custom part (never overwrites).', 'insight-templates-elements' ); ?>
					</p>
					<?php if ( empty( $template_parts ) ) : ?>
						<div class="notice notice-warning inline" style="margin:8px 0 12px;">
							<p style="margin:0.5em 0;">
								<?php esc_html_e( 'No template parts were detected. Activate a block theme or add parts under Appearance → Editor first.', 'insight-templates-elements' ); ?>
							</p>
						</div>
					<?php endif; ?>
					<p class="fse-ta-mode-radios" style="margin:0 0 12px;">
						<label style="margin-right:16px;">
							<input type="radio" name="fse_ta_hf_mode_ui" value="copy" checked data-fse-ta-mode-group="hf" />
							<?php esc_html_e( 'Copy', 'insight-templates-elements' ); ?>
						</label>
						<label>
							<input type="radio" name="fse_ta_hf_mode_ui" value="import" data-fse-ta-mode-group="hf" />
							<?php esc_html_e( 'Import', 'insight-templates-elements' ); ?>
						</label>
					</p>
					<div id="fse-ta-hf-copy-panel" data-fse-ta-mode-panel="hf" data-fse-ta-mode-value="copy">
						<form method="post" id="fse-ta-hf-copy-form" class="fse-ta-copy-form">
							<?php wp_nonce_field( 'fse_ta_hf_copy_part', 'fse_ta_hf_copy_nonce' ); ?>
							<div class="fse-ta-copy-row">
								<p class="fse-ta-copy-row__field">
									<label for="fse-ta-hf-copy-source" style="display:block;font-weight:600;margin-bottom:4px;">
										<?php esc_html_e( 'Template part', 'insight-templates-elements' ); ?>
									</label>
									<select name="fse_ta_hf_copy_source" id="fse-ta-hf-copy-source" class="regular-text" style="max-width:100%;width:100%;" <?php disabled( empty( $template_parts ) ); ?> <?php echo ! empty( $template_parts ) ? 'required' : ''; ?>>
										<option value=""><?php esc_html_e( 'Select template part…', 'insight-templates-elements' ); ?></option>
										<?php foreach ( $template_parts as $tp ) : ?>
											<?php
											if ( ! $tp instanceof WP_Block_Template || $tp->slug === '' ) {
												continue;
											}
											$plabel = isset( $tp->title ) ? (string) $tp->title : (string) $tp->slug;
											$parea  = $this->get_template_part_area_label( $tp );
											if ( '' !== $parea ) {
												$plabel .= ' — ' . $parea;
											}
											?>
											<option value="<?php echo esc_attr( $tp->slug ); ?>"><?php echo esc_html( $plabel ); ?></option>
										<?php endforeach; ?>
									</select>
								</p>
								<p class="fse-ta-copy-row__field">
									<label for="fse-ta-hf-copy-name" style="display:block;font-weight:600;margin-bottom:4px;">
										<?php esc_html_e( 'Name new template part', 'insight-templates-elements' ); ?>
									</label>
									<input name="fse_ta_hf_copy_name" id="fse-ta-hf-copy-name" type="text" class="regular-text" style="max-width:100%;width:100%;" value="" autocomplete="off" required />
								</p>
							</div>
							<p class="fse-ta-copy-actions" style="margin-bottom:0;">
								<?php
								submit_button(
									__( 'Create copy', 'insight-templates-elements' ),
									'primary',
									'fse_ta_hf_copy_submit',
									false
								);
								submit_button(
									__( 'Export', 'insight-templates-elements' ),
									'secondary',
									'fse_ta_hf_export_submit',
									false,
									array( 'formnovalidate' => 'formnovalidate' )
								);
								?>
							</p>
						</form>
					</div>
					<div id="fse-ta-hf-import-panel" data-fse-ta-mode-panel="hf" data-fse-ta-mode-value="import" hidden>
						<form method="post" enctype="multipart/form-data" id="fse-ta-hf-import-form" class="fse-ta-import-form">
							<?php wp_nonce_field( 'fse_ta_hf_import_part', 'fse_ta_hf_import_nonce' ); ?>
							<p style="margin-top:0;">
								<label for="fse-ta-hf-import-file" style="display:block;font-weight:600;margin-bottom:4px;">
									<?php esc_html_e( 'Import file', 'insight-templates-elements' ); ?>
								</label>
								<?php $this->render_english_file_input( 'fse_ta_hf_import_file', 'fse-ta-hf-import-file', array( 'required' => true ) ); ?>
							</p>
							<p style="margin-bottom:0;">
								<?php
								submit_button(
									__( 'Import', 'insight-templates-elements' ),
									'secondary',
									'fse_ta_hf_import_submit',
									false
								);
								?>
							</p>
						</form>
					</div>
				</div>
			<?php endif; ?>

			<p class="fse-ta-footer-docs">
				<a href="#" id="fse-ta-link-about"><?php esc_html_e( 'About', 'insight-templates-elements' ); ?></a>
				<span class="fse-ta-footer-docs-sep" aria-hidden="true">·</span>
				<a href="#" id="fse-ta-link-license"><?php esc_html_e( 'License', 'insight-templates-elements' ); ?></a>
			</p>
			<dialog id="fse-ta-dialog-about" class="fse-ta-dialog">
				<div class="fse-ta-dialog__panel">
					<div class="fse-ta-dialog__head">
						<h2 class="fse-ta-dialog__title"><?php esc_html_e( 'About', 'insight-templates-elements' ); ?></h2>
						<button type="button" class="button fse-ta-dialog__close" data-fse-ta-close-dialog aria-label="<?php esc_attr_e( 'Close', 'insight-templates-elements' ); ?>">×</button>
					</div>
					<pre class="fse-ta-dialog__pre" tabindex="0"><?php echo esc_html( $readme ); ?></pre>
				</div>
			</dialog>
			<dialog id="fse-ta-dialog-license" class="fse-ta-dialog">
				<div class="fse-ta-dialog__panel">
					<div class="fse-ta-dialog__head">
						<h2 class="fse-ta-dialog__title"><?php esc_html_e( 'License', 'insight-templates-elements' ); ?></h2>
						<button type="button" class="button fse-ta-dialog__close" data-fse-ta-close-dialog aria-label="<?php esc_attr_e( 'Close', 'insight-templates-elements' ); ?>">×</button>
					</div>
					<pre class="fse-ta-dialog__pre" tabindex="0"><?php echo esc_html( $license ); ?></pre>
				</div>
			</dialog>
		</div>
		<?php
	}
}
