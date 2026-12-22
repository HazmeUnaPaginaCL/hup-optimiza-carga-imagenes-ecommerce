<?php
/**
 * Lectura, asignación y restitución de imágenes principales de productos.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Images {

	private const UNDO_TTL = 1800;

	public function __construct() {
		add_action( 'added_post_meta', array( $this, 'forget_on_thumbnail_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'forget_on_thumbnail_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'forget_on_thumbnail_change' ), 10, 3 );
	}

	/**
	 * Cualquier cambio de la imagen principal invalida el comprobante anterior.
	 *
	 * @param int|int[] $meta_ids Metadatos mutados por WordPress.
	 */
	public function forget_on_thumbnail_change( $meta_ids, int $post_id, string $key ): void {
		if ( '_thumbnail_id' === $key ) {
			delete_transient( $this->undo_key( $post_id ) );
		}
	}

	/**
	 * Devuelve una miniatura si el adjunto todavía es una imagen utilizable.
	 */
	public function get_preview_url( int $image_id ): string {
		if ( $image_id < 1 ) {
			return '';
		}

		$image = get_post( $image_id );

		if ( ! $image || 'attachment' !== $image->post_type || 'trash' === $image->post_status || ! wp_attachment_is_image( $image ) ) {
			return '';
		}

		return esc_url_raw( (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ), array( 'http', 'https' ) );
	}

	/**
	 * Asigna un adjunto existente con exclusión por producto durante el guardado.
	 */
	public function assign( \WP_Post $post, int $image_id ): array|\WP_Error {
		if ( ! current_user_can( 'read_post', $image_id ) ) {
			return $this->invalid_image();
		}

		$preview_url = $this->get_preview_url( $image_id );
		if ( '' === $preview_url ) {
			return $this->invalid_image();
		}

		return $this->with_lock(
			$post->ID,
			fn (): array|\WP_Error => $this->save_image( $post->ID, $image_id, $preview_url )
		);
	}

	/**
	 * Restaura la imagen anterior a una asignación válida del usuario actual.
	 */
	public function undo( \WP_Post $post, string $token ): array|\WP_Error {
		return $this->with_lock(
			$post->ID,
			function () use ( $post, $token ): array|\WP_Error {
				wp_cache_delete( $post->ID, 'post_meta' );
				$current_id = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
				$receipt    = $this->get_receipt( $post->ID, $current_id );
				if ( ! $receipt || ! hash_equals( $receipt['token'], $token ) ) {
					return new \WP_Error(
						'hupci_undo_conflict',
						__( 'Esta asignación ya no se puede deshacer.', 'hup-optimiza-carga-imagenes-ecommerce' ),
						array( 'status' => 409 )
					);
				}

				$product = wc_get_product( $post->ID );
				if ( ! $product instanceof \WC_Product ) {
					return $this->target_unavailable();
				}

				if ( ! $this->write_thumbnail( $product, $receipt['previous_id'] ) ) {
					return $this->save_error();
				}

				delete_transient( $this->undo_key( $post->ID ) );

				return array( 'id' => $post->ID );
			}
		);
	}

	private function with_lock( int $product_id, callable $operation ): array|\WP_Error {
		global $wpdb;

		// Un bloqueo por producto evita que dos asignaciones simultáneas se pisen.
		$lock_name = hash( 'sha256', 'hupci:' . DB_NAME . ':' . $wpdb->postmeta . ':' . $product_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bloqueo de MySQL: no hay API de WordPress ni tiene sentido cachearlo.
		$locked    = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock_name ) );
		if ( null === $locked ) {
			return $this->save_error();
		}

		if ( '1' !== (string) $locked ) {
			return new \WP_Error(
				'hupci_assignment_busy',
				__( 'Este producto se está actualizando. Vuelve a intentarlo en unos segundos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				array( 'status' => 409 )
			);
		}

		try {
			return $operation();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Libera el bloqueo anterior.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock_name ) );
		}
	}

	private function save_image( int $product_id, int $image_id, string $preview_url ): array|\WP_Error {
		// Fuerza una lectura de los metadatos posterior a la adquisición del bloqueo.
		wp_cache_delete( $product_id, 'post_meta' );

		$product = wc_get_product( $product_id );
		if ( ! $product instanceof \WC_Product ) {
			return $this->target_unavailable();
		}

		$result = array(
			'id'        => $product_id,
			'image_id'  => $image_id,
			'image_url' => $preview_url,
		);

		$current_id = (int) get_post_meta( $product_id, '_thumbnail_id', true );
		if ( $image_id === $current_id ) {
			// Si se perdió la respuesta de una asignación, devuelve el mismo comprobante.
			$receipt = $this->get_receipt( $product_id, $image_id );
			if ( $receipt ) {
				$result['undo_token'] = $receipt['token'];
			}
			return $result;
		}

		if ( '' !== $this->get_preview_url( $current_id ) ) {
			return new \WP_Error(
				'hupci_image_exists',
				__( 'El producto ya tiene una imagen asignada.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				array( 'status' => 409 )
			);
		}

		if ( ! $this->write_thumbnail( $product, $image_id ) ) {
			return $this->save_error();
		}

		$receipt = array(
			'owner_id'    => get_current_user_id(),
			'image_id'    => $image_id,
			'previous_id' => max( 0, $current_id ),
			'token'       => str_replace( '-', '', wp_generate_uuid4() ),
		);
		if ( set_transient( $this->undo_key( $product_id ), $receipt, self::UNDO_TTL ) ) {
			$result['undo_token'] = $receipt['token'];
		}

		return $result;
	}

	private function write_thumbnail( \WC_Product $product, int $image_id ): bool {
		try {
			$product->set_image_id( $image_id );
			$product->save();
		} catch ( \Exception $exception ) {
			// Comprueba el resultado: WooCommerce puede fallar tras guardar la imagen.
		}

		return $image_id === (int) get_post_meta( $product->get_id(), '_thumbnail_id', true );
	}

	private function undo_key( int $product_id ): string {
		return 'hupci_undo_' . $product_id;
	}

	private function get_receipt( int $product_id, int $image_id ): ?array {
		$receipt = get_transient( $this->undo_key( $product_id ) );
		if (
			! is_array( $receipt )
			|| ( $receipt['owner_id'] ?? null ) !== get_current_user_id()
			|| ( $receipt['image_id'] ?? null ) !== $image_id
			|| ! is_int( $receipt['previous_id'] ?? null )
			|| ! is_string( $receipt['token'] ?? null )
		) {
			return null;
		}

		return $receipt;
	}

	private function target_unavailable(): \WP_Error {
		return new \WP_Error(
			'hupci_target_unavailable',
			__( 'Este producto ya no está disponible.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			array( 'status' => 404 )
		);
	}

	private function invalid_image(): \WP_Error {
		return new \WP_Error(
			'hupci_invalid_image',
			__( 'Elige una imagen disponible en la biblioteca de medios.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			array( 'status' => 400 )
		);
	}

	private function save_error(): \WP_Error {
		return new \WP_Error(
			'hupci_save_failed',
			__( 'No se pudo guardar la imagen. Vuelve a intentarlo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
			array( 'status' => 500 )
		);
	}
}
