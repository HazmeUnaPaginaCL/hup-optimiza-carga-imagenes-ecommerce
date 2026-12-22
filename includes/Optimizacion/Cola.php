<?php
/**
 * Conversión de la biblioteca en segundo plano con WP-Cron.
 *
 * Cada paso convierte unas pocas imágenes y agenda el siguiente, así que se
 * puede cerrar el navegador. El avance usa un cursor de ID (de mayor a menor)
 * en vez de guardar la lista entera: una imagen que falla no se reintenta en
 * bucle y la opción no crece con la biblioteca.
 *
 * Estados: inactiva · corriendo · pausada · terminada.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Cola {

	public const OPCION = 'hupci_webp_cola';
	public const EVENTO = 'hupci_webp_cola_paso';

	/** Imágenes por paso como máximo. */
	private const LOTE = 5;

	/** Segundos de trabajo por paso; deja margen bajo el max_execution_time habitual (30 s). */
	private const PRESUPUESTO = 20;

	/** Segundos sin pasos tras los que una consulta del panel avanza la cola. */
	private const EMPUJE_SIN_CRON = 3;
	private const EMPUJE_CON_CRON = 60;

	/** Entradas del registro reciente. */
	private const REGISTRO = 20;

	private Convertidor $convertidor;

	public function __construct( Convertidor $convertidor ) {
		$this->convertidor = $convertidor;
		add_action( self::EVENTO, array( $this, 'paso' ) );
	}

	/** @return array<string,mixed> */
	public static function vacia(): array {
		return array(
			'estado'      => 'inactiva',
			'motivo'      => '',
			'iniciada'    => 0,
			'ultimo_paso' => 0,
			'cursor'      => 0,
			'total'       => 0,
			'hechas'      => 0,
			'convertidas' => 0,
			'omitidas'    => 0,
			'errores'     => 0,
			'ahorro_kb'   => 0,
			'registro'    => array(),
		);
	}

	/**
	 * Estado guardado, sin avanzar la cola. Siempre se lee de la base: un paso
	 * dura varios segundos y la caché de su petición no vería una pausa o una
	 * cancelación hecha desde el panel (y al guardar la pisaría).
	 *
	 * @return array<string,mixed>
	 */
	public function leer(): array {
		wp_cache_delete( self::OPCION, 'options' );
		$cola = get_option( self::OPCION, array() );

		return array_merge( self::vacia(), is_array( $cola ) ? $cola : array() );
	}

	private function guardar( array $cola ): void {
		update_option( self::OPCION, $cola, false );
	}

	private static function programar( int $segundos ): void {
		wp_clear_scheduled_hook( self::EVENTO );
		wp_schedule_single_event( time() + $segundos, self::EVENTO );
	}

	/**
	 * Estado para el panel, que además empuja la cola cuando WP-Cron no lo hace:
	 * con DISABLE_WP_CRON (o un cron real cada 5-15 min) avanza un paso por
	 * consulta; con WP-Cron normal, solo si lleva un minuto sin señales (el
	 * hosting bloquea la llamada de cron a sí mismo). El bloqueo de paso()
	 * evita que dos pasos corran a la vez. Mientras el panel está abierto la
	 * conversión avanza; cerrado, sigue al ritmo del cron del sitio.
	 *
	 * @return array<string,mixed>
	 */
	public function estado(): array {
		$cola = $this->leer();
		if ( 'corriendo' !== $cola['estado'] ) {
			return $cola;
		}

		$sin_cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$quieta   = time() - (int) $cola['ultimo_paso'];
		if ( $quieta > ( $sin_cron ? self::EMPUJE_SIN_CRON : self::EMPUJE_CON_CRON ) ) {
			$this->paso();
			$cola = $this->leer();
		}
		if ( 'corriendo' === $cola['estado'] && ! wp_next_scheduled( self::EVENTO ) ) {
			self::programar( 1 );
		}

		return $cola;
	}

	/** @return array<string,mixed>|\WP_Error */
	public function iniciar(): array|\WP_Error {
		if ( Convertidor::conflicto() ) {
			return new \WP_Error( 'hupci_webp_conflicto', __( 'El plugin WebP Image Converter está activo: desactívalo para convertir desde aquí.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 409 ) );
		}
		$cola = $this->leer();
		if ( 'corriendo' === $cola['estado'] ) {
			return $cola;
		}

		Convertidor::olvidar_pendientes();
		$cola             = self::vacia();
		$cola['total']    = $this->convertidor->contar_pendientes();
		$cola['iniciada'] = time();
		if ( 0 === $cola['total'] ) {
			$cola['estado'] = 'terminada';
			$this->guardar( $cola );
			return $cola;
		}

		$cola['estado']      = 'corriendo';
		$cola['ultimo_paso'] = time();
		$this->guardar( $cola );
		self::programar( 1 );

		return $cola;
	}

	/** @return array<string,mixed> */
	public function pausar(): array {
		$cola = $this->leer();
		if ( 'corriendo' === $cola['estado'] ) {
			$cola['estado'] = 'pausada';
			$this->guardar( $cola );
		}
		wp_clear_scheduled_hook( self::EVENTO );

		return $cola;
	}

	/** @return array<string,mixed>|\WP_Error */
	public function reanudar(): array|\WP_Error {
		if ( Convertidor::conflicto() ) {
			return new \WP_Error( 'hupci_webp_conflicto', __( 'El plugin WebP Image Converter está activo: desactívalo para convertir desde aquí.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 409 ) );
		}
		$cola = $this->leer();
		if ( 'pausada' !== $cola['estado'] ) {
			return $cola;
		}
		$cola['estado']      = 'corriendo';
		$cola['motivo']      = '';
		$cola['ultimo_paso'] = time();
		$this->guardar( $cola );
		self::programar( 1 );

		return $cola;
	}

	/** @return array<string,mixed> */
	public function cancelar(): array {
		wp_clear_scheduled_hook( self::EVENTO );
		delete_option( self::OPCION );

		return self::vacia();
	}

	/** Al desactivar el plugin: sin eventos y la cola en pausa, para retomarla a mano. */
	public static function detener(): void {
		wp_clear_scheduled_hook( self::EVENTO );
		$cola = get_option( self::OPCION );
		if ( is_array( $cola ) && 'corriendo' === ( $cola['estado'] ?? '' ) ) {
			$cola['estado'] = 'pausada';
			update_option( self::OPCION, $cola, false );
		}
	}

	/** Un paso de WP-Cron: convierte hasta LOTE imágenes dentro del presupuesto. */
	public function paso(): void {
		$cola = $this->leer();
		if ( 'corriendo' !== $cola['estado'] ) {
			return;
		}
		if ( Convertidor::conflicto() ) {
			$cola['estado'] = 'pausada';
			$cola['motivo'] = 'conflicto';
			$this->guardar( $cola );
			return;
		}

		global $wpdb;
		$candado = 'hupci_webp_cola:' . md5( DB_NAME . ':' . $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bloqueo de MySQL: dos pasos simultáneos (cron solapado) no deben procesar la misma cola. Se libera solo si el proceso muere.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $candado ) ) ) {
			return;
		}

		try {
			$this->procesar();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- libera el bloqueo tomado arriba.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $candado ) );
		}
	}

	private function procesar(): void {
		$cola = $this->leer();
		$lote = $this->convertidor->pendientes( self::LOTE, (int) $cola['cursor'] );
		if ( ! $lote ) {
			$this->terminar( $cola );
			return;
		}

		// Seguro por si este paso muere a mitad: el siguiente llega igual.
		$cola['ultimo_paso'] = time();
		$this->guardar( $cola );
		self::programar( self::PRESUPUESTO + 40 );

		$inicio   = microtime( true );
		$iniciada = $cola['iniciada'];
		foreach ( $lote as $id ) {
			if ( microtime( true ) - $inicio > self::PRESUPUESTO ) {
				break;
			}

			// El cursor avanza ANTES de convertir: si la imagen tumba el proceso,
			// la cola la salta en vez de quedarse pegada en ella.
			$cola = $this->leer();
			if ( 'corriendo' !== $cola['estado'] || $iniciada !== $cola['iniciada'] ) {
				return;
			}
			$cola['cursor']      = $id;
			$cola['ultimo_paso'] = time();
			$this->guardar( $cola );

			$resultado = $this->convertidor->convertir( $id );

			$cola = $this->leer();
			if ( 'inactiva' === $cola['estado'] || $iniciada !== $cola['iniciada'] ) {
				return; // Se canceló (o se empezó otra) mientras convertía.
			}
			$this->anotar( $cola, $id, $resultado );
			$this->guardar( $cola );
		}

		$cola = $this->leer();
		if ( 'corriendo' !== $cola['estado'] ) {
			wp_clear_scheduled_hook( self::EVENTO );
			return;
		}
		if ( ! $this->convertidor->pendientes( 1, (int) $cola['cursor'] ) ) {
			$this->terminar( $cola );
			return;
		}
		self::programar( 2 );
	}

	/** @param array<string,mixed> $cola */
	private function anotar( array &$cola, int $id, array|\WP_Error $resultado ): void {
		++$cola['hechas'];
		if ( is_wp_error( $resultado ) ) {
			// Otra petición la está convirtiendo: no es un error de la imagen.
			if ( 'hupci_webp_ocupada' === $resultado->get_error_code() ) {
				++$cola['omitidas'];
				return;
			}
			++$cola['errores'];
			$entrada = array(
				'id'      => $id,
				'ok'      => false,
				'mensaje' => $resultado->get_error_message(),
			);
		} elseif ( ! empty( $resultado['omitida'] ) ) {
			++$cola['omitidas'];
			$entrada = array(
				'id'      => $id,
				'ok'      => true,
				'mensaje' => (string) $resultado['mensaje'],
			);
		} else {
			++$cola['convertidas'];
			$cola['ahorro_kb'] += max( 0, (int) $resultado['ahorro'] );
			$entrada            = array(
				'id'      => $id,
				'ok'      => true,
				'mensaje' => (string) $resultado['archivo'],
			);
		}

		$cola['registro'][] = $entrada;
		$cola['registro']   = array_slice( $cola['registro'], -self::REGISTRO );
	}

	/** @param array<string,mixed> $cola */
	private function terminar( array $cola ): void {
		$cola['estado']      = 'terminada';
		$cola['ultimo_paso'] = time();
		$this->guardar( $cola );
		wp_clear_scheduled_hook( self::EVENTO );
		Convertidor::olvidar_pendientes();
	}
}
