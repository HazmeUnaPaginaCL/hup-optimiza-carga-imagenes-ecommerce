<?php
/**
 * HUP Admin UI 1.5.0: tarjeta «Free vs Pro».
 *
 * Va arriba en la sección «Más de HUP» de los plugins que tienen Pro, con y
 * sin el Pro activo. El archivo devuelve una función anónima y no declara
 * nada global, así que varios plugins HUP activos no chocan aunque traigan
 * versiones distintas de hup-ui.
 *
 * Uso, dentro de la sección (después de su .hup-page-head):
 *
 *     $hup_fvp = include PLUGIN_DIR . 'hup-ui/free-vs-pro.php';
 *     $hup_fvp( array(
 *         'filas' => array(
 *             array( 'Generar SEO uno por uno', true, true ),
 *             array( 'Generación masiva', false, true ),
 *             array( 'Campos a elegir', 'Fijos', 'Los que elijas' ),
 *         ),
 *         'pro'   => $pro_activo,          // bool: lo decide el plugin.
 *         'url'   => 'https://…',          // página del Pro.
 *     ) );
 *
 * Cada fila: función, celda Free y celda Pro. Una celda es true (incluido),
 * false (no incluido) o un texto corto. Sin Pro, la tarjeta termina con el
 * botón «Ver versión Pro»; con Pro, muestra un aviso y la columna Pro dice
 * «Incluido». Sin filas no imprime nada.
 */

defined( 'ABSPATH' ) || exit;

return static function ( array $args = array() ) {
	$filas = isset( $args['filas'] ) && is_array( $args['filas'] ) ? $args['filas'] : array();
	$pro   = ! empty( $args['pro'] );
	$url   = isset( $args['url'] ) ? (string) $args['url'] : '';

	if ( empty( $filas ) ) {
		return;
	}

	// Celda: true = incluido, false = no incluido, texto = se muestra tal cual.
	$celda = static function ( $valor, $visible ) {
		if ( true === $valor ) {
			$texto = $visible ? 'Incluido' : '<span class="screen-reader-text">Incluido</span>';
			return '<span class="hup-fvp__yes"><span class="dashicons dashicons-yes" aria-hidden="true"></span>' . $texto . '</span>';
		}
		if ( false === $valor || null === $valor ) {
			return '<span class="hup-fvp__no" aria-hidden="true">—</span><span class="screen-reader-text">No incluido</span>';
		}
		return esc_html( (string) $valor );
	};
	?>
	<section class="hup-card hup-fvp<?php echo $pro ? ' is-pro' : ''; ?>">
		<div class="hup-card__head"><h3 class="hup-card__title">Free vs Pro</h3></div>
		<div class="hup-card__body">
			<?php if ( $pro ) : ?>
				<div class="hup-notice hup-notice--success"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><p>Tienes el Pro activo: todo lo de la columna Pro está incluido.</p></div>
			<?php endif; ?>
			<div class="hup-table-wrap"><table class="hup-table hup-fvp__table">
				<thead><tr><th scope="col">Función</th><th scope="col">Free</th><th scope="col" class="hup-fvp__pro">Pro</th></tr></thead>
				<tbody>
					<?php foreach ( $filas as $fila ) : ?>
						<?php
						$fila = array_values( (array) $fila ) + array( '', false, false );
						?>
						<tr><th scope="row"><?php echo esc_html( (string) $fila[0] ); ?></th><td><?php echo $celda( $fila[1], false ); // phpcs:ignore WordPress.Security.EscapeOutput -- markup fijo o texto escapado. ?></td><td class="hup-fvp__pro"><?php echo $celda( $fila[2], $pro ); // phpcs:ignore WordPress.Security.EscapeOutput -- markup fijo o texto escapado. ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table></div>
		</div>
		<?php if ( ! $pro && '' !== $url ) : ?>
			<div class="hup-card__foot"><a class="hup-btn" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">Ver versión Pro<span class="screen-reader-text"> (se abre en una pestaña nueva)</span></a></div>
		<?php endif; ?>
	</section>
	<?php
};
