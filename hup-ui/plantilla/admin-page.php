<?php
/**
 * HUP Admin UI — plantilla de página de ajustes.
 * Reemplaza: MIPLUGIN_ / miplugin_ / 'hup-mi-plugin' / textos / color e ícono.
 * Requiere la carpeta hup-ui/ en la raíz del plugin.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MIPLUGIN_SLUG', 'hup-mi-plugin' );
define( 'MIPLUGIN_VERSION', '1.0.0' );
define( 'MIPLUGIN_COLOR', '#e07a2f' );              // color propio: solo ícono del header
define( 'MIPLUGIN_ICON', 'dashicons-admin-plugins' );
define( 'MIPLUGIN_DIR', plugin_dir_path( dirname( __FILE__ ) ) );
define( 'MIPLUGIN_URL', plugin_dir_url( dirname( __FILE__ ) ) );

/** Secciones: slug => [Etiqueta, dashicon, descripción de una frase] */
function miplugin_sections() {
	return [
		'general' => [ 'General', 'dashicons-admin-generic', 'Cuenta, frecuencia de actualización y opciones básicas.' ],
		'cache'   => [ 'Caché',   'dashicons-database',      'Cuánto tiempo se guardan los datos antes de pedirlos de nuevo.' ],
		'guia'    => [ 'Guía',    'dashicons-book',          'Cómo configurar y usar el plugin paso a paso.' ],
		// Siempre la última, tras un separador (ver CLAUDE.md).
		'otros'   => [ 'Más de HUP', 'dashicons-admin-plugins', 'Más plugins gratuitos de HUP para tu sitio WordPress.' ],
	];
}

add_action( 'admin_menu', function () {
	add_menu_page( 'HUP - Mi Plugin', 'HUP Mi Plugin', 'manage_options', MIPLUGIN_SLUG, 'miplugin_render_page', MIPLUGIN_ICON, 81 );
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'toplevel_page_' . MIPLUGIN_SLUG !== $hook ) return;
	$v = '1.5.0'; // versión de hup-ui (CHANGELOG.md)
	wp_enqueue_style( 'dashicons' );
	wp_enqueue_style( 'hup-ui-tokens-' . MIPLUGIN_SLUG, MIPLUGIN_URL . 'hup-ui/tokens.css', [], $v );
	wp_enqueue_style( 'hup-ui-' . MIPLUGIN_SLUG, MIPLUGIN_URL . 'hup-ui/hup-admin.css', [ 'hup-ui-tokens-' . MIPLUGIN_SLUG ], $v );
	wp_enqueue_script( 'hup-ui-' . MIPLUGIN_SLUG, MIPLUGIN_URL . 'hup-ui/hup-admin.js', [ 'jquery', 'jquery-ui-sortable' ], $v, true );
	wp_enqueue_media(); // solo si usas .hup-media
} );

/** Guardado: un handler por tarjeta/formulario. */
add_action( 'admin_post_miplugin_save_general', function () {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Sin permisos.' );
	check_admin_referer( 'miplugin_save_general' );
	$in = $_POST['miplugin'] ?? [];
	update_option( 'miplugin_general', [
		'usuario'   => sanitize_text_field( wp_unslash( $in['usuario'] ?? '' ) ),
		'intervalo' => max( 1, absint( $in['intervalo'] ?? 6 ) ),
		'local'     => ! empty( $in['local'] ) ? 1 : 0,
		'layout'    => sanitize_key( $in['layout'] ?? 'grid' ),
	] );
	wp_safe_redirect( miplugin_url( 'general', [ 'updated' => 'general' ] ) );
	exit;
} );

function miplugin_url( $section, $args = [] ) {
	return add_query_arg( array_merge( [ 'page' => MIPLUGIN_SLUG, 'tab' => $section ], $args ), admin_url( 'admin.php' ) );
}

