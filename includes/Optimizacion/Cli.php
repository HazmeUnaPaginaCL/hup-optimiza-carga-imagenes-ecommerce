<?php
/**
 * Comandos de WP-CLI: `wp hupci webp …`.
 *
 * Con miles de imágenes la línea de comandos es lo más firme: no hay tiempo
 * límite de PHP ni pestaña que se cierre, y la salida dice qué pasó con cada una.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Cli {

	private Modulo $modulo;

	public function __construct( Modulo $modulo ) {
		$this->modulo = $modulo;
	}

	/**
	 * Convierte a WebP las imágenes JPG y PNG pendientes.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : Solo estas imágenes (IDs de adjunto). Sin IDs, todas las pendientes.
	 *
	 * [--limite=<numero>]
	 * : Detenerse después de esta cantidad.
	 *
	 * [--calidad=<numero>]
	 * : Calidad solo para esta ejecución (10-100).
	 *
	 * [--simular]
	 * : Mostrar qué se convertiría sin tocar nada.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hupci webp convertir
	 *     wp hupci webp convertir --limite=50 --calidad=85
	 *     wp hupci webp convertir 123 456
	 *     wp hupci webp convertir --simular
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function convertir( array $args, array $assoc ): void {
		if ( Convertidor::conflicto() ) {
			\WP_CLI::error( 'El plugin WebP Image Converter está activo: desactívalo para convertir desde aquí.' );
		}

		$limite = max( 0, (int) ( $assoc['limite'] ?? 0 ) );
		$ids    = $args ? array_values( array_filter( array_map( 'absint', $args ) ) ) : $this->modulo->convertidor->pendientes( $limite );
		if ( $args && $limite > 0 ) {
			$ids = array_slice( $ids, 0, $limite );
		}
		if ( ! $ids ) {
			\WP_CLI::success( 'No hay imágenes pendientes.' );
			return;
		}

		if ( isset( $assoc['simular'] ) ) {
			\WP_CLI::log( 1 === count( $ids ) ? 'Se convertiría 1 imagen:' : sprintf( 'Se convertirían %d imágenes:', count( $ids ) ) );
			foreach ( $ids as $id ) {
				\WP_CLI::log( sprintf( '  #%d  %s', $id, wp_basename( (string) get_attached_file( $id ) ) ) );
			}
			\WP_CLI::success( 'Simulación terminada; no se modificó nada.' );
			return;
		}

		if ( isset( $assoc['calidad'] ) ) {
			$calidad = max( 10, min( 100, (int) $assoc['calidad'] ) );
			$this->modulo->calidad->forzar( $calidad );
			\WP_CLI::log( sprintf( 'Calidad para esta ejecución: %d', $calidad ) );
		}

		$barra = \WP_CLI\Utils\make_progress_bar( 'Convirtiendo', count( $ids ) );
		$hechas   = 0;
		$omitidas = 0;
		$errores  = 0;
		$ahorro   = 0;
		foreach ( $ids as $id ) {
			$resultado = $this->modulo->convertidor->convertir( $id );
			if ( is_wp_error( $resultado ) ) {
				// Excluida o ya en otro formato: es una decisión, no un error.
				if ( in_array( $resultado->get_error_code(), array( 'hupci_webp_excluida', 'hupci_webp_formato' ), true ) ) {
					++$omitidas;
				} else {
					++$errores;
					\WP_CLI::warning( sprintf( '#%d: %s', $id, $resultado->get_error_message() ) );
				}
			} elseif ( ! empty( $resultado['omitida'] ) ) {
				++$omitidas;
			} else {
				++$hechas;
				$ahorro += (int) $resultado['ahorro'];
			}
			$barra->tick();
		}
		$barra->finish();
		$this->modulo->calidad->forzar( null );

		$mensaje = sprintf( '%d convertidas, %d sin tocar, %d con error. %s menos.', $hechas, $omitidas, $errores, size_format( max( 0, $ahorro ) * KB_IN_BYTES ) );
		if ( $errores ) {
			\WP_CLI::warning( $mensaje );
		} else {
			\WP_CLI::success( $mensaje );
		}
	}

	/**
	 * Devuelve imágenes WebP a su JPG o PNG original (necesita la copia).
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : IDs de adjunto.
	 *
	 * [--todas]
	 * : Todas las que tienen copia del original.
	 *
	 * [--yes]
	 * : No pedir confirmación con --todas.
	 *
	 * ## EXAMPLES
	 *
	 *     wp hupci webp revertir 123
	 *     wp hupci webp revertir --todas --yes
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function revertir( array $args, array $assoc ): void {
		if ( isset( $assoc['todas'] ) ) {
			$ids = $this->modulo->respaldos->ids();
			if ( ! $ids ) {
				\WP_CLI::success( 'No hay imágenes con copia del original.' );
				return;
			}
			\WP_CLI::confirm( sprintf( '¿Devolver %d imágenes a su original?', count( $ids ) ), $assoc );
		} else {
			$ids = array_values( array_filter( array_map( 'absint', $args ) ) );
			if ( ! $ids ) {
				\WP_CLI::error( 'Indica uno o más IDs, o usa --todas.' );
			}
		}

		$hechas = 0;
		foreach ( $ids as $id ) {
			$resultado = Convertidor::con_candado( $id, fn() => $this->modulo->respaldos->revertir( $id ) );
			if ( is_wp_error( $resultado ) ) {
				\WP_CLI::warning( sprintf( '#%d: %s', $id, $resultado->get_error_message() ) );
			} else {
				++$hechas;
			}
		}

		\WP_CLI::success( sprintf( '%d de %d imágenes volvieron a su original.', $hechas, count( $ids ) ) );
	}

	/**
	 * Resumen: pendientes, espacio ahorrado, copias y cola en segundo plano.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<formato>]
	 * : table, json o yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function estado( array $args, array $assoc ): void {
		$respaldos = $this->modulo->respaldos->estadisticas();
		$cola      = $this->modulo->cola->estado();
		Convertidor::olvidar_pendientes();

		$filas = array(
			array( 'dato' => 'Pendientes (JPG/PNG)', 'valor' => $this->modulo->convertidor->contar_pendientes() ),
			array( 'dato' => 'Espacio ahorrado', 'valor' => size_format( $this->modulo->ajustes->ahorro_kb() * KB_IN_BYTES ) ),
			array( 'dato' => 'Copias del original', 'valor' => sprintf( '%d (%s)', $respaldos['count'], size_format( $respaldos['bytes'] ) ) ),
			array( 'dato' => 'Conversión al subir', 'valor' => $this->modulo->ajustes->get( 'auto' ) ? 'sí' : 'no' ),
			array( 'dato' => 'Cola', 'valor' => sprintf( '%s (%d/%d)', $cola['estado'], $cola['hechas'], $cola['total'] ) ),
			array( 'dato' => 'Soporta WebP / AVIF', 'valor' => sprintf( '%s / %s', Convertidor::soporta( 'image/webp' ) ? 'sí' : 'no', Convertidor::soporta( 'image/avif' ) ? 'sí' : 'no' ) ),
		);
		if ( Convertidor::conflicto() ) {
			$filas[] = array( 'dato' => 'Aviso', 'valor' => 'WebP Image Converter está activo: aquí no se convierte.' );
		}

		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $filas, array( 'dato', 'valor' ) );
	}
}
