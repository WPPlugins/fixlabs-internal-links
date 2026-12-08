<?php
/**
 * Link report table.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * All posts with their links in and out.
 */
class FXIL_List_Table extends WP_List_Table {

	/**
	 * Status filter.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * Constructor.
	 *
	 * @param string $status all|orphan|weak|good.
	 */
	public function __construct( $status = 'all' ) {
		parent::__construct(
			array(
				'singular' => 'fxil_post',
				'plural'   => 'fxil_posts',
				'ajax'     => false,
			)
		);
		$this->status = $status;
	}

	/**
	 * Status of a post from its links in.
	 *
	 * @param int $in Links in.
	 * @return string
	 */
	public static function status_of( $in ) {
		if ( 0 === $in ) {
			return 'orphan';
		}
		return $in < FXIL_Settings::good_min() ? 'weak' : 'good';
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return apply_filters(
			'fxil_list_columns',
			array(
				'title'  => __( 'Post', 'fixlabs-internal-links' ),
				'in'     => __( 'Links in', 'fixlabs-internal-links' ),
				'out'    => __( 'Links out', 'fixlabs-internal-links' ),
				'status' => __( 'Status', 'fixlabs-internal-links' ),
				'action' => '',
			)
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'title' => array( 'title', false ),
			'in'    => array( 'in', false ),
			'out'   => array( 'out', false ),
		);
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		$data   = FXIL_Index::data();
		$counts = FXIL_Index::counts_in();
		$search  = '';
		$orderby = 'in';
		$order   = 'asc';
		$nonce   = isset( $_GET['_fxil'] ) ? sanitize_text_field( wp_unslash( $_GET['_fxil'] ) ) : '';
		if ( $nonce && wp_verify_nonce( $nonce, FXIL_Admin::NAV ) ) {
			$search  = isset( $_GET['s'] ) ? FXIL_Text::lower( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
			$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'in';
			$order   = isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'desc' : 'asc';
		}

		$rows = array();
		foreach ( $data as $id => $row ) {
			$in     = isset( $counts[ $id ] ) ? $counts[ $id ] : 0;
			$status = self::status_of( $in );
			if ( 'all' !== $this->status && $status !== $this->status ) {
				continue;
			}
			if ( '' !== $search && false === strpos( FXIL_Text::lower( $row['title'] ), $search ) ) {
				continue;
			}
			$rows[] = array(
				'id'     => $id,
				'title'  => $row['title'],
				'date'   => $row['date'],
				'in'     => $in,
				'out'    => count( (array) $row['idx']['out'] ),
				'status' => $status,
				'pb'     => ! empty( $row['idx']['pb'] ),
			);
		}

		usort(
			$rows,
			function ( $a, $b ) use ( $orderby, $order ) {
				if ( 'title' === $orderby ) {
					$cmp = strcasecmp( $a['title'], $b['title'] );
				} else {
					$key = in_array( $orderby, array( 'in', 'out' ), true ) ? $orderby : 'in';
					$cmp = $a[ $key ] <=> $b[ $key ];
					if ( 0 === $cmp ) {
						$cmp = strcmp( $b['date'], $a['date'] );
						return $cmp;
					}
				}
				return 'desc' === $order ? -$cmp : $cmp;
			}
		);

		$per   = 20;
		$page  = $this->get_pagenum();
		$total = count( $rows );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per,
			)
		);
		$this->items           = array_slice( $rows, ( $page - 1 ) * $per, $per );
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
	}

	/**
	 * Title column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_title( $item ) {
		$out  = '<strong><a href="' . esc_url( (string) get_edit_post_link( $item['id'] ) ) . '">' . esc_html( '' !== $item['title'] ? $item['title'] : __( '(no title)', 'fixlabs-internal-links' ) ) . '</a></strong>';
		$out .= '<div class="row-actions"><span class="view"><a href="' . esc_url( (string) get_permalink( $item['id'] ) ) . '" target="_blank">' . esc_html__( 'View', 'fixlabs-internal-links' ) . '</a></span></div>';
		return $out;
	}

	/**
	 * Status column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = array(
			'orphan' => __( 'Orphan', 'fixlabs-internal-links' ),
			'weak'   => __( 'Weak', 'fixlabs-internal-links' ),
			'good'   => __( 'Good', 'fixlabs-internal-links' ),
		);
		return '<span class="fxil-badge fxil-badge--' . esc_attr( $item['status'] ) . '">' . esc_html( $labels[ $item['status'] ] ) . '</span>';
	}

	/**
	 * Action column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_action( $item ) {
		if ( ! current_user_can( 'edit_post', $item['id'] ) ) {
			return '';
		}
		$url = FXIL_Admin::nav_url( array( 'find' => $item['id'] ) );
		return '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Find links', 'fixlabs-internal-links' ) . '</a>';
	}

	/**
	 * Other columns.
	 *
	 * @param array  $item   Row.
	 * @param string $column Column.
	 * @return string
	 */
	protected function column_default( $item, $column ) {
		if ( in_array( $column, array( 'in', 'out' ), true ) ) {
			return '<span class="fxil-num">' . esc_html( number_format_i18n( $item[ $column ] ) ) . '</span>';
		}
		return (string) apply_filters( 'fxil_list_column_value', '', $column, $item );
	}

	/**
	 * Empty message.
	 */
	public function no_items() {
		esc_html_e( 'No posts here.', 'fixlabs-internal-links' );
	}
}