/** Pie de tarjeta con botón Guardar + estado. */
function miplugin_card_foot( $form_id, $label = 'Guardar cambios' ) {
	$saved = isset( $_GET['updated'] ) && $_GET['updated'] === $form_id;
	?>
	<div class="hup-card__foot">
		<button type="submit" class="hup-btn"><span class="dashicons dashicons-yes"></span><?php echo esc_html( $label ); ?></button>
		<?php if ( $saved ) : ?><span class="hup-save-status"><span class="dashicons dashicons-yes-alt"></span>Cambios guardados</span><?php endif; ?>
	</div>
	<?php
}

/** Tooltip (i) junto a un label. */
function miplugin_tip( $text ) {
	printf( '<span class="hup-tip" tabindex="0" data-tip="%s"><span class="dashicons dashicons-info-outline"></span></span>', esc_attr( $text ) );
}

function miplugin_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) return;
	$sections = miplugin_sections();
	$current  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
	if ( ! isset( $sections[ $current ] ) ) $current = 'general';
	?>
	<div class="wrap">
		<h1 class="screen-reader-text">HUP - Mi Plugin</h1>
		<?php settings_errors(); ?>

		<div class="hup-app" style="--hup-plugin:<?php echo esc_attr( MIPLUGIN_COLOR ); ?>">
			<header class="hup-header">
				<div class="hup-header__icon"><span class="dashicons <?php echo esc_attr( MIPLUGIN_ICON ); ?>"></span></div>
				<div class="hup-header__text">
					<h2 class="hup-header__title">HUP - Mi Plugin <span class="hup-badge hup-badge--version">v<?php echo esc_html( MIPLUGIN_VERSION ); ?></span></h2>
					<p class="hup-header__desc">Descripción del plugin en una sola línea.</p>
				</div>
				<div class="hup-header__support"><span class="dashicons dashicons-email-alt"></span>¿Dudas o soporte? <a href="mailto:contacto@hazmeunapagina.cl">contacto@hazmeunapagina.cl</a></div>
			</header>

			<div class="hup-layout">
				<nav class="hup-nav" aria-label="Secciones">
					<ul class="hup-nav__list">
					<?php foreach ( $sections as $slug => $s ) : ?>
						<?php if ( 'otros' === $slug ) : ?><li class="hup-nav__sep" role="separator"></li><?php endif; ?>
						<li><a class="hup-nav__item<?php echo $slug === $current ? ' is-active' : ''; ?>" href="<?php echo esc_url( miplugin_url( $slug ) ); ?>"<?php echo $slug === $current ? ' aria-current="page"' : ''; ?>>
							<span class="dashicons <?php echo esc_attr( $s[1] ); ?>"></span><?php echo esc_html( $s[0] ); ?>
						</a></li>
					<?php endforeach; ?>
					</ul>
					<div class="hup-nav__footer">Hecho por <a href="https://hazmeunapagina.cl" target="_blank" rel="noopener noreferrer"><strong>HUP</strong></a> <span aria-hidden="true">💻</span><br>Desde Quilpué para <a href="https://wordpress.org/plugins/search/hup/" target="_blank" rel="noopener noreferrer"><strong>WordPress</strong></a></div>
				</nav>

				<main class="hup-main">
					<div class="hup-page-head">
						<h2><?php echo esc_html( $sections[ $current ][0] ); ?></h2>
						<p><?php echo esc_html( $sections[ $current ][2] ); ?></p>
					</div>
					<?php
					if ( 'otros' === $current ) {
						// Con Pro, antes va la tarjeta: ver «Plugins con Pro» en hup-ui/CLAUDE.md.
						echo '<div class="hup-group-label">Otros plugins HUP</div>';
						$hup_otros = include MIPLUGIN_DIR . 'hup-ui/otros-plugins.php';
						$hup_otros( MIPLUGIN_SLUG );
					} else {
						$view = __DIR__ . '/views/' . $current . '.php';
						if ( file_exists( $view ) ) include $view;
					}
					?>
				</main>
			</div>
		</div>
	</div>
	<?php
}
