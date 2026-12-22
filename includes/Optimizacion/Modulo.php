<?php
/**
 * Arma los servicios de la optimización WebP.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Modulo {

	/** Limpieza diaria: respaldos provisionales huérfanos y vistas previas viejas. */
	public const LIMPIEZA = 'hupci_webp_limpieza';

	public readonly Ajustes $ajustes;
	public readonly Calidad $calidad;
	public readonly Exclusiones $exclusiones;
	public readonly Referencias $referencias;
	public readonly Respaldos $respaldos;
	public readonly Convertidor $convertidor;
	public readonly VistaPrevia $vista_previa;
	public readonly Cola $cola;
	public readonly Historial $historial;
	public readonly Tamanos $tamanos;
	public readonly Inventario $inventario;
	public readonly Miniaturas $miniaturas;
	public readonly Integridad $integridad;

	public function __construct() {
		$this->ajustes      = new Ajustes();
		$this->calidad      = new Calidad( $this->ajustes );
		$this->exclusiones  = new Exclusiones( $this->ajustes );
		$this->referencias  = new Referencias( $this->ajustes );
		$this->respaldos    = new Respaldos( $this->ajustes, $this->referencias );
		$this->convertidor  = new Convertidor( $this->ajustes, $this->calidad, $this->exclusiones, $this->respaldos, $this->referencias );
		$this->vista_previa = new VistaPrevia( $this->convertidor );
		$this->cola         = new Cola( $this->convertidor );
		$this->historial    = new Historial();
		$this->tamanos      = new Tamanos();
		$this->inventario   = new Inventario();
		$this->miniaturas   = new Miniaturas( $this->tamanos, $this->historial, $this->ajustes );
		$this->integridad   = new Integridad( $this->miniaturas, $this->respaldos, $this->referencias, $this->historial );

		new Subida( $this->ajustes, $this->calidad, $this->exclusiones, $this->respaldos, $this->convertidor );

		if ( is_admin() ) {
			new Medios( $this->ajustes, $this->convertidor, $this->respaldos, $this->exclusiones );
			add_action( 'admin_init', array( self::class, 'agendar_limpieza' ) );
		}
		add_action( self::LIMPIEZA, array( $this, 'limpiar' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'hupci webp', new Cli( $this ) );
		}
	}

	public static function agendar_limpieza(): void {
		if ( ! wp_next_scheduled( self::LIMPIEZA ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::LIMPIEZA );
		}
	}

	public function limpiar(): void {
		$this->respaldos->limpiar_pendientes();
		$this->vista_previa->limpiar();
	}

	/** Al desactivar el plugin: sin eventos programados y la cola en pausa. */
	public static function desactivar(): void {
		wp_clear_scheduled_hook( self::LIMPIEZA );
		Cola::detener();
	}
}
