<?php
/**
 * Imágenes que no se convierten.
 *
 * Dos mecanismos, porque responden a momentos distintos: una marca por imagen
 * para las que ya están en la biblioteca (un logo cuya transparencia se ve
 * mal), y patrones de nombre para la conversión al subir, cuando el adjunto
 * todavía no existe y nadie pudo marcarlo.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimization;

defined( 'ABSPATH' ) || exit;

final class Exclusions {

	public const META = '_hupci_webp_excluida';

	private Settings $ajustes;

	public function __construct( Settings $ajustes ) {
		$this->ajustes = $ajustes;
	}

	/** @return string[] */
	public function patrones(): array {
		return (array) $this->ajustes->get( 'exclusiones' );
	}

	/**
	 * ¿La ruta casa con algún patrón? Un patrón sin barras se compara solo con
	 * el nombre del archivo, así «*-logo.png» sirve en cualquier carpeta de mes.
	 */
	public function ruta_excluida( string $ruta ): bool {
		$ruta   = ltrim( wp_normalize_path( $ruta ), '/' );
		$nombre = wp_basename( $ruta );
		foreach ( $this->patrones() as $patron ) {
			if ( fnmatch( $patron, str_contains( $patron, '/' ) ? $ruta : $nombre, FNM_CASEFOLD ) ) {
				return true;
			}
		}

		return false;
	}

	public function marcada( int $id ): bool {
		return (bool) get_post_meta( $id, self::META, true );
	}

	/** ¿Excluida por la marca o por un patrón? */
	public function excluida( int $id ): bool {
		if ( $this->marcada( $id ) ) {
			return true;
		}
		$archivo = (string) get_post_meta( $id, '_wp_attached_file', true );

		return '' !== $archivo && $this->ruta_excluida( $archivo );
	}

	public function marcar( int $id, bool $excluir ): void {
		if ( $excluir ) {
			update_post_meta( $id, self::META, 1 );
		} else {
			delete_post_meta( $id, self::META );
		}
	}
}
