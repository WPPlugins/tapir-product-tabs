<?php
/**
 * Front end: adds the tabs to the product page.
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product page output.
 */
class Tapirtabs_Frontend {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'add_tabs' ), 20 );
	}

	/**
	 * Add the product's custom tabs after the default ones, keeping reviews last.
	 *
	 * @param array $tabs WooCommerce tabs.
	 * @return array
	 */
	public static function add_tabs( $tabs ) {
		global $product;
		if ( ! is_array( $tabs ) ) {
			$tabs = array();
		}
		if ( ! $product instanceof WC_Product ) {
			return $tabs;
		}
		$custom = Tapirtabs_Tabs::get_resolved( $product->get_id() );
		if ( empty( $custom ) ) {
			return $tabs;
		}
		$priority = 25;
		foreach ( $custom as $tab ) {
			$tabs[ $tab['key'] ] = array(
				'title'             => $tab['title'],
				'priority'          => $priority++,
				'callback'          => array( __CLASS__, 'render' ),
				'tapirtabs_content' => $tab['content'],
			);
		}
		if ( isset( $tabs['reviews'] ) && $tabs['reviews']['priority'] < $priority ) {
			$tabs['reviews']['priority'] = $priority;
		}
		return $tabs;
	}

	/**
	 * Render a tab panel.
	 *
	 * @param string $key Tab key.
	 * @param array  $tab Tab data.
	 */
	public static function render( $key, $tab ) {
		$content = isset( $tab['tapirtabs_content'] ) ? $tab['tapirtabs_content'] : '';
		/**
		 * Filters whether to print the tab title as a heading inside the panel.
		 *
		 * @param bool   $show Whether to show the heading.
		 * @param string $key  Tab key.
		 */
		if ( apply_filters( 'tapirtabs_show_tab_heading', true, $key ) ) {
			echo '<h2 class="tapirtabs-tab-title">' . esc_html( $tab['title'] ) . '</h2>';
		}
		// Content was sanitised with wp_kses_post() on save; formatting adds trusted shortcode/block output.
		echo Tapirtabs_Tabs::format_content( $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
