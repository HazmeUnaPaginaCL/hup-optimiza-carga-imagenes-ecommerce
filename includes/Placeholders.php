<?php
/**
 * Imagen por defecto del catálogo: la que ve el cliente en lugar del marcador
 * gris de WooCommerce cuando un producto no tiene foto propia.
 *
 * Un addon puede elegir otra imagen para cada producto con el filtro
 * `hupci_imagen_por_defecto` (ver docs/hooks.md); la imagen global queda
 * como respaldo.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Placeholders {

	public const OPTION = 'hupci_placeholders';

	/**
	 * Formato de las claves que puede devolver un addon. La cobertura las usa en
	 * `rule:{clave}`, que la REST limita a 64 caracteres: la clave llega hasta 58.
	 */
	public const KEY_PATTERN = '/^[a-z0-9_-]+(?::[a-z0-9_-]+){0,3}$/';
	public const KEY_MAX     = 58;

	private Images $images;
	private ?array $stored = null;
	private array $settings = array();

	public function __construct( Images $images ) {
		$this->images = $images;
	}

	public function get_settings(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		if ( $stored !== $this->stored ) {
			$this->stored   = $stored;
			$this->settings = $this->normalize( $stored );
		}

		return $this->settings;
	}

	public function save_settings( array $input ): array|\WP_Error {
		$settings = $this->normalize( $input );

		$global_id = $settings['global_id'];
		if ( $global_id && ( ! current_user_can( 'read_post', $global_id ) || '' === $this->get_public_preview_url( $global_id ) ) ) {
			return new \WP_Error(
				'hupci_placeholder_invalid_media',
				__( 'Elige una imagen pública de la biblioteca como imagen por defecto.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				array( 'status' => 400 )
			);
		}

		if ( ! update_option( self::OPTION, $settings, false ) && $settings !== $this->get_settings() ) {
			return new \WP_Error(
				'hupci_placeholder_save_failed',
				__( 'No se pudo guardar la imagen por defecto.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				array( 'status' => 500 )
			);
		}

		return $settings;
	}

	/**
	 * Resuelve solamente para productos cuya imagen principal es insuficiente.
	 *
	 * @return array{key:string,image_id:int,label:string}|null
	 */
	public function resolve( \WC_Product $product, ?array $settings = null ): ?array {
		if ( '' !== $this->images->get_preview_url( (int) $product->get_image_id( 'edit' ) ) ) {
			return null;
		}

		return $this->resolve_pending( $product, $settings );
	}

	/**
	 * Resuelve la imagen por defecto de un producto que ya fue clasificado como pendiente.
	 *
	 * Primero pregunta al filtro `hupci_imagen_por_defecto`; si nadie responde con
	 * una imagen pública válida, usa la imagen global.
	 *
	 * @return array{key:string,image_id:int,label:string}|null
	 */
	public function resolve_pending( \WC_Product $product, ?array $settings = null ): ?array {
		$settings = $settings ?? $this->get_settings();
		if ( ! $settings['enabled'] ) {
			return null;
		}

		$addon = $this->sanitize_addon_result( apply_filters( 'hupci_imagen_por_defecto', null, $product ) );
		if ( $addon ) {
			return $addon;
		}

		$global_id = $settings['global_id'];
		if ( '' === $this->get_public_preview_url( $global_id ) ) {
			return null;
		}

		return array(
			'key'      => 'global',
			'image_id' => $global_id,
			'label'    => __( 'Imagen global', 'hup-optimiza-carga-imagenes-ecommerce' ),
		);
	}

	/**
	 * Identifica imágenes aptas para un marcador visible al público.
	 */
	public function get_public_preview_url( int $image_id ): string {
		if ( $image_id < 1 ) {
			return '';
		}

		$post = get_post( $image_id );
		if ( ! $post || 'attachment' !== $post->post_type || '' !== $post->post_password ) {
			return '';
		}

		if ( ! is_post_status_viewable( get_post_status( $post ) ) ) {
			return '';
		}

		$parent = $post->post_parent > 0 ? get_post( $post->post_parent ) : null;
		if ( $parent && ( '' !== $parent->post_password || ! is_post_status_viewable( $parent->post_status ) ) ) {
			return '';
		}

		return $this->images->get_preview_url( $image_id );
	}

	public function normalize( array $input ): array {
		return array(
			'enabled'   => rest_sanitize_boolean( $input['enabled'] ?? true ),
			'global_id' => max( 0, (int) ( $input['global_id'] ?? 0 ) ),
		);
	}

	/**
	 * Acepta del addon solo una imagen pública con clave y etiqueta válidas.
	 * La clave «global» queda reservada para la imagen global.
	 *
	 * @return array{key:string,image_id:int,label:string}|null
	 */
	private function sanitize_addon_result( mixed $result ): ?array {
		if ( ! is_array( $result ) ) {
			return null;
		}

		$key      = is_string( $result['key'] ?? null ) ? $result['key'] : '';
		$image_id = is_int( $result['image_id'] ?? null ) ? $result['image_id'] : 0;
		$label    = is_string( $result['label'] ?? null ) ? trim( wp_strip_all_tags( $result['label'] ) ) : '';
		if ( 'global' === $key || strlen( $key ) > self::KEY_MAX || ! preg_match( self::KEY_PATTERN, $key ) || '' === $label ) {
			return null;
		}

		if ( '' === $this->get_public_preview_url( $image_id ) ) {
			return null;
		}

		return array(
			'key'      => $key,
			'image_id' => $image_id,
			'label'    => $label,
		);
	}
}
