<?php
/**
 * Núcleo de la conversión a WebP.
 *
 * Codifica con WP_Image_Editor (respeta la orientación EXIF y los perfiles de
 * color, y usa Imagick si está). GD directo queda para dos casos que el editor
 * no cubre: WebP sin pérdida (PNG con transparencia) y servidores cuyo editor
 * rechaza el archivo. Solo convierte JPG y PNG.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Convertidor {

	/** La conversión se probó y el WebP pesaba más: se conserva el original. */
	public const META_OMITIDA = '_hupci_webp_omitida';

	public const MIMES = array( 'image/jpeg', 'image/png' );

	private const PENDIENTES = 'hupci_webp_pendientes';

	private Ajustes $ajustes;
	private Calidad $calidad;
	private Exclusiones $exclusiones;
	private Respaldos $respaldos;
	private Referencias $referencias;

	public function __construct( Ajustes $ajustes, Calidad $calidad, Exclusiones $exclusiones, Respaldos $respaldos, Referencias $referencias ) {
		$this->ajustes     = $ajustes;
		$this->calidad     = $calidad;
		$this->exclusiones = $exclusiones;
		$this->respaldos   = $respaldos;
		$this->referencias = $referencias;
	}

	/** wp-admin/includes/image.php no se carga en WP-Cron ni en la REST. */
	public static function cargar_herramientas(): void {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
	}

	/** ¿El plugin WebP de origen está activo? Entonces este módulo no convierte. */
	public static function conflicto(): bool {
		return defined( 'WEBP_CONVERTER_VERSION' );
	}

	public static function soporta( string $mime ): bool {
		return (bool) wp_image_editor_supports( array( 'mime_type' => $mime ) );
	}

	public static function olvidar_pendientes(): void {
		delete_transient( self::PENDIENTES );
	}

	// ── Pendientes ───────────────────────────────────────────────────────────

	/**
	 * IDs de adjuntos que siguen en JPG o PNG, sin los omitidos ni los excluidos.
	 *
	 * @return int[]
	 */
	public function pendientes( int $limite = 0, int $antes_de = 0 ): array {
		global $wpdb;

		// Con patrones, el límite se aplica después de filtrar por nombre.
		$patrones = (bool) $this->exclusiones->patrones();
		$tope     = $limite > 0 && ! $patrones ? $limite : PHP_INT_MAX;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- una sola consulta indexada; contar_pendientes() guarda el total en un transient.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} x ON x.post_id = p.ID AND x.meta_key = %s
				WHERE p.post_type = 'attachment' AND p.post_mime_type IN (%s, %s)
				AND m.meta_id IS NULL AND x.meta_id IS NULL AND p.ID < %d
				ORDER BY p.ID DESC LIMIT %d",
				self::META_OMITIDA,
				Exclusiones::META,
				self::MIMES[0],
				self::MIMES[1],
				$antes_de > 0 ? $antes_de : PHP_INT_MAX,
				$tope
			)
		);
		$ids = array_map( 'intval', (array) $ids );
		if ( $patrones ) {
			$ids = array_values( array_filter( $ids, fn( int $id ): bool => ! $this->exclusiones->excluida( $id ) ) );
			if ( $limite > 0 ) {
				$ids = array_slice( $ids, 0, $limite );
			}
		}

		return $ids;
	}

	public function contar_pendientes(): int {
		$cache = get_transient( self::PENDIENTES );
		if ( false !== $cache ) {
			return (int) $cache;
		}

		$total = count( $this->pendientes() );
		set_transient( self::PENDIENTES, $total, 5 * MINUTE_IN_SECONDS );

		return $total;
	}

	// ── Inspección ───────────────────────────────────────────────────────────

	/** Tipo IMAGETYPE_* del archivo, o 0. */
	public static function tipo( string $archivo ): int {
		$info = is_file( $archivo ) ? wp_getimagesize( $archivo ) : false;

		return is_array( $info ) && isset( $info[2] ) ? (int) $info[2] : 0;
	}

	/** ¿El PNG tiene transparencia? Tipo de color en el byte 25 del IHDR: 3, 4 o 6. */
	public static function png_con_alfa( string $archivo ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- se leen solo 26 bytes de la cabecera de un archivo local.
		$handle = fopen( $archivo, 'rb' );
		if ( ! $handle ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		$cabecera = (string) fread( $handle, 26 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $handle );

		return strlen( $cabecera ) >= 26 && in_array( ord( $cabecera[25] ), array( 3, 4, 6 ), true );
	}

	/** Memoria aproximada para abrir la imagen: ancho × alto × canales × bits/8 × 1,7. */
	public static function memoria_estimada( string $archivo ): int {
		$info = wp_getimagesize( $archivo );
		if ( ! is_array( $info ) ) {
			return 0;
		}

		return (int) ( $info[0] * $info[1] * ( $info['channels'] ?? 4 ) * ( ( $info['bits'] ?? 8 ) / 8 ) * 1.7 );
	}

	/** Rechaza una imagen que agotaría el memory_limit de PHP. */
	public static function revisar_memoria( string $archivo ): true|\WP_Error {
		$estimada = self::memoria_estimada( $archivo );
		$limite   = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $estimada <= 0 || $limite <= 0 ) {
			return true;
		}
		if ( memory_get_usage( true ) + $estimada <= $limite * 0.9 ) {
			return true;
		}

		return new \WP_Error(
			'hupci_webp_memoria',
			sprintf(
				/* translators: 1: MB estimados, 2: límite de PHP en MB. */
				__( 'La imagen es demasiado grande para procesarla (≈%1$d MB; límite de PHP ≈%2$d MB). Sube memory_limit.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				round( $estimada / 1048576 ),
				round( $limite / 1048576 )
			),
			array( 'status' => 413 )
		);
	}

	// ── Codificación ─────────────────────────────────────────────────────────

	/** Escribe $origen en $destino con el formato $mime. Devuelve la ruta escrita. */
	public function codificar( string $origen, string $destino, int $calidad, string $mime = 'image/webp' ): string|\WP_Error {
		$calidad = max( 1, min( 100, $calidad ) );
		$editor  = wp_get_image_editor( $origen );
		if ( ! is_wp_error( $editor ) ) {
			// get_output_format() vuelve a llamar set_quality() sin valor cuando el
			// formato cambia y la reinicia; el filtro de Calidad responde la forzada.
			// Al terminar se devuelve la que había (p. ej. --calidad de WP-CLI).
			$previa = $this->calidad->forzada();
			$this->calidad->forzar( $calidad );
			$editor->set_quality( $calidad );
			if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
				$editor->maybe_exif_rotate();
			}
			$guardado = $editor->save( $destino, $mime );
			$this->calidad->forzar( $previa );
			if ( ! is_wp_error( $guardado ) && ! empty( $guardado['path'] ) ) {
				return (string) $guardado['path'];
			}
		}

		if ( 'image/webp' !== $mime || ! function_exists( 'imagewebp' ) ) {
			return self::error_render( $origen );
		}

		$imagen = self::gd_abrir( $origen );
		if ( ! $imagen ) {
			return self::error_render( $origen );
		}
		$ok = imagewebp( $imagen, $destino, $calidad );
		imagedestroy( $imagen );

		return $ok ? $destino : self::error_render( $origen );
	}

	/**
	 * El mejor WebP para el archivo: con pérdida y, si es un PNG con
	 * transparencia, también sin pérdida; se queda el más liviano.
	 */
	public function codificar_mejor( string $origen, string $destino, int $calidad ): string|\WP_Error {
		$con_perdida = $this->codificar( $origen, $destino, $calidad );
		if ( is_wp_error( $con_perdida ) || IMAGETYPE_PNG !== self::tipo( $origen ) || ! self::png_con_alfa( $origen ) ) {
			return $con_perdida;
		}
		if ( ! function_exists( 'imagewebp' ) || ! defined( 'IMG_WEBP_LOSSLESS' ) ) {
			return $con_perdida;
		}

		$imagen = self::gd_abrir( $origen );
		if ( ! $imagen ) {
			return $con_perdida;
		}
		$candidato = $con_perdida . '.lossless';
		$ok        = imagewebp( $imagen, $candidato, IMG_WEBP_LOSSLESS );
		imagedestroy( $imagen );

		if ( $ok && Archivos::bytes( $candidato ) > 0 && Archivos::bytes( $candidato ) < Archivos::bytes( $con_perdida ) ) {
			Archivos::mover( $candidato, $con_perdida );
		} else {
			Archivos::borrar( $candidato );
		}

		return $con_perdida;
	}

	/** Abre un JPG o PNG con GD, conservando el canal alfa. */
	private static function gd_abrir( string $archivo ): \GdImage|false {
		$tipo = self::tipo( $archivo );
		if ( IMAGETYPE_JPEG === $tipo && function_exists( 'imagecreatefromjpeg' ) ) {
			return imagecreatefromjpeg( $archivo );
		}
		if ( IMAGETYPE_PNG === $tipo && function_exists( 'imagecreatefrompng' ) ) {
			$imagen = imagecreatefrompng( $archivo );
			if ( $imagen ) {
				imagealphablending( $imagen, false );
				imagesavealpha( $imagen, true );
			}
			return $imagen;
		}

		return false;
	}

	private static function error_render( string $archivo ): \WP_Error {
		return new \WP_Error(
			'hupci_webp_render',
			/* translators: %s: nombre del archivo. */
			sprintf( __( 'No se pudo procesar la imagen %s.', 'hup-optimiza-carga-imagenes-ecommerce' ), wp_basename( $archivo ) ),
			array( 'status' => 500 )
		);
	}

	// ── Conversión de un adjunto ─────────────────────────────────────────────

	/**
	 * Convierte un adjunto a WebP (y AVIF adicional si está activado).
	 *
	 * @return array|\WP_Error Resultado con `omitida` true si se conservó el original.
	 */
	public function convertir( int $id ): array|\WP_Error {
		if ( self::conflicto() ) {
			return $this->fallo( $id, new \WP_Error( 'hupci_webp_conflicto', __( 'El plugin WebP Image Converter está activo: desactívalo para convertir desde aquí.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 409 ) ) );
		}
		if ( 'attachment' !== get_post_type( $id ) ) {
			return $this->fallo( $id, new \WP_Error( 'hupci_webp_no_adjunto', __( 'La imagen ya no existe.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 404 ) ) );
		}

		return self::con_candado( $id, fn() => $this->convertir_sin_bloqueo( $id ) );
	}

	/**
	 * Ejecuta $tarea con el bloqueo de la imagen (MySQL GET_LOCK), para que la
	 * cola, una conversión manual, una regeneración o una reparación nunca
	 * trabajen sobre la misma imagen a la vez.
	 *
	 * @return mixed Lo que devuelva $tarea, o 409 `hupci_webp_ocupada`.
	 */
	public static function con_candado( int $id, callable $tarea ): mixed {
		$candado = 'hupci_webp:' . md5( DB_NAME . ':' . $id );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bloqueo de MySQL por imagen; se libera solo si el proceso muere.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $candado ) ) ) {
			return new \WP_Error( 'hupci_webp_ocupada', __( 'Esta imagen se está procesando en este momento. Inténtalo de nuevo en unos segundos.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 409 ) );
		}

		try {
			return $tarea();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- libera el bloqueo tomado arriba.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $candado ) );
		}
	}

	private function convertir_sin_bloqueo( int $id ): array|\WP_Error {
		self::cargar_herramientas();

		$archivo = (string) get_attached_file( $id );
		if ( '' === $archivo || ! is_file( $archivo ) ) {
			/* translators: %s: nombre del archivo. */
			return $this->fallo( $id, new \WP_Error( 'hupci_webp_sin_archivo', sprintf( __( 'No se encontró el archivo %s.', 'hup-optimiza-carga-imagenes-ecommerce' ), wp_basename( $archivo ) ), array( 'status' => 404 ) ) );
		}
		if ( $this->exclusiones->excluida( $id ) ) {
			return $this->fallo( $id, new \WP_Error( 'hupci_webp_excluida', __( 'Esta imagen está excluida de la conversión.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 409 ) ) );
		}
		if ( ! in_array( self::tipo( $archivo ), array( IMAGETYPE_JPEG, IMAGETYPE_PNG ), true ) ) {
			return $this->fallo( $id, new \WP_Error( 'hupci_webp_formato', __( 'Solo se convierten imágenes JPG y PNG.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 415 ) ) );
		}
		$memoria = self::revisar_memoria( $archivo );
		if ( is_wp_error( $memoria ) ) {
			return $this->fallo( $id, $memoria );
		}

		$calidad = $this->calidad->salida();
		$extra   = self::archivos_extra( $id, $archivo );
		$antes   = $this->ocupado( $archivo, $extra );

		$escrito = $this->codificar_mejor( $archivo, self::destino_libre( $archivo, 'webp' ), $calidad );
		if ( is_wp_error( $escrito ) ) {
			return $this->fallo( $id, $escrito );
		}
		$webp = $escrito;

		$kb_original = (int) round( Archivos::bytes( $archivo ) / 1024 );
		$kb_webp     = (int) round( Archivos::bytes( $webp ) / 1024 );

		// Algunos JPG ya muy comprimidos salen más pesados en WebP.
		if ( $this->ajustes->get( 'saltar_mas_pesado' ) && Archivos::bytes( $webp ) >= Archivos::bytes( $archivo ) ) {
			Archivos::borrar( $webp );
			update_post_meta( $id, self::META_OMITIDA, time() );
			self::olvidar_pendientes();
			$mensaje = self::mensaje_omitida( $kb_original, $kb_webp );

			/**
			 * La imagen se dejó en su formato porque el WebP pesaba más.
			 *
			 * @param int    $id      Adjunto.
			 * @param string $mensaje Explicación.
			 */
			do_action( 'hupci_webp_omitida', $id, $mensaje );

			return array(
				'id'       => $id,
				'omitida'  => true,
				'mensaje'  => $mensaje,
				'archivo'  => wp_basename( $archivo ),
				'original' => $kb_original,
				'webp'     => $kb_webp,
				'ahorro'   => 0,
			);
		}

		$avif = '';
		if ( $this->ajustes->get( 'avif' ) && self::soporta( 'image/avif' ) ) {
			$hecho = $this->codificar( $archivo, self::destino_libre( $archivo, 'avif' ), $calidad, 'image/avif' );
			$avif  = is_wp_error( $hecho ) ? '' : $hecho;
		}

		// Respaldo ANTES de borrar nada. Si está activado y no se puede guardar
		// (disco lleno, permisos), se cancela: nunca se borra un original sin copia.
		if ( $this->ajustes->get( 'respaldo' ) && ! $this->respaldos->guardar( $id, $archivo ) ) {
			Archivos::borrar( $webp );
			Archivos::borrar( $avif );
			return $this->fallo( $id, new \WP_Error( 'hupci_webp_respaldo', __( 'No se pudo guardar la copia del original, así que la imagen no se convirtió. Revisa el espacio y los permisos de la carpeta de subidas.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 500 ) ) );
		}

		// El original completo de una subida «-scaled» también pasa a WebP, con
		// su propio respaldo. Si ese respaldo falla, se deja como estaba.
		$completo = '';
		if ( '' !== $extra['original'] && is_file( $extra['original'] ) ) {
			$completo = $extra['original'];
			$copiado  = ! $this->ajustes->get( 'respaldo' ) || $this->respaldos->guardar_completo( $id, $extra['original'] );
			$hecho    = $copiado ? $this->codificar_mejor( $extra['original'], self::destino_libre( $extra['original'], 'webp' ), $calidad ) : '';
			if ( is_string( $hecho ) && '' !== $hecho ) {
				$completo = $hecho;
				Archivos::borrar( $extra['original'] );
			}
		}

		Archivos::borrar( $archivo );
		foreach ( array_unique( $extra['sizes'] ) as $tamano ) {
			if ( $tamano !== $webp ) {
				Archivos::borrar( $tamano );
			}
		}

		// Punteros de WordPress.
		update_attached_file( $id, $webp );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post no cambia post_mime_type ni guid de un adjunto; se limpia la caché después.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_mime_type' => 'image/webp',
				'guid'           => str_replace( wp_basename( $archivo ), wp_basename( $webp ), (string) get_the_guid( $id ) ),
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );

		$meta = wp_generate_attachment_metadata( $id, $webp );
		if ( is_array( $meta ) ) {
			if ( '' !== $completo ) {
				$meta['original_image'] = wp_basename( $completo );
			}
			wp_update_attachment_metadata( $id, $meta );
		}

		// Todo lo que apuntaba a los archivos viejos pasa a los nuevos.
		$pares = self::pares( $archivo, $extra, $webp, is_array( $meta ) ? $meta : array(), $completo );
		$reescritas = $this->referencias->reescribir( $pares );

		$despues = $this->ocupado( $webp, self::archivos_extra( $id, $webp ) );
		$ahorro  = (int) round( ( $antes - $despues ) / 1024 );
		$this->ajustes->sumar_ahorro( $id, $ahorro );
		delete_post_meta( $id, self::META_OMITIDA );
		self::olvidar_pendientes();

		$resultado = array(
			'id'         => $id,
			'omitida'    => false,
			'archivo'    => wp_basename( $webp ),
			'url'        => (string) wp_get_attachment_url( $id ),
			'original'   => $kb_original,
			'webp'       => $kb_webp,
			'ahorro'     => $ahorro,
			'avif'       => '' !== $avif,
			'reescritas' => $reescritas,
		);

		/**
		 * Después de convertir una imagen a WebP.
		 *
		 * @param int   $id        Adjunto.
		 * @param array $resultado Pesos en KB (original, webp, ahorro total con miniaturas).
		 */
		do_action( 'hupci_webp_convertida', $id, $resultado );

		return $resultado;
	}

	public static function mensaje_omitida( int $kb_original, int $kb_webp ): string {
		return sprintf(
			/* translators: 1: KB del original, 2: KB que pesaría el WebP. */
			__( 'Se conserva el original: el WebP pesaría más (%1$d KB → %2$d KB).', 'hup-optimiza-carga-imagenes-ecommerce' ),
			$kb_original,
			$kb_webp
		);
	}

	/**
	 * Ruta con otra extensión que no pise un archivo existente: si ya hay un
	 * «foto.webp» de otra imagen, devuelve «foto-1.webp».
	 */
	public static function destino_libre( string $archivo, string $extension ): string {
		$destino = (string) preg_replace( '/\.[^.\/]+$/', '.' . $extension, $archivo );
		if ( ! file_exists( $destino ) ) {
			return $destino;
		}
		$dir = dirname( $destino );

		return trailingslashit( $dir ) . wp_unique_filename( $dir, wp_basename( $destino ) );
	}

	/**
	 * Pares «ruta vieja → ruta nueva» (relativas a uploads) de un adjunto que
	 * cambió de archivo. Las miniaturas se emparejan por nombre de tamaño con
	 * los metadatos nuevos; un tamaño que ya no existe apunta a la imagen
	 * principal, para que ninguna referencia quede rota.
	 *
	 * @param array{sizes:array<string,string>,original:string} $antes Archivos previos (absolutos).
	 * @param array                                             $meta  Metadatos nuevos.
	 * @return array<string,string>
	 */
	public static function pares( string $principal, array $antes, string $nuevo, array $meta, string $completo = '' ): array {
		$nuevo_rel = _wp_relative_upload_path( $nuevo );
		$pares     = array( _wp_relative_upload_path( $principal ) => $nuevo_rel );
		$nuevos    = (array) ( $meta['sizes'] ?? array() );
		foreach ( $antes['sizes'] as $tamano => $ruta ) {
			$viejo = _wp_relative_upload_path( $ruta );
			if ( isset( $pares[ $viejo ] ) ) {
				continue;
			}
			$pares[ $viejo ] = ! empty( $nuevos[ $tamano ]['file'] )
				? Referencias::junto( $nuevo_rel, (string) $nuevos[ $tamano ]['file'] )
				: $nuevo_rel;
		}
		if ( '' !== $antes['original'] && '' !== $completo && $completo !== $antes['original'] ) {
			$pares[ _wp_relative_upload_path( $antes['original'] ) ] = _wp_relative_upload_path( $completo );
		}

		return array_filter( $pares, static fn( string $nueva, string $vieja ): bool => $nueva !== $vieja, ARRAY_FILTER_USE_BOTH );
	}

	/**
	 * Archivos del adjunto además del principal: miniaturas (por nombre de
	 * tamaño) y el original completo de una subida «-scaled». Se leen ANTES de
	 * regenerar los metadatos.
	 *
	 * @return array{sizes:array<string,string>,original:string}
	 */
	public static function archivos_extra( int $id, string $principal ): array {
		$meta = wp_get_attachment_metadata( $id );
		if ( ! is_array( $meta ) ) {
			return array( 'sizes' => array(), 'original' => '' );
		}
		$dir   = trailingslashit( dirname( $principal ) );
		$sizes = array();
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $tamano => $size ) {
			if ( ! empty( $size['file'] ) ) {
				$sizes[ (string) $tamano ] = $dir . $size['file'];
			}
		}
		$original = ! empty( $meta['original_image'] ) ? $dir . $meta['original_image'] : '';

		return array(
			'sizes'    => $sizes,
			'original' => $original === $principal ? '' : $original,
		);
	}

	/**
	 * Bytes que ocupa el adjunto: principal, miniaturas y original completo.
	 *
	 * @param array{sizes:array<string,string>,original:string} $extra
	 */
	private function ocupado( string $principal, array $extra ): int {
		$total = Archivos::bytes( $principal ) + Archivos::bytes( $extra['original'] );
		foreach ( array_unique( $extra['sizes'] ) as $tamano ) {
			$total += Archivos::bytes( $tamano );
		}

		return $total;
	}

	private function fallo( int $id, \WP_Error $error ): \WP_Error {
		/**
		 * Una imagen no se pudo convertir.
		 *
		 * @param int       $id    Adjunto.
		 * @param \WP_Error $error Motivo.
		 */
		do_action( 'hupci_webp_fallida', $id, $error );

		return $error;
	}
}
