<?php
/**
 * REST access to saved tabs.
 *
 * @package TapirWP Product Tabs
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for saved tabs. The post type is in REST only so the
 * block editor can edit it: reading is limited to users who can edit products.
 */
class Tapirtabs_Saved_Tabs_REST_Controller extends WP_REST_Posts_Controller {

	/**
	 * Whether the current user may read saved tabs.
	 *
	 * @return true|WP_Error
	 */
	private function can_read() {
		if ( current_user_can( 'edit_products' ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to view saved tabs.', 'tapir-product-tabs' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Permission check for the collection.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		$can = $this->can_read();
		return true === $can ? parent::get_items_permissions_check( $request ) : $can;
	}

	/**
	 * Permission check for one saved tab.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		$can = $this->can_read();
		return true === $can ? parent::get_item_permissions_check( $request ) : $can;
	}
}
