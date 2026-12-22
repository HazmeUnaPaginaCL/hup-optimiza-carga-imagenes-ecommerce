<?php
/**
 * Operaciones de archivos en la carpeta de subidas.
 *
 * Usa WP_Filesystem_Direct: la conversión corre también en WP-Cron y en
 * WP-CLI, donde no se pueden pedir credenciales FTP, y solo trabaja dentro de
 * uploads/, que WordPress ya escribe de forma directa.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Archivos {

	private static ?\WP_Filesystem_Direct $fs = null;

	private static function fs(): \WP_Filesystem_Direct {
		if ( null === self::$fs ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			self::$fs = new \WP_Filesystem_Direct( null );
		}

		return self::$fs;
	}

	/**
	 * Permisos de archivo. WP_Filesystem_Direct usa FS_CHMOD_FILE, que WordPress
	 * solo define dentro de WP_Filesystem(): se pasa siempre explícito, con la
	 * misma fórmula del núcleo.
	 */
	private static function modo(): int {
		return defined( 'FS_CHMOD_FILE' ) ? (int) FS_CHMOD_FILE : ( ( fileperms( ABSPATH . 'index.php' ) & 0777 ) | 0644 );
	}

	public static function copiar( string $de, string $a ): bool {
		return self::fs()->copy( $de, $a, true, self::modo() );
	}

	/** Copia y borra el origen (sin rename(), que no pasa por la API de archivos). */
	public static function mover( string $de, string $a ): bool {
		return self::copiar( $de, $a ) && self::borrar( $de );
	}

	public static function escribir( string $archivo, string $contenido ): bool {
		return self::fs()->put_contents( $archivo, $contenido, self::modo() );
	}

	/** Borra un archivo si existe. Devuelve true si ya no está. */
	public static function borrar( string $archivo ): bool {
		if ( '' === $archivo || ! file_exists( $archivo ) ) {
			return true;
		}
		wp_delete_file( $archivo );
		clearstatcache( true, $archivo );

		return ! file_exists( $archivo );
	}

	public static function bytes( string $archivo ): int {
		return '' !== $archivo && is_file( $archivo ) ? (int) filesize( $archivo ) : 0;
	}

	/**
	 * Crea una carpeta dentro de uploads/ con un index.html vacío y, si se pide,
	 * un .htaccess que bloquea el acceso directo (Apache 2.2 y 2.4; en Nginx
	 * no tiene efecto y el panel lo advierte).
	 */
	public static function carpeta( string $dir, bool $bloquear = false ): bool {
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.html' ) ) {
			self::escribir( $dir . '/index.html', '' );
		}
		if ( $bloquear && ! file_exists( $dir . '/.htaccess' ) ) {
			self::escribir(
				$dir . '/.htaccess',
				"Options -Indexes\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n"
			);
		}

		return true;
	}

	/** Archivos (no carpetas) que casan con un patrón glob. */
	public static function buscar( string $patron ): array {
		$found = glob( $patron );

		return array_values( array_filter( is_array( $found ) ? $found : array(), 'is_file' ) );
	}
}
