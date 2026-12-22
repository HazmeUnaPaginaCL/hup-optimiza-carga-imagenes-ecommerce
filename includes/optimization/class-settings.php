<?php
/**
 * Ajustes de la optimización WebP, guardados en una sola opción.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimization;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'hupci_webp';

	/** Kilobytes liberados en total (conversiones y limpiezas). */
	public const AHORRO = 'hupci_webp_ahorro_kb';

	/** Kilobytes que aportó cada imagen a ese total. */
	public const META_AHORRO = '_hupci_webp_ahorro_kb';

	/**
	 * Valores por defecto. La conversión al subir viene apagada: el plugin no
	 * toca archivos hasta que el usuario lo pide. El respaldo viene encendido.
	 */
	private const DEFAULTS = array(
		'auto'              => false,
		'calidad'           => 80,
		'respaldo'          => true,
		'avif'              => false,
		'reescribir'        => true,
		'saltar_mas_pesado' => true,
		'calidad_jpeg'      => 0,
		'exclusiones'       => array(),
		'etiqueta_formato'  => true,
	);

	private ?array $stored = null;
	private array $settings = array();

	public function todos(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		if ( $stored !== $this->stored ) {
			$this->stored   = $stored;
			$this->settings = $this->normalizar( $stored );
		}

		return $this->settings;
	}

	public function get( string $clave ): mixed {
		return $this->todos()[ $clave ] ?? null;
	}

	public function guardar( array $input ): array|\WP_Error {
		$settings = $this->normalizar( array_merge( $this->todos(), $input ) );
		if ( ! update_option( self::OPTION, $settings, false ) && $settings !== $this->todos() ) {
			return new \WP_Error(
				'hupci_webp_save_failed',
				__( 'No se pudieron guardar los ajustes de optimización.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				array( 'status' => 500 )
			);
		}

		return $settings;
	}

	public function normalizar( array $input ): array {
		$out = self::DEFAULTS;
		foreach ( array( 'auto', 'respaldo', 'avif', 'reescribir', 'saltar_mas_pesado', 'etiqueta_formato' ) as $clave ) {
			if ( array_key_exists( $clave, $input ) ) {
				$out[ $clave ] = rest_sanitize_boolean( $input[ $clave ] );
			}
		}

		if ( isset( $input['calidad'] ) ) {
			$out['calidad'] = max( 10, min( 100, (int) $input['calidad'] ) );
		}
		if ( isset( $input['calidad_jpeg'] ) ) {
			$jpeg                 = (int) $input['calidad_jpeg'];
			$out['calidad_jpeg'] = $jpeg > 0 ? max( 10, min( 100, $jpeg ) ) : 0;
		}

		$out['exclusiones'] = self::patrones( $input['exclusiones'] ?? array() );

		return $out;
	}

	/**
	 * Patrones de nombre (uno por línea o en una lista), con * y ? como comodines.
	 *
	 * @return string[]
	 */
	public static function patrones( mixed $raw ): array {
		$lines = is_array( $raw ) ? $raw : preg_split( '/[\r\n]+/', (string) $raw );
		$out   = array();
		foreach ( $lines as $line ) {
			$line = trim( sanitize_text_field( (string) $line ) );
			if ( '' !== $line && strlen( $line ) <= 200 && ! in_array( $line, $out, true ) ) {
				$out[] = $line;
			}
			if ( count( $out ) >= 100 ) {
				break;
			}
		}

		return $out;
	}

	/** Suma al total y anota lo sumado en la imagen, para descontarlo si vuelve a su original. */
	public function sumar_ahorro( int $id, int $kb ): void {
		if ( $kb > 0 ) {
			update_option( self::AHORRO, $this->ahorro_kb() + $kb, false );
			update_post_meta( $id, self::META_AHORRO, $kb );
		}
	}

	/** Espacio que liberó una limpieza (miniaturas, tamaños, copias): no pertenece a una imagen. */
	public function sumar_limpieza( int $kb ): void {
		if ( $kb > 0 ) {
			update_option( self::AHORRO, $this->ahorro_kb() + $kb, false );
		}
	}

	public function descontar_ahorro( int $id ): void {
		$kb = (int) get_post_meta( $id, self::META_AHORRO, true );
		if ( $kb > 0 ) {
			update_option( self::AHORRO, max( 0, $this->ahorro_kb() - $kb ), false );
			delete_post_meta( $id, self::META_AHORRO );
		}
	}

	public function ahorro_kb(): int {
		return (int) get_option( self::AHORRO, 0 );
	}
}
