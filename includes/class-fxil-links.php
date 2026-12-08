<?php
/**
 * Adding and removing links, with an undo log.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

/**
 * Changes post content.
 */
class FXIL_Links {

	const META_LOG = '_fxil_added';

	/**
	 * Add a link from one post to another.
	 *
	 * @param int    $source_id Post that gets the link.
	 * @param int    $target_id Post the link points to.
	 * @param string $phrase    Words to turn into the link.
	 * @return array|WP_Error Log entry.
	 */
	public static function add( $source_id, $target_id, $phrase ) {
		$source = get_post( $source_id );
		$target = get_post( $target_id );
		if ( ! $source || ! $target || $source_id === $target_id || 'publish' !== $target->post_status ) {
			return new WP_Error( 'fxil_missing', __( 'That post no longer exists.', 'fixlabs-internal-links' ) );
		}
		if ( ! current_user_can( 'edit_post', $source_id ) ) {
			return new WP_Error( 'fxil_cap', __( 'You are not allowed to edit that post.', 'fixlabs-internal-links' ) );
		}
		if ( FXIL_Index::builder( $source_id ) ) {
			return new WP_Error( 'fxil_builder', __( 'This post is built with a page builder. Add the link in the builder.', 'fixlabs-internal-links' ) );
		}
		$content = (string) $source->post_content;
		if ( in_array( (int) $target_id, FXIL_Index::link_targets( $content, $source_id ), true ) ) {
			return new WP_Error( 'fxil_linked', __( 'This post already links there.', 'fixlabs-internal-links' ) );
		}

		$id   = strtolower( wp_generate_password( 8, false, false ) );
		$new  = ! empty( FXIL_Settings::get()['new_tab'] );
		$open = '<a href="' . esc_url( get_permalink( $target ) ) . '"' . ( $new ? ' target="_blank" rel="noopener"' : '' ) . ' data-fxil="' . esc_attr( $id ) . '">';
		$done = FXIL_Text::walk( $content, $phrase, $open );
		if ( ! $done ) {
			return new WP_Error( 'fxil_gone', __( 'Those words are no longer in the post. Reload the suggestions.', 'fixlabs-internal-links' ) );
		}

		$saved = self::save( $source, $done['content'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$entry = array(
			'id'     => $id,
			'target' => (int) $target_id,
			'anchor' => $done['match'],
			'url'    => get_permalink( $target ),
			'time'   => time(),
			'user'   => get_current_user_id(),
		);
		$log   = self::log( $source_id );
		$log[] = $entry;
		update_post_meta( $source_id, self::META_LOG, $log );

		do_action( 'fxil_link_added', $source_id, $target_id, $entry );
		return $entry;
	}

	/**
	 * Add a "Read also" line linking to another post.
	 *
	 * @param int $source_id Post that gets the line.
	 * @param int $target_id Post it links to.
	 * @return array|WP_Error Log entry.
	 */
	public static function add_related( $source_id, $target_id ) {
		$source = get_post( $source_id );
		$target = get_post( $target_id );
		if ( ! $source || ! $target || $source_id === $target_id || 'publish' !== $target->post_status ) {
			return new WP_Error( 'fxil_missing', __( 'That post no longer exists.', 'fixlabs-internal-links' ) );
		}
		if ( ! current_user_can( 'edit_post', $source_id ) ) {
			return new WP_Error( 'fxil_cap', __( 'You are not allowed to edit that post.', 'fixlabs-internal-links' ) );
		}
		if ( FXIL_Index::builder( $source_id ) ) {
			return new WP_Error( 'fxil_builder', __( 'This post is built with a page builder. Add the link in the builder.', 'fixlabs-internal-links' ) );
		}
		$content = (string) $source->post_content;
		if ( in_array( (int) $target_id, FXIL_Index::link_targets( $content, $source_id ), true ) ) {
			return new WP_Error( 'fxil_linked', __( 'This post already links there.', 'fixlabs-internal-links' ) );
		}
		$lines = 0;
		foreach ( self::log( $source_id ) as $row ) {
			if ( ! empty( $row['type'] ) && 'related' === $row['type'] ) {
				++$lines;
			}
		}
		if ( $lines >= (int) apply_filters( 'fxil_related_max_per_post', 2 ) ) {
			return new WP_Error( 'fxil_full', __( 'That post already has 2 "Read also" lines. Pick another post.', 'fixlabs-internal-links' ) );
		}

		$id    = strtolower( wp_generate_password( 8, false, false ) );
		$new   = ! empty( FXIL_Settings::get()['new_tab'] );
		$title = get_the_title( $target );
		$inner = '<strong>' . esc_html( FXIL_Settings::label() ) . '</strong> <a href="' . esc_url( get_permalink( $target ) ) . '"' . ( $new ? ' target="_blank" rel="noopener"' : '' ) . ' data-fxil="' . esc_attr( $id ) . '">' . esc_html( wp_strip_all_tags( $title ) ) . '</a>';
		$saved = self::save( $source, FXIL_Text::insert_paragraph( $content, $inner ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$entry = array(
			'id'     => $id,
			'type'   => 'related',
			'target' => (int) $target_id,
			'anchor' => wp_strip_all_tags( $title ),
			'url'    => get_permalink( $target ),
			'time'   => time(),
			'user'   => get_current_user_id(),
		);
		$log   = self::log( $source_id );
		$log[] = $entry;
		update_post_meta( $source_id, self::META_LOG, $log );
		do_action( 'fxil_link_added', $source_id, $target_id, $entry );
		return $entry;
	}

	/**
	 * Remove a link this plugin added.
	 *
	 * @param int    $source_id Post.
	 * @param string $id        Log entry ID.
	 * @return true|WP_Error
	 */
	public static function undo( $source_id, $id ) {
		$source = get_post( $source_id );
		if ( ! $source ) {
			return new WP_Error( 'fxil_missing', __( 'That post no longer exists.', 'fixlabs-internal-links' ) );
		}
		if ( ! current_user_can( 'edit_post', $source_id ) ) {
			return new WP_Error( 'fxil_cap', __( 'You are not allowed to edit that post.', 'fixlabs-internal-links' ) );
		}
		$log   = self::log( $source_id );
		$entry = null;
		foreach ( $log as $key => $row ) {
			if ( $row['id'] === $id ) {
				$entry = $row;
				unset( $log[ $key ] );
			}
		}
		if ( ! $entry ) {
			return new WP_Error( 'fxil_unknown', __( 'This link is not in the log.', 'fixlabs-internal-links' ) );
		}

		$content = (string) $source->post_content;
		$count   = 0;
		if ( ! empty( $entry['type'] ) && 'related' === $entry['type'] ) {
			// Remove the whole "Read also" paragraph (block or classic).
			$mark    = '(?:(?!<\/p>).)*?data-fxil=(["\'])' . preg_quote( $id, '/' ) . '\1(?:(?!<\/p>).)*?';
			$new     = preg_replace( '/\s*<!-- wp:paragraph -->\s*<p>' . $mark . '<\/p>\s*<!-- \/wp:paragraph -->/s', '', $content, 1, $count );
			if ( ! $count ) {
				$new = preg_replace( '/\s*<p>' . $mark . '<\/p>/s', '', $content, 1, $count );
			}
			if ( ! $count ) {
				// Marker dropped by the editor: match the label and address.
				$mark = '<strong>' . preg_quote( esc_html( FXIL_Settings::label() ), '/' ) . '<\/strong>\s*<a\b[^>]*href=(["\'])' . preg_quote( esc_url( $entry['url'] ), '/' ) . '\1[^>]*>.*?<\/a>';
				$new  = preg_replace( '/\s*<!-- wp:paragraph -->\s*<p>' . $mark . '<\/p>\s*<!-- \/wp:paragraph -->/s', '', $content, 1, $count );
				if ( ! $count ) {
					$new = preg_replace( '/\s*<p>' . $mark . '<\/p>/s', '', $content, 1, $count );
				}
			}
			if ( $count ) {
				$content = (string) $new;
				$saved   = self::save( $source, $content );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}
			update_post_meta( $source_id, self::META_LOG, array_values( $log ) );
			do_action( 'fxil_link_removed', $source_id, $entry );
			return true;
		}
		$pattern = '/<a\b[^>]*\bdata-fxil=(["\'])' . preg_quote( $id, '/' ) . '\1[^>]*>(.*?)<\/a>/is';
		$new     = preg_replace( $pattern, '$2', $content, 1, $count );
		if ( ! $count ) {
			// The editor may have dropped our marker: match the address and words instead.
			$pattern = '/<a\b[^>]*\bhref=(["\'])' . preg_quote( esc_url( $entry['url'] ), '/' ) . '\1[^>]*>(' . preg_quote( esc_html( $entry['anchor'] ), '/' ) . '|' . preg_quote( $entry['anchor'], '/' ) . ')<\/a>/is';
			$new     = preg_replace( $pattern, '$2', $content, 1, $count );
		}
		if ( $count ) {
			$saved = self::save( $source, (string) $new );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		// Gone already (removed by hand) or removed now: drop it from the log either way.
		update_post_meta( $source_id, self::META_LOG, array_values( $log ) );
		do_action( 'fxil_link_removed', $source_id, $entry );
		return true;
	}

	/**
	 * Save new content without changing anything else about the post.
	 *
	 * @param WP_Post $post    Post.
	 * @param string  $content New content.
	 * @return true|WP_Error
	 */
	private static function save( $post, $content ) {
		$keep = ! empty( FXIL_Settings::get()['keep_date'] );
		$date = array( $post->post_modified, $post->post_modified_gmt );
		$fix  = function ( $data, $postarr ) use ( $post, $date ) {
			if ( isset( $postarr['ID'] ) && (int) $postarr['ID'] === (int) $post->ID ) {
				$data['post_modified']     = $date[0];
				$data['post_modified_gmt'] = $date[1];
			}
			return $data;
		};
		if ( $keep ) {
			add_filter( 'wp_insert_post_data', $fix, 99, 2 );
		}

		$result = wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => wp_slash( $content ),
			),
			true
		);
		if ( $keep ) {
			remove_filter( 'wp_insert_post_data', $fix, 99 );
		}
		FXIL_Index::flush();
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * One post's log.
	 *
	 * @param int $post_id Post.
	 * @return array[]
	 */
	public static function log( $post_id ) {
		$log = get_post_meta( $post_id, self::META_LOG, true );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	/**
	 * Every link added by the plugin, newest first.
	 *
	 * @return array[] Entries with 'source' added.
	 */
	public static function all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META_LOG ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			foreach ( (array) maybe_unserialize( $row->meta_value ) as $entry ) {
				if ( is_array( $entry ) && isset( $entry['id'] ) ) {
					$entry['source'] = (int) $row->post_id;
					$out[]           = $entry;
				}
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['time'] <=> $a['time'];
			}
		);
		return $out;
	}
}
