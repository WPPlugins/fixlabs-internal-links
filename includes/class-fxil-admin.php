<?php
/**
 * Admin screens.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu, dashboard, suggestions page, settings, editor box and AJAX.
 */
class FXIL_Admin {

	/**
	 * Capability needed to use the link report (links are added across the whole site).
	 */
	const CAP = 'edit_others_posts';

	/**
	 * Nonce action for links and forms inside the link report.
	 */
	const NAV = 'fxil_nav';

	/**
	 * URL inside the link report, with a nonce.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function nav_url( $args = array() ) {
		return add_query_arg(
			array_merge(
				array( 'page' => 'fxil' ),
				$args,
				array( '_fxil' => wp_create_nonce( self::NAV ) )
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'wp_ajax_fxil_index', array( __CLASS__, 'ajax_index' ) );
		add_action( 'wp_ajax_fxil_add', array( __CLASS__, 'ajax_add' ) );
		add_action( 'wp_ajax_fxil_undo', array( __CLASS__, 'ajax_undo' ) );
		add_action( 'wp_ajax_fxil_related', array( __CLASS__, 'ajax_related' ) );
		add_action( 'wp_ajax_fxil_ignore', array( __CLASS__, 'ajax_ignore' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FXIL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$hook = add_menu_page( __( 'Internal Links', 'fixlabs-internal-links' ), __( 'Internal Links', 'fixlabs-internal-links' ), self::CAP, 'fxil', array( __CLASS__, 'page' ), 'dashicons-admin-links', 26 );
		add_submenu_page( 'fxil', __( 'Internal Links', 'fixlabs-internal-links' ), __( 'Link Report', 'fixlabs-internal-links' ), self::CAP, 'fxil', array( __CLASS__, 'page' ) );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'ensure_nonce' ) );
		}
		add_submenu_page( 'fxil', __( 'Internal Links Settings', 'fixlabs-internal-links' ), __( 'Settings', 'fixlabs-internal-links' ), 'manage_options', 'fxil-settings', array( __CLASS__, 'settings_page' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=fxil' ) ) . '">' . esc_html__( 'Link Report', 'fixlabs-internal-links' ) . '</a>' );
		return $links;
	}

	/**
	 * Every view of the link report carries a nonce, so the tabs, sorting, paging,
	 * search and "Find links" values in the URL can be verified. Opening the report
	 * from the menu (or with an expired link) starts again from a clean URL.
	 */
	public static function ensure_nonce() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$nonce = isset( $_GET['_fxil'] ) ? sanitize_text_field( wp_unslash( $_GET['_fxil'] ) ) : '';
		if ( $nonce && wp_verify_nonce( $nonce, self::NAV ) ) {
			return;
		}
		wp_safe_redirect( self::nav_url() );
		exit;
	}

	/**
	 * Settings registration.
	 */
	public static function register() {
		register_setting(
			'fxil_settings_group',
			FXIL_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'FXIL_Settings', 'sanitize' ),
				'default'           => FXIL_Settings::defaults(),
			)
		);
	}

	/**
	 * Scripts and styles.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		$ours   = false !== strpos( (string) $hook, 'fxil' );
		$editor = $screen && 'post' === $screen->base && in_array( $screen->post_type, FXIL_Settings::post_types(), true );
		if ( ! $ours && ! $editor ) {
			return;
		}
		wp_enqueue_style( 'fxil-admin', FXIL_URL . 'assets/admin.css', array(), FXIL_VERSION );
		wp_enqueue_script( 'fxil-admin', FXIL_URL . 'assets/admin.js', array(), FXIL_VERSION, true );
		wp_localize_script(
			'fxil-admin',
			'FXIL',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'fxil' ),
				'i18n'  => array(
					'added'   => __( 'Link added', 'fixlabs-internal-links' ),
					'undo'    => __( 'Undo', 'fixlabs-internal-links' ),
					'removed' => __( 'Link removed', 'fixlabs-internal-links' ),
					'error'   => __( 'Something went wrong. Reload the page and try again.', 'fixlabs-internal-links' ),
					'copied'  => __( 'Copied', 'fixlabs-internal-links' ),
					'working' => __( 'Working…', 'fixlabs-internal-links' ),
					'lineok'  => __( 'Line added', 'fixlabs-internal-links' ),
				),
			)
		);
	}

	/**
	 * Check an AJAX request.
	 *
	 * @param string $cap Capability.
	 */
	private static function check( $cap = self::CAP ) {
		if ( ! current_user_can( $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'fixlabs-internal-links' ) ), 403 );
		}
	}

	/**
	 * AJAX: index a batch.
	 */
	public static function ajax_index() {
		check_ajax_referer( 'fxil', 'nonce' );
		self::check();
		$left = FXIL_Index::batch( 25 );
		wp_send_json_success(
			array(
				'left' => $left,
				'done' => count( FXIL_Index::data() ),
			)
		);
	}

	/**
	 * AJAX: add a link.
	 */
	public static function ajax_add() {
		check_ajax_referer( 'fxil', 'nonce' );
		self::check();
		$source = isset( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
		$target = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0;
		$phrase = isset( $_POST['phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['phrase'] ) ) : '';
		$result = FXIL_Links::add( $source, $target, $phrase );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success(
			array(
				'id'   => $result['id'],
				'view' => get_permalink( $source ),
			)
		);
	}

	/**
	 * AJAX: add a "Read also" line.
	 */
	public static function ajax_related() {
		check_ajax_referer( 'fxil', 'nonce' );
		self::check();
		$source = isset( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
		$target = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0;
		$result = FXIL_Links::add_related( $source, $target );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'id' => $result['id'] ) );
	}

	/**
	 * AJAX: undo a link.
	 */
	public static function ajax_undo() {
		check_ajax_referer( 'fxil', 'nonce' );
		self::check();
		$source = isset( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
		$id     = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$result = FXIL_Links::undo( $source, $id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success();
	}

	/**
	 * AJAX: hide a suggestion for good.
	 */
	public static function ajax_ignore() {
		check_ajax_referer( 'fxil', 'nonce' );
		self::check();
		$source = isset( $_POST['source'] ) ? absint( $_POST['source'] ) : 0;
		$target = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0;
		if ( ! $source || ! $target || ! current_user_can( 'edit_post', $target ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'fixlabs-internal-links' ) ) );
		}
		$list   = FXIL_Suggest::ignored( $target );
		$list[] = $source;
		update_post_meta( $target, FXIL_Suggest::META_IGNORE, array_values( array_unique( $list ) ) );
		wp_send_json_success();
	}

	/**
	 * Main page router.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$nonce = isset( $_GET['_fxil'] ) ? sanitize_text_field( wp_unslash( $_GET['_fxil'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, self::NAV ) ) {
			self::dashboard();
			return;
		}
		$find = isset( $_GET['find'] ) ? absint( $_GET['find'] ) : 0;
		if ( $find ) {
			self::find_page( $find );
			return;
		}
		self::dashboard();
	}

	/**
	 * Header with the plugin name.
	 *
	 * @param string $title Title.
	 */
	private static function header( $title ) {
		?>
		<h1 class="fxil-title"><span class="dashicons dashicons-admin-links" aria-hidden="true"></span> <?php echo esc_html( $title ); ?></h1>
		<?php
	}

	/**
	 * Index progress box.
	 *
	 * @param int $pending Posts waiting.
	 */
	private static function index_box( $pending ) {
		$done = count( FXIL_Index::data() );
		?>
		<div class="fxil-index" id="fxil-index" data-pending="<?php echo esc_attr( $pending ); ?>" data-done="<?php echo esc_attr( $done ); ?>">
			<p><strong><?php esc_html_e( 'Reading your posts…', 'fixlabs-internal-links' ); ?></strong>
				<span class="fxil-index__count"><?php echo esc_html( sprintf( /* translators: 1: posts done, 2: total */ __( '%1$s of %2$s', 'fixlabs-internal-links' ), number_format_i18n( $done ), number_format_i18n( $done + $pending ) ) ); ?></span></p>
			<div class="fxil-bar"><span style="width:<?php echo esc_attr( (string) ( $done + $pending ? round( 100 * $done / ( $done + $pending ) ) : 0 ) ); ?>%"></span></div>
			<p class="description"><?php esc_html_e( 'Keep this page open. It only reads your posts; nothing is changed.', 'fixlabs-internal-links' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Dashboard.
	 */
	private static function dashboard() {
		$pending = FXIL_Index::pending();
		$data    = FXIL_Index::data();
		$counts  = FXIL_Index::counts_in();
		$tally   = array(
			'orphan' => 0,
			'weak'   => 0,
			'good'   => 0,
		);
		foreach ( $counts as $in ) {
			++$tally[ FXIL_List_Table::status_of( $in ) ];
		}
		$added = self::visible_added( FXIL_Links::all() );
		$nonce = isset( $_GET['_fxil'] ) ? sanitize_text_field( wp_unslash( $_GET['_fxil'] ) ) : '';
		$view  = 'orphan';
		if ( $nonce && wp_verify_nonce( $nonce, self::NAV ) && isset( $_GET['view'] ) ) {
			$view = sanitize_key( wp_unslash( $_GET['view'] ) );
		}
		$views = array(
			'orphan' => __( 'Orphans', 'fixlabs-internal-links' ),
			'weak'   => __( 'Weak', 'fixlabs-internal-links' ),
			'good'   => __( 'Good', 'fixlabs-internal-links' ),
			'all'    => __( 'All posts', 'fixlabs-internal-links' ),
			'added'  => __( 'Links added', 'fixlabs-internal-links' ),
		);
		if ( ! isset( $views[ $view ] ) ) {
			$view = 'orphan';
		}
		$numbers = array(
			'orphan' => $tally['orphan'],
			'weak'   => $tally['weak'],
			'good'   => $tally['good'],
			'all'    => count( $data ),
			'added'  => count( $added ),
		);
		?>
		<div class="wrap fxil-wrap">
			<?php self::header( __( 'Internal Links', 'fixlabs-internal-links' ) ); ?>
			<p class="fxil-lead"><?php esc_html_e( 'Posts with no links pointing to them (orphans) are hard for Google and readers to find. Click "Find links" to see where to link from, then add each link in one click.', 'fixlabs-internal-links' ); ?></p>

			<?php
			if ( $pending > 0 ) {
				self::index_box( $pending );
			}
			?>

			<div class="fxil-cards">
				<div class="fxil-card"><span class="fxil-card__num"><?php echo esc_html( number_format_i18n( count( $data ) ) ); ?></span><span><?php esc_html_e( 'Posts checked', 'fixlabs-internal-links' ); ?></span></div>
				<div class="fxil-card fxil-card--orphan"><span class="fxil-card__num"><?php echo esc_html( number_format_i18n( $tally['orphan'] ) ); ?></span><span><?php esc_html_e( 'Orphans (0 links in)', 'fixlabs-internal-links' ); ?></span></div>
				<div class="fxil-card fxil-card--weak"><span class="fxil-card__num"><?php echo esc_html( number_format_i18n( $tally['weak'] ) ); ?></span><span><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Weak (fewer than %s)', 'fixlabs-internal-links' ), number_format_i18n( FXIL_Settings::good_min() ) ) ); ?></span></div>
				<div class="fxil-card fxil-card--good"><span class="fxil-card__num"><?php echo esc_html( number_format_i18n( count( $added ) ) ); ?></span><span><?php esc_html_e( 'Links added here', 'fixlabs-internal-links' ); ?></span></div>
			</div>

			<?php do_action( 'fxil_dashboard_before_table' ); ?>

			<nav class="fxil-tabs">
				<?php foreach ( $views as $key => $label ) : ?>
					<a class="fxil-tab<?php echo $key === $view ? ' is-active' : ''; ?>" href="<?php echo esc_url( self::nav_url( array( 'view' => $key ) ) ); ?>"><?php echo esc_html( $label ); ?> <span class="fxil-tab__count"><?php echo esc_html( number_format_i18n( $numbers[ $key ] ) ); ?></span></a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( 'added' === $view ) {
				self::added_table( $added );
			} else {
				$table = new FXIL_List_Table( $view );
				$table->prepare_items();
				?>
				<form method="get">
					<input type="hidden" name="page" value="fxil" />
					<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>" />
					<?php wp_nonce_field( self::NAV, '_fxil', false ); ?>
					<?php
					$table->search_box( __( 'Search posts', 'fixlabs-internal-links' ), 'fxil-search' );
					$table->display();
					?>
				</form>
				<?php
			}
			self::promo();
			?>
		</div>
		<?php
	}

	/**
	 * Only log entries the current user may see: both posts still exist, the user
	 * can edit the post that holds the link and can read the post it points to.
	 *
	 * @param array[] $added Entries.
	 * @return array[]
	 */
	private static function visible_added( $added ) {
		return array_values(
			array_filter(
				(array) $added,
				function ( $row ) {
					$source = isset( $row['source'] ) ? get_post( (int) $row['source'] ) : null;
					$target = isset( $row['target'] ) ? get_post( (int) $row['target'] ) : null;
					return $source && $target
						&& current_user_can( 'edit_post', $source->ID )
						&& current_user_can( 'read_post', $target->ID );
				}
			)
		);
	}

	/**
	 * Table of links the plugin added.
	 *
	 * @param array[] $added Entries.
	 */
	private static function added_table( $added ) {
		if ( ! $added ) {
			echo '<p class="fxil-empty">' . esc_html__( 'No links added yet. Open an orphan post with "Find links" to start.', 'fixlabs-internal-links' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped fxil-added">
			<thead><tr>
				<th><?php esc_html_e( 'Added', 'fixlabs-internal-links' ); ?></th>
				<th><?php esc_html_e( 'In post', 'fixlabs-internal-links' ); ?></th>
				<th><?php esc_html_e( 'Link text', 'fixlabs-internal-links' ); ?></th>
				<th><?php esc_html_e( 'Links to', 'fixlabs-internal-links' ); ?></th>
				<th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( array_slice( $added, 0, 200 ) as $row ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $row['time'] ) ); ?></td>
					<td><a href="<?php echo esc_url( (string) get_permalink( $row['source'] ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $row['source'] ) ); ?></a></td>
					<td>
						<?php if ( ! empty( $row['type'] ) && 'related' === $row['type'] ) : ?>
							<span class="fxil-word"><?php echo esc_html( FXIL_Settings::label() ); ?></span>
						<?php else : ?>
							<mark class="fxil-mark"><?php echo esc_html( $row['anchor'] ); ?></mark>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( get_the_title( $row['target'] ) ); ?></td>
					<td class="fxil-right">
						<?php if ( current_user_can( 'edit_post', $row['source'] ) ) : ?>
							<button type="button" class="button-link fxil-undo" data-source="<?php echo esc_attr( $row['source'] ); ?>" data-id="<?php echo esc_attr( $row['id'] ); ?>"><?php esc_html_e( 'Remove link', 'fixlabs-internal-links' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Suggestions for one post.
	 *
	 * @param int $target_id Post.
	 */
	private static function find_page( $target_id ) {
		$post = get_post( $target_id );
		if ( ! $post
			|| 'publish' !== $post->post_status
			|| ! in_array( $post->post_type, FXIL_Settings::post_types(), true )
			|| ! current_user_can( 'edit_post', $post->ID ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'This post was not found, is not published, or you are not allowed to edit it.', 'fixlabs-internal-links' ) . '</p></div>';
			return;
		}
		$custom = '';
		$nonce  = isset( $_GET['_fxil'] ) ? sanitize_text_field( wp_unslash( $_GET['_fxil'] ) ) : '';
		if ( $nonce && wp_verify_nonce( $nonce, self::NAV ) && isset( $_GET['phrase'] ) ) {
			$custom = sanitize_text_field( wp_unslash( $_GET['phrase'] ) );
		}
		$data = FXIL_Index::data();
		// Viewing this page never saves anything: a post not yet indexed is read in memory only.
		$idx     = isset( $data[ $target_id ] ) ? $data[ $target_id ]['idx'] : FXIL_Index::compute( $post );
		$sources = FXIL_Index::linking_to( $target_id );
		$list    = FXIL_Suggest::incoming( $target_id, $custom );
		$back    = self::nav_url();
		?>
		<div class="wrap fxil-wrap">
			<p><a href="<?php echo esc_url( $back ); ?>">&larr; <?php esc_html_e( 'Back to the link report', 'fixlabs-internal-links' ); ?></a></p>
			<?php self::header( __( 'Find links to this post', 'fixlabs-internal-links' ) ); ?>

			<div class="fxil-target">
				<h2><a href="<?php echo esc_url( (string) get_permalink( $post ) ); ?>" target="_blank"><?php echo esc_html( get_the_title( $post ) ); ?></a></h2>
				<p>
					<?php
					$status = FXIL_List_Table::status_of( count( $sources ) );
					echo '<span class="fxil-badge fxil-badge--' . esc_attr( $status ) . '">' . esc_html( sprintf( /* translators: %s: number */ _n( '%s link in', '%s links in', count( $sources ), 'fixlabs-internal-links' ), number_format_i18n( count( $sources ) ) ) ) . '</span>';
					if ( $sources ) {
						$names = array();
						foreach ( array_slice( $sources, 0, 5 ) as $sid ) {
							$names[] = get_the_title( $sid );
						}
						echo ' <span class="description">' . esc_html( sprintf( /* translators: %s: post titles */ __( 'from: %s', 'fixlabs-internal-links' ), implode( ', ', $names ) . ( count( $sources ) > 5 ? ', …' : '' ) ) ) . '</span>';
					}
					?>
				</p>
				<p class="fxil-phrases"><span><?php esc_html_e( 'Looking for:', 'fixlabs-internal-links' ); ?></span>
					<?php
					if ( '' !== $custom ) {
						echo '<code>' . esc_html( $custom ) . '</code>';
					} elseif ( ! FXIL_Suggest::usable( $idx, 8 ) ) {
						esc_html_e( 'No clear phrase in the title. Type your own below.', 'fixlabs-internal-links' );
					} else {
						foreach ( FXIL_Suggest::usable( $idx, 8 ) as $item ) {
							echo '<code>' . esc_html( $item[0] ) . '</code> ';
						}
					}
					?>
				</p>
				<form method="get" class="fxil-custom">
					<input type="hidden" name="page" value="fxil" />
					<input type="hidden" name="find" value="<?php echo esc_attr( $target_id ); ?>" />
					<?php wp_nonce_field( self::NAV, '_fxil', false ); ?>
					<label for="fxil-phrase"><?php esc_html_e( 'Search for other words:', 'fixlabs-internal-links' ); ?></label>
					<input type="text" id="fxil-phrase" name="phrase" value="<?php echo esc_attr( $custom ); ?>" placeholder="<?php esc_attr_e( 'e.g. flea markets in Denver', 'fixlabs-internal-links' ); ?>" />
					<button class="button"><?php esc_html_e( 'Search', 'fixlabs-internal-links' ); ?></button>
					<?php if ( '' !== $custom ) : ?>
						<a href="<?php echo esc_url( self::nav_url( array( 'find' => $target_id ) ) ); ?>"><?php esc_html_e( 'Clear', 'fixlabs-internal-links' ); ?></a>
					<?php endif; ?>
				</form>
			</div>

			<?php if ( ! $list ) : ?>
				<div class="fxil-empty">
					<p><strong><?php esc_html_e( 'No matching sentences found in your other posts.', 'fixlabs-internal-links' ); ?></strong></p>
					<p><?php esc_html_e( 'Try other words above, or use Related reading below to add a "Read also" line to posts on the same topic.', 'fixlabs-internal-links' ); ?></p>
				</div>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Each row is a sentence in another post. "Add link" turns the highlighted words into a link to this post. You can remove it again any time.', 'fixlabs-internal-links' ); ?></p>
				<table class="widefat fxil-suggest">
					<thead><tr>
						<th class="fxil-col-post"><?php esc_html_e( 'Link from', 'fixlabs-internal-links' ); ?></th>
						<th><?php esc_html_e( 'Sentence', 'fixlabs-internal-links' ); ?></th>
						<th class="fxil-col-score"><?php esc_html_e( 'Match', 'fixlabs-internal-links' ); ?></th>
						<th class="fxil-col-act"></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $list as $row ) : ?>
						<?php $label = FXIL_Suggest::label( $row['score'] ); ?>
						<tr>
							<td class="fxil-col-post"><a href="<?php echo esc_url( (string) get_permalink( $row['source'] ) ); ?>" target="_blank"><?php echo esc_html( $row['title'] ); ?></a></td>
							<td class="fxil-sentence"><?php echo esc_html( $row['snippet'][0] ); ?><mark class="fxil-mark"><?php echo esc_html( $row['snippet'][1] ); ?></mark><?php echo esc_html( $row['snippet'][2] ); ?></td>
							<td class="fxil-col-score"><span class="fxil-score fxil-score--<?php echo esc_attr( $label[0] ); ?>"><?php echo esc_html( $label[1] ); ?></span></td>
							<td class="fxil-col-act">
								<?php if ( current_user_can( 'edit_post', $row['source'] ) ) : ?>
									<button type="button" class="button button-primary fxil-add" data-source="<?php echo esc_attr( $row['source'] ); ?>" data-target="<?php echo esc_attr( $target_id ); ?>" data-phrase="<?php echo esc_attr( $row['phrase'] ); ?>"><?php esc_html_e( 'Add link', 'fixlabs-internal-links' ); ?></button>
									<button type="button" class="button-link fxil-ignore" data-source="<?php echo esc_attr( $row['source'] ); ?>" data-target="<?php echo esc_attr( $target_id ); ?>"><?php esc_html_e( 'Ignore', 'fixlabs-internal-links' ); ?></button>
								<?php else : ?>
									<span class="description"><?php esc_html_e( 'No permission', 'fixlabs-internal-links' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php
			$related = '' === $custom ? FXIL_Suggest::related( $target_id ) : array();
			if ( $related ) :
				?>
				<h2 class="fxil-h2"><?php esc_html_e( 'Related reading', 'fixlabs-internal-links' ); ?></h2>
				<p class="description">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: label such as "Read also:", 2: post title */
							__( 'Posts on the closest topics. "Add line" puts a short line after their second paragraph: %1$s %2$s', 'fixlabs-internal-links' ),
							FXIL_Settings::label(),
							wp_strip_all_tags( get_the_title( $post ) )
						)
					);
					?>
				</p>
				<table class="widefat fxil-suggest fxil-related">
					<thead><tr>
						<th class="fxil-col-post"><?php esc_html_e( 'Add to', 'fixlabs-internal-links' ); ?></th>
						<th><?php esc_html_e( 'Shared topic words', 'fixlabs-internal-links' ); ?></th>
						<th class="fxil-col-score"><?php esc_html_e( 'Match', 'fixlabs-internal-links' ); ?></th>
						<th class="fxil-col-act"></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $related as $row ) : ?>
						<?php $label = FXIL_Suggest::label( $row['score'] ); ?>
						<tr>
							<td class="fxil-col-post"><a href="<?php echo esc_url( (string) get_permalink( $row['source'] ) ); ?>" target="_blank"><?php echo esc_html( $row['title'] ); ?></a></td>
							<td class="fxil-sentence">
								<?php foreach ( $row['shared'] as $word ) : ?>
									<span class="fxil-word"><?php echo esc_html( $word ); ?></span>
								<?php endforeach; ?>
							</td>
							<td class="fxil-col-score"><span class="fxil-score fxil-score--<?php echo esc_attr( $label[0] ); ?>"><?php echo esc_html( $label[1] ); ?></span></td>
							<td class="fxil-col-act">
								<?php if ( current_user_can( 'edit_post', $row['source'] ) ) : ?>
									<button type="button" class="button fxil-related-add" data-source="<?php echo esc_attr( $row['source'] ); ?>" data-target="<?php echo esc_attr( $target_id ); ?>"><?php esc_html_e( 'Add line', 'fixlabs-internal-links' ); ?></button>
									<button type="button" class="button-link fxil-ignore" data-source="<?php echo esc_attr( $row['source'] ); ?>" data-target="<?php echo esc_attr( $target_id ); ?>"><?php esc_html_e( 'Ignore', 'fixlabs-internal-links' ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Editor box.
	 */
	public static function meta_box() {
		foreach ( FXIL_Settings::post_types() as $type ) {
			add_meta_box( 'fxil-box', __( 'Internal Links', 'fixlabs-internal-links' ), array( __CLASS__, 'render_box' ), $type, 'side', 'default' );
		}
	}

	/**
	 * Editor box content.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_box( $post ) {
		if ( 'publish' !== $post->post_status ) {
			echo '<p class="description">' . esc_html__( 'Link suggestions appear after you publish.', 'fixlabs-internal-links' ) . '</p>';
			return;
		}
		$in     = count( FXIL_Index::linking_to( $post->ID ) );
		$status = FXIL_List_Table::status_of( $in );
		$find   = current_user_can( self::CAP ) ? self::nav_url( array( 'find' => $post->ID ) ) : '';
		$out    = FXIL_Suggest::outgoing( $post->ID, (string) $post->post_content );
		?>
		<div class="fxil-box">
			<p><span class="fxil-badge fxil-badge--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( sprintf( /* translators: %s: number */ _n( '%s link in', '%s links in', $in, 'fixlabs-internal-links' ), number_format_i18n( $in ) ) ); ?></span>
			<?php if ( $find ) : ?>
				<a href="<?php echo esc_url( $find ); ?>"><?php esc_html_e( 'Find links to this post', 'fixlabs-internal-links' ); ?></a>
			<?php endif; ?></p>

			<p><strong><?php esc_html_e( 'Link to these posts', 'fixlabs-internal-links' ); ?></strong></p>
			<?php if ( ! $out ) : ?>
				<p class="description"><?php esc_html_e( 'No other posts are mentioned in this text yet.', 'fixlabs-internal-links' ); ?></p>
			<?php else : ?>
				<ul class="fxil-out">
				<?php foreach ( $out as $row ) : ?>
					<li>
						<a href="<?php echo esc_url( (string) get_permalink( $row['target'] ) ); ?>" target="_blank"><?php echo esc_html( $row['title'] ); ?></a>
						<span class="description"><?php echo esc_html( sprintf( /* translators: %s: words found in the text */ __( 'Found: "%s"', 'fixlabs-internal-links' ), $row['match'] ) ); ?></span>
						<button type="button" class="button button-small fxil-copy" data-url="<?php echo esc_attr( (string) get_permalink( $row['target'] ) ); ?>"><?php esc_html_e( 'Copy link', 'fixlabs-internal-links' ); ?></button>
					</li>
				<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'Select the words in your text, then paste the link.', 'fixlabs-internal-links' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Settings page.
	 */
	public static function settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = FXIL_Settings::get();
		$name  = FXIL_Settings::OPTION;
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		$cats = get_categories( array( 'hide_empty' => false ) );
		?>
		<div class="wrap fxil-wrap">
			<?php self::header( __( 'Internal Links Settings', 'fixlabs-internal-links' ) ); ?>
			<div class="fxil-settings">
				<form method="post" action="options.php" class="fxil-settings__main">
					<?php settings_fields( 'fxil_settings_group' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Check these', 'fixlabs-internal-links' ); ?></th>
							<td>
								<?php foreach ( $types as $type ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?> /> <?php echo esc_html( $type->labels->name ); ?></label><br />
								<?php endforeach; ?>
							</td>
						</tr>
						<?php if ( $cats ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Leave out categories', 'fixlabs-internal-links' ); ?></th>
							<td>
								<div class="fxil-cats">
								<?php foreach ( $cats as $cat ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[exclude_cats][]" value="<?php echo esc_attr( $cat->term_id ); ?>" <?php checked( in_array( (int) $cat->term_id, array_map( 'intval', (array) $s['exclude_cats'] ), true ) ); ?> /> <?php echo esc_html( $cat->name ); ?></label>
								<?php endforeach; ?>
								</div>
								<p class="description"><?php esc_html_e( 'Posts in these categories are not reported and never get or give links here.', 'fixlabs-internal-links' ); ?></p>
							</td>
						</tr>
						<?php endif; ?>
						<tr>
							<th scope="row"><label for="fxil-good"><?php esc_html_e( 'A post is "Good" with', 'fixlabs-internal-links' ); ?></label></th>
							<td><input type="number" id="fxil-good" min="1" max="20" class="small-text" name="<?php echo esc_attr( $name ); ?>[good_min]" value="<?php echo esc_attr( $s['good_min'] ); ?>" /> <?php esc_html_e( 'or more links in', 'fixlabs-internal-links' ); ?></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'New links', 'fixlabs-internal-links' ); ?></th>
							<td>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[keep_date]" value="1" <?php checked( ! empty( $s['keep_date'] ) ); ?> /> <?php esc_html_e( 'Keep the post\'s "last updated" date when adding a link', 'fixlabs-internal-links' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[new_tab]" value="1" <?php checked( ! empty( $s['new_tab'] ) ); ?> /> <?php esc_html_e( 'Open links in a new tab', 'fixlabs-internal-links' ); ?></label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="fxil-ignore"><?php esc_html_e( 'Never use these words as link text', 'fixlabs-internal-links' ); ?></label></th>
							<td>
								<textarea id="fxil-ignore" rows="5" class="large-text" name="<?php echo esc_attr( $name ); ?>[ignore]"><?php echo esc_textarea( $s['ignore'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'One phrase per line, for example a phrase used in every post.', 'fixlabs-internal-links' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="fxil-label"><?php esc_html_e( 'Related reading label', 'fixlabs-internal-links' ); ?></label></th>
							<td>
								<input type="text" id="fxil-label" class="regular-text" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $s['label'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Shown before "Read also" links, for example "Related:" or "You may also like:".', 'fixlabs-internal-links' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button(); ?>
				</form>
				<aside class="fxil-settings__side">
					<?php if ( has_action( 'fxil_settings_sidebar' ) ) : ?>
						<?php do_action( 'fxil_settings_sidebar' ); ?>
					<?php else : ?>
						<div class="fxil-pro">
							<h2><?php esc_html_e( 'Internal Links Pro', 'fixlabs-internal-links' ); ?></h2>
							<ul>
								<li><?php esc_html_e( 'Link all orphan posts from one screen', 'fixlabs-internal-links' ); ?></li>
								<li><?php esc_html_e( 'Auto-link chosen keywords to chosen posts', 'fixlabs-internal-links' ); ?></li>
								<li><?php esc_html_e( 'Find and fix broken internal links', 'fixlabs-internal-links' ); ?></li>
								<li><?php esc_html_e( 'Weekly email with new orphan posts', 'fixlabs-internal-links' ); ?></li>
							</ul>
							<p class="description"><?php esc_html_e( 'Coming soon from FixLabs.', 'fixlabs-internal-links' ); ?></p>
						</div>
					<?php endif; ?>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * Small "also by FixLabs" note.
	 */
	private static function promo() {
		?>
		<p class="fxil-promo">
			<?php esc_html_e( 'Also by FixLabs: Content Freshness finds outdated posts, and Keyword Cannibalization finds posts competing for the same keyword.', 'fixlabs-internal-links' ); ?>
			<a href="<?php echo esc_url( admin_url( 'plugin-install.php?s=fixlabs&tab=search&type=author' ) ); ?>"><?php esc_html_e( 'See FixLabs plugins', 'fixlabs-internal-links' ); ?></a>
		</p>
		<?php
	}
}
