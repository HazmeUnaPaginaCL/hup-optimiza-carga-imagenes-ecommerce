<?php
/**
 * Revisión de la biblioteca: que cada imagen tenga su archivo, su formato
 * correcto y sus miniaturas, y que el contenido no apunte a archivos que ya
 * no existen. Lo que tiene arreglo se repara desde el panel.
 *
 * La revisión va por etapas y lotes (el panel pide la siguiente cuando llega
 * la anterior): adjuntos → contenido → meta → otros (términos y opciones).
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Integridad {

	public const ETAPAS = array( 'adjuntos', 'contenido', 'meta', 'otros' );

	/** Formatos sin píxeles que medir: WordPress no les crea miniaturas. */
	private const VECTORES = array( 'image/svg+xml', 'image/svg' );

	/** Orden en que se busca un archivo equivalente para una referencia rota. */
	private const HERMANOS = array( 'webp', 'jpg', 'jpeg', 'png' );

	private Miniaturas $miniaturas;
	private Respaldos $respaldos;
	private Referencias $referencias;
	private Historial $historial;

	public function __construct( Miniaturas $miniaturas, Respaldos $respaldos, Referencias $referencias, Historial $historial ) {
		$this->miniaturas  = $miniaturas;
		$this->respaldos   = $respaldos;
		$this->referencias = $referencias;
		$this->historial   = $historial;
	}

	/**
	 * Un paso de la revisión.
	 *
	 * @return array{problemas:array<int,array<string,mixed>>,revisadas:int,etapa:string,cursor:int,fin:bool}|\WP_Error
	 *         `etapa`/`cursor` dicen qué pedir después; `fin` true al terminar la última etapa.
	 */
	public function revisar( string $etapa, int $despues_de ): array|\WP_Error {
		$paso = match ( $etapa ) {
			'adjuntos'  => $this->adjuntos( $despues_de ),
			'contenido' => $this->contenido( $despues_de ),
			'meta'      => $this->meta( $despues_de ),
			'otros'     => $this->otros(),
			default     => null,
		};
		if ( null === $paso ) {
			return new \WP_Error( 'hupci_etapa', __( 'Etapa de revisión desconocida.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 400 ) );
		}

		$fin = false;
		if ( $paso['terminada'] ) {
			$siguiente = array_search( $etapa, self::ETAPAS, true ) + 1;
			$fin       = ! isset( self::ETAPAS[ $siguiente ] );
			$etapa     = self::ETAPAS[ $siguiente ] ?? $etapa;
			$paso['cursor'] = 0;
		}

		return array(
			'problemas' => $paso['problemas'],
			'revisadas' => $paso['revisadas'],
			'etapa'     => $etapa,
			'cursor'    => $paso['cursor'],
			'fin'       => $fin,
		);
	}

	// ── Adjuntos ─────────────────────────────────────────────────────────────

	private function adjuntos( int $despues_de ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- recorrido por lotes de la biblioteca.
		$filas = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_mime_type, m.meta_value AS archivo FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file'
				WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND p.ID > %d
				ORDER BY p.ID ASC LIMIT 100",
				'image/%',
				$despues_de
			)
		);

		$base      = trailingslashit( wp_upload_dir()['basedir'] );
		$problemas = array();
		$cursor    = $despues_de;
		foreach ( $filas as $fila ) {
			$id       = (int) $fila->ID;
			$cursor   = $id;
			$relativa = ltrim( (string) $fila->archivo, '/' );
			$ruta     = $base . $relativa;
			$titulo   = '' !== (string) $fila->post_title ? (string) $fila->post_title : wp_basename( $relativa );
			$item     = array(
				'id'     => $id,
				'titulo' => $titulo,
				'enlace' => current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : '',
			);

			if ( ! is_file( $ruta ) ) {
				$con_copia   = '' !== $this->respaldos->buscar( $id );
				$problemas[] = $item + array(
					'tipo'      => 'sin_archivo',
					'detalle'   => $con_copia
						? __( 'Falta el archivo. Hay una copia del original para recuperarla.', 'hup-optimiza-carga-imagenes-ecommerce' )
						/* translators: %s: ruta del archivo. */
						: sprintf( __( 'Falta %s. Vuelve a subir la imagen o bórrala de la biblioteca.', 'hup-optimiza-carga-imagenes-ecommerce' ), $relativa ),
					'reparable' => $con_copia,
				);
				continue;
			}

			$real = wp_check_filetype( $ruta )['type'];
			if ( $real && $real !== $fila->post_mime_type ) {
				$problemas[] = $item + array(
					'tipo'      => 'formato',
					/* translators: 1: formato guardado, 2: formato del archivo. */
					'detalle'   => sprintf( __( 'Registrada como %1$s, pero el archivo es %2$s.', 'hup-optimiza-carga-imagenes-ecommerce' ), $fila->post_mime_type, $real ),
					'reparable' => true,
				);
			}
			if ( in_array( strtolower( (string) $fila->post_mime_type ), self::VECTORES, true ) ) {
				continue;
			}

			$meta = wp_get_attachment_metadata( $id );
			if ( ! is_array( $meta ) || empty( $meta['width'] ) ) {
				$problemas[] = $item + array(
					'tipo'      => 'sin_datos',
					'detalle'   => __( 'Sin medidas ni miniaturas registradas.', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'reparable' => true,
				);
				continue;
			}

			$dir     = trailingslashit( dirname( $ruta ) );
			$faltan  = array();
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $slug => $size ) {
				if ( ! empty( $size['file'] ) && ! is_file( $dir . $size['file'] ) ) {
					$faltan[] = (string) $slug;
				}
			}
			if ( $faltan ) {
				$problemas[] = $item + array(
					'tipo'      => 'faltan_tamanos',
					/* translators: %s: lista de tamaños. */
					'detalle'   => sprintf( __( 'Faltan las miniaturas: %s.', 'hup-optimiza-carga-imagenes-ecommerce' ), implode( ', ', $faltan ) ),
					'reparable' => true,
				);
			}
		}

		return array(
			'problemas' => $problemas,
			'revisadas' => count( $filas ),
			'cursor'    => $cursor,
			'terminada' => count( $filas ) < 100,
		);
	}

	// ── Referencias rotas ────────────────────────────────────────────────────

	/** Lo que aparece en el contenido como dirección de la carpeta de subidas, sin el dominio. */
	private static function prefijo(): string {
		return (string) preg_replace( '#^https?://[^/]+#i', '', trailingslashit( wp_upload_dir()['baseurl'] ) );
	}

	/**
	 * Dominios de este sitio (sin «www.»). Una dirección de otro dominio con la
	 * misma ruta (woocommerce.com/wp-content/uploads/…) no es de esta biblioteca.
	 *
	 * @return array<string,true>
	 */
	private static function dominios(): array {
		$dominios = array();
		foreach ( array( home_url(), site_url(), wp_upload_dir()['baseurl'] ) as $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( '' !== $host ) {
				$dominios[ (string) preg_replace( '/^www\./', '', $host ) ] = true;
			}
		}

		return $dominios;
	}

	private function contenido( int $despues_de ): array {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( self::prefijo() ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- recorrido por lotes del contenido que nombra la carpeta de subidas.
		$filas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('revision', 'attachment') AND (post_content LIKE %s OR post_excerpt LIKE %s) ORDER BY ID ASC LIMIT 100", $despues_de, $like, $like ) );

		$problemas = array();
		foreach ( $filas as $fila ) {
			/* translators: %s: título de la página o producto. */
			$donde     = sprintf( __( 'En «%s»', 'hup-optimiza-carga-imagenes-ecommerce' ), '' !== (string) $fila->post_title ? $fila->post_title : '#' . $fila->ID );
			$problemas = array_merge( $problemas, $this->rotas( $fila->post_content . ' ' . $fila->post_excerpt, $donde, (int) $fila->ID ) );
		}

		return array(
			'problemas' => $problemas,
			'revisadas' => count( $filas ),
			'cursor'    => $filas ? (int) end( $filas )->ID : $despues_de,
			'terminada' => count( $filas ) < 100,
		);
	}

	private function meta( int $despues_de ): array {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( str_replace( '/', '\\/', self::prefijo() ) ) . '%';
		$sin  = '%' . $wpdb->esc_like( self::prefijo() ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- recorrido por lotes de los meta que nombran la carpeta de subidas.
		$filas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_id > %d AND meta_key NOT IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes') AND (meta_value LIKE %s OR meta_value LIKE %s) ORDER BY meta_id ASC LIMIT 300", $despues_de, $sin, $like ) );

		$problemas = array();
		foreach ( $filas as $fila ) {
			$titulo = get_the_title( (int) $fila->post_id );
			/* translators: %s: título de la página o producto. */
			$donde     = sprintf( __( 'En los campos de «%s»', 'hup-optimiza-carga-imagenes-ecommerce' ), '' !== $titulo ? $titulo : '#' . $fila->post_id );
			$problemas = array_merge( $problemas, $this->rotas( (string) $fila->meta_value, $donde, (int) $fila->post_id ) );
		}

		return array(
			'problemas' => $problemas,
			'revisadas' => count( $filas ),
			'cursor'    => $filas ? (int) end( $filas )->meta_id : $despues_de,
			'terminada' => count( $filas ) < 300,
		);
	}

	private function otros(): array {
		global $wpdb;
		$like     = '%' . $wpdb->esc_like( str_replace( '/', '\\/', self::prefijo() ) ) . '%';
		$sin      = '%' . $wpdb->esc_like( self::prefijo() ) . '%';
		$sin_tr   = $wpdb->esc_like( '_transient_' ) . '%';
		$sin_site = $wpdb->esc_like( '_site_transient_' ) . '%';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- términos y opciones que nombran la carpeta de subidas.
		$terminos = (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_value LIKE %s OR meta_value LIKE %s", $sin, $like ) );
		$opciones = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND (option_value LIKE %s OR option_value LIKE %s)", $sin_tr, $sin_site, $sin, $like ) );
		// phpcs:enable

		$problemas = array();
		foreach ( $terminos as $valor ) {
			$problemas = array_merge( $problemas, $this->rotas( (string) $valor, __( 'En una categoría, marca o etiqueta', 'hup-optimiza-carga-imagenes-ecommerce' ) ) );
		}
		foreach ( $opciones as $fila ) {
			/* translators: %s: nombre de la opción de WordPress. */
			$problemas = array_merge( $problemas, $this->rotas( (string) $fila->option_value, sprintf( __( 'En la opción %s', 'hup-optimiza-carga-imagenes-ecommerce' ), $fila->option_name ) ) );
		}

		return array(
			'problemas' => $problemas,
			'revisadas' => count( $terminos ) + count( $opciones ),
			'cursor'    => 0,
			'terminada' => true,
		);
	}

	/**
	 * Archivos de la biblioteca (raíz o año/mes) nombrados en $texto que ya no
	 * existen. Si hay uno con el mismo nombre y otra extensión (foto.jpg →
	 * foto.webp), la referencia se puede repuntar.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function rotas( string $texto, string $donde, int $post = 0 ): array {
		$texto  = str_replace( '\\/', '/', $texto );
		// El dominio que va antes (si lo hay) decide si la dirección es de este sitio.
		$patron = '#(?://([a-z0-9.\-]+(?::\d+)?))?' . preg_quote( self::prefijo(), '#' ) . '((?:\d{4}/\d{2}/)?[^/"\'\s<>()\\\\?\#,]+?\.(?:jpe?g|png|webp|gif|avif))(?![a-z0-9])#i';
		if ( ! preg_match_all( $patron, $texto, $m, PREG_SET_ORDER ) ) {
			return array();
		}
		$dominios = self::dominios();
		$propias  = array();
		foreach ( $m as $coincidencia ) {
			$host = strtolower( (string) preg_replace( array( '/:\d+$/', '/^www\./' ), '', $coincidencia[1] ) );
			if ( '' === $host || isset( $dominios[ $host ] ) ) {
				$propias[] = $coincidencia[2];
			}
		}

		$base      = trailingslashit( wp_upload_dir()['basedir'] );
		$problemas = array();
		foreach ( array_unique( $propias ) as $relativa ) {
			$relativa = rawurldecode( $relativa );
			if ( is_file( $base . $relativa ) ) {
				continue;
			}
			$hermano = '';
			foreach ( self::HERMANOS as $ext ) {
				$candidato = (string) preg_replace( '/\.[a-z0-9]+$/i', '.' . $ext, $relativa );
				if ( $candidato !== $relativa && is_file( $base . $candidato ) ) {
					$hermano = $candidato;
					break;
				}
			}
			$problemas[] = array(
				'tipo'      => 'referencia_rota',
				'id'        => 0,
				'titulo'    => wp_basename( $relativa ),
				'enlace'    => $post && current_user_can( 'edit_post', $post ) ? (string) get_edit_post_link( $post, 'raw' ) : '',
				'detalle'   => $donde . '. ' . ( '' !== $hermano
					/* translators: %s: nombre del archivo que la reemplaza. */
					? sprintf( __( 'Se puede apuntar a %s.', 'hup-optimiza-carga-imagenes-ecommerce' ), wp_basename( $hermano ) )
					: __( 'No hay un archivo equivalente: cambia la imagen a mano.', 'hup-optimiza-carga-imagenes-ecommerce' ) ),
				'reparable' => '' !== $hermano,
				'de'        => $relativa,
				'a'         => $hermano,
			);
		}

		return $problemas;
	}

	// ── Reparar ──────────────────────────────────────────────────────────────

	/** @return array{mensaje:string}|\WP_Error */
	public function reparar( string $tipo, int $id, string $de = '', string $a = '' ): array|\WP_Error {
		if ( 'referencia_rota' === $tipo ) {
			return $this->repuntar( $de, $a );
		}
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new \WP_Error( 'hupci_webp_no_adjunto', __( 'La imagen ya no existe.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 404 ) );
		}

		$resultado = match ( $tipo ) {
			'formato'                     => Convertidor::con_candado( $id, static fn() => self::corregir_formato( $id ) ),
			'sin_datos', 'faltan_tamanos' => $this->miniaturas->regenerar( $id ),
			'sin_archivo'                 => Convertidor::con_candado( $id, fn() => $this->respaldos->revertir( $id ) ),
			default                       => new \WP_Error( 'hupci_tipo', __( 'Tipo de problema desconocido.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 400 ) ),
		};
		if ( is_wp_error( $resultado ) ) {
			return $resultado;
		}

		// Comprobar en vez de suponer: una reparación que no arregla nada volvería en cada revisión.
		if ( 'sin_datos' === $tipo && empty( wp_get_attachment_metadata( $id )['width'] ) ) {
			return new \WP_Error( 'hupci_sin_medidas', __( 'WordPress no puede leer las medidas de este archivo. Vuelve a subir la imagen.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 500 ) );
		}

		$mensaje = match ( $tipo ) {
			'formato'     => __( 'Formato corregido.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sin_archivo' => __( 'Recuperada desde la copia del original.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			default       => __( 'Miniaturas creadas de nuevo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
		};
		$this->historial->anotar( $id, 'reparar', 'ok', $mensaje );
		Inventario::olvidar();

		return array( 'mensaje' => $mensaje );
	}

	private static function corregir_formato( int $id ): true|\WP_Error {
		$archivo = (string) get_attached_file( $id );
		$real    = is_file( $archivo ) ? wp_check_filetype( $archivo )['type'] : false;
		if ( ! $real ) {
			return new \WP_Error( 'hupci_formato', __( 'No se pudo reconocer el formato del archivo.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 500 ) );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post no cambia post_mime_type de un adjunto; se limpia la caché después.
		$wpdb->update( $wpdb->posts, array( 'post_mime_type' => $real ), array( 'ID' => $id ) );
		clean_post_cache( $id );

		return true;
	}

	/** Cambia una referencia rota por el archivo equivalente que sí existe. */
	private function repuntar( string $de, string $a ): array|\WP_Error {
		$base   = trailingslashit( wp_upload_dir()['basedir'] );
		$valida = static fn( string $r ): bool => (bool) preg_match( '#^(?:\d{4}/\d{2}/)?[^/\\\\]+\.(?:jpe?g|png|webp|gif|avif)$#i', $r ) && ! str_contains( $r, '..' );
		if ( ! $valida( $de ) || ! $valida( $a ) || is_file( $base . $de ) || ! is_file( $base . $a ) || dirname( $de ) !== dirname( $a ) ) {
			return new \WP_Error( 'hupci_referencia', __( 'Esta referencia ya no se puede reparar. Vuelve a revisar la biblioteca.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 409 ) );
		}

		$cambios = $this->referencias->reescribir( array( $de => $a ), true );
		/* translators: 1: archivo que faltaba, 2: archivo nuevo, 3: cantidad de lugares. */
		$mensaje = sprintf( _n( '%1$s → %2$s en %3$d lugar.', '%1$s → %2$s en %3$d lugares.', $cambios, 'hup-optimiza-carga-imagenes-ecommerce' ), wp_basename( $de ), wp_basename( $a ), $cambios );
		$this->historial->anotar( 0, 'reparar', 'ok', $mensaje );

		return array( 'mensaje' => $mensaje );
	}
}
