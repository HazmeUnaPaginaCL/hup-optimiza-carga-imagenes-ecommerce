<?php
/**
 * Integración con la biblioteca de medios de WordPress.
 *
 * - Acciones masivas «Convertir a WebP» y «Volver al original» (vista de lista;
 *   WordPress no muestra acciones masivas en la cuadrícula).
 * - Botón y casilla «No convertir» en el detalle de cada imagen.
 * - Filtro por formato en la vista de lista.
 * - Etiqueta con el formato en la cuadrícula (opcional).
 *
 * Son pantallas de WordPress, no del panel: usan sus clases (`button`,
 * `notice`), no hup-ui.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

use HUP\CargaImagenes\Plugin;

defined( 'ABSPATH' ) || exit;

final class Medios {

	private const ACCION_CONVERTIR = 'hupci_webp_convertir';
	private const ACCION_REVERTIR  = 'hupci_webp_revertir';
	private const FILTRO           = 'hupci_formato';
	private const AVISO            = 'hupci_webp_aviso_';

	/** Segundos para la acción masiva; lo que no alcance se informa para repetir. */
	private const PRESUPUESTO = 20;

	private Ajustes $ajustes;
	private Convertidor $convertidor;
	private Respaldos $respaldos;
	private Exclusiones $exclusiones;

	public function __construct( Ajustes $ajustes, Convertidor $convertidor, Respaldos $respaldos, Exclusiones $exclusiones ) {
		$this->ajustes     = $ajustes;
		$this->convertidor = $convertidor;
		$this->respaldos   = $respaldos;
		$this->exclusiones = $exclusiones;

		add_filter( 'bulk_actions-upload', array( $this, 'acciones' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'aplicar' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'aviso' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'campos' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( $this, 'guardar_campos' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'filtro' ) );
		add_action( 'pre_get_posts', array( $this, 'filtrar' ) );
		add_action( 'wp_enqueue_media', array( $this, 'enqueue' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_pantalla' ) );
	}

	/** Puede convertir en general (la REST revisa además cada imagen). */
	public static function puede(): bool {
		return current_user_can( Plugin::CAPABILITY ) && current_user_can( 'upload_files' );
	}

	private function activo(): bool {
		return self::puede() && ! Convertidor::conflicto();
	}

	// ── Acciones masivas ─────────────────────────────────────────────────────

	public function acciones( $acciones ) {
		if ( $this->activo() ) {
			$acciones[ self::ACCION_CONVERTIR ] = __( 'Convertir a WebP', 'hup-optimiza-carga-imagenes-ecommerce' );
			$acciones[ self::ACCION_REVERTIR ]  = __( 'Volver al original (WebP)', 'hup-optimiza-carga-imagenes-ecommerce' );
		}

		return $acciones;
	}

	/** WordPress ya revisó el nonce de la pantalla (bulk-media) antes de este filtro. */
	public function aplicar( $redirect, $accion, $ids ) {
		if ( ! in_array( $accion, array( self::ACCION_CONVERTIR, self::ACCION_REVERTIR ), true ) || ! $this->activo() ) {
			return $redirect;
		}

		$cuenta = array(
			'accion'      => $accion,
			'hechas'      => 0,
			'omitidas'    => 0,
			'errores'     => 0,
			'sin_permiso' => 0,
			'faltan'      => 0,
			'ahorro'      => 0,
		);
		$inicio = microtime( true );
		$ids    = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );

		foreach ( $ids as $i => $id ) {
			if ( microtime( true ) - $inicio > self::PRESUPUESTO ) {
				$cuenta['faltan'] = count( $ids ) - $i;
				break;
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				++$cuenta['sin_permiso'];
				continue;
			}

			if ( self::ACCION_REVERTIR === $accion ) {
				if ( '' === $this->respaldos->buscar( $id ) ) {
					++$cuenta['omitidas'];
					continue;
				}
				$resultado = Convertidor::con_candado( $id, fn() => $this->respaldos->revertir( $id ) );
			} else {
				if ( ! in_array( get_post_mime_type( $id ), Convertidor::MIMES, true ) || $this->exclusiones->excluida( $id ) ) {
					++$cuenta['omitidas'];
					continue;
				}
				$resultado = $this->convertidor->convertir( $id );
			}

			if ( is_wp_error( $resultado ) ) {
				++$cuenta['errores'];
			} elseif ( ! empty( $resultado['omitida'] ) ) {
				++$cuenta['omitidas'];
			} else {
				++$cuenta['hechas'];
				$cuenta['ahorro'] += (int) ( $resultado['ahorro'] ?? 0 );
			}
		}

		set_transient( self::AVISO . get_current_user_id(), $cuenta, MINUTE_IN_SECONDS );

		return $redirect;
	}

	public function aviso(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->base ) {
			return;
		}
		$clave  = self::AVISO . get_current_user_id();
		$cuenta = get_transient( $clave );
		if ( ! is_array( $cuenta ) ) {
			return;
		}
		delete_transient( $clave );

		$revertir = self::ACCION_REVERTIR === ( $cuenta['accion'] ?? '' );
		$partes   = array();
		if ( $cuenta['hechas'] ) {
			$partes[] = $revertir
				/* translators: %d: cantidad de imágenes. */
				? sprintf( _n( '%d imagen volvió a su original.', '%d imágenes volvieron a su original.', $cuenta['hechas'], 'hup-optimiza-carga-imagenes-ecommerce' ), $cuenta['hechas'] )
				: sprintf(
					/* translators: 1: cantidad de imágenes, 2: espacio ahorrado (p. ej. «1,2 MB»). */
					_n( '%1$d imagen convertida a WebP (%2$s menos).', '%1$d imágenes convertidas a WebP (%2$s menos).', $cuenta['hechas'], 'hup-optimiza-carga-imagenes-ecommerce' ),
					$cuenta['hechas'],
					size_format( max( 0, (int) $cuenta['ahorro'] ) * KB_IN_BYTES )
				);
		}
		if ( $cuenta['omitidas'] ) {
			$partes[] = $revertir
				/* translators: %d: cantidad de imágenes. */
				? sprintf( _n( '%d no tenía copia del original.', '%d no tenían copia del original.', $cuenta['omitidas'], 'hup-optimiza-carga-imagenes-ecommerce' ), $cuenta['omitidas'] )
				/* translators: %d: cantidad de imágenes. */
				: sprintf( _n( '%d se dejó como estaba (no es JPG/PNG, está excluida o el WebP pesaba más).', '%d se dejaron como estaban (no son JPG/PNG, están excluidas o el WebP pesaba más).', $cuenta['omitidas'], 'hup-optimiza-carga-imagenes-ecommerce' ), $cuenta['omitidas'] );
		}
		if ( $cuenta['errores'] ) {
			/* translators: %d: cantidad de imágenes. */
			$partes[] = sprintf( _n( '%d falló: ábrela para ver el detalle.', '%d fallaron: ábrelas para ver el detalle.', $cuenta['errores'], 'hup-optimiza-carga-imagenes-ecommerce' ), $cuenta['errores'] );
		}
		if ( $cuenta['sin_permiso'] ) {
			/* translators: %d: cantidad de imágenes. */
			$partes[] = sprintf( _n( '%d no se tocó porque tu cuenta no puede editarla.', '%d no se tocaron porque tu cuenta no puede editarlas.', $cuenta['sin_permiso'], 'hup-optimiza-carga-imagenes-ecommerce' ), $cuenta['sin_permiso'] );
		}
		if ( $cuenta['faltan'] ) {
			/* translators: %d: cantidad de imágenes. */
			$partes[] = sprintf( _n( 'Faltó tiempo para %d: vuelve a aplicar la acción o usa la conversión en segundo plano.', 'Faltó tiempo para %d: vuelve a aplicar la acción o usa la conversión en segundo plano.', $cuenta['faltan'], 'hup-optimiza-carga-imagenes-ecommerce' ), $cuenta['faltan'] );
		}
		if ( ! $partes ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $cuenta['errores'] || $cuenta['faltan'] ? 'warning' : 'success' ),
			esc_html( implode( ' ', $partes ) )
		);
	}

	// ── Detalle de la imagen ─────────────────────────────────────────────────

	public function campos( $campos, $post ) {
		if ( ! $post instanceof \WP_Post || ! $this->activo() || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $campos;
		}
		$mime = (string) get_post_mime_type( $post->ID );
		if ( ! str_starts_with( $mime, 'image/' ) ) {
			return $campos;
		}

		$id          = (int) $post->ID;
		$convertible = in_array( $mime, Convertidor::MIMES, true );
		$respaldo    = 'image/webp' === $mime && '' !== $this->respaldos->buscar( $id );

		if ( $convertible || $respaldo ) {
			$campos['hupci_webp'] = array(
				'label' => 'WebP',
				'input' => 'html',
				'html'  => sprintf(
					'<button type="button" class="button" data-hupci-webp="%1$s" data-hupci-id="%2$d">%3$s</button> <span class="hupci-webp-estado" role="status" aria-live="polite"></span>',
					esc_attr( $convertible ? 'convertir' : 'revertir' ),
					$id,
					esc_html( $convertible ? __( 'Convertir a WebP', 'hup-optimiza-carga-imagenes-ecommerce' ) : __( 'Volver al original', 'hup-optimiza-carga-imagenes-ecommerce' ) )
				),
			);
		}

		if ( $convertible ) {
			$marcada  = $this->exclusiones->marcada( $id );
			$por_regla = ! $marcada && $this->exclusiones->excluida( $id );
			$campos['hupci_webp_excluir'] = array(
				'label' => __( 'Excluir', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'input' => 'html',
				'html'  => sprintf(
					'<input type="hidden" name="attachments[%1$d][hupci_webp_campo]" value="1"><label><input type="checkbox" name="attachments[%1$d][hupci_webp_excluir]" value="1" %2$s> %3$s</label>%4$s',
					$id,
					checked( $marcada, true, false ),
					esc_html__( 'No convertir esta imagen a WebP', 'hup-optimiza-carga-imagenes-ecommerce' ),
					$por_regla ? '<br><em>' . esc_html__( 'Ya la excluye un patrón de nombre de los ajustes.', 'hup-optimiza-carga-imagenes-ecommerce' ) . '</em>' : ''
				),
			);
		}

		return $campos;
	}

	/**
	 * Solo actúa si el formulario trae el campo oculto: otros guardados del
	 * adjunto que no muestran la casilla no deben borrar la marca.
	 */
	public function guardar_campos( $post, $adjunto ) {
		$id = (int) ( $post['ID'] ?? 0 );
		if ( ! $id || ! is_array( $adjunto ) || empty( $adjunto['hupci_webp_campo'] ) || ! self::puede() || ! current_user_can( 'edit_post', $id ) ) {
			return $post;
		}

		$this->exclusiones->marcar( $id, ! empty( $adjunto['hupci_webp_excluir'] ) );
		Convertidor::olvidar_pendientes();

		return $post;
	}

	// ── Filtro por formato (vista de lista) ──────────────────────────────────

	/** @return array<string,string> */
	private static function formatos(): array {
		return array(
			'webp'     => __( 'Solo WebP', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'jpg-png'  => __( 'Solo JPG y PNG', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'respaldo' => __( 'Con copia del original', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);
	}

	/** Valor del filtro: solo lectura de la URL para filtrar, sin cambiar nada. */
	private static function formato_pedido(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filtro de una lista (solo lectura), igual que los filtros de WordPress.
		$valor = isset( $_GET[ self::FILTRO ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTRO ] ) ) : '';

		return array_key_exists( $valor, self::formatos() ) ? $valor : '';
	}

	public function filtro( $post_type = '' ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->base || ! self::puede() ) {
			return;
		}
		$actual = self::formato_pedido();
		printf( '<label for="%1$s" class="screen-reader-text">%2$s</label><select name="%1$s" id="%1$s">', esc_attr( self::FILTRO ), esc_html__( 'Filtrar por formato', 'hup-optimiza-carga-imagenes-ecommerce' ) );
		printf( '<option value="">%s</option>', esc_html__( 'Todos los formatos', 'hup-optimiza-carga-imagenes-ecommerce' ) );
		foreach ( self::formatos() as $valor => $texto ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $valor ), selected( $actual, $valor, false ), esc_html( $texto ) );
		}
		echo '</select>';
	}

	public function filtrar( $query ): void {
		if ( ! is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query() || 'attachment' !== $query->get( 'post_type' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'upload' !== $screen->base ) {
			return;
		}

		switch ( self::formato_pedido() ) {
			case 'webp':
				$query->set( 'post_mime_type', 'image/webp' );
				break;
			case 'jpg-png':
				$query->set( 'post_mime_type', Convertidor::MIMES );
				break;
			case 'respaldo':
				$ids = $this->respaldos->ids();
				$query->set( 'post__in', $ids ? $ids : array( 0 ) );
				break;
		}
	}

	// ── Recursos ─────────────────────────────────────────────────────────────

	/** El botón del detalle vive en el modal de medios, que puede abrirse en cualquier pantalla. */
	public function enqueue(): void {
		if ( ! is_admin() || ! $this->activo() ) {
			return;
		}

		wp_enqueue_script( 'hupci-medios', HUPCI_URL . 'assets/js/medios.js', array( 'wp-api-fetch' ), HUPCI_VERSION, true );
		wp_add_inline_script(
			'hupci-medios',
			'window.hupciMedios = ' . wp_json_encode(
				array(
					'etiqueta' => (bool) $this->ajustes->get( 'etiqueta_formato' ),
					'textos'   => array(
						'convirtiendo' => __( 'Convirtiendo…', 'hup-optimiza-carga-imagenes-ecommerce' ),
						'revirtiendo'  => __( 'Restaurando…', 'hup-optimiza-carga-imagenes-ecommerce' ),
						/* translators: %s: espacio ahorrado, p. ej. «120 KB». */
						'convertida'   => __( 'Listo: %s menos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
						'omitida'      => __( 'Se dejó el original: el WebP pesaba más.', 'hup-optimiza-carga-imagenes-ecommerce' ),
						'revertida'    => __( 'Listo: volvió al original.', 'hup-optimiza-carga-imagenes-ecommerce' ),
						'error'        => __( 'No se pudo completar. Inténtalo de nuevo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
					),
				)
			) . ';',
			'before'
		);
		wp_enqueue_style( 'hupci-medios', HUPCI_URL . 'assets/css/medios.css', array(), HUPCI_VERSION );
	}

	/** La edición de un adjunto (post.php) muestra los campos sin el modal. */
	public function enqueue_pantalla( $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( 'upload.php' === $hook || ( 'post.php' === $hook && $screen && 'attachment' === $screen->post_type ) ) {
			$this->enqueue();
		}
	}
}
