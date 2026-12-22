<?php
/**
 * Miniaturas: regenerarlas, vaciar un tamaño desactivado y limpiar las huérfanas.
 *
 * Ninguna de estas operaciones borra un archivo cuyo nombre aparece en el
 * contenido, los meta o las opciones (Referencias::mencionados): una miniatura
 * pegada a mano en una página se quedaría rota. Regenerar nunca borra nada;
 * las miniaturas viejas que deja quedan como huérfanas para revisarlas aquí.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Miniaturas {

	/** Nombre de una miniatura generada: «foto-300x200.jpg». */
	public const PATRON = '/-\d+x\d+\.(?:jpe?g|png|webp|gif|avif)$/i';

	/** Formatos de imagen que tienen miniaturas (SVG no). */
	public const MIMES = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' );

	/** Segundos de trabajo por petición. */
	private const PRESUPUESTO = 15;

	private Tamanos $tamanos;
	private Historial $historial;
	private Ajustes $ajustes;

	public function __construct( Tamanos $tamanos, Historial $historial, Ajustes $ajustes ) {
		$this->tamanos   = $tamanos;
		$this->historial = $historial;
		$this->ajustes   = $ajustes;
	}

	// ── Regenerar ────────────────────────────────────────────────────────────

	public function contar(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- conteo puntual al empezar una regeneración.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN (%s, %s, %s, %s, %s)", self::MIMES[0], self::MIMES[1], self::MIMES[2], self::MIMES[3], self::MIMES[4] ) );
	}

	/**
	 * Regenera las imágenes que siguen a $despues_de (por ID) hasta agotar el presupuesto.
	 *
	 * @return array{hechas:int,errores:array<int,array{id:int,mensaje:string}>,cursor:int,fin:bool}
	 */
	public function regenerar_lote( int $despues_de ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- recorrido por lotes de la biblioteca.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type IN (%s, %s, %s, %s, %s) AND ID > %d ORDER BY ID ASC LIMIT 20", self::MIMES[0], self::MIMES[1], self::MIMES[2], self::MIMES[3], self::MIMES[4], $despues_de ) ) );

		$inicio  = microtime( true );
		$hechas  = 0;
		$errores = array();
		$cursor  = $despues_de;
		foreach ( $ids as $id ) {
			if ( $hechas && microtime( true ) - $inicio > self::PRESUPUESTO ) {
				break;
			}
			$cursor    = $id;
			$resultado = $this->regenerar( $id );
			++$hechas;
			if ( is_wp_error( $resultado ) ) {
				$errores[] = array(
					'id'      => $id,
					'mensaje' => $resultado->get_error_message(),
				);
				$this->historial->anotar( $id, 'regenerar', 'error', $resultado->get_error_message() );
			}
		}

		$fin = count( $ids ) < 20 && $cursor === ( $ids ? end( $ids ) : $despues_de );
		if ( $fin ) {
			Inventario::olvidar();
		}

		return array(
			'hechas'  => $hechas,
			'errores' => $errores,
			'cursor'  => $cursor,
			'fin'     => $fin,
		);
	}

	/**
	 * Vuelve a crear las miniaturas de una imagen con los tamaños de hoy.
	 *
	 * Parte del archivo actual (el «-scaled» si lo hay) con el límite de subida
	 * apagado, para no achicar otra vez lo ya achicado, y conserva el original
	 * completo. No borra miniaturas viejas: quedan como huérfanas.
	 */
	public function regenerar( int $id ): true|\WP_Error {
		return Convertidor::con_candado(
			$id,
			static function () use ( $id ): true|\WP_Error {
				Convertidor::cargar_herramientas();
				$archivo = (string) get_attached_file( $id );
				if ( '' === $archivo || ! is_file( $archivo ) ) {
					/* translators: %s: nombre del archivo. */
					return new \WP_Error( 'hupci_sin_archivo', sprintf( __( 'No se encontró el archivo %s.', 'hup-optimiza-carga-imagenes-ecommerce' ), wp_basename( $archivo ) ), array( 'status' => 404 ) );
				}

				$antes = wp_get_attachment_metadata( $id );
				add_filter( 'big_image_size_threshold', '__return_false', 999 );
				try {
					$meta = wp_generate_attachment_metadata( $id, $archivo );
				} finally {
					remove_filter( 'big_image_size_threshold', '__return_false', 999 );
				}
				if ( ! is_array( $meta ) || empty( $meta['width'] ) ) {
					return new \WP_Error( 'hupci_regenerar', __( 'WordPress no pudo leer esta imagen para crear sus miniaturas.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 500 ) );
				}
				if ( is_array( $antes ) && ! empty( $antes['original_image'] ) ) {
					$meta['original_image'] = $antes['original_image'];
				}
				wp_update_attachment_metadata( $id, $meta );

				return true;
			}
		);
	}

	// ── Vaciar un tamaño desactivado ─────────────────────────────────────────

	/**
	 * Borra los archivos de un tamaño ya desactivado y lo quita de los metadatos.
	 * Se puede deshacer: activarlo otra vez y regenerar.
	 *
	 * @return array{revisadas:int,borradas:int,conservadas:int,bytes:int,cursor:int,fin:bool}|\WP_Error
	 */
	public function vaciar_tamano( string $slug, int $despues_de ): array|\WP_Error {
		$slug = sanitize_key( $slug );
		if ( '' === $slug || ! $this->tamanos->desactivado( $slug ) ) {
			return new \WP_Error( 'hupci_tamano_activo', __( 'Primero desactiva el tamaño y guarda los cambios.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 409 ) );
		}

		global $wpdb;
		$like = '%' . $wpdb->esc_like( '"' . $slug . '"' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- recorrido por lotes de los adjuntos que tienen este tamaño.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attachment_metadata' AND meta_value LIKE %s AND post_id > %d ORDER BY post_id ASC LIMIT 100", $like, $despues_de ) ) );

		// Primero se juntan los candidatos del lote para revisar las menciones de una vez.
		$base       = trailingslashit( wp_upload_dir()['basedir'] );
		$candidatos = array();
		foreach ( $ids as $id ) {
			$meta = wp_get_attachment_metadata( $id );
			$file = is_array( $meta ) ? (string) ( $meta['sizes'][ $slug ]['file'] ?? '' ) : '';
			if ( '' !== $file && ! empty( $meta['file'] ) ) {
				$candidatos[ $id ] = $file;
			}
		}
		$mencionados = Referencias::mencionados( array_values( $candidatos ) );

		$borradas    = 0;
		$conservadas = 0;
		$bytes       = 0;
		foreach ( $candidatos as $id => $file ) {
			if ( isset( $mencionados[ strtolower( $file ) ] ) ) {
				++$conservadas;
				continue;
			}
			$hecho = Convertidor::con_candado(
				$id,
				static function () use ( $id, $slug, $file, $base, &$borradas, &$bytes ): bool {
					$meta = wp_get_attachment_metadata( $id );
					if ( ! is_array( $meta ) || ( $meta['sizes'][ $slug ]['file'] ?? '' ) !== $file ) {
						return false;
					}
					$ruta = $base . trailingslashit( dirname( (string) $meta['file'] ) ) . $file;
					unset( $meta['sizes'][ $slug ] );
					// Otro tamaño o el principal pueden usar el mismo archivo.
					$compartido = wp_basename( (string) $meta['file'] ) === $file || in_array( $file, array_column( (array) $meta['sizes'], 'file' ), true );
					if ( ! $compartido ) {
						$peso = Archivos::bytes( $ruta );
						if ( ! Archivos::borrar( $ruta ) ) {
							return false;
						}
						$bytes += $peso;
						++$borradas;
					}
					wp_update_attachment_metadata( $id, $meta );

					return true;
				}
			);
			if ( true !== $hecho ) {
				++$conservadas;
			}
		}

		$fin = count( $ids ) < 100;
		$kb  = (int) round( $bytes / 1024 );
		$this->ajustes->sumar_limpieza( $kb );
		if ( $borradas ) {
			/* translators: 1: cantidad de archivos, 2: nombre del tamaño. */
			$this->historial->anotar( 0, 'limpiar', 'ok', sprintf( __( '%1$d archivos del tamaño %2$s', 'hup-optimiza-carga-imagenes-ecommerce' ), $borradas, $slug ), $kb );
			/**
			 * Se borraron archivos desde la biblioteca (tamaño desactivado, huérfanas o copias).
			 *
			 * @param string $tipo     'tamano', 'huerfanas' o 'copias'.
			 * @param int    $cantidad Archivos borrados.
			 * @param int    $kb       Kilobytes liberados.
			 */
			do_action( 'hupci_biblioteca_limpiada', 'tamano', $borradas, $kb );
		}
		if ( $fin ) {
			Inventario::olvidar();
		}

		return array(
			'revisadas'   => count( $ids ),
			'borradas'    => $borradas,
			'conservadas' => $conservadas,
			'bytes'       => $bytes,
			'cursor'      => $ids ? end( $ids ) : $despues_de,
			'fin'         => $fin,
		);
	}

	// ── Huérfanas ────────────────────────────────────────────────────────────

	/**
	 * Carpetas que se revisan: la raíz de subidas y las de año/mes. Las demás
	 * (copias de este plugin, Bricks, Elementor, WooCommerce…) no son de la
	 * biblioteca y no se tocan.
	 *
	 * @return string[] Rutas relativas ('' es la raíz).
	 */
	public static function carpetas(): array {
		$base     = wp_upload_dir()['basedir'];
		$carpetas = array( '' );
		foreach ( (array) glob( $base . '/[0-9][0-9][0-9][0-9]/[0-9][0-9]', GLOB_ONLYDIR ) as $dir ) {
			$carpetas[] = substr( wp_normalize_path( (string) $dir ), strlen( wp_normalize_path( $base ) ) + 1 );
		}
		sort( $carpetas );

		return $carpetas;
	}

	public static function carpeta_valida( string $carpeta ): bool {
		return '' === $carpeta || (bool) preg_match( '#^\d{4}/\d{2}$#', $carpeta );
	}

	/**
	 * Nombres de archivo (en minúsculas) que pertenecen a algún adjunto de esa
	 * carpeta: principal, miniaturas, original completo, versiones guardadas
	 * por el editor de imágenes y el AVIF que crea la conversión.
	 *
	 * @return array<string,true>
	 */
	private function conocidos( string $carpeta ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- adjuntos de una carpeta, por su ruta guardada.
		$ids = '' === $carpeta
			? $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value NOT LIKE %s", '%/%' ) )
			: $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE %s", $wpdb->esc_like( $carpeta . '/' ) . '%' ) );
		// phpcs:enable
		$ids = array_map( 'intval', (array) $ids );

		$nombres = array();
		foreach ( array_chunk( $ids, 200 ) as $grupo ) {
			update_meta_cache( 'post', $grupo );
			foreach ( $grupo as $id ) {
				$propios = array( (string) get_post_meta( $id, '_wp_attached_file', true ) );
				$meta    = wp_get_attachment_metadata( $id );
				if ( is_array( $meta ) ) {
					$propios[] = (string) ( $meta['original_image'] ?? '' );
					foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
						$propios[] = (string) ( $size['file'] ?? '' );
					}
				}
				foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) {
					$propios[] = is_array( $size ) ? (string) ( $size['file'] ?? '' ) : '';
				}
				foreach ( array_filter( $propios ) as $archivo ) {
					$nombre             = strtolower( wp_basename( $archivo ) );
					$avif               = (string) preg_replace( '/\.[^.]+$/', '.avif', $nombre );
					$nombres[ $nombre ] = true;
					$nombres[ $avif ]   = true;
				}
			}
		}

		return $nombres;
	}

	/**
	 * Miniaturas de una carpeta que no pertenecen a ningún adjunto.
	 *
	 * @return array<int,array{ruta:string,kb:int,en_uso:bool}>|\WP_Error
	 */
	public function huerfanas( string $carpeta ): array|\WP_Error {
		if ( ! self::carpeta_valida( $carpeta ) ) {
			return new \WP_Error( 'hupci_carpeta', __( 'Carpeta no válida.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 400 ) );
		}
		$dir = untrailingslashit( wp_upload_dir()['basedir'] . ( '' === $carpeta ? '' : '/' . $carpeta ) );
		if ( ! is_dir( $dir ) ) {
			return array();
		}

		$conocidos = null;
		$sueltas   = array();
		foreach ( Archivos::buscar( $dir . '/*' ) as $archivo ) {
			$nombre = wp_basename( $archivo );
			if ( ! preg_match( self::PATRON, $nombre ) ) {
				continue;
			}
			$conocidos ??= $this->conocidos( $carpeta );
			if ( ! isset( $conocidos[ strtolower( $nombre ) ] ) ) {
				$sueltas[ $nombre ] = $archivo;
			}
		}
		if ( ! $sueltas ) {
			return array();
		}

		$mencionados = Referencias::mencionados( array_keys( $sueltas ) );
		$lista       = array();
		foreach ( $sueltas as $nombre => $archivo ) {
			$lista[] = array(
				'ruta'   => ( '' === $carpeta ? '' : $carpeta . '/' ) . $nombre,
				'kb'     => (int) ceil( Archivos::bytes( $archivo ) / 1024 ),
				'en_uso' => isset( $mencionados[ strtolower( $nombre ) ] ),
			);
		}

		return $lista;
	}

	/**
	 * Borra miniaturas huérfanas. Cada ruta se vuelve a comprobar aquí: que
	 * esté en una carpeta de la biblioteca, que tenga nombre de miniatura, que
	 * ningún adjunto la reclame y que nada la mencione.
	 *
	 * @param string[] $rutas Rutas relativas a la carpeta de subidas.
	 * @return array{borradas:int,saltadas:int,bytes:int,rutas:string[]} `rutas`: las que se borraron.
	 */
	public function borrar_huerfanas( array $rutas ): array {
		$base     = wp_normalize_path( (string) realpath( wp_upload_dir()['basedir'] ) );
		$por_dir  = array();
		$saltadas = 0;
		foreach ( $rutas as $ruta ) {
			$ruta    = ltrim( wp_normalize_path( (string) $ruta ), '/' );
			$carpeta = str_contains( $ruta, '/' ) ? dirname( $ruta ) : '';
			$nombre  = wp_basename( $ruta );
			$real    = realpath( $base . '/' . $ruta );
			$valida  = self::carpeta_valida( $carpeta ) && preg_match( self::PATRON, $nombre ) && false !== $real
				&& wp_normalize_path( $real ) === $base . '/' . $ruta && is_file( $real );
			if ( $valida ) {
				$por_dir[ $carpeta ][ $nombre ] = array( $real, $ruta );
			} else {
				++$saltadas;
			}
		}

		$borradas = 0;
		$bytes    = 0;
		$hechas   = array();
		foreach ( $por_dir as $carpeta => $archivos ) {
			$conocidos   = $this->conocidos( (string) $carpeta );
			$mencionados = Referencias::mencionados( array_keys( $archivos ) );
			foreach ( $archivos as $nombre => [ $real, $ruta ] ) {
				$clave = strtolower( (string) $nombre );
				if ( isset( $conocidos[ $clave ] ) || isset( $mencionados[ $clave ] ) ) {
					++$saltadas;
					continue;
				}
				$peso = Archivos::bytes( $real );
				if ( Archivos::borrar( $real ) ) {
					++$borradas;
					$bytes   += $peso;
					$hechas[] = $ruta;
				} else {
					++$saltadas;
				}
			}
		}

		$kb = (int) round( $bytes / 1024 );
		$this->ajustes->sumar_limpieza( $kb );
		if ( $borradas ) {
			/* translators: %d: cantidad de archivos. */
			$this->historial->anotar( 0, 'limpiar', 'ok', sprintf( _n( '%d miniatura huérfana', '%d miniaturas huérfanas', $borradas, 'hup-optimiza-carga-imagenes-ecommerce' ), $borradas ), $kb );
			/**
			 * Se borraron archivos desde la biblioteca (tamaño desactivado, huérfanas o copias).
			 *
			 * @param string $tipo     'tamano', 'huerfanas' o 'copias'.
			 * @param int    $cantidad Archivos borrados.
			 * @param int    $kb       Kilobytes liberados.
			 */
			do_action( 'hupci_biblioteca_limpiada', 'huerfanas', $borradas, $kb );
		}

		return array(
			'borradas' => $borradas,
			'saltadas' => $saltadas,
			'bytes'    => $bytes,
			'rutas'    => $hechas,
		);
	}
}
