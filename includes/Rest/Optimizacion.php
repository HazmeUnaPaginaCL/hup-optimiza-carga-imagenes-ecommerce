<?php
/**
 * REST de la optimización WebP (hupci/v1/webp/…).
 *
 * Permisos: `manage_woocommerce` + `upload_files` para todo; además
 * `edit_post` sobre cada imagen que se modifica, `read_post` para la vista
 * previa y `edit_others_posts` para la cola, que recorre toda la biblioteca.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Rest;

use HUP\CargaImagenes\Optimizacion\Archivos;
use HUP\CargaImagenes\Optimizacion\Convertidor;
use HUP\CargaImagenes\Optimizacion\Modulo;
use HUP\CargaImagenes\Plugin;

defined( 'ABSPATH' ) || exit;

final class Optimizacion {

	private Modulo $modulo;

	public function __construct( Modulo $modulo ) {
		$this->modulo = $modulo;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$ns     = Plugin::REST_NAMESPACE;
		$puede  = array( $this, 'puede' );
		$imagen = array(
			'id' => array(
				'type'     => 'integer',
				'minimum'  => 1,
				'required' => true,
			),
		);

		register_rest_route(
			$ns,
			'/webp/estado',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'estado' ),
				'permission_callback' => $puede,
			)
		);

		register_rest_route(
			$ns,
			'/webp/ajustes',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn(): array => $this->modulo->ajustes->todos(),
					'permission_callback' => $puede,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'guardar_ajustes' ),
					'permission_callback' => $puede,
					'args'                => $this->args_ajustes(),
				),
			)
		);

		register_rest_route(
			$ns,
			'/webp/imagen',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'imagen' ),
				'permission_callback' => array( $this, 'puede_ver' ),
				'args'                => $imagen,
			)
		);

		register_rest_route(
			$ns,
			'/webp/convertir',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'convertir' ),
				'permission_callback' => array( $this, 'puede_editar' ),
				'args'                => $imagen,
			)
		);

		register_rest_route(
			$ns,
			'/webp/revertir',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'revertir' ),
				'permission_callback' => array( $this, 'puede_editar' ),
				'args'                => $imagen,
			)
		);

		register_rest_route(
			$ns,
			'/webp/excluir',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'excluir' ),
				'permission_callback' => array( $this, 'puede_editar' ),
				'args'                => $imagen + array(
					'excluir' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/webp/vista-previa',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'vista_previa' ),
				'permission_callback' => array( $this, 'puede_ver' ),
				'args'                => array(
					'id'      => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'calidad' => array(
						'type'     => 'integer',
						'minimum'  => 10,
						'maximum'  => 100,
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			$ns,
			'/webp/cola',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => fn(): array => $this->modulo->cola->estado(),
					'permission_callback' => array( $this, 'puede_todo' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'cola' ),
					'permission_callback' => array( $this, 'puede_todo' ),
					'args'                => array(
						'accion' => array(
							'type'     => 'string',
							'enum'     => array( 'iniciar', 'pausar', 'reanudar', 'cancelar' ),
							'required' => true,
						),
					),
				),
			)
		);
	}

	private function args_ajustes(): array {
		$booleano = array( 'type' => 'boolean' );
		$calidad  = array(
			'type'    => 'integer',
			'minimum' => 10,
			'maximum' => 100,
		);

		return array(
			'auto'              => $booleano,
			'calidad'           => $calidad,
			'respaldo'          => $booleano,
			'avif'              => $booleano,
			'reescribir'        => $booleano,
			'saltar_mas_pesado' => $booleano,
			'calidad_jpeg'      => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 100,
			),
			'exclusiones'       => array(
				'type'     => 'array',
				'maxItems' => 100,
				'items'    => array(
					'type'      => 'string',
					'maxLength' => 200,
				),
			),
			'etiqueta_formato'  => $booleano,
		);
	}

	// ── Permisos ─────────────────────────────────────────────────────────────

	public function puede(): bool {
		return current_user_can( Plugin::CAPABILITY ) && current_user_can( 'upload_files' );
	}

	public function puede_editar( \WP_REST_Request $request ): bool {
		return $this->puede() && current_user_can( 'edit_post', (int) $request['id'] );
	}

	public function puede_ver( \WP_REST_Request $request ): bool {
		$id = (int) $request['id'];

		return $this->puede() && ( 0 === $id || current_user_can( 'read_post', $id ) );
	}

	public function puede_todo(): bool {
		return $this->puede() && current_user_can( 'edit_others_posts' );
	}

	// ── Respuestas ───────────────────────────────────────────────────────────

	public function estado(): array {
		return array(
			'conflicto'  => Convertidor::conflicto(),
			'soporta'    => array(
				'webp' => Convertidor::soporta( 'image/webp' ),
				'avif' => Convertidor::soporta( 'image/avif' ),
			),
			'pendientes' => $this->modulo->convertidor->contar_pendientes(),
			'ahorro_kb'  => $this->modulo->ajustes->ahorro_kb(),
			'respaldos'  => $this->modulo->respaldos->estadisticas(),
			'cola'       => $this->modulo->cola->estado(),
		);
	}

	/** Lo que el panel necesita para ofrecer convertir, volver al original o excluir una imagen. */
	public function imagen( \WP_REST_Request $request ): array|\WP_Error {
		$id = (int) $request['id'];
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new \WP_Error( 'hupci_webp_no_adjunto', __( 'La imagen ya no existe.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 404 ) );
		}

		$archivo  = (string) get_attached_file( $id );
		$mime     = (string) get_post_mime_type( $id );
		$marcada  = $this->modulo->exclusiones->marcada( $id );
		$excluida = $this->modulo->exclusiones->excluida( $id );

		return array(
			'id'          => $id,
			'archivo'     => wp_basename( $archivo ),
			'miniatura'   => (string) wp_get_attachment_image_url( $id, 'thumbnail' ),
			'formato'     => strtoupper( str_replace( array( 'image/', 'jpeg' ), array( '', 'jpg' ), $mime ) ),
			'kb'          => is_file( $archivo ) ? (int) round( Archivos::bytes( $archivo ) / 1024 ) : 0,
			'convertible' => in_array( $mime, Convertidor::MIMES, true ),
			'respaldo'    => '' !== $this->modulo->respaldos->buscar( $id ),
			'excluida'    => $excluida,
			'por_patron'  => $excluida && ! $marcada,
			'editable'    => current_user_can( 'edit_post', $id ),
		);
	}

	public function guardar_ajustes( \WP_REST_Request $request ): array|\WP_Error {
		$cambios = array_intersect_key( $request->get_params(), $this->args_ajustes() );
		$antes   = $this->modulo->ajustes->get( 'exclusiones' );
		$guardado = $this->modulo->ajustes->guardar( $cambios );
		if ( ! is_wp_error( $guardado ) && $guardado['exclusiones'] !== $antes ) {
			Convertidor::olvidar_pendientes();
		}

		return $guardado;
	}

	public function convertir( \WP_REST_Request $request ): array|\WP_Error {
		return $this->modulo->convertidor->convertir( (int) $request['id'] );
	}

	public function revertir( \WP_REST_Request $request ): array|\WP_Error {
		$id = (int) $request['id'];

		return Convertidor::con_candado( $id, fn() => $this->modulo->respaldos->revertir( $id ) );
	}

	public function excluir( \WP_REST_Request $request ): array|\WP_Error {
		$id = (int) $request['id'];
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new \WP_Error( 'hupci_webp_no_adjunto', __( 'La imagen ya no existe.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 404 ) );
		}
		$this->modulo->exclusiones->marcar( $id, (bool) $request['excluir'] );
		Convertidor::olvidar_pendientes();

		return array(
			'id'       => $id,
			'excluida' => $this->modulo->exclusiones->excluida( $id ),
		);
	}

	public function vista_previa( \WP_REST_Request $request ): array|\WP_Error {
		return $this->modulo->vista_previa->generar( (int) $request['id'], (int) $request['calidad'] );
	}

	public function cola( \WP_REST_Request $request ): array|\WP_Error {
		$cola = $this->modulo->cola;

		return match ( (string) $request['accion'] ) {
			'iniciar'  => $cola->iniciar(),
			'pausar'   => $cola->pausar(),
			'reanudar' => $cola->reanudar(),
			default    => $cola->cancelar(),
		};
	}
}
