<?php
/**
 * Link suggestions.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

/**
 * Finds where links should go.
 */
class FXIL_Suggest {

	const META_IGNORE = '_fxil_ignore';

	/**
	 * Word weights (rare words count more).
	 *
	 * @return array stem => weight
	 */
	private static function idf() {
		self::weights();
		return self::$idf;
	}

	/**
	 * Word weights and the words most posts use.
	 *
	 * @var array|null
	 */
	private static $idf = null;

	/**
	 * Words used in more than a quarter of posts ("genuine", "public" on a biography site).
	 *
	 * @var array
	 */
	private static $common = array();

	/**
	 * Build weights once per request.
	 */
	private static function weights() {
		if ( null !== self::$idf ) {
			return;
		}
		$data = FXIL_Index::data();
		$n    = max( 1, count( $data ) );
		$df   = array();
		foreach ( $data as $row ) {
			$stems = array_unique( array_merge( array_keys( (array) $row['idx']['tok'] ), isset( $row['idx']['tt'] ) ? (array) $row['idx']['tt'] : array() ) );
			foreach ( $stems as $stem ) {
				$df[ $stem ] = isset( $df[ $stem ] ) ? $df[ $stem ] + 1 : 1;
			}
		}
		self::$idf    = array();
		self::$common = array();
		foreach ( $df as $stem => $count ) {
			self::$idf[ $stem ] = 1 + log( $n / $count );
			if ( $n >= 20 && $count / $n > 0.25 ) {
				self::$common[ $stem ] = true;
			}
		}
	}

	/**
	 * Array filter: not a common word.
	 *
	 * @param string $stem Stem.
	 * @return bool
	 */
	public static function not_common( $stem ) {
		return ! self::is_common( $stem );
	}

	/**
	 * Whether most posts use a word.
	 *
	 * @param string $stem Stem.
	 * @return bool
	 */
	private static function is_common( $stem ) {
		self::weights();
		return isset( self::$common[ $stem ] );
	}

