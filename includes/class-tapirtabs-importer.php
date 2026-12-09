<?php
/**
 * Importer from "Custom Product Tabs for WooCommerce" (YIKES).
 *
 * Reads the data that plugin leaves in the database and never modifies or
 * deletes it, so the import can be repeated or undone by removing TapirWP Product Tabs.
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

/**
 * YIKES importer, admin page and WP-CLI command.
 */
class Tapirtabs_Importer {

	const YIKES_META    = 'yikes_woo_products_tabs';
	const YIKES_SAVED   = 'yikes_woo_reusable_products_tabs';
	const YIKES_APPLIED = 'yikes_woo_reusable_products_tabs_applied';
	const SOURCE_META   = '_tapirtabs_yikes_id';
	const FLAG_META     = '_tapirtabs_from_yikes';
	const DONE_OPTION   = 'tapirtabs_yikes_imported';
	const PAGE          = 'tapirtabs-import';
	const BATCH         = 100;
	const HIDE_META     = 'tapirtabs_hide_import_notice';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'hide_duplicate_yikes_tabs' ), 30 );
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
			add_action( 'admin_post_tapirtabs_import_yikes', array( __CLASS__, 'handle_post' ) );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
			add_action( 'admin_post_tapirtabs_hide_notice', array( __CLASS__, 'hide_notice' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		}
	}

	/**
	 * Load the script that moves on to the next batch, only while an import is running.
	 */
	public static function assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of which screen is shown.
		if ( ! isset( $_GET['page'], $_GET['tapirtabs_step'] ) || self::PAGE !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		wp_enqueue_script( 'tapirtabs-import', TAPIRTABS_URL . 'assets/import.js', array(), TAPIRTABS_VERSION, true );
	}

	/**
	 * Decode a value the way YIKES stores it (array, or serialised string in old versions).
	 *
	 * @param mixed $value Stored value.
	 * @return array
	 */
	private static function to_array( $value ) {
		if ( is_string( $value ) && is_serialized( $value ) ) {
			// Only arrays of scalars are expected; refuse objects.
			$value = @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore
		}
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Content of a YIKES saved tab as that plugin shows it. It stores the
	 * request value with its slashes and strips them when reading.
	 *
	 * @param array $tab YIKES saved tab.
	 * @return string
	 */
	private static function saved_content( $tab ) {
		return isset( $tab['tab_content'] ) && is_scalar( $tab['tab_content'] ) ? stripslashes( (string) $tab['tab_content'] ) : '';
	}

	/**
	 * Whether a product tab still has the content of the saved tab it came from.
	 *
	 * @param array  $saved_tab YIKES saved tab.
	 * @param string $content   Content of the product tab.
	 * @return bool
	 */
	private static function same_content( $saved_tab, $content ) {
		$raw  = isset( $saved_tab['tab_content'] ) && is_scalar( $saved_tab['tab_content'] ) ? (string) $saved_tab['tab_content'] : '';
		$norm = static function ( $text ) {
			return trim( str_replace( "\r\n", "\n", $text ) );
		};
		return $norm( $raw ) === $norm( $content ) || $norm( stripslashes( $raw ) ) === $norm( $content );
	}

	/**
	 * IDs of products that hold YIKES tabs.
	 *
	 * @param int $offset Number of products to skip.
	 * @param int $limit  Maximum number of products, 0 for all.
	 * @return int[]
	 */
	public static function get_source_product_ids( $offset = 0, $limit = 0 ) {
		global $wpdb;
		$sql = "SELECT DISTINCT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = 'product' AND pm.meta_value NOT IN ('', 'a:0:{}') ORDER BY pm.post_id ASC";
		if ( $limit > 0 ) {
			$sql .= $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $offset );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared below; the LIMIT clause is prepared above.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, self::YIKES_META ) );
		return array_map( 'absint', $ids );
	}

	/**
	 * Number of products that hold YIKES tabs.
	 *
	 * @return int
	 */
	public static function count_source_products() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = 'product' AND pm.meta_value NOT IN ('', 'a:0:{}')", self::YIKES_META ) );
	}

	/**
	 * Whether there is YIKES data to import.
	 *
	 * @return bool
	 */
	public static function has_source_data() {
		return ! empty( self::to_array( get_option( self::YIKES_SAVED ) ) ) || self::count_source_products() > 0;
	}

	/**
	 * Run the import.
	 *
	 * Large shops are imported in batches: pass an offset and a limit and call
	 * again with the returned `next` offset until `done` is true. Saved tabs
	 * are handled in every batch (cheaply, they are looked up once created).
	 *
	 * @param bool $overwrite Replace TapirWP tabs on products that already have some.
	 * @param int  $offset    Number of source products to skip.
	 * @param int  $limit     Products per batch, 0 for all at once.
	 * @return array Counts: saved_created, saved_existing, products_imported, products_skipped, tabs_imported; plus done and next.
	 */
	public static function import( $overwrite = false, $offset = 0, $limit = 0 ) {
		$result = array(
			'done'              => true,
			'next'              => 0,
			'saved_created'     => 0,
			'saved_existing'    => 0,
			'products_imported' => 0,
			'products_skipped'  => 0,
			'tabs_imported'     => 0,
		);

		// 1. Saved (reusable) tabs become saved tab posts. Idempotent through SOURCE_META.
		$map         = array();
		$yikes_saved = self::to_array( get_option( self::YIKES_SAVED ) );
		foreach ( $yikes_saved as $tab ) {
			if ( ! is_array( $tab ) || empty( $tab['tab_id'] ) || empty( $tab['tab_title'] ) || ! is_scalar( $tab['tab_title'] ) ) {
				continue;
			}
			$yikes_id = absint( $tab['tab_id'] );
			$existing = get_posts(
				array(
					'post_type'      => Tapirtabs_Saved_Tabs::POST_TYPE,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
					'meta_key'       => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => $yikes_id, // phpcs:ignore WordPress.DB.SlowDBQuery
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( $existing ) {
				$map[ $yikes_id ] = (int) $existing[0];
				++$result['saved_existing'];
				continue;
			}
			$post_id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => Tapirtabs_Saved_Tabs::POST_TYPE,
						'post_status'  => 'publish',
						'post_title'   => sanitize_text_field( (string) $tab['tab_title'] ),
						'post_content' => Tapirtabs_Tabs::sanitize_content( self::saved_content( $tab ) ),
					)
				),
				true
			);
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				continue;
			}
			update_post_meta( $post_id, self::SOURCE_META, $yikes_id );
			$map[ $yikes_id ] = (int) $post_id;
			++$result['saved_created'];
		}

		// 2. Product tabs. A tab that YIKES tracked as an unmodified copy of a saved tab becomes a reference.
		$applied     = self::to_array( get_option( self::YIKES_APPLIED ) );
		$product_ids = self::get_source_product_ids( $offset, $limit );
		foreach ( $product_ids as $product_id ) {
			if ( ! $overwrite && ! empty( Tapirtabs_Tabs::get_entries( $product_id ) ) ) {
				++$result['products_skipped'];
				continue;
			}
			$links = array();
			if ( isset( $applied[ $product_id ] ) && is_array( $applied[ $product_id ] ) ) {
				foreach ( $applied[ $product_id ] as $link ) {
					if ( is_array( $link ) && isset( $link['tab_id'], $link['reusable_tab_id'] ) ) {
						$links[ (string) $link['tab_id'] ] = absint( $link['reusable_tab_id'] );
					}
				}
			}
			$entries    = array();
			$source_ids = array();
			foreach ( self::to_array( get_post_meta( $product_id, self::YIKES_META, true ) ) as $tab ) {
				if ( ! is_array( $tab ) || empty( $tab['title'] ) || ! is_scalar( $tab['title'] ) ) {
					continue;
				}
				$tab_id   = isset( $tab['id'] ) && is_scalar( $tab['id'] ) ? (string) $tab['id'] : '';
				$content  = isset( $tab['content'] ) && is_scalar( $tab['content'] ) ? (string) $tab['content'] : '';
				$yikes_id = isset( $links[ $tab_id ] ) ? $links[ $tab_id ] : 0;
				if ( '' !== $tab_id ) {
					$source_ids[] = $tab_id;
				}
				if ( $yikes_id && isset( $map[ $yikes_id ], $yikes_saved[ $yikes_id ] ) && is_array( $yikes_saved[ $yikes_id ] )
					&& isset( $yikes_saved[ $yikes_id ]['tab_title'] ) && (string) $yikes_saved[ $yikes_id ]['tab_title'] === (string) $tab['title']
					&& self::same_content( $yikes_saved[ $yikes_id ], $content ) ) {
					$entries[] = array(
						'type'     => 'saved',
						'saved_id' => $map[ $yikes_id ],
					);
					continue;
				}
				$entries[] = array(
					'type'    => 'custom',
					'id'      => $tab_id,
					'title'   => $tab['title'],
					'content' => $content,
				);
			}
			if ( empty( Tapirtabs_Tabs::sanitize_entries( $entries ) ) ) {
				// Nothing usable (for example, only untitled tabs): leave the product as it is.
				++$result['products_skipped'];
				continue;
			}
			$stored = Tapirtabs_Tabs::save_entries( $product_id, $entries );
			// Remember which source tabs were copied, to hide only those while both plugins are active.
			update_post_meta( $product_id, self::FLAG_META, wp_slash( array_values( array_unique( $source_ids ) ) ) );
			++$result['products_imported'];
			$result['tabs_imported'] += count( $stored );
		}

		if ( $limit > 0 && count( $product_ids ) === $limit ) {
			$result['done'] = false;
			$result['next'] = $offset + $limit;
			return $result;
		}
		update_option( self::DONE_OPTION, time(), false );
		return $result;
	}

	/**
	 * While YIKES is still active, hide its copy of tabs on imported products so nothing shows twice.
	 *
	 * @param array $tabs WooCommerce tabs.
	 * @return array
	 */
	public static function hide_duplicate_yikes_tabs( $tabs ) {
		global $product;
		if ( ! is_array( $tabs ) || ! class_exists( 'YIKES_Custom_Product_Tabs_Display' ) || ! $product instanceof WC_Product ) {
			return $tabs;
		}
		if ( ! get_post_meta( $product->get_id(), self::FLAG_META, true ) ) {
			return $tabs;
		}
		$flag     = get_post_meta( $product->get_id(), self::FLAG_META, true );
		$imported = is_array( $flag ) ? array_map( 'strval', $flag ) : null; // Not an array: flag written before ids were recorded, hide all.
		foreach ( self::to_array( get_post_meta( $product->get_id(), self::YIKES_META, true ) ) as $tab ) {
			if ( ! is_array( $tab ) || ! isset( $tab['id'] ) || ! is_scalar( $tab['id'] ) ) {
				continue;
			}
			$id = (string) $tab['id'];
			if ( null !== $imported && ! in_array( $id, $imported, true ) ) {
				continue; // Added in the other plugin after the import: keep showing it.
			}
			if ( isset( $tabs[ $id ] ) && ! isset( $tabs[ $id ]['tapirtabs_content'] ) ) {
				unset( $tabs[ $id ] );
			}
		}
		return $tabs;
	}

	/**
	 * Register the import screen under Products.
	 */
	public static function menu() {
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'Import product tabs', 'tapir-product-tabs' ),
			__( 'Import tabs', 'tapir-product-tabs' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Suggest the import once, when YIKES data exists and nothing was imported yet.
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) || get_option( self::DONE_OPTION ) || get_user_meta( get_current_user_id(), self::HIDE_META, true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'edit-product', 'edit-' . Tapirtabs_Saved_Tabs::POST_TYPE ), true ) ) {
			return;
		}
		if ( ! self::has_source_data() ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a> | <a href="%s">%s</a></p></div>',
			esc_html__( 'TapirWP Product Tabs found tabs created with Custom Product Tabs for WooCommerce.', 'tapir-product-tabs' ),
			esc_url( admin_url( 'edit.php?post_type=product&page=' . self::PAGE ) ),
			esc_html__( 'Review and import them', 'tapir-product-tabs' ),
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tapirtabs_hide_notice' ), 'tapirtabs_hide_notice' ) ),
			esc_html__( 'Do not show again', 'tapir-product-tabs' )
		);
	}

	/**
	 * Hide the import suggestion for the current user. The import screen stays under Products.
	 */
	public static function hide_notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tapir-product-tabs' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tapirtabs_hide_notice' );
		update_user_meta( get_current_user_id(), self::HIDE_META, 1 );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'edit.php?post_type=product' ) );
		exit;
	}

	/**
	 * Import screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$products = self::count_source_products();
		$saved    = count( self::to_array( get_option( self::YIKES_SAVED ) ) );
		echo '<div class="wrap"><h1>' . esc_html__( 'Import product tabs', 'tapir-product-tabs' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the next request verifies the nonce.
		if ( isset( $_GET['tapirtabs_step'], $_GET['_wpnonce'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$step = absint( $_GET['tapirtabs_step'] );
			$next = add_query_arg(
				array(
					'action'    => 'tapirtabs_import_yikes',
					'offset'    => $step,
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'overwrite' => empty( $_GET['overwrite'] ) ? 0 : 1,
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'_wpnonce'  => sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ),
				),
				admin_url( 'admin-post.php' )
			);
			echo '<p class="tapirtabs-progress" role="status">';
			/* translators: 1: products processed so far, 2: total products. */
			echo esc_html( sprintf( __( 'Importing… %1$d of %2$d products. Keep this page open.', 'tapir-product-tabs' ), min( $step, $products ), $products ) );
			echo '</p><p><a class="button" id="tapirtabs-continue" href="' . esc_url( $next ) . '">' . esc_html__( 'Continue', 'tapir-product-tabs' ) . '</a></p>';
			echo '</div>';
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['tapirtabs_result'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$r = array_map( 'absint', explode( '-', sanitize_text_field( wp_unslash( $_GET['tapirtabs_result'] ) ) ) + array( 0, 0, 0, 0 ) );
			echo '<div class="notice notice-success"><p>';
			/* translators: 1: tabs imported, 2: products updated, 3: saved tabs created, 4: products skipped. */
			echo esc_html( sprintf( __( 'Import finished: %1$d tabs on %2$d products, %3$d saved tabs created, %4$d products skipped (they already had TapirWP tabs or had no tabs with a title).', 'tapir-product-tabs' ), $r[0], $r[1], $r[2], $r[3] ) );
			echo '</p></div>';
			if ( class_exists( 'YIKES_Custom_Product_Tabs_Display' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Check a few products, then deactivate Custom Product Tabs for WooCommerce. Until then TapirWP Product Tabs hides its copies so no tab shows twice.', 'tapir-product-tabs' ) . '</p></div>';
			}
		}
		echo '<h2>' . esc_html__( 'Custom Product Tabs for WooCommerce (YIKES)', 'tapir-product-tabs' ) . '</h2>';
		if ( ! $products && ! $saved ) {
			echo '<p>' . esc_html__( 'No tabs from that plugin were found on this site.', 'tapir-product-tabs' ) . '</p></div>';
			return;
		}
		echo '<p>';
		/* translators: 1: number of products, 2: number of saved tabs. */
		echo esc_html( sprintf( __( 'Found tabs on %1$d products and %2$d saved tabs.', 'tapir-product-tabs' ), $products, $saved ) );
		echo '</p><p>' . esc_html__( 'The import copies them into TapirWP Product Tabs. The original data is left untouched, so you can go back at any time.', 'tapir-product-tabs' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'tapirtabs_import_yikes' );
		echo '<input type="hidden" name="action" value="tapirtabs_import_yikes" />';
		echo '<p><label><input type="checkbox" name="overwrite" value="1" /> ' . esc_html__( 'Replace TapirWP tabs on products that already have some', 'tapir-product-tabs' ) . '</label></p>';
		submit_button( __( 'Import tabs', 'tapir-product-tabs' ) );
		echo '</form></div>';
	}

	/**
	 * Handle the import form.
	 */
	public static function handle_post() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tapir-product-tabs' ), 403 );
		}
		check_admin_referer( 'tapirtabs_import_yikes' );
		$overwrite = ! empty( $_REQUEST['overwrite'] );
		$offset    = isset( $_REQUEST['offset'] ) ? absint( $_REQUEST['offset'] ) : 0;
		$key       = 'tapirtabs_import_' . get_current_user_id();
		$totals    = $offset ? get_transient( $key ) : false;
		$r         = self::import( $overwrite, $offset, self::BATCH );
		if ( is_array( $totals ) ) {
			foreach ( array( 'tabs_imported', 'products_imported', 'products_skipped' ) as $field ) {
				$r[ $field ] += isset( $totals[ $field ] ) ? (int) $totals[ $field ] : 0;
			}
			// Saved tabs are created in the first batch only; later batches just find them.
			$r['saved_created'] = isset( $totals['saved_created'] ) ? (int) $totals['saved_created'] : 0;
		}
		if ( ! $r['done'] ) {
			set_transient( $key, $r, HOUR_IN_SECONDS );
			wp_safe_redirect(
				add_query_arg(
					array(
						'post_type'      => 'product',
						'page'           => self::PAGE,
						'tapirtabs_step' => $r['next'],
						'overwrite'      => $overwrite ? 1 : 0,
						'_wpnonce'       => wp_create_nonce( 'tapirtabs_import_yikes' ),
					),
					admin_url( 'edit.php' )
				)
			);
			exit;
		}
		delete_transient( $key );
		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'        => 'product',
					'page'             => self::PAGE,
					'tapirtabs_result' => implode( '-', array( $r['tabs_imported'], $r['products_imported'], $r['saved_created'], $r['products_skipped'] ) ),
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Import tabs from Custom Product Tabs for WooCommerce (YIKES).
	 *
	 * ## OPTIONS
	 *
	 * [--overwrite]
	 * : Replace TapirWP tabs on products that already have some.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 */
	public static function cli_import( $args, $assoc_args ) {
		$r      = array_fill_keys( array( 'tabs_imported', 'products_imported', 'saved_created', 'saved_existing', 'products_skipped' ), 0 );
		$offset = 0;
		do {
			$batch = self::import( ! empty( $assoc_args['overwrite'] ), $offset, self::BATCH );
			foreach ( array( 'tabs_imported', 'products_imported', 'products_skipped' ) as $field ) {
				$r[ $field ] += $batch[ $field ];
			}
			if ( 0 === $offset ) {
				$r['saved_created']  = $batch['saved_created'];
				$r['saved_existing'] = $batch['saved_existing'];
			}
			$offset = $batch['next'];
		} while ( ! $batch['done'] );
		WP_CLI::success( sprintf( '%d tabs on %d products; %d saved tabs created (%d already there); %d products skipped.', $r['tabs_imported'], $r['products_imported'], $r['saved_created'], $r['saved_existing'], $r['products_skipped'] ) );
	}
}
