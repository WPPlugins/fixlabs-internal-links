<?php
/**
 * Link index: what each post links to, and its link-text phrases.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and reads the per-post index.
 */
class FXIL_Index {

	const VERSION = 7;
	const META    = '_fxil_idx';
	const META_V  = '_fxil_v';

	/**
	 * Request cache of all indexed posts.
	 *
	 * @var array|null
	 */
	private static $data = null;

	/**
	 * Slug => ID map for resolving links.
	 *
	 * @var array|null
	 */
	private static $slugs = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'update_option_' . FXIL_Settings::OPTION, array( 'FXIL_Settings', 'changed' ), 10, 2 );
	}

	/**
	 * Re-index a post when it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( self::eligible( $post ) ) {
			self::build( $post );
		} else {
			delete_post_meta( $post_id, self::META );
			delete_post_meta( $post_id, self::META_V );
		}
		self::$data = null;
	}

	/**
	 * Whether a post takes part.
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public static function eligible( $post ) {
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || ! in_array( $post->post_type, FXIL_Settings::post_types(), true ) ) {
			return false;
		}
		$exclude = FXIL_Settings::exclude_cats();
		if ( $exclude && is_object_in_taxonomy( $post->post_type, 'category' ) && array_intersect( $exclude, wp_get_post_categories( $post->ID ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * SEO focus keywords (Yoast, Rank Math).
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function keywords( $post_id ) {
		$out   = array();
		$yoast = trim( (string) get_post_meta( $post_id, '_yoast_wpseo_focuskw', true ) );
		if ( '' !== $yoast ) {
			$out[] = $yoast;
		}
		$rank = (string) get_post_meta( $post_id, 'rank_math_focus_keyword', true );
		foreach ( explode( ',', $rank ) as $kw ) {
			$kw = trim( $kw );
			if ( '' !== $kw ) {
				$out[] = $kw;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Build and save one post's index.
	 *
	 * @param WP_Post $post Post.
	 * @return array Index.
	 */
	public static function build( $post ) {
		$idx = self::compute( $post );
		update_post_meta( $post->ID, self::META, $idx );
		update_post_meta( $post->ID, self::META_V, FXIL_Settings::gen() );
		return $idx;
	}

	/**
	 * Work out one post's index without saving it.
	 *
	 * @param WP_Post $post Post.
	 * @return array Index.
	 */
	public static function compute( $post ) {
		$cats = is_object_in_taxonomy( $post->post_type, 'category' ) ? array_map( 'intval', wp_get_post_categories( $post->ID ) ) : array();
		$text = FXIL_Text::strip( strip_shortcodes( (string) $post->post_content ) );
		$all  = $post->post_title . ' ' . $post->post_title . ' ' . $text;
		$tok  = FXIL_Text::stem_counts( $all, 30 );
		$idx  = array(
			'out' => self::link_targets( $post->post_content, $post->ID ),
			'phr' => apply_filters( 'fxil_phrases', FXIL_Text::phrases( $post->post_title, self::keywords( $post->ID ), FXIL_Settings::ignore_phrases() ), $post ),
			'tok' => $tok,
			'nm'  => FXIL_Text::stem_names( $all, array_unique( array_merge( array_slice( array_keys( $tok ), 0, 15 ), FXIL_Text::stems( $post->post_title ) ) ) ),
			'tt'  => FXIL_Text::stems( $post->post_title ),
			'cat' => $cats,
			'pb'  => self::builder( $post->ID ) ? 1 : 0,
		);
		return $idx;
	}

	/**
	 * Whether a page builder owns this post's content (we cannot edit it safely).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function builder( $post_id ) {
		return 'builder' === get_post_meta( $post_id, '_elementor_edit_mode', true )
			|| 'on' === get_post_meta( $post_id, '_et_pb_use_builder', true )
			|| '' !== (string) get_post_meta( $post_id, '_fl_builder_enabled', true ) && '0' !== (string) get_post_meta( $post_id, '_fl_builder_enabled', true )
			|| 'true' === get_post_meta( $post_id, '_wpb_vc_js_status', true );
	}

	/**
	 * IDs of posts a piece of HTML links to on this site.
	 *
	 * @param string $html    HTML.
	 * @param int    $self_id Post the HTML belongs to.
	 * @return int[]
	 */
	public static function link_targets( $html, $self_id = 0 ) {
		if ( ! preg_match_all( '/<a\s[^>]*href\s*=\s*(["\'])(.*?)\1/is', (string) $html, $m ) ) {
			return array();
		}
		$ids = array();
		foreach ( $m[2] as $url ) {
			$id = self::resolve( html_entity_decode( $url, ENT_QUOTES, 'UTF-8' ) );
			if ( $id && $id !== (int) $self_id ) {
				$ids[ $id ] = true;
			}
		}
		return array_map( 'intval', array_keys( $ids ) );
	}

	/**
	 * Post ID for a link, or 0 when it points elsewhere.
	 *
	 * @param string $url URL.
	 * @return int
	 */
	public static function resolve( $url ) {
		static $cache = array();
		$url = trim( $url );
		if ( '' === $url || '#' === $url[0] || preg_match( '/^(mailto|tel|javascript):/i', $url ) ) {
			return 0;
		}
		if ( isset( $cache[ $url ] ) ) {
			return $cache[ $url ];
		}
		$home      = wp_parse_url( home_url() );
		$parts     = wp_parse_url( $url );
		$home_host = isset( $home['host'] ) ? preg_replace( '/^www\./i', '', $home['host'] ) : '';
		if ( ! empty( $parts['host'] ) && strtolower( preg_replace( '/^www\./i', '', $parts['host'] ) ) !== strtolower( $home_host ) ) {
			$cache[ $url ] = 0;
			return 0;
		}

		$id = 0;
		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $q );
			foreach ( array( 'p', 'page_id' ) as $key ) {
				if ( ! empty( $q[ $key ] ) ) {
					$id = absint( $q[ $key ] );
				}
			}
		}
		if ( ! $id && ! empty( $parts['path'] ) ) {
			$path  = trim( $parts['path'], '/' );
			$base  = isset( $home['path'] ) ? trim( $home['path'], '/' ) : '';
			$path  = ( '' !== $base && 0 === strpos( $path, $base ) ) ? trim( substr( $path, strlen( $base ) ), '/' ) : $path;
			$segs  = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
			$slugs = self::slugs();
			// Last segment that is a known slug (ignores /amp/ or /page/2/ endings).
			for ( $i = count( $segs ) - 1; $i >= 0 && ! $id; $i-- ) {
				$slug = sanitize_title( rawurldecode( $segs[ $i ] ) );
				if ( isset( $slugs[ $slug ] ) ) {
					$id = $slugs[ $slug ];
				}
			}
		}
		if ( ! $id && ( ! empty( $parts['host'] ) || ( isset( $url[0] ) && '/' === $url[0] ) ) ) {
			$full = empty( $parts['host'] ) ? home_url( $url ) : $url;
			$id   = url_to_postid( $full );
		}
		$cache[ $url ] = (int) $id;
		return (int) $id;
	}

	/**
	 * Map of published slugs to IDs, for the post types in use.
	 *
	 * @return array
	 */
	private static function slugs() {
		if ( null !== self::$slugs ) {
			return self::$slugs;
		}
		global $wpdb;
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows        = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) ORDER BY post_type = 'post' DESC, ID ASC", $types ) );
		self::$slugs = array();
		foreach ( (array) $rows as $row ) {
			if ( '' !== $row->post_name && ! isset( self::$slugs[ $row->post_name ] ) ) {
				self::$slugs[ $row->post_name ] = (int) $row->ID;
			}
		}
		return self::$slugs;
	}

	/**
	 * All indexed, eligible posts: ID => { title, date, idx }.
	 *
	 * @return array
	 */
	public static function data() {
		if ( null !== self::$data ) {
			return self::$data;
		}
		global $wpdb;
		$types = FXIL_Settings::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$args  = array_merge( array( self::META ), $types );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT p.ID, p.post_title, p.post_date, p.post_type, pm.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s WHERE p.post_status = 'publish' AND p.post_type IN ($in)", $args ) );
		$exclude = FXIL_Settings::exclude_cats();
		$out     = array();
		foreach ( (array) $rows as $row ) {
			$idx = maybe_unserialize( $row->meta_value );
			if ( ! is_array( $idx ) || ( $exclude && array_intersect( $exclude, (array) $idx['cat'] ) ) ) {
				continue;
			}
			$out[ (int) $row->ID ] = array(
				'title' => $row->post_title,
				'date'  => $row->post_date,
				'type'  => $row->post_type,
				'idx'   => $idx,
			);
		}
		self::$data = $out;
		return $out;
	}

	/**
	 * Forget the request cache.
	 */
	public static function flush() {
		self::$data = null;
	}

	/**
	 * Links in for every post (only counting posts that take part).
	 *
	 * @return array ID => count
	 */
	public static function counts_in() {
		$data   = self::data();
		$counts = array_fill_keys( array_keys( $data ), 0 );
		foreach ( $data as $row ) {
			foreach ( (array) $row['idx']['out'] as $target ) {
				if ( isset( $counts[ $target ] ) ) {
					++$counts[ $target ];
				}
			}
		}
		return $counts;
	}

	/**
	 * Posts that link to a post.
	 *
	 * @param int $target_id Target.
	 * @return int[]
	 */
	public static function linking_to( $target_id ) {
		$ids = array();
		foreach ( self::data() as $id => $row ) {
			if ( in_array( (int) $target_id, (array) $row['idx']['out'], true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Arguments for posts whose index is missing or old.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	private static function pending_args( $limit ) {
		$args = array(
			'post_type'              => FXIL_Settings::post_types(),
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'update_post_term_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array(
					'key'     => self::META_V,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::META_V,
					'value'   => FXIL_Settings::gen(),
					'compare' => '!=',
				),
			),
		);
		$exclude = FXIL_Settings::exclude_cats();
		if ( $exclude ) {
			$args['category__not_in'] = $exclude;
		}
		return $args;
	}

	/**
	 * How many posts still need indexing.
	 *
	 * @return int
	 */
	public static function pending() {
		$q = new WP_Query( array_merge( self::pending_args( 1 ), array( 'no_found_rows' => false ) ) );
		return (int) $q->found_posts;
	}

	/**
	 * Index a batch.
	 *
	 * @param int $size Batch size.
	 * @return int Posts still waiting.
	 */
	public static function batch( $size = 25 ) {
		$q = new WP_Query( array_merge( self::pending_args( $size ), array( 'no_found_rows' => true ) ) );
		foreach ( $q->posts as $id ) {
			$post = get_post( $id );
			if ( $post ) {
				self::build( $post );
			}
		}
		self::$data = null;
		return self::pending();
	}
}
