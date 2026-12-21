<?php
/** Vista: General — formulario en tarjeta + aside de estado. */
if ( ! defined( 'ABSPATH' ) ) exit;
$o = wp_parse_args( get_option( 'miplugin_general', [] ), [ 'usuario' => '', 'intervalo' => 6, 'local' => 1, 'layout' => 'grid' ] );
?>
<div class="hup-grid hup-grid--aside">

	<form class="hup-card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="miplugin_save_general">
		<?php wp_nonce_field( 'miplugin_save_general' ); ?>
		<div class="hup-card__head"><h3 class="hup-card__title">Configuración de cuenta</h3></div>
		<div class="hup-card__body">

			<div class="hup-field">
				<label class="hup-label" for="mp-usuario">Usuario <?php miplugin_tip( 'Solo cuentas públicas. También puedes pegar la URL del perfil.' ); ?></label>
				<div class="hup-control">
					<div class="hup-input-group">
						<span class="hup-input-group__addon">@</span>
						<input class="hup-input" id="mp-usuario" name="miplugin[usuario]" value="<?php echo esc_attr( $o['usuario'] ); ?>">
					</div>
				</div>
			</div>

			<div class="hup-field">
				<label class="hup-label" for="mp-intervalo">Intervalo de actualización <?php miplugin_tip( 'Recomendado: 6–12 h. Intervalos cortos aumentan el riesgo de bloqueo.' ); ?></label>
				<div class="hup-control">
					<div class="hup-inline">
						<input class="hup-input hup-input--sm" type="number" min="1" id="mp-intervalo" name="miplugin[intervalo]" value="<?php echo esc_attr( $o['intervalo'] ); ?>">
						<span class="hup-unit">horas</span>
					</div>
				</div>
			</div>

			<div class="hup-field">
				<span class="hup-label">Diseño</span>
				<div class="hup-control">
					<div class="hup-seg" role="radiogroup">
						<?php foreach ( [ 'grid' => [ 'Grilla', 'grid-view' ], 'list' => [ 'Lista', 'list-view' ], 'carousel' => [ 'Carrusel', 'slides' ] ] as $v => $l ) : ?>
						<label><input type="radio" name="miplugin[layout]" value="<?php echo esc_attr( $v ); ?>" <?php checked( $o['layout'], $v ); ?>><span><span class="dashicons dashicons-<?php echo esc_attr( $l[1] ); ?>"></span><?php echo esc_html( $l[0] ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<div class="hup-field">
				<span class="hup-label">Imágenes locales <?php miplugin_tip( 'Las URLs externas caducan. Con esta opción las fotos se sirven desde tu dominio.' ); ?></span>
				<div class="hup-control">
					<label class="hup-toggle"><input type="checkbox" name="miplugin[local]" value="1" <?php checked( $o['local'], 1 ); ?>><span class="hup-toggle__track"></span>Guardar copia en /uploads (recomendado)</label>
				</div>
			</div>

		</div>
		<?php miplugin_card_foot( 'general' ); ?>
	</form>

	<div class="hup-card">
		<div class="hup-card__head"><h3 class="hup-card__title">Estado</h3></div>
		<div class="hup-card__body">
			<dl class="hup-kv">
				<dt>Cuenta</dt><dd><?php echo $o['usuario'] ? '@' . esc_html( $o['usuario'] ) : '—'; ?></dd>
				<dt>Última sinc.</dt><dd><?php echo esc_html( wp_date( 'd/m/Y H:i' ) ); ?></dd>
			</dl>
			<button type="button" class="hup-btn hup-btn--secondary"><span class="dashicons dashicons-update"></span>Sincronizar ahora</button>
		</div>
	</div>

</div>
