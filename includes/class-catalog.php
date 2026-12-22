<?php
/**
 * Catálogo paginado y cobertura de imágenes principales.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Catalog {

	/** Productos por página de la cuadrícula: el primero es el de por defecto. */
	public const PAGE_SIZES = array( 12, 24, 48 );
	private const SCAN_SIZE = 150;
	private const SKU_SCAN_SIZE = 3000;
	private const MAX_FILENAME_PARTS = 10;

	public static function tamano_pagina( int $value ): int {
		return in_array( $value, self::PAGE_SIZES, true ) ? $value : self::PAGE_SIZES[0];
	}

	private Images $images;
	private Placeholders $placeholders;

	public function __construct( Images $images, Placeholders $placeholders ) {
		$this->images       = $images;
		$this->placeholders = $placeholders;
	}

	/**
	 * Busca un producto principal disponible y editable.
	 */
	public function get_editable_post( int $post_id ): ?\WP_Post {
		$post = get_post( $post_id );
		if ( ! $post || 'product' !== $post->post_type ) {
			return null;
		}

		if ( ! in_array( $post->post_status, $this->get_statuses(), true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}

		return $post;
	}

	public function get_item( \WP_Post $post ): ?array {
		$product = wc_get_product( $post->ID );

		return $product instanceof \WC_Product ? $this->format_item( $post, $product ) : null;
	}

	/**
	 * Recorre un tramo acotado del catálogo y devuelve el cursor por ID.
	 *
	 * @return array{items: array, next_cursor: int|null}
	 */
	public function get_pending( int $after, array $filters = array(), string $coverage = '', int $per_page = 0 ): array {
		$per_page = self::tamano_pagina( $per_page );
		$items  = array();
		$cursor = $after;
		$tested = 0;
		$settings = '' !== $coverage ? $this->placeholders->get_settings() : array();

		foreach ( $this->query_candidates( $after, $filters ) as $post ) {
			if ( self::SCAN_SIZE === $tested || $per_page === count( $items ) ) {
				return array(
					'items'       => $items,
					'next_cursor' => $cursor,
				);
			}

			++$tested;
			$cursor = (int) $post->ID;

			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$product = wc_get_product( $post->ID );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$image_id = (int) $product->get_image_id( 'edit' );
			$primary  = $this->images->get_preview_url( $image_id );
			if ( 'own' === $coverage ) {
				if ( '' !== $primary ) {
					$items[] = $this->format_item( $post, $product ) + array(
						'image_url' => current_user_can( 'read_post', $image_id ) ? $primary : '',
						'edit_url'  => esc_url_raw( (string) get_edit_post_link( $post->ID, 'raw' ) ),
					);
				}
				continue;
			}

			if ( '' === $primary && $this->matches_coverage( $product, $coverage, $settings ) ) {
				$items[] = $this->format_item( $post, $product );
			}
		}

		return array(
			'items'       => $items,
			'next_cursor' => null,
		);
	}

	/**
	 * Cuenta la cobertura de un tramo sobre los mismos filtros de la cuadrícula.
	 */
	public function get_coverage( int $after, array $filters = array() ): array {
		$counts   = array( 'own' => 0, 'default' => 0, 'native' => 0 );
		$rules    = array();
		$settings = $this->placeholders->get_settings();
		$cursor   = null;
		$tested   = 0;

		foreach ( $this->query_candidates( $after, $filters ) as $post ) {
			if ( self::SCAN_SIZE === $tested ) {
				$cursor = $last_id;
				break;
			}

			++$tested;
			$last_id = (int) $post->ID;
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$product = wc_get_product( $post->ID );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			if ( ! $this->is_pending( $product ) ) {
				++$counts['own'];
				continue;
			}

			$winner = $this->placeholders->resolve_pending( $product, $settings );
			if ( null === $winner ) {
				++$counts['native'];
				continue;
			}

			++$counts['default'];
			$key = $winner['key'];
			if ( ! isset( $rules[ $key ] ) ) {
				$rules[ $key ] = array( 'key' => $key, 'label' => $winner['label'], 'count' => 0 );
			}
			++$rules[ $key ]['count'];
		}

		return array( 'counts' => $counts, 'rules' => array_values( $rules ), 'next_cursor' => $cursor );
	}

	private function matches_coverage( \WC_Product $product, string $coverage, array $settings ): bool {
		if ( '' === $coverage ) {
			return true;
		}

		$winner = $this->placeholders->resolve_pending( $product, $settings );
		if ( 'native' === $coverage ) {
			return null === $winner;
		}

		return null !== $winner && ( 'default' === $coverage || 'rule:' . $winner['key'] === $coverage );
	}

	/**
	 * Sugiere un producto pendiente solo si el nombre de archivo identifica un SKU único.
	 */
	public function get_sku_matches( array $image_ids ): array {
		$by_image = array();
		$values   = array();

		foreach ( $image_ids as $image_id ) {
			$candidates            = $this->sku_candidates( (int) $image_id );
			$by_image[ $image_id ] = $candidates;
			$values               += $candidates;
		}

		$matches = $this->index_sku_matches( $values );
		$items   = array();
		foreach ( $by_image as $image_id => $candidates ) {
			$rows = array();
			if ( null !== $matches && $candidates ) {
				$exact = array_key_first( $candidates );
				if ( array_key_exists( $exact, $matches ) ) {
					$rows = $matches[ $exact ];
				} else {
					foreach ( $candidates as $key => $value ) {
						$rows += $matches[ $key ] ?? array();
					}
				}
			}

			$ambiguous = count( $rows ) > 1 || ( null === $matches && $candidates );
			$items[]   = array(
				'image_id' => (int) $image_id,
				'product'  => ! $ambiguous && $rows ? reset( $rows ) : null,
				'status'   => $ambiguous ? 'ambiguous' : ( $rows ? 'matched' : 'no_match' ),
			);
		}

		return array( 'items' => $items );
	}

	private function format_item( \WP_Post $post, \WC_Product $product ): array {
		$title = trim( wp_strip_all_tags( $post->post_title ) );
		$item  = array(
			'id'    => (int) $post->ID,
			'title' => '' !== $title ? $title : __( 'Sin título', 'hup-optimiza-carga-imagenes-ecommerce' ),
			'sku'   => $product->get_sku( 'edit' ),
		);

		/**
		 * Datos de un producto en la cuadrícula, la revisión por SKU y la vista
		 * previa. El JS los recibe tal cual en `hupci.cuadricula.tarjeta`.
		 * Las claves del plugin (id, title, sku) se reponen después del filtro.
		 *
		 * @param array       $item    Datos del producto.
		 * @param \WC_Product $product Producto.
		 */
		$filtered = apply_filters( 'hupci_producto_item', $item, $product );

		return array_merge( is_array( $filtered ) ? $filtered : array(), $item );
	}

	private function is_pending( \WC_Product $product ): bool {
		return '' === $this->images->get_preview_url( (int) $product->get_image_id( 'edit' ) );
	}

	private function get_statuses(): array {
		return array_values( get_post_stati( array( 'internal' => false ) ) );
	}

	/**
	 * El nombre completo tiene prioridad. Los fragmentos respetan los guiones del SKU.
	 *
	 * @return array<string,string>
	 */
	private function sku_candidates( int $image_id ): array {
		if ( ! current_user_can( 'read_post', $image_id ) || '' === $this->images->get_preview_url( $image_id ) ) {
			return array();
		}

		$filename = pathinfo( wp_basename( (string) wp_get_original_image_path( $image_id ) ), PATHINFO_FILENAME );
		if ( '' === $filename || strlen( $filename ) > 255 ) {
			return array();
		}

		$candidates = array( $this->sku_key( $filename ) => $filename );
		preg_match_all( '/[^\s_.]+/u', $filename, $pieces, PREG_OFFSET_CAPTURE );
		$parts = $pieces[0] ?? array();
		$count = count( $parts );
		if ( $count > self::MAX_FILENAME_PARTS ) {
			return $candidates;
		}

		for ( $first = 0; $first < $count; ++$first ) {
			$offset = $parts[ $first ][1];
			for ( $last = $first; $last < $count; ++$last ) {
				$length = $parts[ $last ][1] + strlen( $parts[ $last ][0] ) - $offset;
				$value  = substr( $filename, $offset, $length );
				$candidates[ $this->sku_key( $value ) ] = $value;
			}
		}

		return $candidates;
	}

	private function sku_key( string $sku ): string {
		// El prefijo evita que PHP convierta los SKU numéricos en índices enteros.
		return 'sku:' . ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $sku, 'UTF-8' ) : strtolower( $sku ) );
	}

	private function index_sku_matches( array $values ): ?array {
		if ( ! $values ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => $this->get_statuses(),
				'posts_per_page' => self::SKU_SCAN_SIZE + 1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Una consulta acotada por lote de fotos (máx. 50) en vez de una por SKU.
				'meta_query'     => array(
					array(
						'key'     => '_sku',
						'value'   => array_values( $values ),
						'compare' => 'IN',
					),
				),
			)
		);

		if ( count( $posts ) > self::SKU_SCAN_SIZE ) {
			return null;
		}

		$matches = array();
		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$product = wc_get_product( $post->ID );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$key = $this->sku_key( (string) $product->get_sku( 'edit' ) );
			if ( ! isset( $values[ $key ] ) ) {
				continue;
			}

			// También reserva el nombre completo de un producto que ya tiene imagen.
			$matches[ $key ] ??= array();
			if ( count( $matches[ $key ] ) < 2 && $this->is_pending( $product ) ) {
				$matches[ $key ][ $post->ID ] = $this->format_item( $post, $product );
			}
		}

		return $matches;
	}

	/**
	 * Aplica el cursor y la búsqueda solo a esta consulta.
	 *
	 * @return \WP_Post[]
	 */
	private function query_candidates( int $after, array $filters ): array {
		global $wpdb;

		$search   = $filters['search'] ?? '';
		$status   = $filters['status'] ?? '';
		$statuses = $this->get_statuses();
		if ( '' !== $status && ! in_array( $status, $statuses, true ) ) {
			return array();
		}

		$tax_query = array();
		foreach ( array( 'category' => 'product_cat', 'brand' => 'product_brand' ) as $filter => $taxonomy ) {
			$term = $filters[ $filter ] ?? 0;
			if ( $term < 1 ) {
				continue;
			}
			if ( ! taxonomy_exists( $taxonomy ) ) {
				return array();
			}
			$tax_query[] = array(
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => array( $term ),
				'include_children' => 'product_cat' === $taxonomy,
			);
		}

		$query       = new \WP_Query();
		$apply_where = static function ( string $where, \WP_Query $current_query ) use ( $query, $after, $search, $wpdb ): string {
			if ( $current_query !== $query ) {
				return $where;
			}

			$where .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after );
			if ( '' === $search ) {
				return $where;
			}

			$like = '%' . $wpdb->esc_like( $search ) . '%';
			return $where . $wpdb->prepare(
				" AND ({$wpdb->posts}.post_title LIKE %s OR EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} AS hupci_sku
					WHERE hupci_sku.post_id = {$wpdb->posts}.ID
					AND hupci_sku.meta_key = '_sku' AND hupci_sku.meta_value LIKE %s
				))",
				$like,
				$like
			);
		};

		add_filter( 'posts_where', $apply_where, 10, 2 );
		try {
			return $query->query(
				array(
					'post_type'           => 'product',
					'post_status'         => '' === $status ? $statuses : $status,
					'posts_per_page'      => self::SCAN_SIZE + 1,
					'orderby'             => 'ID',
					'order'               => 'ASC',
					'ignore_sticky_posts' => true,
					'no_found_rows'       => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtros de categoría y marca de la cuadrícula, paginados por cursor.
					'tax_query'           => $tax_query,
				)
			);
		} finally {
			remove_filter( 'posts_where', $apply_where, 10 );
		}
	}
}
