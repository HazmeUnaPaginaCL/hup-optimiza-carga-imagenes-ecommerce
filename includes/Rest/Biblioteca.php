<?php
/**
 * REST de la sección «Biblioteca» (hupci/v1/biblioteca/…).
 *
 * Permisos: lo que recorre o cambia toda la biblioteca pide `manage_woocommerce`
 * + `upload_files` + `edit_others_posts`, como la cola WebP. Los tamaños de
 * imagen valen para todo el sitio, así que cambiarlos o vaciarlos pide además
 * `manage_options` (lo mismo que Ajustes → Medios). Leer el historial pide solo
 * lo primero.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Rest;

use HUP\CargaImagenes\Optimizacion\Miniaturas;
use HUP\CargaImagenes\Optimizacion\Modulo;
use HUP\CargaImagenes\Plugin;

defined( 'ABSPATH' ) || exit;

final class Biblioteca {

	private Modulo $modulo;

	public function __construct( Modulo $modulo ) {
		$this->modulo = $modulo;
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		$ns      = Plugin::REST_NAMESPACE;
		$todo    = array( $this, 'puede_todo' );
		$tamanos = array( $this, 'puede_tamanos' );
		$cursor  = array(
			'type'    => 'integer',
			'minimum' => 0,
			'default' => 0,
		);
		$rutas   = array(
			'/biblioteca/inventario'      => array( 'GET', 'inventario', $todo, array( 'nuevo' => array( 'type' => 'boolean', 'default' => false ) ) ),
			'/biblioteca/tamanos'         => array(
				'POST',
				'guardar_tamanos',
				$tamanos,
				array(
					'desactivados' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'maxItems' => 100,
						'required' => true,
					),
					'propios'      => array(
						'type'     => 'array',
						'maxItems' => 20,
						'items'    => array(
							'type'       => 'object',
							'properties' => array(
								'nombre'  => array( 'type' => 'string', 'maxLength' => 40 ),
								'ancho'   => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 8000 ),
								'alto'    => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 8000 ),
								'recorte' => array( 'type' => 'boolean' ),
							),
						),
						'required' => true,
					),
					'maximo'       => array(
						'type'     => 'integer',
						'minimum'  => -1,
						'maximum'  => 8000,
						'required' => true,
					),
				),
			),
			'/biblioteca/tamanos/vaciar'  => array(
				'POST',
				'vaciar_tamano',
				$tamanos,
				array(
					'tamano'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'despues_de' => $cursor,
				),
			),
			'/biblioteca/regenerar'       => array( 'POST', 'regenerar', $todo, array( 'despues_de' => $cursor ) ),
			'/biblioteca/carpetas'        => array( 'GET', 'carpetas', $todo, array() ),
			'/biblioteca/huerfanas'       => array(
				'GET',
				'huerfanas',
				$todo,
				array(
					'carpeta' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			),
			'/biblioteca/huerfanas/borrar' => array(
				'POST',
				'borrar_huerfanas',
				$todo,
				array(
					'rutas' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'minItems' => 1,
						'maxItems' => 500,
						'required' => true,
					),
				),
			),
			'/biblioteca/integridad'      => array(
				'GET',
				'integridad',
				$todo,
				array(
					'etapa'      => array(
						'type'    => 'string',
						'enum'    => \HUP\CargaImagenes\Optimizacion\Integridad::ETAPAS,
						'default' => 'adjuntos',
					),
					'despues_de' => $cursor,
				),
			),
			'/biblioteca/reparar'         => array(
				'POST',
				'reparar',
				$todo,
				array(
					'tipo' => array(
						'type'     => 'string',
						'enum'     => array( 'sin_archivo', 'formato', 'sin_datos', 'faltan_tamanos', 'referencia_rota' ),
						'required' => true,
					),
					'id'   => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
					'de'   => array( 'type' => 'string', 'default' => '' ),
					'a'    => array( 'type' => 'string', 'default' => '' ),
				),
			),
			'/biblioteca/copias/borrar'   => array( 'POST', 'borrar_copias', $todo, array() ),
		);

		foreach ( $rutas as $ruta => [ $metodo, $callback, $permiso, $args ] ) {
			register_rest_route(
				$ns,
				$ruta,
				array(
					'methods'             => $metodo,
					'callback'            => array( $this, $callback ),
					'permission_callback' => $permiso,
					'args'                => $args,
				)
			);
		}

		register_rest_route(
			$ns,
			'/biblioteca/historial',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'historial' ),
					'permission_callback' => array( $this, 'puede' ),
					'args'                => array( 'antes_de' => $cursor ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'vaciar_historial' ),
					'permission_callback' => $todo,
				),
			)
		);
	}

	// ── Permisos ─────────────────────────────────────────────────────────────

	public function puede(): bool {
		return current_user_can( Plugin::CAPABILITY ) && current_user_can( 'upload_files' );
	}

	public function puede_todo(): bool {
		return $this->puede() && current_user_can( 'edit_others_posts' );
	}

	public function puede_tamanos(): bool {
		return $this->puede_todo() && current_user_can( 'manage_options' );
	}

	// ── Respuestas ───────────────────────────────────────────────────────────

	public function inventario( \WP_REST_Request $request ): array {
		$medida  = $this->modulo->inventario->medir( (bool) $request['nuevo'] );
		$tamanos = array();
		foreach ( $this->modulo->tamanos->lista() as $slug => $tamano ) {
			$uso       = $medida['tamanos'][ $slug ] ?? array(
				'count'      => 0,
				'bytes'      => 0,
				'sin_ahorro' => 0,
			);
			$tamanos[] = $tamano + array(
				'archivos'   => $uso['count'],
				'bytes'      => $uso['bytes'],
				// Solo cuando es la regla y no un par de fotos raras.
				'sin_ahorro' => $uso['count'] >= 5 && $uso['sin_ahorro'] / $uso['count'] >= 0.8,
			);
		}

		unset( $medida['tamanos'] );

		return array(
			'medida'    => $medida,
			'tamanos'   => $tamanos,
			'ajustes'   => $this->modulo->tamanos->ajustes(),
			'copias'    => $this->modulo->respaldos->estadisticas(),
			'ahorro_kb' => $this->modulo->ajustes->ahorro_kb(),
		);
	}

	public function guardar_tamanos( \WP_REST_Request $request ): array|\WP_Error {
		return $this->modulo->tamanos->guardar(
			array(
				'desactivados' => (array) $request['desactivados'],
				'propios'      => (array) $request['propios'],
				'maximo'       => (int) $request['maximo'],
			)
		);
	}

	public function vaciar_tamano( \WP_REST_Request $request ): array|\WP_Error {
		return $this->modulo->miniaturas->vaciar_tamano( (string) $request['tamano'], (int) $request['despues_de'] );
	}

	public function regenerar( \WP_REST_Request $request ): array {
		$despues = (int) $request['despues_de'];
		$lote    = $this->modulo->miniaturas->regenerar_lote( $despues );
		if ( 0 === $despues ) {
			$lote['total'] = $this->modulo->miniaturas->contar();
		}

		return $lote;
	}

	public function carpetas(): array {
		return Miniaturas::carpetas();
	}

	public function huerfanas( \WP_REST_Request $request ): array|\WP_Error {
		return $this->modulo->miniaturas->huerfanas( (string) $request['carpeta'] );
	}

	public function borrar_huerfanas( \WP_REST_Request $request ): array {
		return $this->modulo->miniaturas->borrar_huerfanas( array_map( 'strval', (array) $request['rutas'] ) );
	}

	public function integridad( \WP_REST_Request $request ): array|\WP_Error {
		return $this->modulo->integridad->revisar( (string) $request['etapa'], (int) $request['despues_de'] );
	}

	public function reparar( \WP_REST_Request $request ): array|\WP_Error {
		return $this->modulo->integridad->reparar( (string) $request['tipo'], (int) $request['id'], (string) $request['de'], (string) $request['a'] );
	}

	public function borrar_copias(): array {
		$antes    = $this->modulo->respaldos->estadisticas();
		$borradas = $this->modulo->respaldos->vaciar();
		$kb       = (int) round( $antes['bytes'] / 1024 );
		if ( $borradas ) {
			/* translators: %d: cantidad de copias. */
			$this->modulo->historial->anotar( 0, 'limpiar', 'ok', sprintf( _n( '%d copia de original', '%d copias de originales', $borradas, 'hup-optimiza-carga-imagenes-ecommerce' ), $borradas ), $kb );
			/**
			 * Se borraron archivos desde la biblioteca (tamaño desactivado, huérfanas o copias).
			 *
			 * @param string $tipo     'tamano', 'huerfanas' o 'copias'.
			 * @param int    $cantidad Archivos borrados.
			 * @param int    $kb       Kilobytes liberados.
			 */
			do_action( 'hupci_biblioteca_limpiada', 'copias', $borradas, $kb );
		}

		return array(
			'borradas' => $borradas,
			'copias'   => $this->modulo->respaldos->estadisticas(),
		);
	}

	public function historial( \WP_REST_Request $request ): array {
		return $this->modulo->historial->ultimas( (int) $request['antes_de'] );
	}

	public function vaciar_historial(): array {
		$this->modulo->historial->vaciar();

		return array( 'vaciado' => true );
	}
}
