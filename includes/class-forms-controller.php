<?php
/**
 * REST access to the forms.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Like posts, but only for people who can edit forms: by default anyone could read a published
 * form through the REST API, with the addresses it writes to.
 */
class Forms_Controller extends \WP_REST_Posts_Controller {

	/**
	 * Checks access to the list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function get_items_permissions_check( $request ) {
		return current_user_can( 'edit_pages' ) ? parent::get_items_permissions_check( $request ) : $this->refuse();
	}

	/**
	 * Checks access to one form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function get_item_permissions_check( $request ) {
		return current_user_can( 'edit_pages' ) ? parent::get_item_permissions_check( $request ) : $this->refuse();
	}

	/**
	 * Refusal.
	 *
	 * @return \WP_Error
	 */
	private function refuse() {
		return new \WP_Error( 'rest_forbidden', __( 'You are not allowed to do this.', 'openplug-forms' ), array( 'status' => rest_authorization_required_code() ) );
	}
}
