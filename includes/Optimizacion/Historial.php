<?php
/**
 * Historial de la optimización: conversiones, reversiones, errores y limpiezas.
 *
 * Vive en una tabla propia ({prefix}hupci_historial) porque se escribe desde
 * la cola, las subidas y WP-CLI a la vez: una opción con la lista se pisaría.
 * Guarda las últimas MAXIMO entradas; la tabla se borra al desinstalar.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

use HUP\CargaImagenes\Plugin;

defined( 'ABSPATH' ) || exit;

final class Historial {

	/** Versión del esquema; al cambiarla, dbDelta actualiza la tabla. */
	private const VERSION_BD = '1';
	public const OPCION_BD   = 'hupci_historial_bd';
	public const CSV         = 'hupci_historial_csv';

	private const MAXIMO = 5000;

	public function __construct() {
		global $wpdb;
		$wpdb->hupci_historial = $wpdb->prefix . 'hupci_historial';

		if ( self::VERSION_BD !== get_option( self::OPCION_BD ) ) {
			self::instalar();
		}

		add_action( 'hupci_webp_convertida', array( $this, 'convertida' ), 10, 2 );
		add_action( 'hupci_webp_omitida', array( $this, 'omitida' ), 10, 2 );
		add_action( 'hupci_webp_fallida', array( $this, 'fallida' ), 10, 2 );
		add_action( 'hupci_webp_revertida', array( $this, 'revertida' ), 10, 2 );
		add_action( 'admin_post_' . self::CSV, array( $this, 'csv' ) );
	}

	public static function instalar(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$tabla = $wpdb->prefix . 'hupci_historial';
		dbDelta(
			"CREATE TABLE {$tabla} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				fecha datetime NOT NULL,
				adjunto bigint(20) unsigned NOT NULL DEFAULT 0,
				accion varchar(20) NOT NULL,
				estado varchar(10) NOT NULL,
				mensaje text NOT NULL,
				kb int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY adjunto (adjunto)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( self::OPCION_BD, self::VERSION_BD );
	}

	// ── Eventos ──────────────────────────────────────────────────────────────

	public function convertida( $id, $resultado ): void {
		$resultado = is_array( $resultado ) ? $resultado : array();
		$mensaje   = (string) ( $resultado['archivo'] ?? '' );
		if ( ! empty( $resultado['subida'] ) ) {
			/* translators: %s: nombre del archivo. */
			$mensaje = sprintf( __( '%s (al subir)', 'hup-optimiza-carga-imagenes-ecommerce' ), $mensaje );
		}
		$this->anotar( (int) $id, 'convertir', 'ok', $mensaje, (int) ( $resultado['ahorro'] ?? 0 ) );
	}

	public function omitida( $id, $mensaje ): void {
		$this->anotar( (int) $id, 'convertir', 'omitida', (string) $mensaje );
	}

	public function fallida( $id, $error ): void {
		$this->anotar( (int) $id, 'convertir', 'error', $error instanceof \WP_Error ? $error->get_error_message() : '' );
	}

	public function revertida( $id, $archivo ): void {
		$this->anotar( (int) $id, 'revertir', 'ok', wp_basename( (string) $archivo ) );
	}

	/**
	 * @param string $accion convertir · revertir · regenerar · reparar · limpiar.
	 * @param string $estado ok · omitida · error.
	 */
	public function anotar( int $adjunto, string $accion, string $estado, string $mensaje = '', int $kb = 0 ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- tabla propia del plugin.
		$ok = $wpdb->insert(
			$wpdb->hupci_historial,
			array(
				'fecha'   => current_time( 'mysql', true ),
				'adjunto' => max( 0, $adjunto ),
				'accion'  => substr( $accion, 0, 20 ),
				'estado'  => substr( $estado, 0, 10 ),
				'mensaje' => mb_substr( $mensaje, 0, 500 ),
				'kb'      => $kb,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d' )
		);

		// Poda de vez en cuando, no en cada entrada.
		$id = (int) $wpdb->insert_id;
		if ( $ok && $id > self::MAXIMO && 0 === $id % 100 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabla propia del plugin.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->hupci_historial} WHERE id <= %d", $id - self::MAXIMO ) );
		}
	}

	// ── Lectura ──────────────────────────────────────────────────────────────

	/**
	 * Entradas más recientes primero, con la fecha ya en la hora del sitio.
	 *
	 * @return array{filas:array<int,array<string,mixed>>,mas:bool}
	 */
	public function ultimas( int $antes_de = 0, int $limite = 50 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabla propia del plugin.
		$filas = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, fecha, adjunto, accion, estado, mensaje, kb FROM {$wpdb->hupci_historial} WHERE id < %d ORDER BY id DESC LIMIT %d",
				$antes_de > 0 ? $antes_de : PHP_INT_MAX,
				$limite + 1
			),
			ARRAY_A
		);
		$mas   = count( $filas ) > $limite;
		$filas = array_slice( $filas, 0, $limite );

		$titulos = array();
		foreach ( $filas as $fila ) {
			$adjunto = (int) $fila['adjunto'];
			if ( $adjunto && ! isset( $titulos[ $adjunto ] ) ) {
				$titulos[ $adjunto ] = 'attachment' === get_post_type( $adjunto ) && current_user_can( 'edit_post', $adjunto );
			}
		}

		return array(
			'filas' => array_map(
				static fn( array $fila ): array => array(
					'id'      => (int) $fila['id'],
					'fecha'   => self::fecha( (string) $fila['fecha'] ),
					'adjunto' => (int) $fila['adjunto'],
					'enlace'  => ! empty( $titulos[ (int) $fila['adjunto'] ] ) ? (string) get_edit_post_link( (int) $fila['adjunto'], 'raw' ) : '',
					'accion'  => (string) $fila['accion'],
					'estado'  => (string) $fila['estado'],
					'mensaje' => (string) $fila['mensaje'],
					'kb'      => (int) $fila['kb'],
				),
				$filas
			),
			'mas'   => $mas,
		);
	}

	/** Fecha guardada en UTC → «22/12/2026 00:42» en la zona del sitio. */
	public static function fecha( string $utc ): string {
		$marca = strtotime( $utc . ' UTC' );

		return false === $marca ? $utc : (string) wp_date( 'd/m/Y H:i', $marca );
	}

	public function vaciar(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- vacía la tabla propia del plugin.
		$wpdb->query( "TRUNCATE TABLE {$wpdb->hupci_historial}" );
	}

	// ── CSV ──────────────────────────────────────────────────────────────────

	public static function url_csv(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CSV ), self::CSV );
	}

	/** Descarga el historial completo como CSV, por páginas para no llenar la memoria. */
	public function csv(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) || ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'Tu cuenta no puede descargar el historial.', 'hup-optimiza-carga-imagenes-ecommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=hupci-historial-' . gmdate( 'Y-m-d' ) . '.csv' );

		global $wpdb;
		// BOM: Excel abre el archivo con los acentos bien.
		$salida = "\xEF\xBB\xBF" . self::csv_linea( array( 'fecha', 'imagen', 'accion', 'resultado', 'detalle', 'kb_liberados' ) );
		$antes  = PHP_INT_MAX;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabla propia del plugin.
			$filas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, fecha, adjunto, accion, estado, mensaje, kb FROM {$wpdb->hupci_historial} WHERE id < %d ORDER BY id DESC LIMIT %d", $antes, 500 ), ARRAY_A );
			foreach ( $filas as $fila ) {
				$antes   = (int) $fila['id'];
				$salida .= self::csv_linea( array( self::fecha( (string) $fila['fecha'] ), (string) $fila['adjunto'], $fila['accion'], $fila['estado'], $fila['mensaje'], (string) $fila['kb'] ) );
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- es un CSV, no HTML; cada celda va entre comillas y sin fórmulas.
			echo $salida;
			$salida = '';
		} while ( count( $filas ) === 500 );

		exit;
	}

	/**
	 * Una línea de CSV. Las celdas que empiezan con = + - @ se prefijan con '
	 * para que una hoja de cálculo no las ejecute como fórmula (los nombres de
	 * archivo los elige quien sube la imagen).
	 */
	public static function csv_linea( array $celdas ): string {
		$out = array();
		foreach ( $celdas as $celda ) {
			$celda = (string) $celda;
			if ( '' !== $celda && str_contains( "=+-@\t\r", $celda[0] ) ) {
				$celda = "'" . $celda;
			}
			$out[] = '"' . str_replace( '"', '""', $celda ) . '"';
		}

		return implode( ',', $out ) . "\r\n";
	}
}
