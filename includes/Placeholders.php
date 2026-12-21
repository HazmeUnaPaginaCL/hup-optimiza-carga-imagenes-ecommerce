<?php
/**
 * Reglas ordenadas para imágenes por defecto del catálogo.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Placeholders {

	public const OPTION = 'hupci_placeholders';
	public const TAXONOMIES = array( 'product_cat', 'product_brand', 'product_tag' );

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
		if ( count( $input['rules'] ) !== count( $settings['rules'] ) ) {
			return new \WP_Error(
				'hupci_placeholder_invalid_rules',
				__( 'Usa una sola regla por término y elige una imagen para cada regla.', 'hup-carga-imagenes-ecommerce' ),
				array( 'status' => 400 )
			);
		}

		foreach ( $settings['rules'] as $rule ) {
			if ( ! $this->get_term( $rule['taxonomy'], $rule['term_id'] ) ) {
				return new \WP_Error(
					'hupci_placeholder_invalid_term',
					__( 'Una regla usa una categoría, marca o etiqueta que no está disponible.', 'hup-carga-imagenes-ecommerce' ),
					array( 'status' => 400 )
				);
			}
		}

		$image_ids = array_column( $settings['rules'], 'image_id' );
		if ( $settings['global_id'] ) {
			$image_ids[] = $settings['global_id'];
		}
		foreach ( array_unique( $image_ids ) as $id ) {
			if ( ! current_user_can( 'read_post', $id ) || '' === $this->get_public_preview_url( $id ) ) {
				return new \WP_Error(
					'hupci_placeholder_invalid_media',
					__( 'Elige imágenes públicas de la biblioteca para los marcadores del catálogo.', 'hup-carga-imagenes-ecommerce' ),
					array( 'status' => 400 )
				);
			}
		}

		if ( ! update_option( self::OPTION, $settings, false ) && $settings !== $this->get_settings() ) {
			return new \WP_Error(
				'hupci_placeholder_save_failed',
				__( 'No se pudieron guardar las imágenes por defecto.', 'hup-carga-imagenes-ecommerce' ),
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
	 * Resuelve el marcador HUP para un producto que ya fue clasificado como pendiente.
	 *
	 * @return array{key:string,image_id:int,label:string}|null
	 */
	public function resolve_pending( \WC_Product $product, ?array $settings = null ): ?array {
		$settings = $settings ?? $this->get_settings();
		if ( ! $settings['enabled'] ) {
			return null;
		}

		$memberships = array();
		$ancestors   = null;
		foreach ( $settings['rules'] as $rule ) {
			$taxonomy = $rule['taxonomy'];
			$term_id  = $rule['term_id'];
			if ( ! array_key_exists( $taxonomy, $memberships ) ) {
				$terms = get_the_terms( $product->get_id(), $taxonomy );
				$memberships[ $taxonomy ] = is_array( $terms ) ? array_map( 'intval', array_column( $terms, 'term_id' ) ) : array();
			}

			$matches = in_array( $term_id, $memberships[ $taxonomy ], true );
			if ( ! $matches && 'product_cat' === $taxonomy && $rule['children'] ) {
				$ancestors ??= $this->category_ancestors( $memberships[ $taxonomy ] );
				$matches = isset( $ancestors[ $term_id ] );
			}
			if ( ! $matches || '' === $this->get_public_preview_url( $rule['image_id'] ) ) {
				continue;
			}

			$term = $this->get_term( $taxonomy, $term_id );
			if ( ! $term ) {
				continue;
			}

			return array(
				'key'      => $taxonomy . ':' . $term_id,
				'image_id' => $rule['image_id'],
				'label'    => $this->rule_label( $term ),
			);
		}

		$global_id = $settings['global_id'];
		if ( '' === $this->get_public_preview_url( $global_id ) ) {
			return null;
		}

		return array(
			'key'      => 'global',
			'image_id' => $global_id,
			'label'    => __( 'Imagen global', 'hup-carga-imagenes-ecommerce' ),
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

	/**
	 * Conserva el orden que se eligió en la configuración.
	 */
	public function normalize( array $input ): array {
		$rules = array();
		$seen  = array();
		foreach ( (array) ( $input['rules'] ?? array() ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$taxonomy = $rule['taxonomy'] ?? '';
			$term_id  = max( 0, (int) ( $rule['term_id'] ?? 0 ) );
			$image_id = max( 0, (int) ( $rule['image_id'] ?? 0 ) );
			if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) || ! $term_id || ! $image_id ) {
				continue;
			}

			$key = $taxonomy . ':' . $term_id;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$rules[] = array(
				'taxonomy' => $taxonomy,
				'term_id'  => $term_id,
				'image_id' => $image_id,
				'children' => 'product_cat' === $taxonomy && rest_sanitize_boolean( $rule['children'] ?? false ),
			);
		}

		return array(
			'enabled'   => rest_sanitize_boolean( $input['enabled'] ?? true ),
			'global_id' => max( 0, (int) ( $input['global_id'] ?? 0 ) ),
			'rules'     => $rules,
		);
	}

	private function get_term( string $taxonomy, int $term_id ): ?\WP_Term {
		if ( ! is_object_in_taxonomy( 'product', $taxonomy ) ) {
			return null;
		}

		$term = get_term( $term_id, $taxonomy );

		return $term instanceof \WP_Term && $term->taxonomy === $taxonomy ? $term : null;
	}

	private function category_ancestors( array $ids ): array {
		$ancestors = array();
		foreach ( $ids as $id ) {
			foreach ( get_ancestors( $id, 'product_cat', 'taxonomy' ) as $ancestor ) {
				$ancestors[ $ancestor ] = true;
			}
		}

		return $ancestors;
	}

	private function rule_label( \WP_Term $term ): string {
		$labels = array(
			'product_cat'   => __( 'Categoría', 'hup-carga-imagenes-ecommerce' ),
			'product_brand' => __( 'Marca', 'hup-carga-imagenes-ecommerce' ),
			'product_tag'   => __( 'Etiqueta', 'hup-carga-imagenes-ecommerce' ),
		);

		return $labels[ $term->taxonomy ] . ' · ' . wp_strip_all_tags( $term->name );
	}
}
