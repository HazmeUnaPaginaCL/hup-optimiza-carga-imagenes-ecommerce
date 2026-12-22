<?php
/**
 * Plugin Name: HUP - Optimiza y Carga Imágenes · addon de ejemplo
 * Description: Prueba de humo de los hooks de docs/hooks.md. No es para producción.
 * Version:     1.0.0
 * Requires Plugins: hup-optimiza-carga-imagenes-ecommerce
 *
 * Para probarlo: copiar esta carpeta (este archivo y el .js) a wp-content/plugins/
 * como `hupci-addon-ejemplo/` y activarlo. Usa el prefijo `hupciej_`.
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'hupci_register_addon',
	static function ( string $version ): void {
		if ( version_compare( $version, '1.0.0', '<' ) ) {
			return;
		}

		// Header «… Pro» con insignia PRO; sin sistema de licencias todavía.
		add_filter(
			'hupci_pro_estado',
			static fn () => array(
				'activo'   => true,
				'licencia' => null,
			)
		);

		// Una sección propia, marcada como Pro.
		add_filter(
			'hupci_admin_secciones',
			static function ( array $sections ): array {
				$sections['ejemplo'] = array(
					'label' => 'Ejemplo',
					'icon'  => 'dashicons-admin-tools',
					'desc'  => 'Sección agregada por el addon de ejemplo.',
					'pro'   => true,
				);
				return $sections;
			}
		);
		add_action(
			'hupci_seccion_ejemplo',
			static function (): void {
				echo '<div class="hup-card"><div class="hup-card__body"><p id="hupciej-seccion">Contenido del addon.</p></div></div>';
			}
		);

		// Datos extra por producto y una fuente extra en la bandeja.
		add_filter(
			'hupci_producto_item',
			static function ( array $item, WC_Product $product ): array {
				$item['busqueda'] = trim( $product->get_name() . ' ' . $product->get_sku() );
				$item['id']       = 0; // Intento de pisar una clave del plugin: se ignora.
				return $item;
			},
			10,
			2
		);
		add_filter(
			'hupci_tray_sources',
			static function ( array $sources ): array {
				$sources['adjunto'] = array(
					'label' => 'Añadir adjunto por ID',
					'icon'  => 'dashicons-admin-links',
				);
				return $sources;
			}
		);

		// Regla mínima de imagen por defecto: los productos destacados sin foto
		// usan la imagen de la opción hupciej_imagen_destacados.
		add_filter(
			'hupci_imagen_por_defecto',
			static function ( ?array $resultado, WC_Product $product ): ?array {
				$image_id = (int) get_option( 'hupciej_imagen_destacados', 0 );
				if ( $resultado || ! $image_id || ! $product->is_featured() ) {
					return $resultado;
				}
				return array(
					'key'      => 'hupciej:destacados',
					'image_id' => $image_id,
					'label'    => 'Ejemplo · Destacados',
				);
			},
			10,
			2
		);

		add_action(
			'hupci_admin_enqueue',
			static function ( string $tab ): void {
				if ( 'carga' !== $tab ) {
					return;
				}
				wp_enqueue_script( 'hupciej', plugin_dir_url( __FILE__ ) . 'hupci-addon-ejemplo.js', array( 'hupci-workspace', 'wp-hooks', 'wp-api-fetch' ), '1.0.0', true );
				wp_add_inline_script( 'hupciej', 'window.hupciejConfig = ' . wp_json_encode( array( 'rest' => rest_url( 'hupciej/v1/asignar' ) ) ) . ';', 'before' );
			}
		);

		// Ruta REST propia que reutiliza la asignación y el Deshacer del gratuito.
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'hupciej/v1',
					'/asignar',
					array(
						'methods'             => 'POST',
						'permission_callback' => static fn () => current_user_can( 'manage_woocommerce' ),
						'args'                => array(
							'id'       => array( 'type' => 'integer', 'required' => true ),
							'image_id' => array( 'type' => 'integer', 'required' => true ),
						),
						'callback'            => static fn ( WP_REST_Request $request ) => hupci()->asignar_imagen( (int) $request['id'], (int) $request['image_id'] ),
					)
				);
			}
		);
	}
);
