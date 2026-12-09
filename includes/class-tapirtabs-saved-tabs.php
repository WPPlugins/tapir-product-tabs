<?php
/**
 * Saved tabs: reusable tabs stored as a private post type.
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the saved tab post type.
 */
class Tapirtabs_Saved_Tabs {

	const POST_TYPE = 'tapirtabs_tab';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
	}

	/**
	 * Register the post type. Not public: saved tabs only render inside products.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'                => array(
					'name'               => __( 'Saved tabs', 'tapir-product-tabs' ),
					'singular_name'      => __( 'Saved tab', 'tapir-product-tabs' ),
					'add_new'            => __( 'Add saved tab', 'tapir-product-tabs' ),
					'add_new_item'       => __( 'Add saved tab', 'tapir-product-tabs' ),
					'edit_item'          => __( 'Edit saved tab', 'tapir-product-tabs' ),
					'search_items'       => __( 'Search saved tabs', 'tapir-product-tabs' ),
					'not_found'          => __( 'No saved tabs yet.', 'tapir-product-tabs' ),
					'not_found_in_trash' => __( 'No saved tabs in the bin.', 'tapir-product-tabs' ),
					'menu_name'          => __( 'Product tabs', 'tapir-product-tabs' ),
					'all_items'          => __( 'Product tabs', 'tapir-product-tabs' ),
				),
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => 'edit.php?post_type=product',
				'show_in_rest'          => true,
				'rest_controller_class' => 'Tapirtabs_Saved_Tabs_REST_Controller',
				'exclude_from_search'   => true,
				'publicly_queryable'    => false,
				'has_archive'           => false,
				'rewrite'               => false,
				'supports'              => array( 'title', 'editor', 'revisions' ),
				'capability_type'       => 'product',
				'map_meta_cap'          => true,
			)
		);
	}

	/**
	 * Published saved tabs, for pickers.
	 *
	 * @return WP_Post[]
	 */
	public static function get_all() {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- picker list, IDs and titles only in practice.
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * Add a "Used in" column to the list table.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$date = isset( $columns['date'] ) ? $columns['date'] : null;
		unset( $columns['date'] );
		$columns['tapirtabs_used'] = __( 'Used in', 'tapir-product-tabs' );
		if ( null !== $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	/**
	 * Render the "Used in" column.
	 *
	 * @param string $column  Column name.
	 * @param int    $post_id Saved tab ID.
	 */
	public static function column_content( $column, $post_id ) {
		if ( 'tapirtabs_used' !== $column ) {
			return;
		}
		$count = self::count_products_using( $post_id );
		/* translators: %s: number of products. */
		echo esc_html( sprintf( _n( '%s product', '%s products', $count, 'tapir-product-tabs' ), number_format_i18n( $count ) ) );
	}

	/**
	 * Number of products that reference a saved tab.
	 *
	 * @param int $saved_id Saved tab ID.
	 * @return int
	 */
	public static function count_products_using( $saved_id ) {
		global $wpdb;
		// The serialised entry contains `s:8:"saved_id";i:<ID>;`.
		$needle = '%' . $wpdb->esc_like( 's:8:"saved_id";i:' . absint( $saved_id ) . ';' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s", Tapirtabs_Tabs::META_KEY, $needle ) );
	}
}
