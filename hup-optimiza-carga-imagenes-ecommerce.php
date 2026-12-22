<?php
/**
 * Plugin Name:          HUP - Optimiza y Carga Imágenes Ecommerce
 * Plugin URI:           https://hazmeunapagina.cl/hup-optimiza-carga-imagenes-ecommerce
 * Description:          Optimiza tus imágenes a WebP y completa la imagen principal de tus productos desde una cuadrícula de pendientes, con bandeja de fotos, coincidencias por SKU e imagen por defecto.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         8.2
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.0
 * WC tested up to:      11.4
 * Author:               HazmeUnaPagina.cl
 * Author URI:           https://hazmeunapagina.cl
 * License:              GPL v2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          hup-optimiza-carga-imagenes-ecommerce
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;

define( 'HUPCI_VERSION', '1.0.0' );
define( 'HUPCI_FILE', __FILE__ );
define( 'HUPCI_PATH', plugin_dir_path( __FILE__ ) );
define( 'HUPCI_URL', plugin_dir_url( __FILE__ ) );
define( 'HUPCI_BASENAME', plugin_basename( __FILE__ ) );
define( 'HUPCI_SLUG', 'hup-optimiza-carga-imagenes-ecommerce' );

// Archivos al estilo WordPress, en inglés y minúsculas:
// HUP\CargaImagenes\Rest\Assignments → includes/rest/class-assignments.php.
spl_autoload_register(
	static function ( string $class_name ): void {
		$namespace = 'HUP\\CargaImagenes\\';
		if ( ! str_starts_with( $class_name, $namespace ) ) {
			return;
		}

		$parts = array_map(
			static fn( string $part ): string => strtolower( (string) preg_replace( '/(?<!^)[A-Z]/', '-$0', $part ) ),
			explode( '\\', substr( $class_name, strlen( $namespace ) ) )
		);
		$class = array_pop( $parts );
		$dir   = $parts ? implode( '/', $parts ) . '/' : '';
		$file  = HUPCI_PATH . 'includes/' . $dir . 'class-' . $class . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// El plugin no toca pedidos: es compatible con el almacenamiento HPOS.
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HUPCI_FILE, true );
		}
	}
);

// Sin eventos de WP-Cron huérfanos; la cola WebP queda en pausa.
register_deactivation_hook( __FILE__, array( HUP\CargaImagenes\Optimization\Module::class, 'desactivar' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		// «Requires Plugins» impide activarlo sin WooCommerce, pero WooCommerce
		// puede desactivarse después.
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		HUP\CargaImagenes\Plugin::instance();

		/**
		 * El plugin terminó de cargar. Los addons se enganchan aquí.
		 *
		 * @param string $version Versión del plugin.
		 */
		do_action( 'hupci_register_addon', HUPCI_VERSION );
	}
);

/**
 * Acceso público al plugin, para addons: `hupci()->asignar_imagen( … )`.
 * Devuelve null si WooCommerce no está activo.
 */
function hupci(): ?HUP\CargaImagenes\Plugin {
	return class_exists( 'WooCommerce' ) ? HUP\CargaImagenes\Plugin::instance() : null;
}
