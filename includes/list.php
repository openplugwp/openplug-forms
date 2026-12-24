<?php
/**
 * The lists of forms and messages, drawn by WordPress. Loaded only on our page.
 *
 * @package OpenPlug\Forms
 */

namespace OpenPlug\Forms;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Searchable list of posts, with pages and actions on many rows.
 */
final class Listing extends \WP_List_Table {

	/**
	 * What the list shows: url, columns, search, bulk and empty, with two functions. "read" gets search, limit and
	 * offset, and returns the posts and how many there are in all. "cell" gets a post and the name of a column.
	 *
	 * @var array
	 */
	private $config;

	/**
	 * Constructor.
	 *
	 * @param array $config See $config.
	 */
	public function __construct( array $config ) {
		$this->config = $config;
		parent::__construct( array( 'singular' => 'item', 'plural' => 'items', 'ajax' => false ) );
		$this->_column_headers = array( $this->get_columns(), array(), array(), key( $config['columns'] ) );
	}

	/**
	 * Rows and action that were asked for, once they are verified.
	 *
	 * @param string $capability Capability needed.
	 * @return array|null Action and IDs.
	 */
	public static function asked( $capability ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below, before use.
		$what = '';
		foreach ( array( 'action', 'action2' ) as $name ) {
			if ( '' === $what && isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) && '-1' !== $_GET[ $name ] ) {
				$what = sanitize_key( $_GET[ $name ] );
			}
		}
		if ( '' === $what || empty( $_GET['item'] ) ) {
			return null;
		}
		check_admin_referer( 'bulk-items' );
		return current_user_can( $capability ) ? array( $what, array_values( array_filter( array_map( 'absint', (array) $_GET['item'] ) ) ) ) : null;
		// phpcs:enable
	}

	/**
	 * Address that does something to one row.
	 *
	 * @param string $url  Address of the list.
	 * @param string $what Action.
	 * @param int    $id   Post ID.
	 * @return string
	 */
	public static function action( $url, $what, $id ) {
		return wp_nonce_url( add_query_arg( array( 'action' => $what, 'item' => $id ), $url ), 'bulk-items' );
	}

	/**
	 * Column titles.
	 *
	 * @return array
	 */
	public function get_columns() {
		return ( $this->config['bulk'] ? array( 'cb' => '<input type="checkbox">' ) : array() ) + $this->config['columns'];
	}

	/**
	 * Actions on many rows.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return $this->config['bulk'];
	}

	/**
	 * Reads the posts of this page of the list.
	 */
	public function prepare_items() {
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a list.

		list( $this->items, $total ) = call_user_func( $this->config['read'], array( 'search' => $search, 'limit' => 20, 'offset' => ( $this->get_pagenum() - 1 ) * 20 ) );
		$this->set_pagination_args( array( 'total_items' => $total, 'per_page' => 20 ) );
	}

	/**
	 * Checkbox of a row.
	 *
	 * @param \WP_Post $item Post.
	 * @return string
	 */
	protected function column_cb( $item ) {
		/* translators: %s: name of a form, or of who wrote a message. */
		return '<label class="screen-reader-text" for="item-' . (int) $item->ID . '">' . esc_html( sprintf( __( 'Select %s', 'openplug-forms' ), $item->post_title ) ) . '</label><input type="checkbox" id="item-' . (int) $item->ID . '" name="item[]" value="' . (int) $item->ID . '">';
	}

	/**
	 * A cell: escaped HTML, with the actions of the row for the first column.
	 *
	 * @param \WP_Post $item   Post.
	 * @param string   $column Column name.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		$cell = call_user_func( $this->config['cell'], $item, $column );
		return is_array( $cell ) ? $cell[0] . $this->row_actions( $cell[1] ) : $cell;
	}

	/**
	 * The first column already has its actions.
	 *
	 * @param \WP_Post $item    Post.
	 * @param string   $column  Column name.
	 * @param string   $primary First column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column, $primary ) {
		return $column === $primary ? '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'openplug-forms' ) . '</span></button>' : '';
	}

	/**
	 * Text of an empty list.
	 */
	public function no_items() {
		echo esc_html( $this->config['empty'] );
	}

	/**
	 * What to do with the rows chosen, and the pages of the list: both below it, and only when they are of use.
	 *
	 * @param string $which top or bottom.
	 */
	protected function display_tablenav( $which ) {
		if ( 'top' === $which ) {
			wp_nonce_field( 'bulk-' . $this->_args['plural'] );
			return;
		}
		if ( $this->has_items() && $this->get_bulk_actions() ) {
			echo '<div class="openplug-save is-needed openplug-chosen-rows"><div class="bulkactions">';
			$this->bulk_actions();
			echo '</div></div>';
		}
		if ( $this->get_pagination_arg( 'total_pages' ) > 1 ) {
			echo '<div class="tablenav bottom">';
			$this->pagination( 'bottom' );
			echo '</div>';
		}
	}

	/**
	 * Prints what to show and the search on one line, then the list, in one form.
	 */
	public function show() {
		$this->prepare_items();
		$query = array();
		wp_parse_str( (string) wp_parse_url( $this->config['url'], PHP_URL_QUERY ), $query );
		echo '<form method="get" class="openplug-list" action="' . esc_url( strtok( $this->config['url'], '?' ) ) . '">';
		foreach ( $query as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
		echo '<div class="openplug-filters">' . $this->config['views']; // phpcs:ignore WordPress.Security.EscapeOutput -- Written and escaped by the plugin.
		if ( $this->config['search'] ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only what is shown.
			foreach ( array( 'orderby', 'order' ) as $name ) {
				if ( ! empty( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ) {
					printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( sanitize_key( $_REQUEST[ $name ] ) ) );
				}
			}
			// phpcs:enable
			printf( '<p class="openplug-search"><label class="screen-reader-text" for="openplug-search-input">%1$s</label><input type="search" id="openplug-search-input" name="s" value="%2$s" placeholder="%1$s"><button type="submit" class="button hide-if-js" id="search-submit">%1$s</button></p>', esc_html__( 'Search', 'openplug-forms' ), esc_attr( isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only what is shown.
		}
		echo '</div>';
		$this->display();
		echo '</form>';
	}
}