	/**
	 * Phrases shared by several posts ("flea markets", a keyword used on many posts).
	 * They cannot point to one post, so they are skipped.
	 *
	 * @return array lowercase phrase => true
	 */
	public static function generic() {
		static $generic = null;
		if ( null !== $generic ) {
			return $generic;
		}
		$count = array();
		$words = array();
		foreach ( FXIL_Index::data() as $row ) {
			foreach ( FXIL_Text::stems( $row['title'] ) as $stem ) {
				$words[ $stem ] = isset( $words[ $stem ] ) ? $words[ $stem ] + 1 : 1;
			}
			$seen = array();
			foreach ( (array) $row['idx']['phr'] as $item ) {
				$key = FXIL_Text::lower( $item[0] );
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ]  = true;
					$count[ $key ] = isset( $count[ $key ] ) ? $count[ $key ] + 1 : 1;
				}
			}
		}
		$generic = array();
		foreach ( $count as $key => $n ) {
			$stems = FXIL_Text::stems( $key );
			// One-word phrases ("game") are too vague when 3+ titles use that word.
			$vague = 1 === count( FXIL_Text::words( $key ) ) && $stems && isset( $words[ $stems[0] ] ) && $words[ $stems[0] ] >= 3;
			if ( $n >= 3 || $vague ) {
				$generic[ $key ] = true;
			}
		}
		return $generic;
	}

	/**
	 * A post's usable phrases, best first.
	 *
	 * @param array $idx Index.
	 * @param int   $max Max phrases.
	 * @return array[]
	 */
	public static function usable( $idx, $max ) {
		$generic = self::generic();
		$out     = array();
		foreach ( (array) $idx['phr'] as $item ) {
			if ( ! isset( $generic[ FXIL_Text::lower( $item[0] ) ] ) ) {
				$out[] = $item;
			}
		}
		return array_slice( $out, 0, $max );
	}

	/**
	 * How close two posts' topics are, 0..1.
	 *
	 * @param array $a Index of the post being linked to.
	 * @param array $b Index of the other post.
	 * @return float
	 */
	private static function similarity( $a, $b ) {
		$idf   = self::idf();
		$ta    = array_slice( array_keys( (array) $a['tok'] ), 0, 15 );
		$tb    = array_keys( (array) $b['tok'] );
		$total = 0.0;
		$hit   = 0.0;
		foreach ( $ta as $stem ) {
			if ( self::is_common( $stem ) ) {
				continue;
			}
			$w      = isset( $idf[ $stem ] ) ? $idf[ $stem ] : 1.0;
			$total += $w;
			if ( in_array( $stem, $tb, true ) ) {
				$hit += $w;
			}
		}
		return $total > 0 ? $hit / $total : 0.0;
	}

	/**
	 * Score 0..100 and its label.
	 *
	 * @param int   $weight Phrase weight.
	 * @param array $target Target index.
	 * @param array $source Source index.
	 * @return int
	 */
	private static function score( $weight, $target, $source ) {
		$score = $weight + self::similarity( $target, $source ) * 45;
		if ( array_intersect( (array) $target['cat'], (array) $source['cat'] ) ) {
			$score += 10;
		}
		return (int) min( 100, round( $score ) );
	}

	/**
	 * Label for a score.
	 *
	 * @param int $score Score.
	 * @return array { slug, text }
	 */
	public static function label( $score ) {
		if ( $score >= 70 ) {
			return array( 'strong', __( 'Strong', 'fixlabs-internal-links' ) );
		}
		if ( $score >= 50 ) {
			return array( 'good', __( 'Good', 'fixlabs-internal-links' ) );
		}
		return array( 'maybe', __( 'Possible', 'fixlabs-internal-links' ) );
	}

	/**
	 * Posts ignored for a target.
	 *
	 * @param int $target_id Target.
	 * @return int[]
	 */
	public static function ignored( $target_id ) {
		return array_map( 'intval', (array) get_post_meta( $target_id, self::META_IGNORE, true ) );
	}

	/**
	 * Posts whose content contains every word of a phrase (fast pre-filter).
	 *
	 * @param string $phrase  Phrase.
	 * @param int[]  $exclude IDs to skip.
	 * @return int[]
	 */
	private static function contains( $phrase, $exclude ) {
		global $wpdb;
		$words = preg_split( '/\s+/u', trim( $phrase ), -1, PREG_SPLIT_NO_EMPTY );
		$where = array();
		$args  = array();
		foreach ( (array) $words as $word ) {
			$word = preg_replace( "/(?:'s|’s|es|s)$/iu", '', $word );
			$word = preg_replace( "/['’].*$/u", '', (string) $word );
			if ( FXIL_Text::len( (string) $word ) < 2 ) {
				continue;
			}
			$where[] = 'post_content LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $word ) . '%';
		}
		if ( ! $where ) {
			return array();
		}
		$types = FXIL_Settings::post_types();
		$args  = array_merge( $args, $types );
		$like  = implode( ' AND ', array_fill( 0, count( $where ), 'post_content LIKE %s' ) );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// $like and $in contain only %s placeholders; the values are passed to prepare().
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE $like AND post_status = 'publish' AND post_type IN ($in) ORDER BY post_date DESC LIMIT 400", $args ) );
		return array_values( array_diff( array_map( 'intval', $ids ), $exclude ) );
	}

	/**
	 * Posts that should link TO a post, with the sentence to use.
	 *
	 * @param int    $target_id Post that needs links.
	 * @param string $custom    Optional phrase typed by the user.
	 * @param int    $limit     Max results.
	 * @return array[]
	 */
	public static function incoming( $target_id, $custom = '', $limit = 10 ) {
		$data   = FXIL_Index::data();
		$target = isset( $data[ $target_id ] ) ? $data[ $target_id ]['idx'] : null;
		if ( ! $target ) {
			$post = get_post( $target_id );
			if ( ! $post ) {
				return array();
			}
			$target = FXIL_Index::build( $post );
		}

		$phrases = '' !== trim( $custom ) ? array( array( trim( $custom ), 45 ) ) : self::usable( $target, 8 );
		$skip    = array_merge( array( (int) $target_id ), FXIL_Index::linking_to( $target_id ), self::ignored( $target_id ) );
		$limit   = (int) apply_filters( 'fxil_suggestion_limit', $limit, $target_id );
		$found   = array();
		$checked = 0;

		foreach ( $phrases as $item ) {
			list( $phrase, $weight ) = $item;
			foreach ( self::contains( $phrase, $skip ) as $source_id ) {
				if ( isset( $found[ $source_id ] ) || ! isset( $data[ $source_id ] ) || ! empty( $data[ $source_id ]['idx']['pb'] ) ) {
					continue;
				}
				if ( ++$checked > 600 ) {
					break 2;
				}
				$hit = FXIL_Text::walk( get_post_field( 'post_content', $source_id, 'raw' ), $phrase );
				if ( ! $hit ) {
					continue;
				}
				$score                = self::score( $weight, $target, $data[ $source_id ]['idx'] );
				$found[ $source_id ] = array(
					'source'  => $source_id,
					'target'  => (int) $target_id,
					'title'   => $data[ $source_id ]['title'],
					'phrase'  => $phrase,
					'match'   => $hit['match'],
					'snippet' => $hit['snippet'],
					'score'   => $score,
				);
			}
		}

		uasort(
			$found,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		return apply_filters( 'fxil_incoming_suggestions', array_slice( array_values( $found ), 0, $limit ), $target_id );
	}

	/**
	 * Posts a post should link OUT to, found in its own text.
	 *
	 * @param int    $source_id Post being written.
	 * @param string $content   Its content.
	 * @param int    $limit     Max results.
	 * @return array[]
	 */
	public static function outgoing( $source_id, $content, $limit = 5 ) {
		$data    = FXIL_Index::data();
		$plain   = FXIL_Text::lower( FXIL_Text::strip( $content ) );
		$already = FXIL_Index::link_targets( $content, $source_id );
		$source  = isset( $data[ $source_id ] ) ? $data[ $source_id ]['idx'] : array(
			'tok' => FXIL_Text::stem_counts( $plain ),
			'cat' => array(),
		);
		$found   = array();

		foreach ( $data as $id => $row ) {
			if ( $id === (int) $source_id || in_array( $id, $already, true ) ) {
				continue;
			}
			foreach ( self::usable( $row['idx'], 4 ) as $item ) {
				list( $phrase, $weight ) = $item;
				$first = FXIL_Text::words( $phrase );
				$first = $first ? preg_replace( '/(?:es|s)$/u', '', $first[0] ) : '';
				if ( '' === $first || false === strpos( $plain, (string) $first ) ) {
					continue;
				}
				$hit = FXIL_Text::walk( $content, $phrase );
				if ( $hit ) {
					$found[ $id ] = array(
						'target' => $id,
						'title'  => $row['title'],
						'match'  => $hit['match'],
						'score'  => self::score( $weight, $row['idx'], $source ),
					);
					break;
				}
			}
		}
		uasort(
			$found,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		return array_slice( array_values( $found ), 0, $limit );
	}

	/**
	 * Posts on the closest topics, for a "Read also" line when nothing mentions the post.
	 *
	 * @param int $target_id Post that needs links.
	 * @param int $limit     Max results.
	 * @return array[]
	 */
	public static function related( $target_id, $limit = 5 ) {
		$data = FXIL_Index::data();
		if ( ! isset( $data[ $target_id ] ) ) {
			return array();
		}
		$target = $data[ $target_id ]['idx'];
		$skip   = array_flip( array_merge( array( (int) $target_id ), FXIL_Index::linking_to( $target_id ), self::ignored( $target_id ) ) );
		$idf    = self::idf();
		$list   = array();
		foreach ( $data as $id => $row ) {
			if ( isset( $skip[ $id ] ) || ! empty( $row['idx']['pb'] ) ) {
				continue;
			}
			// Title words matter most: "wife", "actress", "tennis".
			$title_t = array_values( array_filter( isset( $target['tt'] ) ? (array) $target['tt'] : array(), array( __CLASS__, 'not_common' ) ) );
			$src_all = array_flip( array_merge( isset( $row['idx']['tt'] ) ? (array) $row['idx']['tt'] : array(), array_keys( (array) $row['idx']['tok'] ) ) );
			$t_total = 0.0;
			$t_hit   = 0.0;
			$t_words = array();
			foreach ( $title_t as $stem ) {
				$w        = isset( $idf[ $stem ] ) ? $idf[ $stem ] : 1.0;
				$t_total += $w;
				if ( isset( $src_all[ $stem ] ) ) {
					$t_hit    += $w;
					$t_words[] = $stem;
				}
			}
			$title_sim = $t_total > 0 ? $t_hit / $t_total : 0.0;
			// Body topics both ways, ignoring words most posts use.
			$body = ( self::similarity( $target, $row['idx'] ) + self::similarity( $row['idx'], $target ) ) / 2;
			$sim  = 0.45 * $title_sim + 0.55 * $body;
			// Shared title words alone ("women", "history") are not enough: the articles must overlap too.
			if ( $body < 0.12 ) {
				$sim = min( $sim, 0.2 );
			}
			if ( array_intersect( (array) $target['cat'], (array) $row['idx']['cat'] ) ) {
				$sim += 0.06;
			}
			if ( $sim < 0.15 ) {
				continue;
			}
			$shared = array_values( array_diff( array_intersect( array_slice( array_keys( (array) $target['tok'] ), 0, 15 ), array_keys( (array) $row['idx']['tok'] ) ), array_keys( self::$common ) ) );
			usort(
				$shared,
				function ( $a, $b ) use ( $idf ) {
					return ( isset( $idf[ $b ] ) ? $idf[ $b ] : 1 ) <=> ( isset( $idf[ $a ] ) ? $idf[ $a ] : 1 );
				}
			);
			$shared = array_values( array_unique( array_merge( $t_words, $shared ) ) );
			// One or two shared words is a hint, not a topic match.
			if ( count( $shared ) < 3 ) {
				$sim = min( $sim, 0.2 );
			}
			$list[ $id ] = array(
				'source' => $id,
				'target' => (int) $target_id,
				'title'  => $row['title'],
				'shared' => array_slice(
					array_values(
						array_filter(
							array_map(
								function ( $stem ) use ( $target ) {
									return isset( $target['nm'][ $stem ] ) ? $target['nm'][ $stem ] : '';
								},
								$shared
							)
						)
					),
					0,
					4
				),
				'score'  => (int) min( 100, round( $sim * 200 ) ),
			);
		}
		uasort(
			$list,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		return apply_filters( 'fxil_related_suggestions', array_slice( array_values( $list ), 0, $limit ), $target_id );
	}
}
