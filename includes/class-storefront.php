<?php
/**
 * Renderizado de los marcadores de WooCommerce en la tienda.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Storefront {

	private Placeholders $placeholders;

	public function __construct( Placeholders $placeholders ) {
		$this->placeholders = $placeholders;

		add_filter( 'woocommerce_product_get_image', array( $this, 'filter_product_image' ), 10, 5 );
		add_filter( 'woocommerce_single_product_image_thumbnail_html', array( $this, 'filter_gallery_image' ), 10, 2 );
		add_filter( 'render_block_woocommerce/product-image', array( $this, 'filter_block_image' ), 10, 3 );
		add_filter( 'render_block_woocommerce/product-gallery-thumbnails', array( $this, 'filter_block_image' ), 10, 3 );
		add_filter( 'render_block_woocommerce/product-gallery', array( $this, 'filter_block_image' ), 10, 3 );
	}

	/**
	 * Miniaturas de catálogo, listados y otras vistas que usan \WC_Product::get_image().
	 */
	public function filter_product_image( $html, $product, $size, $attr, $placeholder ) {
		if ( is_admin() || ! $placeholder || ! is_string( $html ) || ! $product instanceof \WC_Product ) {
			return $html;
		}

		return $this->replace_markers( $html, $product, $size, $size );
	}

	/**
	 * Ficha clásica y bloque heredado Product Image Gallery.
	 */
	public function filter_gallery_image( $html, $attachment_id ) {
		global $product;

		if ( is_admin() || absint( $attachment_id ) || ! is_string( $html ) || ! $product instanceof \WC_Product ) {
			return $html;
		}

		return $this->replace_markers( $html, $product, 'woocommerce_single', 'woocommerce_single' );
	}

	/**
	 * El contexto del bloque identifica el producto en colecciones y galerías.
	 */
	public function filter_block_image( string $html, array $block, \WP_Block $instance ): string {
		$product_id = (int) ( $instance->context['postId'] ?? 0 );
		if ( is_admin() || ! $product_id || ! str_contains( $html, '<img' ) ) {
			return $html;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product ) {
			return $html;
		}

		switch ( $block['blockName'] ?? '' ) {
			case 'woocommerce/product-image':
				return $this->replace_markers( $html, $product, 'large', 'large' );
			case 'woocommerce/product-gallery-thumbnails':
				return $this->replace_markers( $html, $product, 'woocommerce_gallery_thumbnail', 'woocommerce_thumbnail', true );
			case 'woocommerce/product-gallery':
				// El diálogo se renderiza en el bloque padre y conserva su identificador 0.
				return $this->replace_markers( $html, $product, 'full', 'woocommerce_thumbnail', true, true );
			default:
				return $html;
		}
	}

	/**
	 * Obtiene los atributos de la imagen que corresponde al marcador.
	 */
	private function image_attributes( \WC_Product $product, $size ): array {
		if ( $product->is_type( 'variation' ) ) {
			$image_id = (int) $product->get_image_id();
			if ( $image_id && wp_attachment_is_image( $image_id ) && wp_get_attachment_image_url( $image_id, $size ) ) {
				return array();
			}

			$product = wc_get_product( $product->get_parent_id() );
			if ( ! $product instanceof \WC_Product ) {
				return array();
			}
		}

		$rule = $this->placeholders->resolve( $product );
		if ( null === $rule ) {
			return array();
		}

		$image_id = (int) $rule['image_id'];
		$source   = wp_get_attachment_image_src( $image_id, $size );
		$url      = $source ? esc_url_raw( $source[0], array( 'http', 'https' ) ) : '';
		if ( '' === $url ) {
			return array();
		}

		$srcset = wp_get_attachment_image_srcset( $image_id, $size );

		return array(
			'src'    => $url,
			'srcset' => $srcset ?: null,
			'sizes'  => $srcset ? ( wp_get_attachment_image_sizes( $image_id, $size ) ?: null ) : null,
			'width'  => $source[1] > 0 ? (string) $source[1] : null,
			'height' => $source[2] > 0 ? (string) $source[2] : null,
			'alt'    => trim( wp_strip_all_tags( (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ) ) ),
		);
	}

	private function is_marker( $src, $classes, $image_id, string $marker_url, bool $require_marker_id ): bool {
		// Las galerías pueden contener a la vez un marcador y fotos reales de variaciones.
		if ( ( null !== $image_id || $require_marker_id ) && '0' !== $image_id ) {
			return false;
		}

		return $src === $marker_url
			|| in_array( 'woocommerce-placeholder', preg_split( '/\s+/', (string) $classes ), true );
	}

	/**
	 * Sustituye solo los atributos de imagen y conserva la estructura de WooCommerce.
	 */
	private function replace_markers( string $html, \WC_Product $product, $size, $marker_size, bool $require_marker_id = false, bool $dialog_only = false ): string {
		if ( ! str_contains( $html, '<img' ) ) {
			return $html;
		}

		$marker_url = html_entity_decode( wc_placeholder_img_src( $marker_size ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$attributes = null;
		$processor = new \WP_HTML_Tag_Processor( $html );
		if ( $dialog_only && ! $processor->next_tag( array( 'tag_name' => 'DIALOG', 'class_name' => 'wc-block-product-gallery-dialog' ) ) ) {
			return $html;
		}

		$query = $dialog_only ? array( 'tag_closers' => 'visit' ) : 'IMG';
		while ( $processor->next_tag( $query ) ) {
			$tag = $processor->get_tag();
			if ( $dialog_only && 'DIALOG' === $tag && $processor->is_tag_closer() ) {
				break;
			}
			if ( 'IMG' !== $tag || $processor->is_tag_closer() ) {
				continue;
			}

			if ( ! $this->is_marker( $processor->get_attribute( 'src' ), $processor->get_attribute( 'class' ), $processor->get_attribute( 'data-image-id' ), $marker_url, $require_marker_id ) ) {
				continue;
			}

			$attributes ??= $this->image_attributes( $product, $size );
			if ( ! $attributes ) {
				return $html;
			}

			foreach ( $attributes as $name => $value ) {
				if ( null === $value ) {
					$processor->remove_attribute( $name );
				} else {
					$processor->set_attribute( $name, $value );
				}
			}
		}

		return $processor->get_updated_html();
	}
}
