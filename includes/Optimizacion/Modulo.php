<?php
/**
 * Arma los servicios de la optimización WebP.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Modulo {

	public readonly Ajustes $ajustes;
	public readonly Calidad $calidad;
	public readonly Exclusiones $exclusiones;
	public readonly Referencias $referencias;
	public readonly Respaldos $respaldos;
	public readonly Convertidor $convertidor;
	public readonly VistaPrevia $vista_previa;

	public function __construct() {
		$this->ajustes      = new Ajustes();
		$this->calidad      = new Calidad( $this->ajustes );
		$this->exclusiones  = new Exclusiones( $this->ajustes );
		$this->referencias  = new Referencias( $this->ajustes );
		$this->respaldos    = new Respaldos( $this->ajustes, $this->referencias );
		$this->convertidor  = new Convertidor( $this->ajustes, $this->calidad, $this->exclusiones, $this->respaldos, $this->referencias );
		$this->vista_previa = new VistaPrevia( $this->convertidor );
	}
}
