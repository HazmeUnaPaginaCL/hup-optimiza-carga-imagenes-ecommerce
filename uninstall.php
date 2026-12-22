<?php
/**
 * Limpieza al desinstalar: opciones y transients `hupci_`, metadatos `_hupci_`
 * y la tabla del historial.
 *
 * No toca las imágenes asignadas ni las convertidas a WebP, ni los respaldos
 * de originales en `uploads/hupci-originales`.
 *
 * ⚠️ Todos los patrones LIKE pasan por $wpdb->esc_like(). En SQL el guion bajo
 * es comodín de un carácter: sin escapar, 'hupci_%' también casa con
 * 'hupcip_…', las opciones de otro plugin HUP, y desinstalar este se las borraría.
 *
 * @package HUP\CargaImagenes
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Borra las opciones y transients del plugin en el sitio actual.
 */
function hupci_uninstall_site(): void {
	global $wpdb;

	// Normalmente ya los quitó la desactivación; por si acaso.
	wp_clear_scheduled_hook( 'hupci_webp_cola_paso' );
	wp_clear_scheduled_hook( 'hupci_webp_limpieza' );

	// Historial de la optimización (tabla propia). Los respaldos de originales
	// (uploads/hupci-originales) NO se borran: son la única copia de esas fotos.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- desinstalación: borra la tabla propia del plugin.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hupci_historial" );

	$prefix   = $wpdb->esc_like( 'hupci_' ) . '%';
	$patterns = array(
		$prefix,
		$wpdb->esc_like( '_transient_hupci_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_hupci_' ) . '%',
	);

	foreach ( $patterns as $pattern ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Desinstalación: no hay API para borrar por patrón.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $pattern ) );
		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}

	// Metadatos por imagen (_hupci_webp_*): las fotos y sus copias quedan intactas.
	$meta_pattern = $wpdb->esc_like( '_hupci_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Desinstalación: no hay API para borrar meta por patrón.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $meta_pattern ) );
}

// Preferencias por usuario: usermeta es una sola tabla aunque sea multisitio.
delete_metadata( 'user', 0, 'hupci_modo_carga', '', true );
delete_metadata( 'user', 0, 'hupci_por_pagina', '', true );

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $hupci_site_id ) {
		switch_to_blog( (int) $hupci_site_id );
		hupci_uninstall_site();
		restore_current_blog();
	}
} else {
	hupci_uninstall_site();
}
