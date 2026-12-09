<?php
/**
 * Admin: the "Custom tabs" panel in the product editor.
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product editor panel.
 */
class Tapirtabs_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Register the panel tab.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public static function data_tab( $tabs ) {
		$tabs['tapirtabs'] = array(
			'label'    => __( 'Custom tabs', 'tapir-product-tabs' ),
			'target'   => 'tapirtabs_product_data',
			'class'    => array(),
			'priority' => 75,
		);
		return $tabs;
	}

	/**
	 * Scripts and styles, only on the product editor.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_editor();
		wp_enqueue_style( 'tapirtabs-admin', TAPIRTABS_URL . 'assets/admin.css', array(), TAPIRTABS_VERSION );
		wp_enqueue_script( 'tapirtabs-admin', TAPIRTABS_URL . 'assets/admin.js', array( 'jquery' ), TAPIRTABS_VERSION, true );
		wp_localize_script(
			'tapirtabs-admin',
			'tapirtabsAdmin',
			array(
				'confirmRemove' => __( 'Remove this tab?', 'tapir-product-tabs' ),
				'untitled'      => __( 'New tab', 'tapir-product-tabs' ),
			)
		);
	}

	/**
	 * Markup of one row.
	 *
	 * @param string $index Row index (or a placeholder for the JS template).
	 * @param array  $entry Entry data.
	 */
	private static function row( $index, $entry ) {
		$name = 'tapirtabs_tabs[' . $index . ']';
		if ( 'saved' === $entry['type'] ) {
			$post  = get_post( $entry['saved_id'] );
			$title = $post ? $post->post_title : __( 'This saved tab no longer exists', 'tapir-product-tabs' );
			$edit  = $post ? get_edit_post_link( $post->ID ) : '';
			echo '<div class="tapirtabs-row tapirtabs-row--saved">';
			echo '<input type="hidden" name="' . esc_attr( $name ) . '[type]" value="saved" />';
			echo '<input type="hidden" class="tapirtabs-saved-id" name="' . esc_attr( $name ) . '[saved_id]" value="' . esc_attr( $entry['saved_id'] ) . '" />';
			echo '<div class="tapirtabs-row__head"><strong class="tapirtabs-row__title">' . esc_html( $title ) . '</strong> <span class="tapirtabs-badge">' . esc_html__( 'Saved tab', 'tapir-product-tabs' ) . '</span>';
			if ( $post && 'publish' !== $post->post_status ) {
				echo ' <span class="tapirtabs-badge tapirtabs-badge--warn">' . esc_html__( 'Not published: hidden in the shop', 'tapir-product-tabs' ) . '</span>';
			}
			self::row_actions();
			echo '</div><p class="tapirtabs-row__note">';
			if ( $edit ) {
				echo '<a class="tapirtabs-edit-saved" href="' . esc_url( $edit ) . '" target="_blank" rel="noopener">' . esc_html__( 'Edit saved tab', 'tapir-product-tabs' ) . '</a> — ';
			}
			echo esc_html__( 'Changes apply to every product that uses it.', 'tapir-product-tabs' ) . '</p></div>';
			return;
		}
		$editor_id = 'tapirtabs_content_' . $index;
		echo '<div class="tapirtabs-row tapirtabs-row--custom">';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[type]" value="custom" />';
		echo '<input type="hidden" name="' . esc_attr( $name ) . '[id]" value="' . esc_attr( $entry['id'] ) . '" />';
		echo '<div class="tapirtabs-row__head"><label class="screen-reader-text" for="tapirtabs_title_' . esc_attr( $index ) . '">' . esc_html__( 'Tab title', 'tapir-product-tabs' ) . '</label>';
		echo '<input type="text" class="tapirtabs-title" id="tapirtabs_title_' . esc_attr( $index ) . '" name="' . esc_attr( $name ) . '[title]" value="' . esc_attr( $entry['title'] ) . '" placeholder="' . esc_attr__( 'Tab title', 'tapir-product-tabs' ) . '" />';
		self::row_actions();
		echo '</div><label class="screen-reader-text" for="' . esc_attr( $editor_id ) . '">' . esc_html__( 'Tab content', 'tapir-product-tabs' ) . '</label>';
		echo '<textarea class="tapirtabs-content" id="' . esc_attr( $editor_id ) . '" name="' . esc_attr( $name ) . '[content]" rows="8">' . esc_textarea( $entry['content'] ) . '</textarea></div>';
	}

	/**
	 * Move and remove buttons.
	 */
	private static function row_actions() {
		echo '<span class="tapirtabs-row__actions">';
		echo '<button type="button" class="button-link tapirtabs-up" aria-label="' . esc_attr__( 'Move up', 'tapir-product-tabs' ) . '"><span class="dashicons dashicons-arrow-up-alt2"></span></button>';
		echo '<button type="button" class="button-link tapirtabs-down" aria-label="' . esc_attr__( 'Move down', 'tapir-product-tabs' ) . '"><span class="dashicons dashicons-arrow-down-alt2"></span></button>';
		echo '<button type="button" class="button-link tapirtabs-remove">' . esc_html__( 'Remove', 'tapir-product-tabs' ) . '</button></span>';
	}

	/**
	 * Render the panel.
	 */
	public static function panel() {
		global $post;
		$entries = $post ? Tapirtabs_Tabs::get_entries( $post->ID ) : array();
		$saved   = Tapirtabs_Saved_Tabs::get_all();
		echo '<div id="tapirtabs_product_data" class="panel woocommerce_options_panel hidden"><div class="tapirtabs-panel">';
		echo '<input type="hidden" name="tapirtabs_present" value="1" />';
		wp_nonce_field( 'tapirtabs_save', 'tapirtabs_nonce', false );
		echo '<p class="tapirtabs-intro">' . esc_html__( 'These tabs show on the product page after the default WooCommerce tabs, in this order.', 'tapir-product-tabs' ) . '</p>';
		echo '<div class="tapirtabs-rows">';
		foreach ( $entries as $i => $entry ) {
			self::row( (string) $i, $entry );
		}
		echo '</div><p class="tapirtabs-empty"' . ( $entries ? ' hidden' : '' ) . '>' . esc_html__( 'This product has no custom tabs yet.', 'tapir-product-tabs' ) . '</p>';
		echo '<div class="tapirtabs-toolbar"><button type="button" class="button tapirtabs-add">' . esc_html__( 'Add tab', 'tapir-product-tabs' ) . '</button>';
		if ( $saved ) {
			echo '<label class="screen-reader-text" for="tapirtabs_saved_picker">' . esc_html__( 'Saved tab', 'tapir-product-tabs' ) . '</label><select id="tapirtabs_saved_picker"><option value="">' . esc_html__( 'Choose a saved tab…', 'tapir-product-tabs' ) . '</option>';
			foreach ( $saved as $tab ) {
				echo '<option value="' . esc_attr( $tab->ID ) . '" data-edit="' . esc_url( (string) get_edit_post_link( $tab->ID ) ) . '">' . esc_html( $tab->post_title ) . '</option>';
			}
			echo '</select><button type="button" class="button tapirtabs-add-saved">' . esc_html__( 'Add saved tab', 'tapir-product-tabs' ) . '</button>';
		}
		echo '<a class="tapirtabs-manage" href="' . esc_url( admin_url( 'edit.php?post_type=' . Tapirtabs_Saved_Tabs::POST_TYPE ) ) . '">' . esc_html__( 'Manage saved tabs', 'tapir-product-tabs' ) . '</a></div>';
		echo '<script type="text/html" id="tmpl-tapirtabs-custom">';
		self::row(
			'__i__',
			array(
				'type'    => 'custom',
				'id'      => '',
				'title'   => '',
				'content' => '',
			)
		);
		echo '</script><script type="text/html" id="tmpl-tapirtabs-saved">';
		echo '<div class="tapirtabs-row tapirtabs-row--saved"><input type="hidden" name="tapirtabs_tabs[__i__][type]" value="saved" /><input type="hidden" class="tapirtabs-saved-id" name="tapirtabs_tabs[__i__][saved_id]" value="" />';
		echo '<div class="tapirtabs-row__head"><strong class="tapirtabs-row__title"></strong> <span class="tapirtabs-badge">' . esc_html__( 'Saved tab', 'tapir-product-tabs' ) . '</span>';
		self::row_actions();
		echo '</div><p class="tapirtabs-row__note"><a class="tapirtabs-edit-saved" href="#" target="_blank" rel="noopener">' . esc_html__( 'Edit saved tab', 'tapir-product-tabs' ) . '</a> — ' . esc_html__( 'Changes apply to every product that uses it.', 'tapir-product-tabs' ) . '</p></div>';
		echo '</script></div></div>';
	}

	/**
	 * Save the panel.
	 *
	 * @param int $post_id Product ID.
	 */
	public static function save( $post_id ) {
		if ( empty( $_POST['tapirtabs_present'] ) || ! isset( $_POST['tapirtabs_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tapirtabs_nonce'] ) ), 'tapirtabs_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// Sanitised field by field in Tapirtabs_Tabs::sanitize_entries().
		$raw = isset( $_POST['tapirtabs_tabs'] ) && is_array( $_POST['tapirtabs_tabs'] ) ? wp_unslash( $_POST['tapirtabs_tabs'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		Tapirtabs_Tabs::save_entries( $post_id, $raw );
	}
}
