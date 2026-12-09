<?php
/**
 * Data model: reading, sanitising and resolving the tabs of a product.
 *
 * A product stores an ordered list in the `_tapirtabs_tabs` meta. Each entry is
 * either a custom tab (`type` => `custom`, with its own title and content) or a
 * reference to a saved tab (`type` => `saved`, `saved_id` => post ID), so that
 * editing a saved tab updates every product that uses it.
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tab storage helpers.
 */
class Tapirtabs_Tabs {

	const META_KEY = '_tapirtabs_tabs';

	/**
	 * Raw, sanitised list of tab entries stored on a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array[]
	 */
	public static function get_entries( $product_id ) {
		$entries = get_post_meta( $product_id, self::META_KEY, true );
		$valid   = array();
		if ( ! is_array( $entries ) ) {
			return $valid;
		}
		// The meta can be edited by other code: keep only well-formed entries.
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['type'] ) ) {
				continue;
			}
			if ( 'saved' === $entry['type'] && isset( $entry['saved_id'] ) && is_numeric( $entry['saved_id'] ) ) {
				$valid[] = array(
					'type'     => 'saved',
					'saved_id' => (int) $entry['saved_id'],
				);
			} elseif ( 'custom' === $entry['type'] && isset( $entry['title'] ) && is_scalar( $entry['title'] ) ) {
				$valid[] = array(
					'type'    => 'custom',
					'id'      => self::safe_id( isset( $entry['id'] ) && is_scalar( $entry['id'] ) ? (string) $entry['id'] : '', (string) $entry['title'] ),
					'title'   => (string) $entry['title'],
					'content' => isset( $entry['content'] ) && is_scalar( $entry['content'] ) ? (string) $entry['content'] : '',
				);
			}
		}
		return $valid;
	}

	/**
	 * Build a tab id that is safe in a URL fragment and in a CSS selector:
	 * WooCommerce's script uses `#tab-<id>` as a jQuery selector, which fails
	 * on the percent-encoded slugs sanitize_title() gives non-Latin titles.
	 *
	 * @param string $id    Proposed id (may be empty).
	 * @param string $title Tab title, used when the id is empty or unusable.
	 * @return string
	 */
	public static function safe_id( $id, $title ) {
		foreach ( array( $id, $title ) as $source ) {
			$slug = preg_replace( '/%[0-9a-f]{2}/i', '', sanitize_title( (string) $source ) );
			$slug = trim( (string) preg_replace( '/[^a-z0-9_-]+/', '', strtolower( (string) $slug ) ), '-_' );
			if ( '' !== $slug ) {
				return $slug;
			}
		}
		return 'tab-' . substr( md5( (string) $title ), 0, 8 );
	}

	/**
	 * Sanitise tab HTML. Users who may post unfiltered HTML (administrators
	 * and editors on a single site) keep iframes and forms, as in the post
	 * editor; everyone else, and code running without a user, gets wp_kses_post().
	 *
	 * @param string $content Raw content.
	 * @return string
	 */
	public static function sanitize_content( $content ) {
		$content = (string) $content;
		return current_user_can( 'unfiltered_html' ) ? $content : wp_kses_post( $content );
	}

	/**
	 * Sanitise and store the list of tab entries of a product.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $entries    Unsanitised entries.
	 * @return array[] The stored entries.
	 */
	public static function save_entries( $product_id, $entries ) {
		$clean = self::sanitize_entries( $entries );
		if ( empty( $clean ) ) {
			delete_post_meta( $product_id, self::META_KEY );
		} else {
			// wp_slash: update_post_meta() unslashes, which would corrupt backslashes in content.
			update_post_meta( $product_id, self::META_KEY, wp_slash( $clean ) );
		}
		return $clean;
	}

	/**
	 * Sanitise a list of entries. Entries without a title (custom) or pointing
	 * to a missing saved tab are dropped.
	 *
	 * @param mixed $entries Unsanitised entries.
	 * @return array[]
	 */
	public static function sanitize_entries( $entries ) {
		$clean      = array();
		$used       = array();
		$used_saved = array();
		if ( ! is_array( $entries ) ) {
			return $clean;
		}
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$type = isset( $entry['type'] ) && 'saved' === $entry['type'] ? 'saved' : 'custom';
			if ( 'saved' === $type ) {
				$saved_id = isset( $entry['saved_id'] ) ? absint( $entry['saved_id'] ) : 0;
				if ( ! $saved_id || Tapirtabs_Saved_Tabs::POST_TYPE !== get_post_type( $saved_id ) || isset( $used_saved[ $saved_id ] ) ) {
					continue;
				}
				$used_saved[ $saved_id ] = true;
				$clean[]                 = array(
					'type'     => 'saved',
					'saved_id' => $saved_id,
				);
				continue;
			}
			$title = isset( $entry['title'] ) && is_scalar( $entry['title'] ) ? sanitize_text_field( (string) $entry['title'] ) : '';
			if ( '' === $title ) {
				continue;
			}
			$content = isset( $entry['content'] ) && is_scalar( $entry['content'] ) ? self::sanitize_content( $entry['content'] ) : '';
			$id      = self::safe_id( isset( $entry['id'] ) && is_scalar( $entry['id'] ) ? (string) $entry['id'] : '', $title );
			$base    = $id;
			$n       = 2;
			while ( isset( $used[ $id ] ) ) {
				$id = $base . '-' . $n;
				++$n;
			}
			$used[ $id ] = true;
			$clean[]     = array(
				'type'    => 'custom',
				'id'      => $id,
				'title'   => $title,
				'content' => $content,
			);
		}
		return $clean;
	}

	/**
	 * Tabs of a product ready for display: saved references are resolved and
	 * unpublished or deleted saved tabs are skipped.
	 *
	 * @param int $product_id Product ID.
	 * @return array[] Each item: key, title, content.
	 */
	public static function get_resolved( $product_id ) {
		$tabs = array();
		$seen = array();
		foreach ( self::get_entries( $product_id ) as $entry ) {
			if ( 'saved' === $entry['type'] ) {
				$post = get_post( $entry['saved_id'] );
				if ( ! $post || Tapirtabs_Saved_Tabs::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || '' === $post->post_title ) {
					continue;
				}
				$tabs[] = array(
					'key'     => 'tapirtabs-saved-' . $post->ID,
					'title'   => $post->post_title,
					'content' => $post->post_content,
				);
				continue;
			}
			$base = $entry['id'];
			$n    = 2;
			while ( isset( $seen[ $entry['id'] ] ) ) {
				$entry['id'] = $base . '-' . $n;
				++$n;
			}
			$seen[ $entry['id'] ] = true;
			$tabs[]               = array(
				'key'     => 'tapirtabs-' . $entry['id'],
				'title'   => $entry['title'],
				'content' => $entry['content'],
			);
		}
		/**
		 * Filters the resolved custom tabs of a product before they are added to WooCommerce.
		 *
		 * @param array[] $tabs       Resolved tabs (key, title, content).
		 * @param int     $product_id Product ID.
		 */
		return apply_filters( 'tapirtabs_product_tabs', $tabs, $product_id );
	}

	/**
	 * Format tab content for display without running `the_content`, which page
	 * builders and other plugins hook in ways that break inside a tab.
	 *
	 * @param string $content Raw content.
	 * @return string
	 */
	public static function format_content( $content ) {
		global $wp_embed;
		$content = (string) $content;
		// Same order as core's the_content: embeds first, so URLs reach oEmbed untouched.
		if ( $wp_embed instanceof WP_Embed ) {
			$content = $wp_embed->run_shortcode( $content );
			$content = $wp_embed->autoembed( $content );
		}
		if ( function_exists( 'do_blocks' ) && has_blocks( $content ) ) {
			$content = wptexturize( do_blocks( $content ) );
		} else {
			$content = wpautop( wptexturize( $content ) );
		}
		$content = shortcode_unautop( $content );
		$content = do_shortcode( $content );
		$content = wp_filter_content_tags( $content );
		$content = convert_smilies( $content );
		/**
		 * Filters the formatted HTML of a custom tab.
		 *
		 * @param string $content Formatted content.
		 */
		return apply_filters( 'tapirtabs_tab_content', $content );
	}
}
