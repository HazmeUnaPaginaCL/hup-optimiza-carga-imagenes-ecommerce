<?php
/**
 * Vista previa de calidad: convierte una imagen de muestra a una calidad dada
 * sin tocar el adjunto.
 *
 * El resultado va a uploads/hupci-vista-previa/vista-{usuario}.webp: un archivo
 * por administrador que se sobrescribe en cada prueba, así la carpeta no crece.
 * La limpieza diaria borra los que tienen más de un día.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class VistaPrevia {

	public const CARPETA = 'hupci-vista-previa';

	private Convertidor $convertidor;

	public function __construct( Convertidor $convertidor ) {
		$this->convertidor = $convertidor;
	}

	public static function dir(): string {
		return trailingslashit( wp_upload_dir()['basedir'] ) . self::CARPETA;
	}

	/**
	 * @return array{id:int,calidad:int,original:array{url:string,kb:int},webp:array{url:string,kb:int},ahorro_pct:int}|\WP_Error
	 */
	public function generar( int $id, int $calidad ): array|\WP_Error {
		$calidad = max( 10, min( 100, $calidad ) );
		if ( $id < 1 ) {
			$muestra = get_posts(
				array(
					'post_type'              => 'attachment',
					'post_mime_type'         => Convertidor::MIMES,
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			$id = (int) ( $muestra[0] ?? 0 );
		}
		if ( $id < 1 ) {
			return new \WP_Error( 'hupci_webp_sin_muestra', __( 'No hay imágenes JPG o PNG para usar de muestra.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 404 ) );
		}

		$archivo = (string) get_attached_file( $id );
		if ( '' === $archivo || ! is_file( $archivo ) || ! in_array( Convertidor::tipo( $archivo ), array( IMAGETYPE_JPEG, IMAGETYPE_PNG ), true ) ) {
			return new \WP_Error( 'hupci_webp_formato', __( 'Elige una imagen JPG o PNG que siga en la biblioteca.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 415 ) );
		}
		$memoria = Convertidor::revisar_memoria( $archivo );
		if ( is_wp_error( $memoria ) ) {
			return $memoria;
		}
		if ( ! Archivos::carpeta( self::dir() ) ) {
			return new \WP_Error( 'hupci_webp_carpeta', __( 'No se pudo crear la carpeta de la vista previa.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 500 ) );
		}

		$salida = $this->convertidor->codificar_mejor( $archivo, self::dir() . '/vista-' . get_current_user_id() . '.webp', $calidad );
		if ( is_wp_error( $salida ) ) {
			return $salida;
		}

		$kb_original = (int) round( Archivos::bytes( $archivo ) / 1024 );
		$kb_webp     = (int) round( Archivos::bytes( $salida ) / 1024 );

		return array(
			'id'         => $id,
			'calidad'    => $calidad,
			'original'   => array(
				'url' => (string) wp_get_attachment_url( $id ),
				'kb'  => $kb_original,
			),
			'webp'       => array(
				'url' => add_query_arg( 't', time(), trailingslashit( wp_upload_dir()['baseurl'] ) . self::CARPETA . '/' . wp_basename( $salida ) ),
				'kb'  => $kb_webp,
			),
			'ahorro_pct' => $kb_original > 0 ? (int) round( ( $kb_original - $kb_webp ) / $kb_original * 100 ) : 0,
		);
	}

	public function limpiar( int $antiguedad = DAY_IN_SECONDS ): int {
		$borrados = 0;
		foreach ( Archivos::buscar( self::dir() . '/*.webp' ) as $archivo ) {
			if ( ( time() - (int) filemtime( $archivo ) ) > $antiguedad && Archivos::borrar( $archivo ) ) {
				++$borrados;
			}
		}

		return $borrados;
	}
}
