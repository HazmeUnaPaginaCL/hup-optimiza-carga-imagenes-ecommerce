<?php
/**
 * Panel del plugin en Productos → «HUP - Carga de imágenes», con hup-ui.
 *
 * Un solo submenú; las secciones se navegan con `?tab=`.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Admin;

use HUP\CargaImagenes\Plugin;

defined( 'ABSPATH' ) || exit;

final class Page {

	/** Hook de la pantalla (`product_page_{slug}`), para addons que carguen sus propios assets. */
	public const HOOK = 'product_page_' . Plugin::PAGE;

	private const UI_VERSION = '1.5.0';
	private const COLOR      = '#db2777';
	private const MAX_TABS   = 7;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . HUPCI_BASENAME, array( $this, 'action_links' ) );
	}

	public function register_menu(): void {
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'HUP - Carga de imágenes', 'hup-carga-imagenes-ecommerce' ),
			__( 'HUP - Carga de imágenes', 'hup-carga-imagenes-ecommerce' ),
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
				sprintf( '<a href="%s">%s</a>', esc_url( Plugin::admin_url() ), esc_html__( 'Configuración', 'hup-carga-imagenes-ecommerce' ) )
			);
		}

		return $links;
	}

	/**
	 * Secciones del menú lateral: clave => label, icon, desc y pro.
	 *
	 * Un addon puede sumar secciones con `hupci_admin_secciones`, pero no quitar
	 * ni cambiar las del plugin. «Más de HUP» queda siempre al final.
	 *
	 * @return array<string, array{label:string, icon:string, desc:string, pro:bool}>
	 */
	public function sections(): array {
		$own = array(
			'carga'       => array(
				'label' => __( 'Carga de imágenes', 'hup-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-format-image',
				'desc'  => __( 'Usa fotos de tu equipo o de la biblioteca para completar el catálogo.', 'hup-carga-imagenes-ecommerce' ),
			),
			'por-defecto' => array(
				'label' => __( 'Imágenes por defecto', 'hup-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-format-gallery',
				'desc'  => __( 'Lo que ve el cliente mientras un producto no tiene foto propia.', 'hup-carga-imagenes-ecommerce' ),
			),
			'guia'        => array(
				'label' => __( 'Guía', 'hup-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-book',
				'desc'  => __( 'Cómo completar las fotos del catálogo paso a paso.', 'hup-carga-imagenes-ecommerce' ),
			),
		);
		$more = array(
			'mas-de-hup' => array(
				'label' => __( 'Más de HUP', 'hup-carga-imagenes-ecommerce' ),
				'icon'  => 'dashicons-admin-plugins',
				'desc'  => __( 'Lo que suma el Pro y otros plugins gratuitos de HUP.', 'hup-carga-imagenes-ecommerce' ),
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

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( $tokens, HUPCI_URL . 'hup-ui/tokens.css', array(), self::UI_VERSION );
		wp_enqueue_style( $ui, HUPCI_URL . 'hup-ui/hup-admin.css', array( $tokens ), self::UI_VERSION );
		wp_enqueue_style( 'hupci-panel', HUPCI_URL . 'assets/css/panel.css', array( $ui, 'dashicons' ), $this->asset_version( 'css/panel.css' ) );
		wp_enqueue_script( $ui, HUPCI_URL . 'hup-ui/hup-admin.js', array(), self::UI_VERSION, true );

		$media = array();
		if ( $can_use && in_array( $tab, array( 'carga', 'por-defecto' ), true ) ) {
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
		}

		if ( '' !== $first ) {
			// wp_localize_script convertiría los booleanos en texto ("0" es truthy en JS).
			wp_add_inline_script(
				$first,
				'window.hupciConfig = ' . wp_json_encode( $this->config( $can_use ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
				'before'
			);
		}

		/**
		 * Se cargaron los assets del panel. Los addons encolan aquí los suyos.
		 *
		 * @param string $tab Sección abierta.
		 */
		do_action( 'hupci_admin_enqueue', $tab );
	}

	private function config( bool $can_use_media ): array {
		$namespace = Plugin::REST_NAMESPACE;
		$config    = array(
			'pendingUrl'            => rest_url( $namespace . '/pending' ),
			'assignmentsUrl'        => rest_url( $namespace . '/assignments' ),
			'undoUrl'               => rest_url( $namespace . '/assignments/undo' ),
			'skuUrl'                => rest_url( $namespace . '/sku-matches' ),
			'uploadUrl'             => rest_url( 'wp/v2/media' ),
			'coverageUrl'           => rest_url( $namespace . '/coverage' ),
			'placeholdersUrl'       => rest_url( $namespace . '/placeholders' ),
			'previewUrl'            => rest_url( $namespace . '/placeholders/preview' ),
			'productsUrl'           => rest_url( $namespace . '/placeholders/products' ),
			'placeholderTaxonomies' => $this->placeholder_taxonomies(),
			'placeholderLabels'     => $this->placeholder_labels(),
			'canUseMedia'           => $can_use_media,
			'maxUploadSize'         => $can_use_media ? wp_max_upload_size() : 0,
			'nonce'                 => wp_create_nonce( 'wp_rest' ),
			'labels'                => $this->labels(),
		);

		/**
		 * Configuración que recibe el JS del panel como `window.hupciConfig`.
		 * Las claves del plugin se reponen después del filtro.
		 *
		 * @param array $config Configuración.
		 */
		$filtered = apply_filters( 'hupci_admin_config', $config );

		return array_merge( is_array( $filtered ) ? $filtered : array(), $config );
	}

	public function render(): void {
		if ( ! current_user_can( Plugin::CAPABILITY ) ) {
			wp_die( esc_html__( 'Tu cuenta no puede acceder a esta pantalla.', 'hup-carga-imagenes-ecommerce' ), '', array( 'response' => 403 ) );
		}

		$sections = $this->sections();
		$current  = $this->current_tab( $sections );
		$pro      = Pro::estado();
		$name     = __( 'HUP - Carga de Imágenes para WooCommerce', 'hup-carga-imagenes-ecommerce' );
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
									<span class="hup-badge hup-badge--success hup-badge--dot"><?php esc_html_e( 'Licencia activa', 'hup-carga-imagenes-ecommerce' ); ?></span>
								<?php elseif ( false === $pro['licencia'] ) : ?>
									<span class="hup-badge hup-badge--warning hup-badge--dot"><?php esc_html_e( 'Sin licencia', 'hup-carga-imagenes-ecommerce' ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
						</h2>
						<p class="hup-header__desc"><?php esc_html_e( 'Completa la imagen principal de tus productos desde una cuadrícula de pendientes.', 'hup-carga-imagenes-ecommerce' ); ?></p>
					</div>
					<div class="hup-header__support"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><?php esc_html_e( '¿Dudas o soporte?', 'hup-carga-imagenes-ecommerce' ); ?> <a href="mailto:contacto@hazmeunapagina.cl">contacto@hazmeunapagina.cl</a></div>
				</header>

				<div class="hup-layout">
					<nav class="hup-nav" aria-label="<?php esc_attr_e( 'Secciones', 'hup-carga-imagenes-ecommerce' ); ?>">
						<ul class="hup-nav__list">
							<?php foreach ( $sections as $key => $section ) : ?>
								<?php if ( 'mas-de-hup' === $key ) : ?>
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
								esc_html__( 'Hecho por %s', 'hup-carga-imagenes-ecommerce' ),
								'<a href="https://hazmeunapagina.cl" target="_blank" rel="noopener noreferrer"><strong>HUP</strong></a>'
							);
							?>
							<span aria-hidden="true">💻</span><br>
							<?php
							printf(
								/* translators: %s: enlace a los plugins de HUP en WordPress.org. */
								esc_html__( 'Desde Quilpué para %s', 'hup-carga-imagenes-ecommerce' ),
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
				require HUPCI_PATH . 'templates/carga.php';
				break;
			case 'por-defecto':
				require HUPCI_PATH . 'templates/por-defecto.php';
				break;
			case 'guia':
				require HUPCI_PATH . 'templates/guia.php';
				break;
			case 'mas-de-hup':
				require HUPCI_PATH . 'templates/mas-de-hup.php';
				break;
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

	private function placeholder_taxonomies(): array {
		$labels = array(
			'product_cat'   => __( 'Categoría', 'hup-carga-imagenes-ecommerce' ),
			'product_brand' => __( 'Marca', 'hup-carga-imagenes-ecommerce' ),
			'product_tag'   => __( 'Etiqueta', 'hup-carga-imagenes-ecommerce' ),
		);
		$groups = array();

		foreach ( $labels as $taxonomy => $label ) {
			$terms = $this->get_filter_terms( $taxonomy );
			if ( ! $terms ) {
				continue;
			}

			$groups[] = array(
				'taxonomy' => $taxonomy,
				'label'    => $label,
				'terms'    => array_map(
					static fn( \WP_Term $term ): array => array(
						'id'   => (int) $term->term_id,
						'name' => $term->name,
					),
					$terms
				),
			);
		}

		return $groups;
	}

	private function placeholder_labels(): array {
		return array(
			'loadError'      => __( 'No se pudo cargar la configuración.', 'hup-carga-imagenes-ecommerce' ),
			'saveError'      => __( 'No se pudieron guardar las imágenes por defecto.', 'hup-carga-imagenes-ecommerce' ),
			'saving'         => __( 'Guardando…', 'hup-carga-imagenes-ecommerce' ),
			'save'           => __( 'Guardar configuración', 'hup-carga-imagenes-ecommerce' ),
			'saved'          => __( 'Cambios guardados.', 'hup-carga-imagenes-ecommerce' ),
			'chooseImage'    => __( 'Elegir imagen por defecto', 'hup-carga-imagenes-ecommerce' ),
			'useImage'       => __( 'Usar imagen', 'hup-carga-imagenes-ecommerce' ),
			'chooseTerm'     => __( 'Selecciona un término', 'hup-carga-imagenes-ecommerce' ),
			'missingTerm'    => __( 'Término no disponible', 'hup-carga-imagenes-ecommerce' ),
			'incomplete'     => __( 'Selecciona un término y una imagen en cada regla.', 'hup-carga-imagenes-ecommerce' ),
			'duplicate'      => __( 'Usa una sola regla por categoría, marca o etiqueta.', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: ID del adjunto de WordPress. */
			'image'          => __( 'Imagen %s', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: posición de la regla. */
			'rule'           => __( 'Regla %s', 'hup-carga-imagenes-ecommerce' ),
			'noImage'        => __( 'Sin imagen seleccionada', 'hup-carga-imagenes-ecommerce' ),
			'findProduct'    => __( 'Elige un producto', 'hup-carga-imagenes-ecommerce' ),
			'noProducts'     => __( 'No se encontraron productos editables.', 'hup-carga-imagenes-ecommerce' ),
			'searchError'    => __( 'No se pudieron buscar los productos.', 'hup-carga-imagenes-ecommerce' ),
			'previewError'   => __( 'No se pudo mostrar la vista previa.', 'hup-carga-imagenes-ecommerce' ),
			'previewLoading' => __( 'Cargando vista previa…', 'hup-carga-imagenes-ecommerce' ),
		);
	}

	private function labels(): array {
		return array(
			'choose'                 => __( 'Elegir imagen', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'chooseFor'              => __( 'Elegir imagen para %s', 'hup-carga-imagenes-ecommerce' ),
			'confirmImage'           => __( 'Asignar imagen', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: SKU del producto. */
			'sku'                    => __( 'SKU %s', 'hup-carga-imagenes-ecommerce' ),
			'saving'                 => __( 'Guardando imagen…', 'hup-carga-imagenes-ecommerce' ),
			'assigned'               => __( 'Imagen asignada', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'saved'                  => __( 'Imagen asignada a %s.', 'hup-carga-imagenes-ecommerce' ),
			'coverageError'         => __( 'No se pudo calcular la cobertura de imágenes.', 'hup-carga-imagenes-ecommerce' ),
			'coverageOwnEmpty'      => __( 'No hay productos con foto propia para estos filtros', 'hup-carga-imagenes-ecommerce' ),
			'coveragePendingEmpty'  => __( 'No hay productos sin imagen para estos filtros', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'coverageEditFor'       => __( 'Editar %s', 'hup-carga-imagenes-ecommerce' ),
			'loadError'              => __( 'No se pudieron cargar los productos.', 'hup-carga-imagenes-ecommerce' ),
			'saveError'              => __( 'No se pudo guardar la imagen. Vuelve a intentarlo.', 'hup-carga-imagenes-ecommerce' ),
			'mediaError'             => __( 'No se pudo abrir la biblioteca de medios. Recarga la página y vuelve a intentarlo.', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre del producto. */
			'assignHereFor'          => __( 'Asignar aquí la foto activa a %s', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: número de productos. */
			'selectionCount'         => __( 'Productos seleccionados: %s', 'hup-carga-imagenes-ecommerce' ),
			'sameReviewTitle'         => __( 'Revisar asignación múltiple', 'hup-carga-imagenes-ecommerce' ),
			'skuReviewTitle'          => __( 'Revisar coincidencias por SKU', 'hup-carga-imagenes-ecommerce' ),
			'noSkuMatches'           => __( 'No se encontró un producto pendiente con ese SKU.', 'hup-carga-imagenes-ecommerce' ),
			'ambiguousSku'           => __( 'El nombre coincide con más de un SKU. Asigna esta foto manualmente.', 'hup-carga-imagenes-ecommerce' ),
			'duplicateSku'           => __( 'Varias fotos coinciden con este producto. Selecciona una para asignarla.', 'hup-carga-imagenes-ecommerce' ),
			'skuError'               => __( 'No se pudieron buscar las coincidencias por SKU.', 'hup-carga-imagenes-ecommerce' ),
			'reviewConfirm'           => __( 'Asignar seleccionadas', 'hup-carga-imagenes-ecommerce' ),
			'reviewBusy'              => __( 'Guardando asignaciones…', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %1$s: cantidad de éxitos. %2$s: cantidad de errores. */
			'bulkCompleted'           => __( 'Asignaciones guardadas: %1$s. Errores: %2$s.', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %1$s: cantidad de asignaciones revertidas. %2$s: cantidad de errores. */
			'undoSummary'            => __( 'Asignaciones deshechas %1$s. Errores %2$s.', 'hup-carga-imagenes-ecommerce' ),
			'undoError'              => __( 'No se pudo deshacer la asignación.', 'hup-carga-imagenes-ecommerce' ),
			'undoSuccess'            => __( 'Asignación deshecha. La foto sigue en la biblioteca.', 'hup-carga-imagenes-ecommerce' ),
			'undoing'                => __( 'Deshaciendo…', 'hup-carga-imagenes-ecommerce' ),
			'dropOne'                => __( 'Suelta una foto en el producto. Para subir varias, suéltalas en la bandeja.', 'hup-carga-imagenes-ecommerce' ),
			'trayChoose'             => __( 'Añadir fotos desde la biblioteca', 'hup-carga-imagenes-ecommerce' ),
			'trayConfirm'            => __( 'Añadir a bandeja', 'hup-carga-imagenes-ecommerce' ),
			'trayQueued'             => __( 'En cola', 'hup-carga-imagenes-ecommerce' ),
			'trayUploading'          => __( 'Subiendo…', 'hup-carga-imagenes-ecommerce' ),
			'trayReady'              => __( 'Lista para asignar', 'hup-carga-imagenes-ecommerce' ),
			'trayAssigning'          => __( 'Guardando asignación…', 'hup-carga-imagenes-ecommerce' ),
			'trayError'              => __( 'No se pudo subir la foto.', 'hup-carga-imagenes-ecommerce' ),
			'trayInvalidType'        => __( 'Elige un archivo de imagen compatible.', 'hup-carga-imagenes-ecommerce' ),
			'trayTooLarge'           => __( 'La foto supera el tamaño permitido por WordPress.', 'hup-carga-imagenes-ecommerce' ),
			'trayPreviewUnavailable' => __( 'Vista previa no disponible', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'traySelected'           => __( 'Foto activa: %s', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: porcentaje de subida, de 0 a 100. */
			'trayProgress'           => __( 'Subiendo %s', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'selectFor'              => __( 'Seleccionar %s', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'retryFor'               => __( 'Reintentar subida de %s', 'hup-carga-imagenes-ecommerce' ),
			/* translators: %s: nombre de la foto. */
			'removeFor'              => __( 'Retirar %s de la bandeja', 'hup-carga-imagenes-ecommerce' ),
		);
	}
}
