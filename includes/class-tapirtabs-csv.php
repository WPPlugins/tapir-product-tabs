<?php
/**
 * WooCommerce product CSV export and import.
 *
 * WooCommerce only exports scalar meta, so without this the tabs are left out
 * of a product export. The tabs travel in the "Meta: _tapirtabs_tabs" column
 * (tick "Export custom meta") as JSON. Saved tabs carry their title and
 * content, so they can be matched or recreated on another site, where the
 * post IDs are different.
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

/**
 * CSV export/import support.
 */
class Tapirtabs_Csv {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_export_meta_value', array( __CLASS__, 'export_value' ), 10, 2 );
		add_filter( 'woocommerce_product_export_skip_meta_keys', array( __CLASS__, 'skip_keys' ) );
		add_action( 'woocommerce_product_import_inserted_product_object', array( __CLASS__, 'import_product' ), 10, 2 );
	}

	/**
	 * Internal bookkeeping meta has no meaning on another site.
	 *
	 * @param array $keys Meta keys to skip.
	 * @return array
	 */
	public static function skip_keys( $keys ) {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = '_tapirtabs_from_yikes';
		return $keys;
	}

	/**
	 * Turn the tabs of a product into a JSON string for the CSV cell.
	 *
	 * @param mixed  $value Meta value.
	 * @param object $meta  Meta object (key, value).
	 * @return mixed
	 */
	public static function export_value( $value, $meta ) {
		if ( ! is_object( $meta ) || ! isset( $meta->key ) || Tapirtabs_Tabs::META_KEY !== $meta->key ) {
			return $value;
		}
		return self::encode( $value );
	}

	/**
	 * Encode entries as JSON. Markup and quotes are written as \uXXXX escapes
	 * so the cell holds no HTML: the importer filters every meta column with
	 * wp_kses_post(), which would otherwise break the JSON.
	 *
	 * @param mixed $entries Stored entries.
	 * @return string Empty string when there is nothing to export.
	 */
	public static function encode( $entries ) {
		$out = array();
		if ( ! is_array( $entries ) ) {
			return '';
		}
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['type'] ) ) {
				continue;
			}
			if ( 'saved' === $entry['type'] ) {
				$post = isset( $entry['saved_id'] ) ? get_post( (int) $entry['saved_id'] ) : null;
				if ( ! $post || Tapirtabs_Saved_Tabs::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
					continue;
				}
				$out[] = array(
					'type'     => 'saved',
					'saved_id' => (int) $post->ID,
					'title'    => $post->post_title,
					'content'  => $post->post_content,
				);
				continue;
			}
			$out[] = array(
				'type'    => 'custom',
				'id'      => isset( $entry['id'] ) ? (string) $entry['id'] : '',
				'title'   => isset( $entry['title'] ) ? (string) $entry['title'] : '',
				'content' => isset( $entry['content'] ) ? (string) $entry['content'] : '',
			);
		}
		if ( empty( $out ) ) {
			return '';
		}
		$json = wp_json_encode( $out, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		return is_string( $json ) ? $json : '';
	}

	/**
	 * Decode a CSV cell into entries ready for Tapirtabs_Tabs::save_entries().
	 * Saved tabs are matched to an existing saved tab or created.
	 *
	 * @param mixed $raw Cell value.
	 * @return array[]|null Null when the value is not a tab list.
	 */
	public static function decode( $raw ) {
		if ( is_array( $raw ) ) {
			$list = $raw;
		} elseif ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$list = json_decode( trim( $raw ), true );
		} else {
			return null;
		}
		if ( ! is_array( $list ) ) {
			return null;
		}
		$entries = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title   = isset( $item['title'] ) && is_scalar( $item['title'] ) ? (string) $item['title'] : '';
			$content = isset( $item['content'] ) && is_scalar( $item['content'] ) ? (string) $item['content'] : '';
			if ( isset( $item['type'] ) && 'saved' === $item['type'] ) {
				$saved_id = self::resolve_saved( isset( $item['saved_id'] ) ? absint( $item['saved_id'] ) : 0, $title, $content );
				if ( $saved_id ) {
					$entries[] = array(
						'type'     => 'saved',
						'saved_id' => $saved_id,
					);
				}
				continue;
			}
			$entries[] = array(
				'type'    => 'custom',
				'id'      => isset( $item['id'] ) && is_scalar( $item['id'] ) ? (string) $item['id'] : '',
				'title'   => $title,
				'content' => $content,
			);
		}
		return $entries;
	}

	/**
	 * Find the saved tab an exported entry refers to on this site, or create it.
	 *
	 * Same ID and same title means the file comes from this site. Otherwise a
	 * saved tab with the same title is reused, so importing many products
	 * creates each saved tab once. An existing saved tab is never modified.
	 *
	 * @param int    $saved_id Exported post ID.
	 * @param string $title    Exported title.
	 * @param string $content  Exported content.
	 * @return int Saved tab ID, or 0.
	 */
	protected static function resolve_saved( $saved_id, $title, $content ) {
		$title = sanitize_text_field( $title );
		if ( $saved_id ) {
			$post = get_post( $saved_id );
			if ( $post && Tapirtabs_Saved_Tabs::POST_TYPE === $post->post_type && 'trash' !== $post->post_status && ( '' === $title || $post->post_title === $title ) ) {
				return (int) $post->ID;
			}
		}
		if ( '' === $title ) {
			return 0;
		}
		$found = get_posts(
			array(
				'post_type'      => Tapirtabs_Saved_Tabs::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'title'          => $title,
				'posts_per_page' => 1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( ! empty( $found ) ) {
			return (int) $found[0];
		}
		$new_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => Tapirtabs_Saved_Tabs::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_content' => Tapirtabs_Tabs::sanitize_content( $content ),
				)
			)
		);
		return ( $new_id && ! is_wp_error( $new_id ) ) ? (int) $new_id : 0;
	}

	/**
	 * After WooCommerce imports a row, replace the JSON string it stored with
	 * the sanitised tab list.
	 *
	 * @param WC_Product $product Imported product.
	 * @param array      $data    Parsed row.
	 */
	public static function import_product( $product, $data ) {
		if ( ! $product instanceof WC_Product || empty( $data['meta_data'] ) || ! is_array( $data['meta_data'] ) ) {
			return;
		}
		foreach ( $data['meta_data'] as $meta ) {
			if ( ! is_array( $meta ) || ! isset( $meta['key'] ) || Tapirtabs_Tabs::META_KEY !== $meta['key'] ) {
				continue;
			}
			$raw     = isset( $meta['value'] ) ? $meta['value'] : '';
			$entries = self::decode( $raw );
			if ( null === $entries ) {
				// Empty cell (WooCommerce clears the meta, so the tabs are removed) or not a
				// tab list: do not leave the string the importer stored behind.
				delete_post_meta( $product->get_id(), Tapirtabs_Tabs::META_KEY );
				return;
			}
			Tapirtabs_Tabs::save_entries( $product->get_id(), $entries );
			return;
		}
	}
}
