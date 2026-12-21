<?php
/**
 * Arranque del plugin y API pública para addons.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public const CAPABILITY     = 'manage_woocommerce';
	public const PAGE           = 'hup-carga-imagenes-ecommerce';
	public const REST_NAMESPACE = 'hupci/v1';

	private static ?Plugin $instance = null;

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	private function __construct() {
	}

	public static function admin_url( string $tab = '' ): string {
		$args = array(
			'post_type' => 'product',
			'page'      => self::PAGE,
		);
		if ( '' !== $tab ) {
			$args['tab'] = $tab;
		}

		return add_query_arg( $args, admin_url( 'edit.php' ) );
	}
}
