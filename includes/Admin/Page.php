<?php
/**
 * Panel del plugin en Productos → «HUP - Imágenes», con hup-ui.
 *
 * Un solo submenú; las secciones se navegan con `?tab=`.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Admin;

use HUP\CargaImagenes\Optimizacion\Convertidor;
use HUP\CargaImagenes\Optimizacion\Respaldos;
use HUP\CargaImagenes\Plugin;

defined( 'ABSPATH' ) || exit;

final class Page {

	/** Hook de la pantalla (`product_page_{slug}`), para addons que carguen sus propios assets. */
	public const HOOK = 'product_page_' . Plugin::PAGE;

	private const UI_VERSION = '1.5.0';
	private const COLOR      = '#db2777';
	private const MAX_TABS   = 7;

	public function __construct() {
		// Registrar después de Valoraciones y antes de que el addon agregue su insignia (prioridad 9999).
		add_action( 'admin_menu', array( $this, 'register_menu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . HUPCI_BASENAME, array( $this, 'action_links' ) );
	}

	public function register_menu(): void {
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'HUP - Imágenes', 'hup-optimiza-carga-imagenes-ecommerce' ),
			__( 'HUP - Imágenes', 'hup-optimiza-carga-imagenes-ecommerce' ),
			Plugin::CAPABILITY,
			Plugin::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * @param string[] $links Enlaces de la fila del plugin.
	 */
	public function action_links( array $links ): array {
		if ( current_user_can( Plugin::CAPABILITY ) ) {
			array_unshift(
				$links,
				sprintf( '<a href="%s">%s</a>', esc_url( Plugin::admin_url() ), esc_html__( 'Configuración', 'hup-optimiza-carga-imagenes-ecommerce' ) )
			);
		}

		return $links;
	}

	/**
	 * Secciones del menú lateral: clave => label, icon, desc y pro.
	 *
	 * Un addon puede sumar secciones con `hupci_admin_secciones`, pero no quitar
	 * ni cambiar las del plugin. «Guía» y «Más de HUP» quedan siempre al final,
	 * bajo el separador.
	 *
	 * @return array<string, array{label:string, icon:string, desc:string, pro:bool}>
	 */
	public function sections(): array {
		$own = array(
			'carga'        => array(
				'label' => __( 'Carga de imágenes', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-format-image',
				'desc'  => __( 'Usa fotos de tu equipo o de la biblioteca para completar el catálogo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
			'por-defecto'  => array(
				'label' => __( 'Imagen por defecto', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-format-gallery',
				'desc'  => __( 'Lo que ve el cliente mientras un producto no tiene foto propia.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
			'optimizacion' => array(
				'label' => __( 'Optimización', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-performance',
				'desc'  => __( 'Convierte tus fotos JPG y PNG a WebP para que la tienda cargue más rápido.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
		);
		$more = array(
			'guia'         => array(
				'label' => __( 'Guía', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-book',
				'desc'  => __( 'Cómo completar las fotos del catálogo paso a paso.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
			'mas-de-hup'   => array(
				'label' => __( 'Más de HUP', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-admin-plugins',
				'desc'  => __( 'Lo que suma el Pro y otros plugins gratuitos de HUP.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
		);

		/**
		 * Secciones del panel. Las claves del plugin se reponen después del filtro.
		 *
		 * @param array $sections clave => array( 'label', 'icon' (dashicon), 'desc', 'pro' (bool) ).
		 */
		$filtered = apply_filters( 'hupci_admin_secciones', $own + $more );
		$extra    = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $section ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || isset( $own[ $key ] ) || isset( $more[ $key ] ) || ! is_array( $section ) || empty( $section['label'] ) ) {
				continue;
			}
			$extra[ $key ] = array(
				'label' => (string) $section['label'],
				'icon'  => sanitize_html_class( (string) ( $section['icon'] ?? 'dashicons-admin-generic' ) ),
				'desc'  => (string) ( $section['desc'] ?? '' ),
				'pro'   => ! empty( $section['pro'] ),
			);
		}
		$extra = array_slice( $extra, 0, self::MAX_TABS - count( $own ) - count( $more ), true );

		$sections = array();
		foreach ( $own + $extra + $more as $key => $section ) {
			$sections[ $key ] = $section + array( 'pro' => false );
		}

		return $sections;
	}

	/**
	 * Pestañas internas de «Optimización»: clave => etiqueta.
	 *
	 * Un addon puede sumar hasta 2 pestañas con `hupci_optimizacion_pestanas`
	 * sin gastar los cupos del menú lateral. Las claves del plugin se reponen
	 * después del filtro.
	 *
	 * @return array<string, string>
	 */
	private function optimizacion_pestanas(): array {
		$own = array(
			''           => __( 'Convertir', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'biblioteca' => __( 'Biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'historial'  => __( 'Historial', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);

		/**
		 * Pestañas internas de la sección «Optimización».
		 *
		 * @param array<string, string> $pestanas clave => etiqueta ('' es «Convertir»).
		 */
		$filtered = apply_filters( 'hupci_optimizacion_pestanas', $own );
		$extra    = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $label ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || isset( $own[ $key ] ) || ! is_string( $label ) || '' === trim( $label ) ) {
				continue;
			}
			$extra[ $key ] = $label;
		}

		return $own + array_slice( $extra, 0, 2, true );
	}

	/** Pestaña interna de «Optimización»: '' (Convertir), biblioteca, historial o una del addon. */
	private function current_sub( ?array $pestanas = null ): string {
		$pestanas ??= $this->optimizacion_pestanas();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige la pestaña que se muestra.
		$sub = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : '';

		return isset( $pestanas[ $sub ] ) ? $sub : '';
	}

	private function current_tab( array $sections ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo elige la sección que se muestra.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return isset( $sections[ $tab ] ) ? $tab : 'carga';
	}

	public function enqueue_assets( string $hook ): void {
		if ( self::HOOK !== $hook || ! current_user_can( Plugin::CAPABILITY ) ) {
			return;
		}

		$slug    = HUPCI_SLUG;
		$tokens  = 'hup-ui-tokens-' . $slug;
		$ui      = 'hup-ui-' . $slug;
		$tab     = $this->current_tab( $this->sections() );
		$can_use = current_user_can( 'upload_files' );
		$sub     = 'optimizacion' === $tab && $can_use ? $this->current_sub() : '';

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( $tokens, HUPCI_URL . 'hup-ui/tokens.css', array(), self::UI_VERSION );
		wp_enqueue_style( $ui, HUPCI_URL . 'hup-ui/hup-admin.css', array( $tokens ), self::UI_VERSION );
		wp_enqueue_style( 'hupci-panel', HUPCI_URL . 'assets/css/panel.css', array( $ui, 'dashicons' ), $this->asset_version( 'css/panel.css' ) );
		wp_enqueue_script( $ui, HUPCI_URL . 'hup-ui/hup-admin.js', array(), self::UI_VERSION, true );

		$media = array();
		if ( $can_use && ( in_array( $tab, array( 'carga', 'por-defecto' ), true ) || ( 'optimizacion' === $tab && '' === $sub ) ) ) {
			wp_enqueue_media();
			$media[] = 'media-editor';
		}

		$first = '';
		if ( 'carga' === $tab ) {
			wp_enqueue_script( 'hupci-tray', HUPCI_URL . 'assets/js/tray.js', array_merge( array( $ui, 'wp-hooks' ), $media ), $this->asset_version( 'js/tray.js' ), true );
			wp_enqueue_script( 'hupci-workspace', HUPCI_URL . 'assets/js/workspace.js', array( 'hupci-tray' ), $this->asset_version( 'js/workspace.js' ), true );
			$first = 'hupci-tray';
		} elseif ( 'por-defecto' === $tab ) {
			wp_enqueue_script( 'hupci-placeholders', HUPCI_URL . 'assets/js/placeholders.js', array_merge( array( $ui ), $media ), $this->asset_version( 'js/placeholders.js' ), true );
			$first = 'hupci-placeholders';
		} elseif ( 'optimizacion' === $tab && $can_use && in_array( $sub, array( 'biblioteca', 'historial' ), true ) ) {
			wp_enqueue_script( 'hupci-biblioteca', HUPCI_URL . 'assets/js/biblioteca.js', array( $ui ), $this->asset_version( 'js/biblioteca.js' ), true );
			$first = 'hupci-biblioteca';
		} elseif ( 'optimizacion' === $tab && $can_use && '' === $sub ) {
			wp_enqueue_script( 'hupci-optimizacion', HUPCI_URL . 'assets/js/optimizacion.js', array_merge( array( $ui ), $media ), $this->asset_version( 'js/optimizacion.js' ), true );
			$first = 'hupci-optimizacion';
		}

		if ( '' !== $first ) {
			// wp_localize_script convertiría los booleanos en texto ("0" es truthy en JS).
			wp_add_inline_script(
				$first,
				'window.hupciConfig = ' . wp_json_encode( $this->config( $can_use, $tab, $sub ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
				'before'
			);
		}

		/**
		 * Se cargaron los assets del panel. Los addons encolan aquí los suyos.
		 *
		 * @param string $tab Sección abierta.
		 * @param string $sub Pestaña interna abierta dentro de «optimizacion» ('' en el resto).
		 */
		do_action( 'hupci_admin_enqueue', $tab, $sub );
	}

	private function config( bool $can_use_media, string $tab, string $sub = '' ): array {
		$namespace = Plugin::REST_NAMESPACE;
		$config    = array(
			'pendingUrl'            => rest_url( $namespace . '/pending' ),
			'assignmentsUrl'        => rest_url( $namespace . '/assignments' ),
			'undoUrl'               => rest_url( $namespace . '/assignments/undo' ),
			'preferenciasUrl'       => rest_url( $namespace . '/preferencias' ),
			'modoCarga'             => \HUP\CargaImagenes\Preferencias::modo_carga( get_current_user_id() ),
			'porPagina'             => \HUP\CargaImagenes\Preferencias::por_pagina( get_current_user_id() ),
			'editUrl'               => admin_url( 'post.php?post=__ID__&action=edit' ),
			'skuUrl'                => rest_url( $namespace . '/sku-matches' ),
			'uploadUrl'             => rest_url( 'wp/v2/media' ),
			'coverageUrl'           => rest_url( $namespace . '/coverage' ),
			'placeholdersUrl'       => rest_url( $namespace . '/placeholders' ),
			'previewUrl'            => rest_url( $namespace . '/placeholders/preview' ),
			'productsUrl'           => rest_url( $namespace . '/placeholders/products' ),
			'placeholderLabels'     => $this->placeholder_labels(),
			'canUseMedia'           => $can_use_media,
			'maxUploadSize'         => $can_use_media ? wp_max_upload_size() : 0,
			'nonce'                 => wp_create_nonce( 'wp_rest' ),
			'labels'                => $this->labels(),
		);
		if ( 'optimizacion' === $tab && '' === $sub ) {
			$config['webp'] = $this->config_webp();
		} elseif ( 'optimizacion' === $tab ) {
			$config['biblioteca'] = array(
				'url'          => rest_url( Plugin::REST_NAMESPACE . '/biblioteca/' ),
				'puedeTamanos' => current_user_can( 'manage_options' ),
				'labels'       => $this->biblioteca_labels(),
			);
		}

		/**
		 * Configuración que recibe el JS del panel como `window.hupciConfig`.
		 * Las claves del plugin se reponen después del filtro.
		 *
		 * @param array $config Configuración.
		 */
		$filtered = apply_filters( 'hupci_admin_config', $config );

		return array_merge( is_array( $filtered ) ? $filtered : array(), $config );
	}

	/** Datos de partida de «Optimización». Lee la cola sin avanzarla: abrir la página no convierte nada. */
	private function config_webp(): array {
		$modulo = hupci()->optimizacion();

		return array(
			'url'        => rest_url( Plugin::REST_NAMESPACE . '/webp/' ),
			'conflicto'  => Convertidor::conflicto(),
			'soporta'    => Convertidor::soporta( 'image/webp' ),
			'pendientes' => $modulo->convertidor->contar_pendientes(),
			'ahorro_kb'  => $modulo->ajustes->ahorro_kb(),
			'respaldos'  => $modulo->respaldos->estadisticas(),
			'respaldo'   => (bool) $modulo->ajustes->get( 'respaldo' ),
			'cola'       => $modulo->cola->leer(),
			'labels'     => $this->optimizacion_labels(),
		);
	}

	public function render(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Tu cuenta no puede acceder a esta pantalla.', 'hup-optimiza-carga-imagenes-ecommerce' ), '', array( 'response' => 403 ) );
		}

		$sections = $this->sections();
		$current  = $this->current_tab( $sections );
		$pro      = Pro::estado();
		$name     = __( 'HUP - Optimiza y Carga Imágenes Ecommerce', 'hup-optimiza-carga-imagenes-ecommerce' );
		?>
		<div class="wrap">
			<h1 class="screen-reader-text"><?php echo esc_html( $name ); ?></h1>
			<?php settings_errors(); ?>

			<div class="hup-app" style="--hup-plugin:<?php echo esc_attr( self::COLOR ); ?>">
				<header class="hup-header">
					<div class="hup-header__icon"><span class="dashicons dashicons-format-image" aria-hidden="true"></span></div>
					<div class="hup-header__text">
						<h2 class="hup-header__title">
							<?php echo esc_html( $pro['activo'] ? $name . ' Pro' : $name ); ?>
							<span class="hup-badge hup-badge--version">v<?php echo esc_html( HUPCI_VERSION ); ?></span>
							<?php if ( $pro['activo'] ) : ?>
								<span class="hup-badge hup-badge--pro">PRO</span>
								<?php if ( true === $pro['licencia'] ) : ?>
									<span class="hup-badge hup-badge--success hup-badge--dot"><?php esc_html_e( 'Licencia activa', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
								<?php elseif ( false === $pro['licencia'] ) : ?>
									<span class="hup-badge hup-badge--warning hup-badge--dot"><?php esc_html_e( 'Sin licencia', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
						</h2>
						<p class="hup-header__desc"><?php esc_html_e( 'Completa la imagen principal de tus productos desde una cuadrícula de pendientes.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
					</div>
					<div class="hup-header__support"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e( '¿Dudas o soporte?', 'hup-optimiza-carga-imagenes-ecommerce' ); ?> <a href="mailto:contacto@hazmeunapagina.cl">contacto@hazmeunapagina.cl</a></div>
				</header>

				<div class="hup-layout">
					<nav class="hup-nav" aria-label="<?php esc_attr_e( 'Secciones', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>">
						<ul class="hup-nav__list">
							<?php foreach ( $sections as $key => $section ) : ?>
								<?php if ( 'guia' === $key ) : ?>
									<li class="hup-nav__sep" role="separator"></li>
								<?php endif; ?>
								<li>
									<a class="hup-nav__item<?php echo $key === $current ? ' is-active' : ''; ?>" href="<?php echo esc_url( Plugin::admin_url( $key ) ); ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?>>
										<span class="dashicons <?php echo esc_attr( $section['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $section['label'] ); ?>
										<?php if ( $section['pro'] ) : ?>
											<span class="hup-nav__pro">PRO</span>
										<?php endif; ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
						<div class="hup-nav__footer">
							<?php
							printf(
								/* translators: %s: enlace a HUP. */
								esc_html__( 'Hecho por %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
								'<a href="https://hazmeunapagina.cl" target="_blank" rel="noopener noreferrer"><strong>HUP</strong></a>'
							);
							?>
							<span aria-hidden="true">💻</span><br>
							<?php
							printf(
								/* translators: %s: enlace a los plugins de HUP en WordPress.org. */
								esc_html__( 'Desde Quilpué para %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
								'<a href="https://wordpress.org/plugins/search/hup/" target="_blank" rel="noopener noreferrer"><strong>WordPress</strong></a>'
							);
							?>
						</div>
					</nav>

					<main class="hup-main">
						<div class="hup-page-head">
							<h2 id="hupci-heading" tabindex="-1"><?php echo esc_html( $sections[ $current ]['label'] ); ?></h2>
							<?php if ( '' !== $sections[ $current ]['desc'] ) : ?>
								<p><?php echo esc_html( $sections[ $current ]['desc'] ); ?></p>
							<?php endif; ?>
						</div>
						<?php
						$this->render_section( $current, $pro['activo'] );

						/**
						 * Contenido de una sección, propia o de un addon. Se dispara
						 * después de lo que imprime el plugin.
						 */
						do_action( 'hupci_seccion_' . $current );
						?>
					</main>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_section( string $tab, bool $pro_active ): void {
		$can_use_media = current_user_can( 'upload_files' );

		switch ( $tab ) {
			case 'carga':
				$categories = $this->get_filter_terms( 'product_cat' );
				$brands     = $this->get_filter_terms( 'product_brand' );
				$statuses     = get_post_stati( array( 'internal' => false ), 'objects' );
				$tray_sources = $this->tray_sources();
				$por_pagina   = \HUP\CargaImagenes\Preferencias::por_pagina( get_current_user_id() );
				require HUPCI_PATH . 'templates/carga.php';
				break;
			case 'por-defecto':
				require HUPCI_PATH . 'templates/por-defecto.php';
				break;
			case 'optimizacion':
				$pestanas   = $this->optimizacion_pestanas();
				$sub        = $this->current_sub( $pestanas );
				$puede_todo = $can_use_media && current_user_can( 'edit_others_posts' );
				if ( $can_use_media ) {
					require HUPCI_PATH . 'templates/optimizacion-pestanas.php';
				}
				if ( $can_use_media && 'biblioteca' === $sub ) {
					$puede_tamanos = $puede_todo && current_user_can( 'manage_options' );
					require HUPCI_PATH . 'templates/biblioteca.php';
					/**
					 * Contenido de una pestaña interna de «Optimización».
					 */
					do_action( 'hupci_optimizacion_pestana_' . $sub );
					break;
				}
				if ( $can_use_media && 'historial' === $sub ) {
					require HUPCI_PATH . 'templates/historial.php';
					do_action( 'hupci_optimizacion_pestana_' . $sub );
					break;
				}
				if ( $can_use_media && '' !== $sub ) {
					do_action( 'hupci_optimizacion_pestana_' . $sub );
					break;
				}
				$ajustes      = hupci()->optimizacion()->ajustes->todos();
				$conflicto    = Convertidor::conflicto();
				$soporta      = Convertidor::soporta( 'image/webp' );
				$soporta_avif = Convertidor::soporta( 'image/avif' );
				$protegida    = Respaldos::protegida();
				require HUPCI_PATH . 'templates/optimizacion.php';
				break;
			case 'guia':
				require HUPCI_PATH . 'templates/guia.php';
				break;
			case 'mas-de-hup':
				require HUPCI_PATH . 'templates/mas-de-hup.php';
				break;
		}

		$avisos = $pro_active ? array() : Pro::avisos( $tab );
		if ( $avisos ) {
			require HUPCI_PATH . 'templates/avisos-pro.php';
		}
	}

	/**
	 * Botones extra de la bandeja, junto a «Elegir de la biblioteca».
	 *
	 * El plugin no trae ninguno. Un addon los suma con `hupci_tray_sources` y
	 * los conecta desde JS con la acción `hupci.bandeja.lista`.
	 *
	 * @return array<string, array{label:string, icon:string}>
	 */
	private function tray_sources(): array {
		/**
		 * @param array $sources clave => array( 'label' => texto, 'icon' => dashicon ).
		 */
		$filtered = apply_filters( 'hupci_tray_sources', array() );
		$sources  = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $source ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! is_array( $source ) || empty( $source['label'] ) ) {
				continue;
			}
			$sources[ $key ] = array(
				'label' => (string) $source['label'],
				'icon'  => sanitize_html_class( (string) ( $source['icon'] ?? 'dashicons-admin-links' ) ),
			);
		}

		return $sources;
	}

	private function get_filter_terms( string $taxonomy ): array {
		if ( ! is_object_in_taxonomy( 'product', $taxonomy ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);

		return is_wp_error( $terms ) ? array() : $terms;
	}

	private function asset_version( string $relative_path ): string {
		$path = HUPCI_PATH . 'assets/' . $relative_path;

		return is_readable( $path ) ? HUPCI_VERSION . '.' . filemtime( $path ) : HUPCI_VERSION;
	}

	private function placeholder_labels(): array {
		return array(
			'loadError'      => __( 'No se pudo cargar la configuración.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'saveError'      => __( 'No se pudo guardar la imagen por defecto.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'saving'         => __( 'Guardando…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'save'           => __( 'Guardar configuración', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'saved'          => __( 'Cambios guardados.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'chooseImage'    => __( 'Elegir imagen por defecto', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'useImage'       => __( 'Usar imagen', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: ID del adjunto de WordPress. */
			'image'          => __( 'Imagen %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'noImage'        => __( 'Sin imagen seleccionada', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'findProduct'    => __( 'Elige un producto', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'noProducts'     => __( 'No se encontraron productos editables.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'searchError'    => __( 'No se pudieron buscar los productos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'previewError'   => __( 'No se pudo mostrar la vista previa.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'previewLoading' => __( 'Cargando vista previa…', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);
	}

	private function biblioteca_labels(): array {
		return array(
			'errorGeneral'              => __( 'No se pudo completar. Inténtalo de nuevo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'estadoOk'                  => __( 'Listo', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'estadoOmitida'             => __( 'Sin cambios', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'estadoError'               => __( 'Error', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'acciones'                  => $this->historial_acciones(),
			'confirmarVaciarHistorial'  => __( '¿Vaciar el historial? Se borran todos los movimientos guardados.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'historialVaciado'          => __( 'Historial vaciado.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'imagenes'                  => __( 'Imágenes', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'archivos'                  => __( 'Archivos en disco', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'pesoTotal'                 => __( 'Peso total', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'enMiniaturas'              => __( 'En miniaturas', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: peso (ej. 12 MB), 2: porcentaje del total. */
			'pesoPct'                   => __( '%1$s (%2$s %%)', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'liberado'                  => __( 'Liberado por el plugin', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'formatos'                  => array(
				'jpg'   => __( 'JPG', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'png'   => __( 'PNG', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'webp'  => __( 'WebP', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'gif'   => __( 'GIF', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'avif'  => __( 'AVIF', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'otros' => __( 'Otros', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
			/* translators: 1: peso, 2: cantidad de archivos. */
			'formatoValor'              => __( '%1$s · %2$s archivos', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: fecha y hora. */
			'medido'                    => __( 'Medido el %s. Se vuelve a medir solo cada 15 minutos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'libre'                     => __( 'libre', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: medidas (ej. 300 × 300). */
			'recortada'                 => __( '%s · recortada', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del tamaño. */
			'generar'                   => __( 'Generar el tamaño %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'protegido'                 => __( 'WordPress lo usa en la biblioteca de medios: siempre se genera.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sinGuardar'                => __( 'Nuevo: guarda los cambios para crearlo', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'origenes'                  => array(
				'nucleo'      => __( 'WordPress', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'woocommerce' => __( 'WooCommerce', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'propio'      => __( 'Tuyo', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'otro'        => __( 'Tema o plugin', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'ninguno'     => __( 'Ya nadie lo registra', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
			/* translators: %s: nombre del tamaño. */
			'quitarTamano'              => __( 'Quitar el tamaño %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sinAhorro'                 => __( 'Sin ahorro', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sinAhorroTip'              => __( 'En la mayoría de las fotos pesa casi lo mismo que el original: no le ahorra nada al navegador.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'faltaNombre'               => __( 'Ponle un nombre al tamaño (letras, números, - y _).', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'faltaMedida'               => __( 'Indica al menos el ancho o el alto.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del tamaño. */
			'nombreUsado'               => __( 'Ya hay un tamaño llamado «%s».', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'demasiados'                => __( 'Puedes tener hasta 20 tamaños propios.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: lista de tamaños. */
			'confirmarDesactivar'       => __( 'Vas a dejar de generar: %s. Las fotos que subas desde ahora no tendrán esas versiones. ¿Seguir?', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'guardado'                  => __( 'Cambios guardados.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'preparando'                => __( 'Preparando…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: ID de la imagen, 2: error. */
			'imagenError'               => __( 'Imagen %1$s: %2$s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: imágenes hechas, 2: total. */
			'regenAvance'               => __( '%1$s de %2$s imágenes', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: imágenes, 2: errores. */
			'regenListo'                => __( 'Listo: %1$s imágenes regeneradas, %2$s con error.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: imágenes, 2: errores. */
			'regenDetenido'             => __( 'Detenido: %1$s imágenes regeneradas, %2$s con error. Puedes volver a empezar cuando quieras.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'reparar'                   => __( 'Reparar', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la imagen o archivo. */
			'repararEn'                 => __( 'Reparar %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'aMano'                     => __( 'Se arregla a mano', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'problemas'                 => array(
				'sin_archivo'     => __( 'Sin archivo', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'formato'         => __( 'Formato mal registrado', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'sin_datos'       => __( 'Sin medidas', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'faltan_tamanos'  => __( 'Faltan miniaturas', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'referencia_rota' => __( 'Foto que no existe', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
			'reparado'                  => __( 'Reparado', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'etapas'                    => array(
				/* translators: %s: cantidad revisada. */
				'adjuntos'  => __( 'Revisando las imágenes… (%s)', 'hup-optimiza-carga-imagenes-ecommerce' ),
				/* translators: %s: cantidad revisada. */
				'contenido' => __( 'Revisando páginas y productos… (%s)', 'hup-optimiza-carga-imagenes-ecommerce' ),
				/* translators: %s: cantidad revisada. */
				'meta'      => __( 'Revisando campos personalizados… (%s)', 'hup-optimiza-carga-imagenes-ecommerce' ),
				'otros'     => __( 'Revisando categorías y opciones…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			),
			'todoEnOrden'               => __( 'Todo en orden: cada imagen tiene su archivo y sus miniaturas, y ninguna página apunta a una foto que no existe.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'revisionDetenida'          => __( 'Revisión detenida. Lo que ya apareció sigue en la tabla.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: cantidad reparada, 2: cantidad con error. */
			'reparadas'                 => __( 'Reparados: %1$s. Sin reparar: %2$s.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: cantidad, 2: peso. */
			'borrarSeleccionadas'       => __( 'Borrar %1$s seleccionadas (%2$s)', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: ruta del archivo. */
			'seleccionar'               => __( 'Seleccionar %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'enUso'                     => __( 'Se usa en una página', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'enUsoTip'                  => __( 'Su nombre aparece en el contenido o en la configuración del sitio, así que no se borra.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: carpeta, 2: número de carpeta, 3: total de carpetas. */
			'buscandoEn'                => __( 'Buscando en %1$s (%2$s de %3$s carpetas)…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'raiz'                      => __( 'la carpeta principal', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sinHuerfanas'              => __( 'No hay miniaturas huérfanas.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: cantidad. */
			'confirmarHuerfanas'        => __( '¿Borrar %s miniaturas huérfanas? No se puede deshacer.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: cantidad, 2: peso. */
			'huerfanasBorradas'         => __( 'Borradas: %1$s (%2$s).', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: cantidad, 2: peso, 3: cantidad que no se borró. */
			'huerfanasBorradasSaltadas' => __( 'Borradas: %1$s (%2$s). %3$s se dejaron porque cambiaron o ahora se usan.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'vaciarDesc'                => __( 'Borra las miniaturas de un tamaño que ya no se genera. Si lo vuelves a activar, «Regenerar miniaturas» las crea otra vez.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'vaciarNada'                => __( 'No hay tamaños desactivados con archivos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: tamaño, 2: archivos, 3: peso. */
			'opcionTamano'              => __( '%1$s · %2$s archivos · %3$s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del tamaño. */
			'confirmarVaciar'           => __( '¿Borrar todos los archivos del tamaño %s? Las que aparecen en alguna página se conservan.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: cantidad. */
			'vaciando'                  => __( 'Borrando… %s archivos', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: cantidad, 2: peso. */
			'vaciado'                   => __( 'Borrados: %1$s archivos (%2$s).', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: cantidad, 2: peso, 3: conservados. */
			'vaciadoConservadas'        => __( 'Borrados: %1$s archivos (%2$s). %3$s se conservaron porque aparecen en alguna página.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: cantidad, 2: peso. */
			'copiasDesc'                => __( '%1$s copias · %2$s. Sin ellas no podrás volver al JPG o PNG.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'copiasExpuestas'           => __( 'En este servidor, quien conozca la dirección exacta de una copia podría abrirla.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'copiasNada'                => __( 'No hay copias de originales guardadas.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'confirmarCopias'           => __( '¿Borrar todas las copias de los originales? Las imágenes convertidas ya no podrán volver al JPG o PNG. No se puede deshacer.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: cantidad. */
			'copiasBorradas'            => __( 'Copias borradas: %s.', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);
	}

	/**
	 * Etiquetas de las acciones del historial compartido. Un addon puede sumar
	 * las suyas (por ejemplo, papelera o restaurar) sin pisar las del plugin.
	 *
	 * @return array<string, string>
	 */
	private function historial_acciones(): array {
		$own = array(
			'convertir' => __( 'Convertir', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'revertir'  => __( 'Volver al original', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'regenerar' => __( 'Regenerar', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'reparar'   => __( 'Reparar', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'limpiar'   => __( 'Limpiar', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);

		/**
		 * Etiquetas para acciones del historial (`hupci_historial.accion`).
		 *
		 * @param array<string, string> $acciones clave => etiqueta.
		 */
		$filtered = apply_filters( 'hupci_historial_acciones', $own );
		$extra    = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $label ) {
			$key = sanitize_key( (string) $key );
			if ( '' !== $key && ! isset( $own[ $key ] ) && is_string( $label ) && '' !== trim( $label ) ) {
				$extra[ $key ] = $label;
			}
		}

		return $own + $extra;
	}

	private function optimizacion_labels(): array {
		return array(
			/* translators: %s: cantidad de imágenes. */
			'pendientes'        => __( 'Convertir %s imágenes', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'pendienteUna'      => __( 'Convertir 1 imagen', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'corriendo'         => __( 'Convirtiendo la biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'pausada'           => __( 'Conversión en pausa', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'pausadaConflicto'  => __( 'En pausa: el plugin WebP Image Converter está activo. Desactívalo para continuar.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'terminada'         => __( 'Conversión terminada', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'nada'              => __( 'Tu biblioteca está al día', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'nadaDesc'          => __( 'No quedan imágenes JPG o PNG por convertir.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: cantidad de imágenes. */
			'listas'            => __( '%s imágenes por convertir', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'listaUna'          => __( '1 imagen por convertir', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'listasDesc'        => __( 'Se convierten de a poco. Puedes pausar cuando quieras.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: imágenes revisadas, 2: total de imágenes. */
			'avance'            => __( '%1$s de %2$s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: convertidas, 2: conservadas en su formato, 3: con error, 4: espacio (ej. 12 MB). */
			'resumen'           => __( 'Convertidas: %1$s · Sin cambios: %2$s · Con error: %3$s · Espacio liberado: %4$s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: 1: ID de la imagen, 2: resultado o nombre del archivo. */
			'registro'          => __( 'Imagen %1$s: %2$s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'confirmarSinCopia' => __( 'No se guardará copia de los originales, así que no podrás volver atrás. ¿Convertir igual?', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'confirmarCancelar' => __( '¿Cancelar la conversión? Las imágenes ya convertidas quedan en WebP.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sinConexion'       => __( 'No se pudo consultar el avance. Se reintenta en unos segundos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'elegir'            => __( 'Elegir una imagen', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'usar'              => __( 'Usar esta imagen', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'generando'         => __( 'Generando la vista previa…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'convirtiendo'      => __( 'Convirtiendo…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'restaurando'       => __( 'Restaurando…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'copia'             => __( 'con copia del original', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'excluida'          => __( 'excluida de la conversión', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'porPatron'         => __( 'excluida por un patrón de nombre', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'noEditable'        => __( 'Tu cuenta no puede modificar esta imagen.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'yaWebp'            => __( 'Esta imagen ya está en WebP. Para probar otra calidad, elige una JPG o PNG.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sinSoporte'        => __( 'Esta imagen no se puede convertir: solo JPG y PNG.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: porcentaje de ahorro. */
			'ahorroPct'         => __( '%s%% menos', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'masPesada'         => __( 'Pesa más que el original', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'igual'             => __( 'Pesa lo mismo', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: espacio liberado (ej. 120 KB). */
			'convertida'        => __( 'Imagen convertida: %s menos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'revertida'         => __( 'La imagen volvió a su original.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'marcada'           => __( 'La imagen no se convertirá.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'desmarcada'        => __( 'La imagen se puede volver a convertir.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: calidad de 10 a 100. */
			'calidadGuardada'   => __( 'Calidad guardada: %s.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'guardando'         => __( 'Guardando…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'guardar'           => __( 'Guardar cambios', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'guardado'          => __( 'Cambios guardados.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'errorGeneral'      => __( 'No se pudo completar. Inténtalo de nuevo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);
	}

	private function labels(): array {
		return array(
			'choose'                 => __( 'Elegir imagen', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'chooseFor'              => __( 'Elegir imagen para %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'confirmImage'           => __( 'Asignar imagen', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: SKU del producto. */
			'sku'                    => __( 'SKU %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'saving'                 => __( 'Guardando imagen…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'assigned'               => __( 'Imagen asignada', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'saved'                  => __( 'Imagen asignada a %s.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'coverageError'         => __( 'No se pudo calcular la cobertura de imágenes.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'coverageOwnEmpty'      => __( 'No hay productos con foto propia para estos filtros', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'coveragePendingEmpty'  => __( 'No hay productos sin imagen para estos filtros', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'coverageEditFor'       => __( 'Editar %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'loadError'              => __( 'No se pudieron cargar los productos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'saveError'              => __( 'No se pudo guardar la imagen. Vuelve a intentarlo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'mediaError'             => __( 'No se pudo abrir la biblioteca de medios. Recarga la página y vuelve a intentarlo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'assignHereFor'          => __( 'Asignar aquí la foto activa a %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: número de productos. */
			'selectionCount'         => __( 'Productos seleccionados: %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sameReviewTitle'         => __( 'Revisar asignación múltiple', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'skuReviewTitle'          => __( 'Revisar coincidencias por SKU', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'noSkuMatches'           => __( 'No se encontró un producto pendiente con ese SKU.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'ambiguousSku'           => __( 'El nombre coincide con más de un SKU. Asigna esta foto manualmente.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'duplicateSku'           => __( 'Varias fotos coinciden con este producto. Selecciona una para asignarla.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'skuError'               => __( 'No se pudieron buscar las coincidencias por SKU.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'reviewConfirm'           => __( 'Asignar seleccionadas', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'reviewBusy'              => __( 'Guardando asignaciones…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %1$s: cantidad de éxitos. %2$s: cantidad de errores. */
			'bulkCompleted'           => __( 'Asignaciones guardadas: %1$s. Errores: %2$s.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'undoError'              => __( 'No se pudo deshacer la asignación.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'undoSuccess'            => __( 'Asignación deshecha. La foto sigue en la biblioteca.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'undoing'                => __( 'Deshaciendo…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'pendingOne'             => __( '1 foto por confirmar. No se guarda en el producto hasta que la confirmes.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: cantidad de fotos. */
			'pendingCount'           => __( '%s fotos por confirmar. No se guardan en los productos hasta que las confirmes.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'pendingLeave'           => __( 'Hay fotos sin confirmar. Si sales, no se guardarán en los productos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'pendingFor'             => __( 'Foto puesta en %s. Falta confirmarla.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'confirmFor'             => __( 'Confirmar la foto de %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'discardFor'             => __( 'Quitar la foto de %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayPending'            => __( 'Puesta en un producto, sin confirmar', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'modeSaved'              => __( 'Preferencia guardada.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'modeError'              => __( 'No se pudo guardar la preferencia.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sessionUndone'          => __( 'Deshecha. Volvió a pendientes.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'sessionUndoFor'         => __( 'Deshacer la foto de %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'sessionEditFor'         => __( 'Editar %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'dropOne'                => __( 'Suelta una foto en el producto. Para subir varias, suéltalas en la bandeja.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayChoose'             => __( 'Añadir fotos desde la biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayConfirm'            => __( 'Añadir a bandeja', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayQueued'             => __( 'En cola', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayUploading'          => __( 'Subiendo…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayReady'              => __( 'Lista para asignar', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayAssigning'          => __( 'Guardando asignación…', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayError'              => __( 'No se pudo subir la foto.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayInvalidType'        => __( 'Elige un archivo de imagen compatible.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayTooLarge'           => __( 'La foto supera el tamaño permitido por WordPress.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'trayPreviewUnavailable' => __( 'Vista previa no disponible', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'traySelected'           => __( 'Foto activa: %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: porcentaje de subida, de 0 a 100. */
			'trayProgress'           => __( 'Subiendo %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'selectFor'              => __( 'Seleccionar %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'retryFor'               => __( 'Reintentar subida de %s', 'hup-optimiza-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'removeFor'              => __( 'Retirar %s de la bandeja', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);
	}
}
