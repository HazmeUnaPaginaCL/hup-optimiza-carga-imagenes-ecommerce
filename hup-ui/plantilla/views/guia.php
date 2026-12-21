<?php
/** Vista: Guía — pasos + desplegables. Los textos largos del plugin viven aquí, no en el header. */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div class="hup-card">
	<div class="hup-card__head"><h3 class="hup-card__title">Primeros pasos</h3></div>
	<div class="hup-card__body">
		<ol class="hup-steps">
			<li class="is-done"><div class="hup-steps__title">Instala y activa el plugin</div></li>
			<li><div class="hup-steps__title">Configura tu cuenta en General</div><p class="hup-hint">Escribe el usuario público y guarda.</p></li>
			<li class="is-pending"><div class="hup-steps__title">Pega el shortcode en tu página</div></li>
		</ol>
		<details class="hup-accordion">
			<summary>¿Dónde pego el shortcode?</summary>
			<div>En un bloque Shortcode de Gutenberg, un elemento Shortcode de Bricks o el widget Shortcode de Elementor.</div>
		</details>
	</div>
</div>
