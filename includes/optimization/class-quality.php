<?php
/**
 * Calidad de codificación para WebP, AVIF y (opcionalmente) JPEG.
 *
 * WordPress genera las miniaturas en otra llamada, sin filtro propio, con su
 * calidad por defecto (86 en WebP, 82 en el resto). Estos filtros quedan
 * registrados toda la petición para que cualquier codificación WebP o AVIF
 * —la conversión, las miniaturas, una regeneración— use el valor configurado.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimization;

defined( 'ABSPATH' ) || exit;

final class Quality {

	private Settings $ajustes;
	private ?int $forzada = null;

	public function __construct( Settings $ajustes ) {
		$this->ajustes = $ajustes;
		add_filter( 'wp_editor_set_quality', array( $this, 'filtrar' ), 10, 2 );
		add_filter( 'jpeg_quality', array( $this, 'filtrar_jpeg' ) );
	}

	/**
	 * Fuerza una calidad para la operación en curso (vista previa, WP-CLI).
	 * `null` vuelve a la configurada.
	 */
	public function forzar( ?int $calidad ): void {
		$this->forzada = null === $calidad ? null : max( 1, min( 100, $calidad ) );
	}

	/** Calidad forzada en este momento, o null si rige la configurada. */
	public function forzada(): ?int {
		return $this->forzada;
	}

	public function salida(): int {
		return $this->forzada ?? (int) $this->ajustes->get( 'calidad' );
	}

	public function filtrar( $quality, $mime_type = '' ) {
		if ( in_array( $mime_type, array( 'image/webp', 'image/avif' ), true ) ) {
			return $this->salida();
		}

		$jpeg = (int) $this->ajustes->get( 'calidad_jpeg' );

		return 'image/jpeg' === $mime_type && $jpeg > 0 ? $jpeg : $quality;
	}

	/** WordPress aplica jpeg_quality después de wp_editor_set_quality: los dos deben coincidir. */
	public function filtrar_jpeg( $quality ) {
		$jpeg = (int) $this->ajustes->get( 'calidad_jpeg' );

		return $jpeg > 0 ? $jpeg : $quality;
	}
}
