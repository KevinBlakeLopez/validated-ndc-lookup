<?php
/**
 * Plugin Name:       Validated NDC Lookup
 * Description:       Editor-only sidebar tool to look up FDA National Drug Codes (NDC) via the openFDA NDC Directory API. Not affiliated with or endorsed by the FDA.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            Validated Web Studio
 * Author URI:        https://validatedwebstudio.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       validated-ndc-lookup
 *
 * @package Validated_NDC_Lookup
 */

defined( 'ABSPATH' ) || exit;

define( 'VALIDATED_NDC_VERSION', '0.1.0' );
define( 'VALIDATED_NDC_PLUGIN_FILE', __FILE__ );
define( 'VALIDATED_NDC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VALIDATED_NDC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'VALIDATED_NDC_REST_NAMESPACE', 'validated-ndc/v1' );

require_once VALIDATED_NDC_PLUGIN_DIR . 'src/class-validated-ndc-settings.php';
require_once VALIDATED_NDC_PLUGIN_DIR . 'src/class-validated-ndc-parser.php';
require_once VALIDATED_NDC_PLUGIN_DIR . 'src/class-validated-ndc-client.php';
require_once VALIDATED_NDC_PLUGIN_DIR . 'src/class-validated-ndc-rest-controller.php';
require_once VALIDATED_NDC_PLUGIN_DIR . 'src/class-validated-ndc-editor.php';

register_activation_hook( __FILE__, array( 'Validated_NDC_Settings', 'activate' ) );

/**
 * Bootstraps the plugin hooks.
 *
 * @return void
 */
function validated_ndc_init(): void {
	Validated_NDC_Settings::register();
	Validated_NDC_REST_Controller::register();
	Validated_NDC_Editor::register();
}
add_action( 'plugins_loaded', 'validated_ndc_init' );
