<?php
/**
 * Configuración y vista previa de la imagen por defecto del catálogo.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Rest;

use HUP\CargaImagenes\Catalog;
use HUP\CargaImagenes\Images;
use HUP\CargaImagenes\Placeholders as Rules;
use HUP\CargaImagenes\Plugin;

defined( 'ABSPATH' ) || exit;

final class Placeholders {

	private const PRODUCTS_PAGE_SIZE = 20;

	private Catalog $content;
	private Rules $placeholders;
	private Images $images;

	public function __construct(
		Catalog $content,
		Rules $placeholders,
		Images $images
	) {
		$this->content      = $content;
		$this->placeholders = $placeholders;
		$this->images       = $images;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$namespace  = Plugin::REST_NAMESPACE;
		$permission = array( $this, 'can_manage' );
		$settings   = $this->settings_args();

		register_rest_route(
			$namespace,
			'/placeholders',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => $permission,
					'args'                => $settings,
				),
			)
		);

		register_rest_route(
			$namespace,
			'/placeholders/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => $permission,
				'args'                => array(
					'id'       => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'settings' => array(
						'type'                 => 'object',
						'properties'           => $settings,
						'additionalProperties' => false,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/placeholders/products',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search_products' ),
				'permission_callback' => $permission,
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'maxLength'         => 160,
						'default'           => '',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	private function settings_args(): array {
		return array(
			'enabled'   => array(
				'type'     => 'boolean',
				'required' => true,
			),
			'global_id' => array(
				'type'     => 'integer',
				'minimum'  => 0,
				'required' => true,
			),
		);
	}

	public function can_manage(): bool {
		return current_user_can( Plugin::CAPABILITY );
	}

	public function get_settings(): array {
		return $this->placeholders->get_settings();
	}

	public function save_settings( \WP_REST_Request $request ): array|\WP_Error {
		return $this->placeholders->save_settings(
			array(
				'enabled'   => $request['enabled'],
				'global_id' => $request['global_id'],
			)
		);
	}

	public function preview( \WP_REST_Request $request ): array|\WP_Error {
		$settings = $request['settings'];

		return $this->vista_previa( (int) $request['id'], is_array( $settings ) ? $settings : null );
	}

	/**
	 * Qué imagen ve el cliente para un producto: la propia, la por defecto o el
	 * marcador de WooCommerce. Con `$settings` usa ese borrador en vez de la opción
	 * guardada. Pasa por el filtro `hupci_imagen_por_defecto` en cada llamada.
	 *
	 * La usan la ruta `/placeholders/preview` y `hupci()->vista_previa_por_defecto()`.
	 *
	 * @return array{id:int,title:string,mode:string,image_url:string,label:string}|\WP_Error
	 */
	public function vista_previa( int $product_id, ?array $settings = null ): array|\WP_Error {
		$post    = $this->content->get_editable_post( $product_id );
		$product = $post ? wc_get_product( $post->ID ) : null;
		if ( ! $product instanceof \WC_Product ) {
			return new \WP_Error(
				'hupci_placeholder_invalid_product',
				__( 'Este producto ya no está disponible para editar.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				array( 'status' => 404 )
			);
		}

		$image_id = (int) $product->get_image_id( 'edit' );
		$own_url  = $this->images->get_preview_url( $image_id );
		$details  = $this->content->get_item( $post );
		$response = array(
			'id'    => $post->ID,
			'title' => $details['title'] ?? '',
		);
		if ( '' !== $own_url ) {
			return $response + array(
				'mode'      => 'own',
				'image_url' => current_user_can( 'read_post', $image_id ) ? $own_url : '',
				'label'     => __( 'Imagen propia', 'hup-optimiza-carga-imagenes-ecommerce' ),
			);
		}

		$override = $this->placeholders->resolve_pending(
			$product,
			null === $settings ? null : $this->placeholders->normalize( $settings )
		);
		if ( $override ) {
			return $response + array(
				'mode'      => 'default',
				'image_url' => $this->placeholders->get_public_preview_url( $override['image_id'] ),
				'label'     => $override['label'],
			);
		}

		return $response + array(
			'mode'      => 'native',
			'image_url' => esc_url_raw( wc_placeholder_img_src(), array( 'http', 'https' ) ),
			'label'     => __( 'Marcador de WooCommerce', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);
	}

	/**
	 * Obtiene productos editables con el buscador nativo de WooCommerce.
	 */
	public function search_products( \WP_REST_Request $request ): array {
		$search = trim( (string) $request['search'] );
		if ( '' !== $search ) {
			$store = \WC_Data_Store::load( 'product' );
			$ids   = $store->search_products( $search, '', false, true, self::PRODUCTS_PAGE_SIZE * 5 );
			if ( ctype_digit( $search ) ) {
				array_unshift( $ids, absint( $search ) );
			}
			$ids = array_unique( $ids );
		} else {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array_values( get_post_stati( array( 'internal' => false ) ) ),
					'posts_per_page' => self::PRODUCTS_PAGE_SIZE * 5,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			);
		}

		$items = array();
		foreach ( $ids as $id ) {
			$post = $this->content->get_editable_post( (int) $id );
			$item = $post ? $this->content->get_item( $post ) : null;
			if ( $item ) {
				$items[] = $item;
				if ( count( $items ) === self::PRODUCTS_PAGE_SIZE ) {
					break;
				}
			}
		}

		return array( 'items' => $items );
	}
}
