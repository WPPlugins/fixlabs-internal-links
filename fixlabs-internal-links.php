<?php
/**
 * Plugin Name:       FixLabs Internal Links
 * Description:       Find orphan posts and add smart internal links in one click. Uses your Yoast or Rank Math focus keywords. No AI, no API.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            FixLabs
 * Author URI:        https://profiles.wordpress.org/fixlabs/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fixlabs-internal-links
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

define( 'FXIL_VERSION', '1.0.0' );
define( 'FXIL_FILE', __FILE__ );
define( 'FXIL_DIR', plugin_dir_path( __FILE__ ) );
define( 'FXIL_URL', plugin_dir_url( __FILE__ ) );

require_once FXIL_DIR . 'includes/class-fxil-text.php';
require_once FXIL_DIR . 'includes/class-fxil-settings.php';
require_once FXIL_DIR . 'includes/class-fxil-index.php';
require_once FXIL_DIR . 'includes/class-fxil-suggest.php';
require_once FXIL_DIR . 'includes/class-fxil-links.php';

register_activation_hook( __FILE__, array( 'FXIL_Settings', 'activate' ) );

add_action(
	'plugins_loaded',
	function () {
		FXIL_Index::init();
		if ( is_admin() ) {
			require_once FXIL_DIR . 'includes/class-fxil-list-table.php';
			require_once FXIL_DIR . 'includes/class-fxil-admin.php';
			FXIL_Admin::init();
		}
	}
);
