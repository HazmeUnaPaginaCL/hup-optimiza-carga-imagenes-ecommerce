<?php
/**
 * Tamaños de imagen: cuáles genera WordPress, tamaños propios y el límite al subir.
 *
 * Cada imagen que se sube se copia una vez por tamaño registrado. Los tamaños
 * alimentan el srcset (el móvil baja la versión chica), así que la idea no es
 * apagarlos todos, sino ver cuánto pesa cada uno y dejar de generar los que
 * nadie usa. Las medidas de los tamaños de WordPress se cambian en Ajustes →
 * Medios y las de WooCommerce en el personalizador: aquí no se pisan.
 *
 * Todo vale para lo que se suba desde ahora; para lo que ya está, Regenerar.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Tamanos {

	public const OPCION = 'hupci_tamanos';

	/** WordPress los usa en la biblioteca de medios: no se pueden apagar. */
	public const PROTEGIDOS = array( 'thumbnail' );

	/** Los que registra WordPress por su cuenta (1536 y 2048 son los «2x» de medium_large y large). */
	private const NUCLEO = array( 'thumbnail', 'medium', 'medium_large', 'large', '1536x1536', '2048x2048' );

	private const PROPIOS_MAX = 20;
	private const LADO_MAX    = 8000;

	public function __construct() {
		add_action( 'init', array( $this, 'registrar' ), 20 );
		add_filter( 'image_size_names_choose', array( $this, 'nombres' ) );
		add_filter( 'intermediate_image_sizes_advanced', array( $this, 'filtrar' ) );
		add_filter( 'big_image_size_threshold', array( $this, 'umbral' ) );
	}

	/** @return array{desactivados:string[],propios:array<int,array{nombre:string,ancho:int,alto:int,recorte:bool}>,maximo:int} */
	public function ajustes(): array {
		$guardado = get_option( self::OPCION, array() );

		return self::normalizar( is_array( $guardado ) ? $guardado : array() );
	}

	/**
	 * maximo: 0 deja a WordPress (2560 px), -1 no achica nunca, >0 es el lado mayor.
	 */
	public static function normalizar( array $in ): array {
		$desactivados = array();
		foreach ( (array) ( $in['desactivados'] ?? array() ) as $slug ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' !== $slug && ! in_array( $slug, self::PROTEGIDOS, true ) && ! in_array( $slug, $desactivados, true ) ) {
				$desactivados[] = $slug;
			}
		}

		$propios = array();
		foreach ( (array) ( $in['propios'] ?? array() ) as $propio ) {
			$propio = is_array( $propio ) ? $propio : array();
			$nombre = sanitize_key( (string) ( $propio['nombre'] ?? '' ) );
			$ancho  = max( 0, min( self::LADO_MAX, (int) ( $propio['ancho'] ?? 0 ) ) );
			$alto   = max( 0, min( self::LADO_MAX, (int) ( $propio['alto'] ?? 0 ) ) );
			if ( '' === $nombre || ( ! $ancho && ! $alto ) || isset( $propios[ $nombre ] ) || count( $propios ) >= self::PROPIOS_MAX ) {
				continue;
			}
			$propios[ $nombre ] = array(
				'nombre'  => $nombre,
				'ancho'   => $ancho,
				'alto'    => $alto,
				// Recortar necesita las dos medidas.
				'recorte' => ! empty( $propio['recorte'] ) && $ancho && $alto,
			);
		}

		$maximo = (int) ( $in['maximo'] ?? 0 );
		$maximo = $maximo < 0 ? -1 : ( $maximo > 0 ? max( 320, min( self::LADO_MAX, $maximo ) ) : 0 );

		return array(
			'desactivados' => $desactivados,
			'propios'      => array_values( $propios ),
			'maximo'       => $maximo,
		);
	}

	public function guardar( array $in ): array|\WP_Error {
		$nuevo = self::normalizar( $in );

		// Un tamaño propio no puede llamarse como uno que ya registró otro.
		$ajenos = array_diff( array_keys( wp_get_registered_image_subsizes() ), array_column( $this->ajustes()['propios'], 'nombre' ) );
		foreach ( $nuevo['propios'] as $propio ) {
			if ( in_array( $propio['nombre'], $ajenos, true ) ) {
				return new \WP_Error(
					'hupci_tamano_existe',
					/* translators: %s: nombre del tamaño. */
					sprintf( __( 'Ya existe un tamaño llamado «%s». Elige otro nombre.', 'hup-optimiza-carga-imagenes-ecommerce' ), $propio['nombre'] ),
					array( 'status' => 400 )
				);
			}
		}

		update_option( self::OPCION, $nuevo, false );
		Inventario::olvidar();

		return $nuevo;
	}

	// ── Filtros de WordPress ─────────────────────────────────────────────────

	/** Prioridad 20: el tema y los plugins ya registraron los suyos. */
	public function registrar(): void {
		foreach ( $this->ajustes()['propios'] as $propio ) {
			add_image_size( $propio['nombre'], $propio['ancho'], $propio['alto'], $propio['recorte'] );
		}
	}

	/** Los propios aparecen en el selector de tamaño del editor. */
	public function nombres( $nombres ) {
		$nombres = is_array( $nombres ) ? $nombres : array();
		foreach ( $this->ajustes()['propios'] as $propio ) {
			$nombres[ $propio['nombre'] ] ??= self::etiqueta( $propio['nombre'] );
		}

		return $nombres;
	}

	public function filtrar( $sizes ) {
		if ( ! is_array( $sizes ) ) {
			return $sizes;
		}
		foreach ( $this->ajustes()['desactivados'] as $slug ) {
			unset( $sizes[ $slug ] );
		}

		return $sizes;
	}

	public function umbral( $umbral ) {
		$maximo = $this->ajustes()['maximo'];
		if ( -1 === $maximo ) {
			return false;
		}

		return $maximo > 0 ? $maximo : $umbral;
	}

	// ── Inventario ───────────────────────────────────────────────────────────

	public static function etiqueta( string $slug ): string {
		return ucfirst( str_replace( array( '_', '-' ), ' ', $slug ) );
	}

	/**
	 * Todos los tamaños registrados (más los apagados que ya nadie registra),
	 * con su origen: nucleo · woocommerce · propio · otro · ninguno.
	 *
	 * @return array<string,array{slug:string,etiqueta:string,ancho:int,alto:int,recorte:bool,origen:string,activo:bool,protegido:bool}>
	 */
	public function lista(): array {
		$ajustes = $this->ajustes();
		$propios = array_column( $ajustes['propios'], 'nombre' );
		$lista   = array();

		foreach ( wp_get_registered_image_subsizes() as $slug => $size ) {
			$slug = (string) $slug;
			if ( in_array( $slug, $propios, true ) ) {
				$origen = 'propio';
			} elseif ( in_array( $slug, self::NUCLEO, true ) ) {
				$origen = 'nucleo';
			} elseif ( str_starts_with( $slug, 'woocommerce_' ) || str_starts_with( $slug, 'shop_' ) ) {
				$origen = 'woocommerce';
			} else {
				$origen = 'otro';
			}
			$lista[ $slug ] = array(
				'slug'      => $slug,
				'etiqueta'  => self::etiqueta( $slug ),
				'ancho'     => (int) ( $size['width'] ?? 0 ),
				'alto'      => (int) ( $size['height'] ?? 0 ),
				'recorte'   => ! empty( $size['crop'] ),
				'origen'    => $origen,
				'activo'    => ! in_array( $slug, $ajustes['desactivados'], true ),
				'protegido' => in_array( $slug, self::PROTEGIDOS, true ),
			);
		}

		foreach ( $ajustes['desactivados'] as $slug ) {
			$lista[ $slug ] ??= array(
				'slug'      => $slug,
				'etiqueta'  => self::etiqueta( $slug ),
				'ancho'     => 0,
				'alto'      => 0,
				'recorte'   => false,
				'origen'    => 'ninguno',
				'activo'    => false,
				'protegido' => false,
			);
		}

		return $lista;
	}

	public function desactivado( string $slug ): bool {
		return in_array( $slug, $this->ajustes()['desactivados'], true );
	}
}
