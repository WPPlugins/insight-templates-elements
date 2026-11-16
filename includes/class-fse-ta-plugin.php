<?php
/**
 * Bootstrap: admin + front-end template resolver (Free).
 *
 * @package FSE_Template_Assigner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-fse-ta-admin.php';
require_once __DIR__ . '/class-fse-ta-resolver.php';

/**
 * Main plugin singleton.
 */
final class FSE_TA_Plugin {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @var FSE_TA_Admin
	 */
	public $admin;

	/**
	 * @var FSE_TA_Resolver
	 */
	public $resolver;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->admin    = new FSE_TA_Admin();
		$this->resolver = new FSE_TA_Resolver();
	}
}
