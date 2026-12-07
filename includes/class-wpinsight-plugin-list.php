<?php
/**
 * Plugins screen row and View details popup.
 *
 * Free: Version | By WPinsight.eu - Bas Buis | View details
 * Pro:  Version | By WPinsight.eu - Bas Buis | View details | Visit plugin site
 *
 * WordPress core shows View details only when the update list has a slug, and
 * otherwise shows Visit plugin site from Plugin URI. Pro needs both.
 *
 * @package WPinsight
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPinsight_Plugin_List', false ) ) {

	/**
	 * Shared plugins-list row for WPinsight plugins.
	 */
	class WPinsight_Plugin_List {

		const AUTHOR_URL  = 'https://wpinsight.eu';
		const AUTHOR_NAME = 'WPinsight.eu - Bas Buis';

		/**
		 * @var array<string,array{file:string,slug:string,homepage:string,row:bool}>
		 */
		private static $plugins = array();

		/**
		 * @var bool
		 */
		private static $hooked = false;

		/**
		 * @param string $file     Main plugin file.
		 * @param string $slug     plugins_api slug. Must match the updater slug.
		 * @param string $homepage Visit plugin site URL. Empty on a free plugin.
		 * @param bool   $row      False when the plugin builds the row itself.
		 * @return void
		 */
		public static function register( $file, $slug, $homepage = '', $row = true ) {
			$basename = plugin_basename( $file );

			self::$plugins[ $basename ] = array(
				'file'     => $file,
				'slug'     => (string) $slug,
				'homepage' => (string) $homepage,
				'row'      => (bool) $row,
			);

			if ( self::$hooked ) {
				return;
			}

			self::$hooked = true;
			add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 30, 4 );
			add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 30, 3 );
		}

		/**
		 * Plugins-list line for one plugin.
		 *
		 * @param string $name     Plugin name.
		 * @param string $version  Installed version.
		 * @param string $slug     plugins_api slug.
		 * @param string $homepage Visit plugin site URL. Empty hides that link.
		 * @return string[]
		 */
		public static function row( $name, $version, $slug, $homepage = '' ) {
			$details = network_admin_url(
				'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( (string) $slug ) . '&TB_iframe=true&width=600&height=550'
			);

			$row = array(
				sprintf(
					/* translators: %s: plugin version number. */
					__( 'Version %s', 'insight-templates-elements' ),
					esc_html( (string) $version )
				),
				sprintf(
					/* translators: %s: plugin author. */
					__( 'By %s', 'insight-templates-elements' ),
					'<a href="' . esc_url( self::AUTHOR_URL ) . '">' . esc_html( self::AUTHOR_NAME ) . '</a>'
				),
				sprintf(
					'<a href="%1$s" class="thickbox open-plugin-details-modal" aria-label="%2$s" data-title="%3$s">%4$s</a>',
					esc_url( $details ),
					esc_attr(
						sprintf(
							/* translators: %s: plugin name. */
							__( 'More information about %s', 'insight-templates-elements' ),
							(string) $name
						)
					),
					esc_attr( (string) $name ),
					__( 'View details', 'insight-templates-elements' )
				),
			);

			if ( '' !== (string) $homepage ) {
				$row[] = sprintf(
					'<a href="%1$s" aria-label="%2$s">%3$s</a>',
					esc_url( (string) $homepage ),
					esc_attr(
						sprintf(
							/* translators: %s: plugin name. */
							__( 'Visit plugin site for %s', 'insight-templates-elements' ),
							(string) $name
						)
					),
					__( 'Visit plugin site', 'insight-templates-elements' )
				);
			}

			return $row;
		}

		/**
		 * @param mixed  $meta   Row meta.
		 * @param string $file   Plugin basename.
		 * @param mixed  $data   Plugin header data.
		 * @param string $status List status.
		 * @return mixed
		 */
		public static function row_meta( $meta, $file, $data, $status = '' ) {
			unset( $status );

			if ( ! isset( self::$plugins[ $file ] ) || empty( self::$plugins[ $file ]['row'] ) ) {
				return $meta;
			}

			$plugin  = self::$plugins[ $file ];
			$name    = ( is_array( $data ) && ! empty( $data['Name'] ) ) ? (string) $data['Name'] : '';
			$version = ( is_array( $data ) && isset( $data['Version'] ) ) ? (string) $data['Version'] : '';

			return self::row( $name, $version, $plugin['slug'], $plugin['homepage'] );
		}

		/**
		 * Popup with Description and Changelog only.
		 *
		 * A licensed updater response is kept. Description and Changelog stay
		 * as that response sent them, including when a tab is empty. Without
		 * that response the popup still opens from the plugin header and readme.
		 *
		 * @param mixed  $result Response so far.
		 * @param string $action plugins_api action.
		 * @param mixed  $args   Request args.
		 * @return mixed
		 */
		public static function plugin_info( $result, $action, $args ) {
			if ( 'plugin_information' !== $action ) {
				return $result;
			}

			if ( is_array( $args ) ) {
				$args = (object) $args;
			}

			if ( ! is_object( $args ) || empty( $args->slug ) ) {
				return $result;
			}

			$plugin = null;

			foreach ( self::$plugins as $item ) {
				if ( $item['slug'] === (string) $args->slug ) {
					$plugin = $item;
					break;
				}
			}

			if ( null === $plugin ) {
				return $result;
			}

			if ( ! is_object( $result ) ) {
				$result = self::local_info( $plugin );
			}

			$sections    = ( isset( $result->sections ) && is_array( $result->sections ) ) ? $result->sections : array();
			$description = isset( $sections['description'] ) ? (string) $sections['description'] : '';
			$changelog   = isset( $sections['changelog'] ) ? (string) $sections['changelog'] : '';

			$result->sections       = array(
				'description' => $description,
				'changelog'   => $changelog,
			);
			$result->author         = '<a href="' . esc_url( self::AUTHOR_URL ) . '">' . esc_html( self::AUTHOR_NAME ) . '</a>';
			$result->author_profile = self::AUTHOR_URL;
			$result->slug           = $plugin['slug'];

			if ( '' !== $plugin['homepage'] ) {
				$result->homepage = $plugin['homepage'];
			}

			return $result;
		}

		/**
		 * @param array{file:string,slug:string,homepage:string,row:bool} $plugin Registered plugin.
		 * @return object
		 */
		private static function local_info( $plugin ) {
			$data        = self::header( $plugin['file'] );
			$description = isset( $data['Description'] ) ? trim( (string) $data['Description'] ) : '';
			$info        = new stdClass();

			$info->name           = isset( $data['Name'] ) ? (string) $data['Name'] : '';
			$info->slug           = $plugin['slug'];
			$info->version        = isset( $data['Version'] ) ? (string) $data['Version'] : '';
			$info->author         = '<a href="' . esc_url( self::AUTHOR_URL ) . '">' . esc_html( self::AUTHOR_NAME ) . '</a>';
			$info->author_profile = self::AUTHOR_URL;
			$info->homepage       = $plugin['homepage'];
			$info->requires       = isset( $data['RequiresWP'] ) ? (string) $data['RequiresWP'] : '';
			$info->requires_php   = isset( $data['RequiresPHP'] ) ? (string) $data['RequiresPHP'] : '';
			$info->tested         = isset( $data['TestedUpTo'] ) ? (string) $data['TestedUpTo'] : '';
			$info->download_link  = '';
			$info->sections       = array(
				'description' => '' === $description ? '' : wp_kses_post( wpautop( $description ) ),
				'changelog'   => self::readme_changelog( $plugin['file'] ),
			);

			return $info;
		}

		/**
		 * @param string $file Main plugin file.
		 * @return array<string,string>
		 */
		private static function header( $file ) {
			if ( ! function_exists( 'get_plugin_data' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$data = get_plugin_data( $file, false, false );

			return is_array( $data ) ? $data : array();
		}

		/**
		 * Changelog section from readme.txt. Empty when the file or section is missing.
		 *
		 * @param string $file Main plugin file.
		 * @return string
		 */
		private static function readme_changelog( $file ) {
			$readme = dirname( $file ) . '/readme.txt';

			if ( ! is_readable( $readme ) ) {
				return '';
			}

			$text = file_get_contents( $readme );

			if ( ! is_string( $text ) || ! preg_match( '/(?:^|\n)==\s*Changelog\s*==\s*\n(.*?)(?:\n==[^=]|\z)/s', $text, $matches ) ) {
				return '';
			}

			$body = trim( $matches[1] );

			if ( '' === $body ) {
				return '';
			}

			return wp_kses_post( wpautop( $body ) );
		}
	}
}
