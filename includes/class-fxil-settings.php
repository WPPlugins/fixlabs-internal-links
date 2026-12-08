<?php
/**
 * Settings.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin settings.
 */
class FXIL_Settings {

	const OPTION = 'fxil_settings';
	const GEN    = 'fxil_index_gen';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'   => array( 'post' ),
			'exclude_cats' => array(),
			'good_min'     => 3,
			'new_tab'      => 0,
			'keep_date'    => 1,
			'ignore'       => '',
			'label'        => 'Read also:',
		);
	}

	/**
	 * Current settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Post types checked.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array_values( array_filter( (array) self::get()['post_types'], 'post_type_exists' ) );
		return $types ? $types : array( 'post' );
	}

	/**
	 * Excluded category IDs.
	 *
	 * @return int[]
	 */
	public static function exclude_cats() {
		return array_map( 'absint', (array) self::get()['exclude_cats'] );
	}

	/**
	 * Links in needed for "Good".
	 *
	 * @return int
	 */
	public static function good_min() {
		return max( 1, min( 20, absint( self::get()['good_min'] ) ) );
	}

	/**
	 * Text before a related-reading link.
	 *
	 * @return string
	 */
	public static function label() {
		$label = trim( (string) self::get()['label'] );
		return '' !== $label ? $label : __( 'Read also:', 'fixlabs-internal-links' );
	}

	/**
	 * Phrases never used as link text (lowercase).
	 *
	 * @return string[]
	 */
	public static function ignore_phrases() {
		$lines = preg_split( '/\r\n|\r|\n/', (string) self::get()['ignore'] );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = FXIL_Text::lower( trim( $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Index generation: changes when settings that affect the index change.
	 *
	 * @return string
	 */
	public static function gen() {
		return FXIL_Index::VERSION . '.' . absint( get_option( self::GEN, 1 ) );
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Re-index everything when post types, categories or ignored phrases change.
	 *
	 * @param mixed $old Old value.
	 * @param mixed $new New value.
	 */
	public static function changed( $old, $new ) {
		$old = is_array( $old ) ? $old : array();
		$new = is_array( $new ) ? $new : array();
		foreach ( array( 'post_types', 'exclude_cats', 'ignore' ) as $key ) {
			$a = isset( $old[ $key ] ) ? $old[ $key ] : null;
			$b = isset( $new[ $key ] ) ? $new[ $key ] : null;
			if ( $a !== $b ) {
				update_option( self::GEN, absint( get_option( self::GEN, 1 ) ) + 1, false );
				return;
			}
		}
	}

	/**
	 * Sanitize the form. Safe to run twice (WordPress does that on the first save).
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$d     = self::defaults();
		$out   = array();

		$public            = array_diff( array_keys( get_post_types( array( 'public' => true ) ) ), array( 'attachment' ) );
		$types             = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$types             = array_values( array_intersect( $types, $public ) );
		$out['post_types'] = $types ? $types : $d['post_types'];

		$cats                = isset( $input['exclude_cats'] ) && is_array( $input['exclude_cats'] ) ? array_map( 'absint', $input['exclude_cats'] ) : array();
		$out['exclude_cats'] = array_values( array_filter( array_unique( $cats ) ) );

		$out['good_min']  = isset( $input['good_min'] ) ? max( 1, min( 20, absint( $input['good_min'] ) ) ) : $d['good_min'];
		$out['new_tab']   = empty( $input['new_tab'] ) ? 0 : 1;
		$out['keep_date'] = empty( $input['keep_date'] ) ? 0 : 1;
		$out['ignore']    = isset( $input['ignore'] ) ? sanitize_textarea_field( (string) $input['ignore'] ) : '';
		$out['label']     = isset( $input['label'] ) ? sanitize_text_field( (string) $input['label'] ) : $d['label'];
		return $out;
	}
}
