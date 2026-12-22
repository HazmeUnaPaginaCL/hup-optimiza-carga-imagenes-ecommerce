<?php
/**
 * Rutas para consultar el catálogo y gestionar asignaciones de imágenes.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Rest;

use HUP\CargaImagenes\Catalog;
use HUP\CargaImagenes\Plugin;
use HUP\CargaImagenes\Preferencias;

defined( 'ABSPATH' ) || exit;

final class Assignments {

	private Plugin $plugin;
	private Catalog $content;

	public function __construct( Plugin $plugin, Catalog $content ) {
		$this->plugin  = $plugin;
		$this->content = $content;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$namespace = Plugin::REST_NAMESPACE;
		$readable  = array(
			'type'    => 'integer',
			'minimum' => 0,
			'default' => 0,
		);
		$id = array(
			'required' => true,
			'type'     => 'integer',
			'minimum'  => 1,
		);

		$catalog_filters = array(
			'after'    => $readable,
			'category' => $readable,
			'brand'    => $readable,
			'search'   => array(
				'type'              => 'string',
				'maxLength'         => 160,
				'default'           => '',
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'   => array(
				'type'              => 'string',
				'maxLength'         => 20,
				'default'           => '',
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_key',
			),
		);

		register_rest_route(
			$namespace,
			'/pending',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_pending' ),
				'permission_callback' => array( $this, 'can_use_panel' ),
				'args'                => $catalog_filters + array(
					'per_page' => array(
						'type'    => 'integer',
						'enum'    => Catalog::PAGE_SIZES,
						'default' => Catalog::PAGE_SIZES[0],
					),
					'coverage' => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 64,
						'pattern'   => '^(?:own|default|native|rule:[a-z0-9_-]+(?::[a-z0-9_-]+){0,3})?$',
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/coverage',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_coverage' ),
				'permission_callback' => array( $this, 'can_use_panel' ),
				'args'                => $catalog_filters,
			)
		);

		register_rest_route(
			$namespace,
			'/assignments',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'assign_image' ),
				'permission_callback' => array( $this, 'can_use_panel' ),
				'args'                => array(
					'id'       => $id,
					'image_id' => $id,
				),
			)
		);

		register_rest_route(
			$namespace,
			'/assignments/undo',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'undo_assignment' ),
				'permission_callback' => array( $this, 'can_use_panel' ),
				'args'                => array(
					'id'    => $id,
					'token' => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^[a-f0-9]{32}$',
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/preferencias',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_preferences' ),
				'permission_callback' => array( $this, 'can_use_panel' ),
				// Se guarda lo que venga: una preferencia por vez o las dos.
				'args'                => array(
					'modo_carga' => array(
						'type' => 'string',
						'enum' => Preferencias::MODOS,
					),
					'por_pagina' => array(
						'type' => 'integer',
						'enum' => Catalog::PAGE_SIZES,
					),
				),
			)
		);

		register_rest_route(
			$namespace,
			'/sku-matches',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'get_sku_matches' ),
				'permission_callback' => array( $this, 'can_use_panel' ),
				'args'                => array(
					'image_ids' => array(
						'required' => true,
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 50,
						'items'    => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
			)
		);
	}

	/**
	 * WordPress valida el nonce de la sesión REST antes de comprobar permisos.
	 */
	public function can_use_panel(): bool {
		return current_user_can( Plugin::CAPABILITY );
	}

	public function get_pending( \WP_REST_Request $request ): array {
		return $this->content->get_pending( (int) $request['after'], $this->get_catalog_filters( $request ), (string) $request['coverage'], (int) $request['per_page'] );
	}

	public function get_coverage( \WP_REST_Request $request ): array {
		return $this->content->get_coverage( (int) $request['after'], $this->get_catalog_filters( $request ) );
	}

	private function get_catalog_filters( \WP_REST_Request $request ): array {
		return array(
			'search'   => (string) $request['search'],
			'category' => (int) $request['category'],
			'brand'    => (int) $request['brand'],
			'status'   => (string) $request['status'],
		);
	}

	public function get_sku_matches( \WP_REST_Request $request ): array {
		return $this->content->get_sku_matches( $request['image_ids'] );
	}

	/**
	 * La REST y los addons pasan por la misma API pública del plugin.
	 */
	public function assign_image( \WP_REST_Request $request ): array|\WP_Error {
		return $this->plugin->asignar_imagen( (int) $request['id'], (int) $request['image_id'] );
	}

	public function undo_assignment( \WP_REST_Request $request ): array|\WP_Error {
		return $this->plugin->deshacer( (int) $request['id'], (string) $request['token'] );
	}

	public function save_preferences( \WP_REST_Request $request ): array|\WP_Error {
		$user = get_current_user_id();
		if ( null === $request['modo_carga'] && null === $request['por_pagina'] ) {
			return new \WP_Error( 'hupci_sin_preferencias', __( 'No llegó ninguna preferencia para guardar.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 400 ) );
		}
		if ( null !== $request['modo_carga'] ) {
			$modo = Preferencias::guardar_modo_carga( $user, (string) $request['modo_carga'] );
			if ( is_wp_error( $modo ) ) {
				return $modo;
			}
		}
		if ( null !== $request['por_pagina'] ) {
			$cantidad = Preferencias::guardar_por_pagina( $user, (int) $request['por_pagina'] );
			if ( is_wp_error( $cantidad ) ) {
				return $cantidad;
			}
		}

		return array(
			'modo_carga' => Preferencias::modo_carga( $user ),
			'por_pagina' => Preferencias::por_pagina( $user ),
		);
	}
}
