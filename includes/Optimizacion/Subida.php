<?php
/**
 * Conversión a WebP al subir (opcional, apagada por defecto).
 *
 * Ocurre en `wp_handle_upload`, antes de que WordPress genere las miniaturas,
 * así que los tamaños salen directo del WebP. En ese momento el adjunto
 * todavía no existe: el respaldo queda con un nombre provisional y se reclama
 * en `add_attachment`, cuando ya hay ID.
 *
 * Si algo falla (memoria, codificación, respaldo) la subida sigue con el JPG
 * o PNG original: nunca se pierde una subida por la conversión.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Subida {

	private Ajustes $ajustes;
	private Calidad $calidad;
	private Exclusiones $exclusiones;
	private Respaldos $respaldos;
	private Convertidor $convertidor;

	/** @var array<string,array{original:string,kb_original:int,kb_webp:int,webp:string}> Convertidas en esta petición, por ruta del WebP. */
	private array $convertidas = array();

	/** @var array<string,string> Se probaron y el WebP pesaba más: ruta => mensaje. */
	private array $omitidas = array();

	public function __construct( Ajustes $ajustes, Calidad $calidad, Exclusiones $exclusiones, Respaldos $respaldos, Convertidor $convertidor ) {
		$this->ajustes     = $ajustes;
		$this->calidad     = $calidad;
		$this->exclusiones = $exclusiones;
		$this->respaldos   = $respaldos;
		$this->convertidor = $convertidor;

		add_filter( 'wp_handle_upload', array( $this, 'convertir' ), 10, 2 );
		add_action( 'add_attachment', array( $this, 'reclamar' ) );
	}

	/**
	 * @param array  $upload  { file, url, type } o { error }.
	 * @param string $context 'upload' o 'sideload'.
	 */
	public function convertir( $upload, $context = 'upload' ) {
		unset( $context );
		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['file'] ) || empty( $upload['url'] ) ) {
			return $upload;
		}
		if ( ! $this->ajustes->get( 'auto' ) || Convertidor::conflicto() ) {
			return $upload;
		}

		$archivo = (string) $upload['file'];
		if ( ! is_file( $archivo ) || ! in_array( Convertidor::tipo( $archivo ), array( IMAGETYPE_JPEG, IMAGETYPE_PNG ), true ) ) {
			return $upload;
		}

		// El adjunto todavía no existe: aquí solo sirven los patrones de nombre.
		$relativa = _wp_relative_upload_path( $archivo );
		if ( $this->exclusiones->ruta_excluida( '' !== $relativa ? $relativa : wp_basename( $archivo ) ) ) {
			return $upload;
		}

		/**
		 * Deja una subida sin convertir.
		 *
		 * @param bool   $omitir  true para dejarla en JPG o PNG.
		 * @param string $archivo Ruta absoluta del archivo subido.
		 */
		if ( apply_filters( 'hupci_webp_omitir_subida', false, $archivo ) ) {
			return $upload;
		}

		// Una imagen enorme tumbaba la petición entera; mejor subirla sin convertir.
		if ( is_wp_error( Convertidor::revisar_memoria( $archivo ) ) ) {
			return $upload;
		}

		$webp = $this->convertidor->codificar_mejor( $archivo, Convertidor::destino_libre( $archivo, 'webp' ), $this->calidad->salida() );
		if ( is_wp_error( $webp ) ) {
			return $upload;
		}

		$bytes_original = Archivos::bytes( $archivo );
		$bytes_webp     = Archivos::bytes( $webp );
		if ( $this->ajustes->get( 'saltar_mas_pesado' ) && $bytes_webp >= $bytes_original ) {
			Archivos::borrar( $webp );
			$this->omitidas[ wp_normalize_path( $archivo ) ] = Convertidor::mensaje_omitida( (int) round( $bytes_original / 1024 ), (int) round( $bytes_webp / 1024 ) );
			return $upload;
		}

		// Sin copia no se borra el original: la subida sigue en JPG o PNG.
		if ( $this->ajustes->get( 'respaldo' ) && ! $this->respaldos->guardar_pendiente( $archivo, $webp ) ) {
			Archivos::borrar( $webp );
			return $upload;
		}

		if ( $this->ajustes->get( 'avif' ) && Convertidor::soporta( 'image/avif' ) ) {
			$this->convertidor->codificar( $archivo, Convertidor::destino_libre( $archivo, 'avif' ), $this->calidad->salida(), 'image/avif' );
		}

		Archivos::borrar( $archivo );
		Convertidor::olvidar_pendientes();

		$this->convertidas[ wp_normalize_path( $webp ) ] = array(
			'original'    => wp_basename( $archivo ),
			'kb_original' => (int) round( $bytes_original / 1024 ),
			'kb_webp'     => (int) round( $bytes_webp / 1024 ),
			'webp'        => $webp,
		);

		$upload['file'] = $webp;
		$upload['url']  = trailingslashit( dirname( (string) $upload['url'] ) ) . wp_basename( $webp );
		$upload['type'] = 'image/webp';

		return $upload;
	}

	/** El adjunto ya existe: se le asigna el respaldo y se avisa como cualquier conversión. */
	public function reclamar( $id ): void {
		$id      = (int) $id;
		$archivo = wp_normalize_path( (string) get_attached_file( $id ) );

		if ( isset( $this->omitidas[ $archivo ] ) ) {
			update_post_meta( $id, Convertidor::META_OMITIDA, time() );
			Convertidor::olvidar_pendientes();
			/** Documentada en Convertidor::convertir(). */
			do_action( 'hupci_webp_omitida', $id, $this->omitidas[ $archivo ] );
			unset( $this->omitidas[ $archivo ] );
			return;
		}

		if ( ! isset( $this->convertidas[ $archivo ] ) ) {
			return;
		}
		$datos = $this->convertidas[ $archivo ];
		unset( $this->convertidas[ $archivo ] );

		$this->respaldos->reclamar( $id, $datos['webp'] );
		$ahorro = max( 0, $datos['kb_original'] - $datos['kb_webp'] );
		$this->ajustes->sumar_ahorro( $id, $ahorro );

		/** Documentada en Convertidor::convertir(). */
		do_action(
			'hupci_webp_convertida',
			$id,
			array(
				'id'       => $id,
				'omitida'  => false,
				'archivo'  => wp_basename( $datos['webp'] ),
				'url'      => (string) wp_get_attachment_url( $id ),
				'original' => $datos['kb_original'],
				'webp'     => $datos['kb_webp'],
				'ahorro'   => $ahorro,
				'subida'   => true,
			)
		);
	}
}
