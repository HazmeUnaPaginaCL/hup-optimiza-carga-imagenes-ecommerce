<?php
/** Vista: Caché — stats + duración + zona de peligro con confirmación. */
if ( ! defined( 'ABSPATH' ) ) exit;
$dur = (int) get_option( 'miplugin_cache_hours', 1 );
?>
<div class="hup-stack">

	<div class="hup-grid hup-grid--3">
		<div class="hup-stat"><div class="hup-stat__label">Último fetch exitoso</div><div class="hup-stat__value">Hace 12 min</div></div>
		<div class="hup-stat"><div class="hup-stat__label">Duración actual</div><div class="hup-stat__value"><?php echo esc_html( $dur . ( 1 === $dur ? ' hora' : ' horas' ) ); ?></div></div>
		<div class="hup-stat"><div class="hup-stat__label">Elementos en caché</div><div class="hup-stat__value">24</div></div>
	</div>

	<form class="hup-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="miplugin_save_cache">
		<?php wp_nonce_field( 'miplugin_save_cache' ); ?>
		<div class="hup-card__head"><h3 class="hup-card__title">Duración de la caché <?php miplugin_tip( 'Se guarda en WordPress Transients. Más largo = menos peticiones a la API.' ); ?></h3></div>
		<div class="hup-card__body">
			<div class="hup-seg">
				<?php foreach ( [ 1, 6, 12, 24 ] as $h ) : ?>
				<label><input type="radio" name="hours" value="<?php echo (int) $h; ?>" <?php checked( $dur, $h ); ?>><span><?php echo esc_html( $h . ( 1 === $h ? ' hora' : ' horas' ) ); ?></span></label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php miplugin_card_foot( 'cache', 'Guardar duración' ); ?>
	</form>

	<form class="hup-card hup-card--danger" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="miplugin_clear_cache">
		<?php wp_nonce_field( 'miplugin_clear_cache' ); ?>
		<div class="hup-card__head"><h3 class="hup-card__title">Limpiar caché</h3></div>
		<div class="hup-card__body">
			<div class="hup-inline" style="justify-content:space-between">
				<p class="hup-hint">Elimina los datos guardados. La próxima carga pedirá datos nuevos a la API.</p>
				<button type="submit" class="hup-btn hup-btn--danger" data-hup-confirm="¿Limpiar la caché? Esta acción no se puede deshacer."><span class="dashicons dashicons-trash"></span>Limpiar caché</button>
			</div>
		</div>
	</form>

</div>
