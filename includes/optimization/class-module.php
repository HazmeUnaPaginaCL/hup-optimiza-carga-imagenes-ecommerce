<?php
/**
 * Arma los servicios de la optimización WebP.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimization;

defined( 'ABSPATH' ) || exit;

final class Module {

	/** Limpieza diaria: respaldos provisionales huérfanos y vistas previas viejas. */
	public const LIMPIEZA = 'hupci_webp_limpieza';

	public readonly Settings $ajustes;
	public readonly Quality $calidad;
	public readonly Exclusions $exclusiones;
	public readonly References $referencias;
	public readonly Backups $respaldos;
	public readonly Converter $convertidor;
	public readonly Preview $vista_previa;
	public readonly Queue $cola;
	public readonly History $historial;
	public readonly Sizes $tamanos;
	public readonly Inventory $inventario;
	public readonly Thumbnails $miniaturas;
	public readonly Integrity $integridad;

	public function __construct() {
		$this->ajustes      = new Settings();
		$this->calidad      = new Quality( $this->ajustes );
		$this->exclusiones  = new Exclusions( $this->ajustes );
		$this->referencias  = new References( $this->ajustes );
		$this->respaldos    = new Backups( $this->ajustes, $this->referencias );
		$this->convertidor  = new Converter( $this->ajustes, $this->calidad, $this->exclusiones, $this->respaldos, $this->referencias );
		$this->vista_previa = new Preview( $this->convertidor );
		$this->cola         = new Queue( $this->convertidor );
		$this->historial    = new History();
		$this->tamanos      = new Sizes();
		$this->inventario   = new Inventory();
		$this->miniaturas   = new Thumbnails( $this->tamanos, $this->historial, $this->ajustes );
		$this->integridad   = new Integrity( $this->miniaturas, $this->respaldos, $this->referencias, $this->historial );

		new Upload( $this->ajustes, $this->calidad, $this->exclusiones, $this->respaldos, $this->convertidor );

		if ( is_admin() ) {
			new Media( $this->ajustes, $this->convertidor, $this->respaldos, $this->exclusiones );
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
		Queue::detener();
	}
}
