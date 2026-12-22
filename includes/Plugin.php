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
	public const PAGE           = 'hup-optimiza-carga-imagenes-ecommerce';
	public const REST_NAMESPACE = 'hupci/v1';

	private static ?Plugin $instance = null;

	private Images $images;
	private Catalog $catalog;
	private Placeholders $placeholders;
	private Optimizacion\Modulo $optimizacion;
	private Rest\Placeholders $rest_placeholders;

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	private function __construct() {
		$this->images       = new Images();
		$this->placeholders = new Placeholders( $this->images );
		$this->catalog      = new Catalog( $this->images, $this->placeholders );
		$this->optimizacion = new Optimizacion\Modulo();

		new Rest\Assignments( $this, $this->catalog );
		$this->rest_placeholders = new Rest\Placeholders( $this->catalog, $this->placeholders, $this->images );
		new Rest\Optimizacion( $this->optimizacion );
		new Rest\Biblioteca( $this->optimizacion );
		new Storefront( $this->placeholders );

		if ( is_admin() ) {
			new Admin\Page();
		}
	}

	/** Servicios de la optimización WebP (conversión, respaldos, ajustes). */
	public function optimizacion(): Optimizacion\Modulo {
		return $this->optimizacion;
	}

	/**
	 * Asigna un adjunto de la biblioteca como imagen principal de un producto
	 * o de una variación.
	 *
	 * Aplica los mismos permisos, validaciones y bloqueo que la cuadrícula: el
	 * usuario necesita `manage_woocommerce`, poder editar el producto y leer el
	 * adjunto, y el producto no puede tener ya una imagen utilizable.
	 *
	 * @return array{id:int,image_id:int,image_url:string,undo_token?:string}|\WP_Error
	 *         `undo_token` es el comprobante para deshacer durante 30 minutos.
	 */
	public function asignar_imagen( int $product_id, int $attachment_id ): array|\WP_Error {
		$post = $this->editable_post( $product_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return $this->images->assign( $post, $attachment_id );
	}

	/**
	 * Restaura la imagen anterior con el comprobante de una asignación.
	 *
	 * Solo funciona para el mismo usuario y si la asignación sigue vigente. El
	 * adjunto queda en la biblioteca.
	 *
	 * @return array{id:int,title:string,sku:string}|\WP_Error Producto ya pendiente otra vez.
	 */
	public function deshacer( int $product_id, string $token ): array|\WP_Error {
		$post = $this->editable_post( $product_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return new \WP_Error(
				'hupci_undo_conflict',
				__( 'Esta asignación ya no se puede deshacer.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				array( 'status' => 409 )
			);
		}

		$result = $this->images->undo( $post, $token );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->catalog->get_item( $post ) ?? $this->target_unavailable();
	}

	/**
	 * Qué imagen ve el cliente para un producto según los ajustes guardados.
	 *
	 * Lo mismo que la ruta `hupci/v1/placeholders/preview` sin borrador, con sus
	 * permisos y errores. Pasa por el filtro `hupci_imagen_por_defecto` en cada
	 * llamada (no guarda el resultado).
	 *
	 * @return array{id:int,title:string,mode:string,image_url:string,label:string}|\WP_Error
	 *         `mode` es `own`, `default` o `native`.
	 */
	public function vista_previa_por_defecto( int $product_id ): array|\WP_Error {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return $this->forbidden();
		}

		return $this->rest_placeholders->vista_previa( $product_id );
	}

	private function forbidden(): \WP_Error {
		return new \WP_Error(
			'hupci_forbidden',
			__( 'Tu cuenta no puede gestionar las imágenes de los productos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			array( 'status' => 403 )
		);
	}

	private function editable_post( int $product_id ): \WP_Post|\WP_Error {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return $this->forbidden();
		}

		return $this->catalog->get_editable_post( $product_id )
			?? $this->editable_variation( $product_id )
			?? $this->target_unavailable();
	}

	/**
	 * Una variación es editable si su producto padre lo es y el usuario puede
	 * editarla. La cuadrícula del plugin no lista variaciones; la API las acepta
	 * para que un addon asigne sus imágenes con el mismo bloqueo y Deshacer.
	 */
	private function editable_variation( int $variation_id ): ?\WP_Post {
		$post = get_post( $variation_id );
		if ( ! $post || 'product_variation' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
			return null;
		}

		if ( ! $this->catalog->get_editable_post( (int) $post->post_parent ) || ! current_user_can( 'edit_post', $variation_id ) ) {
			return null;
		}

		return $post;
	}

	private function target_unavailable(): \WP_Error {
		return new \WP_Error(
			'hupci_target_unavailable',
			__( 'Este producto ya no está disponible para editar.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			array( 'status' => 404 )
		);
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
