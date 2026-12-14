<?php
/**
 * Plugin Name:       Scrivot
 * Description:       Connect your site with Scrivot in one click: the AI chat shows up on its own and, with WooCommerce, your agent knows your products, prices and stock.
 * Version:           1.0.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Scrivot
 * Author URI:        https://scrivot.cl
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       scrivot
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   11.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SCRIVOT_VERSION', '1.0.1' );
define( 'SCRIVOT_ARCHIVO', __FILE__ );
define( 'SCRIVOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SCRIVOT_URL', plugin_dir_url( __FILE__ ) );

// Para probar contra otro backend, defínelas en wp-config.php antes de cargar WordPress.
if ( ! defined( 'SCRIVOT_API_URL' ) ) {
	define( 'SCRIVOT_API_URL', 'https://api.scrivot.cl' );
}

/*
 * Traducción al español incluida en el plugin, para cualquier variante (es_CL, es_MX, es_ES…).
 * Si translate.wordpress.org ya tiene una para el idioma del sitio, esa manda: WordPress la carga
 * antes y esta no la pisa.
 */
add_action(
	'init',
	function () {
		$idioma = determine_locale();
		if ( 0 === strpos( $idioma, 'es' ) && ! is_textdomain_loaded( 'scrivot' ) ) {
			load_textdomain( 'scrivot', SCRIVOT_DIR . 'languages/scrivot-es_ES.mo', $idioma );
		}
	}
);

require_once SCRIVOT_DIR . 'includes/class-scrivot-opciones.php';
require_once SCRIVOT_DIR . 'includes/class-scrivot-api.php';
require_once SCRIVOT_DIR . 'includes/class-scrivot-conexion.php';
require_once SCRIVOT_DIR . 'includes/class-scrivot-rest.php';
require_once SCRIVOT_DIR . 'includes/class-scrivot-chat.php';
require_once SCRIVOT_DIR . 'includes/class-scrivot-woocommerce.php';
require_once SCRIVOT_DIR . 'includes/class-scrivot-admin.php';

Scrivot_Rest::iniciar();
Scrivot_Chat::iniciar();
Scrivot_Conexion::iniciar();
Scrivot_WooCommerce::iniciar();
if ( is_admin() ) {
	Scrivot_Admin::iniciar();
}

// Compatible con el almacenamiento de pedidos de WooCommerce (HPOS): el plugin no toca pedidos.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SCRIVOT_ARCHIVO, true );
		}
	}
);

register_deactivation_hook( __FILE__, array( 'Scrivot_Conexion', 'al_desactivar' ) );
