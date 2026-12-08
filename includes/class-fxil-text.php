<?php
/**
 * Text helpers: words, stems, anchor phrases and a safe HTML walker.
 * No database access, so this class is easy to test on its own.
 *
 * @package FixLabs_Internal_Links
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure text helpers.
 */
class FXIL_Text {

	/**
	 * Common English words.
	 *
	 * @var string[]
	 */
	const STOPWORDS = array(
		'a', 'about', 'after', 'all', 'also', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'been', 'before', 'being', 'but', 'by',
		'can', 'could', 'did', 'do', 'does', 'doing', 'for', 'from', 'get', 'got', 'had', 'has', 'have', 'he', 'her', 'here', 'him',
		'his', 'how', 'i', 'if', 'in', 'into', 'is', 'it', 'its', 'just', 'me', 'more', 'most', 'my', 'no', 'not', 'now', 'of', 'on',
		'one', 'or', 'our', 'out', 'over', 'she', 'should', 'so', 'some', 'than', 'that', 'the', 'their', 'them', 'then', 'there',
		'these', 'they', 'this', 'those', 'through', 'to', 'too', 'up', 'us', 'very', 'was', 'we', 'were', 'what', 'when', 'where',
		'which', 'while', 'who', 'whom', 'why', 'will', 'with', 'would', 'you', 'your', 'yours', 'behind', 'beyond', 'under', 'between',
		'during', 'within', 'without', 'across', 'around', 'among', 'against', 'upon', 'toward', 'towards', 'via', 'per', 'each', 'other', 'another',
		'such', 'many', 'much', 'may', 'might', 'must', 'own', 'same', 'both', 'either', 'neither', 'still', 'yet', 'even', 'ever', 'often',
		'always', 'never', 'well', 'back', 'off', 'down', 'again', 'further', 'once', 'because', 'since', 'until', 'whether', 'though', 'although',
	);

	/**
	 * Headline filler words: never useful as link text on their own.
	 *
	 * @var string[]
	 */
	const FILLER = array(
		'ultimate', 'complete', 'comprehensive', 'definitive', 'essential', 'full', 'guide', 'guides', 'best', 'top', 'tips',
		'tricks', 'step', 'steps', 'easy', 'simple', 'quick', 'new', 'latest', 'updated', 'update', 'review', 'reviews', 'vs',
		'versus', 'everything', 'need', 'know', 'things', 'ways', 'explained', 'overview', 'introduction', 'beginners', 'beginner',
		'deep', 'dive', 'discover', 'exploring', 'explore', 'insights', 'analysis', 'look', 'inside', 'really', 'actually', 'today',
		'year', 'years', 'free', 'like', 'honest', 'take', 'story', 'untold', 'life', 'career', 'meet', 'journey', 'secrets', 'facts',
		'perfect', 'amazing', 'awesome', 'great', 'every', 'way', 'finding', 'understanding', 'inside', 'look', 'closer', 'real',
	);

	/**
	 * Lowercase, entity-decoded text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function lower( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = str_replace( array( '’', '‘', "\xC2\xA0" ), array( "'", "'", ' ' ), $text );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Words of a text, lowercase.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function words( $text ) {
		$text = preg_replace( "/'s\b/u", '', self::lower( $text ) );
		$text = str_replace( "'", '', (string) $text );
		return (array) preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * Topic stems of a text (no stopwords, no filler, no numbers).
	 *
	 * @param string $text Text.
	 * @return string[] Unique stems.
	 */
	public static function stems( $text ) {
		$skip = array_flip( array_merge( self::STOPWORDS, self::FILLER ) );
		$out  = array();
		foreach ( self::words( $text ) as $word ) {
			if ( isset( $skip[ $word ] ) || ctype_digit( $word ) || self::len( $word ) < 2 ) {
				continue;
			}
			$out[ self::stem( $word ) ] = true;
		}
		return array_keys( $out );
	}

	/**
	 * Stem counts of a long text, top $limit.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Max stems.
	 * @return array stem => count
	 */
	public static function stem_counts( $text, $limit = 30 ) {
		$skip   = array_flip( array_merge( self::STOPWORDS, self::FILLER ) );
		$counts = array();
		foreach ( self::words( $text ) as $word ) {
			if ( isset( $skip[ $word ] ) || ctype_digit( $word ) || self::len( $word ) < 3 ) {
				continue;
			}
			$stem            = self::stem( $word );
			$counts[ $stem ] = isset( $counts[ $stem ] ) ? $counts[ $stem ] + 1 : 1;
		}
		arsort( $counts );
		return array_slice( $counts, 0, $limit, true );
	}

	/**
	 * Readable word for each stem (first time it appears in the text).
	 *
	 * @param string   $text  Text.
	 * @param string[] $stems Stems wanted.
	 * @return array stem => word
	 */
	public static function stem_names( $text, $stems ) {
		$want = array_flip( $stems );
		$out  = array();
		foreach ( self::words( $text ) as $word ) {
			$stem = self::stem( $word );
			if ( isset( $want[ $stem ] ) && ! isset( $out[ $stem ] ) ) {
				$out[ $stem ] = $word;
				if ( count( $out ) === count( $want ) ) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Small English stemmer ("games", "gaming" and "game" become the same).
	 *
	 * @param string $word Lowercase word.
	 * @return string
	 */
	public static function stem( $word ) {
		$len = self::len( $word );
		if ( $len > 4 && 'ies' === substr( $word, -3 ) ) {
			$word = substr( $word, 0, -3 ) . 'y';
		} elseif ( 'sses' === substr( $word, -4 ) ) {
			$word = substr( $word, 0, -2 );
		} elseif ( $len > 3 && 's' === substr( $word, -1 ) && ! in_array( substr( $word, -2 ), array( 'ss', 'us', 'is' ), true ) ) {
			$word = substr( $word, 0, -1 );
		}
		$len = self::len( $word );
		if ( $len > 5 && 'ing' === substr( $word, -3 ) ) {
			$word = substr( $word, 0, -3 );
		} elseif ( $len > 4 && 'ed' === substr( $word, -2 ) ) {
			$word = substr( $word, 0, -2 );
		}
		if ( self::len( $word ) > 3 && 'e' === substr( $word, -1 ) ) {
			$word = substr( $word, 0, -1 );
		}
		return $word;
	}

	/**
	 * Multibyte-safe length.
	 *
	 * @param string $s String.
	 * @return int
	 */
	public static function len( $s ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s, 'UTF-8' ) : strlen( $s );
	}

	/**
	 * Main subject of a title: the part before ":", "?", " - " or " | ",
	 * without "Who is", "Meet" and similar openers.
	 * "Who Is Jean Taynton? The Untold Story..." -> "Jean Taynton".
	 *
	 * @param string $title Title.
	 * @return string '' when the title has no separator.
	 */
	public static function head( $title ) {
		$title = trim( html_entity_decode( self::strip( $title ), ENT_QUOTES, 'UTF-8' ) );
		$parts = preg_split( '/\s*(?::|\?|\s[-–—|]\s)\s*/u', $title, 2 );
		if ( ! is_array( $parts ) || 2 !== count( $parts ) || '' === trim( $parts[1] ) ) {
			return '';
		}
		return self::strip_opener( trim( $parts[0] ) );
	}

	/**
	 * Remove question and headline openers from the start of a phrase.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function strip_opener( $text ) {
		$text = preg_replace( '/^(?:how\s+(?:long|much|many|often|far|old|tall|big|fast)(?:\s+(?:is|are|does|do|did|was|were|can|should|will|to))?|how\s+to|why\s+(?:is|are|do|does|did)|when\s+(?:is|are|does|did|was)|where\s+(?:is|are|to)|can\s+you|should\s+you|is\s+it|who\s+(?:is|was|are|were)|what\s+(?:is|are|was|were|does|do)|(?:what|which|where|how\s+many)\s+\w+\s+(?:did|does|do|is|are|was|were|can)|meet|introducing|inside|the\s+story\s+of|all\s+about)\s+/iu', '', $text );
		// "Finnick Odair Win" -> "Finnick Odair": drop a trailing question verb.
		$text = preg_replace( '/\s+(?:win|won|play|played|do|did|mean|means|go|went|work|works|use|used)$/iu', '', (string) $text );
		return trim( (string) $text );
	}

	/**
	 * Clean a title for use as a phrase: drop a trailing year or bracket part.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public static function clean_title( $title ) {
		$title = trim( html_entity_decode( self::strip( $title ), ENT_QUOTES, 'UTF-8' ) );
		$title = preg_replace( '/\s*[\(\[][^\)\]]*[\)\]]\s*$/u', '', $title );
		$title = preg_replace( '/\s*(?:in\s+|for\s+)?(?:19|20)\d\d\s*$/iu', '', (string) $title );
		return self::strip_opener( trim( (string) $title, " \t.!?" ) );
	}

	/**
	 * Whether a phrase is good link text: 2-6 words with real topic words,
	 * or a single long keyword.
	 *
	 * @param string $phrase    Phrase.
	 * @param bool   $is_keyword From an SEO focus keyword.
	 * @return bool
	 */
	public static function good_phrase( $phrase, $is_keyword = false ) {
		if ( preg_match( '/[?:;|!]/u', $phrase ) ) {
			return false;
		}
		$words = self::words( $phrase );
		$count = count( $words );
		if ( $count < 1 || $count > 6 ) {
			return false;
		}
		$topic = self::stems( $phrase );
		if ( 1 === $count ) {
			return $is_keyword && 1 === count( $topic ) && self::len( $words[0] ) >= 6;
		}
		$raw = preg_split( '/\s+/u', trim( $phrase ), -1, PREG_SPLIT_NO_EMPTY );
		if ( self::is_skip( $raw[0] ) || self::is_skip( end( $raw ) ) ) {
			return false;
		}
		$caps  = count( preg_grep( '/^[A-Z0-9]{2,5}$/', $raw ) );
		$topic = count( $topic ) + $caps;
		return $topic >= 2 || ( 1 === $topic && $count <= 3 );
	}

	/**
	 * Link-text phrases for a post, best first.
	 *
	 * @param string   $title    Title.
	 * @param string[] $keywords SEO focus keywords.
	 * @param string[] $ignore   Phrases the site owner never wants used (lowercase).
	 * @return array[] Each [ phrase, weight ].
	 */
	public static function phrases( $title, $keywords = array(), $ignore = array() ) {
		$list = array();
		$add  = function ( $phrase, $weight, $is_keyword = false ) use ( &$list, $ignore ) {
			$phrase = trim( preg_replace( '/\s+/u', ' ', (string) $phrase ), " \t\"'.,!?:;" );
			if ( ! $is_keyword ) {
				$phrase = self::trim_words( $phrase );
			}
			$key = self::lower( $phrase );
			if ( '' === $phrase || isset( $list[ $key ] ) || in_array( $key, $ignore, true ) || ! self::good_phrase( $phrase, $is_keyword ) ) {
				return;
			}
			$list[ $key ] = array( $phrase, $weight );
		};

		$title_stems = self::stems( $title );
		foreach ( $keywords as $kw ) {
			// A one-word keyword ("sports") only counts when the title is about it too.
			if ( 1 === count( self::words( $kw ) ) && ! array_intersect( self::stems( $kw ), $title_stems ) ) {
				continue;
			}
			$add( $kw, 45, true );
		}
		$head = self::head( $title );
		if ( '' !== $head ) {
			$add( $head, 42 );
		}
		$clean = self::trim_words( self::clean_title( $title ) );
		if ( count( self::words( $clean ) ) <= 6 ) {
			$add( $clean, 40 );
		}

		// Core runs: 2-4 topic words in a row ("Flea Markets", "Creator Commerce"),
		// from the subject part of the title when there is one.
		$source = '' !== $head ? $head : $clean;
		$run    = array();
		$tokens = (array) preg_split( '/\s+/u', $source, -1, PREG_SPLIT_NO_EMPTY );
		$tokens[] = '|';
		foreach ( $tokens as $token ) {
			$word  = trim( $token, " \t\"'.,!?:;()|" );
			$ends  = (bool) preg_match( '/[,:;|?!]$/u', $token );
			$stop  = self::is_skip( $token );
			if ( ! $stop ) {
				$run[] = $word;
			}
			if ( $stop || $ends ) {
				if ( count( $run ) >= 2 && count( $run ) <= 4 ) {
					$add( implode( ' ', $run ), 22 + count( $run ) );
				}
				$run = array();
			}
		}
		return array_values( $list );
	}

	/**
	 * Whether a title word is a stop or filler word. Short all-caps words
	 * ("US", "UK", "PC") are names, not stop words.
	 *
	 * @param string $token Word as written.
	 * @return bool
	 */
	public static function is_skip( $token ) {
		static $skip = null;
		if ( null === $skip ) {
			$skip = array_flip( array_merge( self::STOPWORDS, self::FILLER ) );
		}
		$word = trim( $token, " \t\"'.,!?:;()|" );
		if ( '' === $word ) {
			return true;
		}
		if ( preg_match( '/^[A-Z0-9]{2,5}$/', $word ) && ! ctype_digit( $word ) ) {
			return false;
		}
		$lower = self::lower( $word );
		return isset( $skip[ $lower ] ) || ctype_digit( $lower );
	}

	/**
	 * Drop filler and stop words from both ends ("Best Flea Markets in Denver" -> "Flea Markets in Denver").
	 *
	 * @param string $phrase Phrase.
	 * @return string
	 */
	public static function trim_words( $phrase ) {
		$words = preg_split( '/\s+/u', trim( $phrase ), -1, PREG_SPLIT_NO_EMPTY );
		while ( $words && self::is_skip( $words[0] ) ) {
			array_shift( $words );
		}
		while ( $words && self::is_skip( end( $words ) ) ) {
			array_pop( $words );
		}
		return implode( ' ', (array) $words );
	}

	/**
	 * Regex for a phrase in HTML text: case-insensitive, whole words, allows a plural
	 * ending, any spacing and any apostrophe style.
	 *
	 * @param string $phrase Phrase.
	 * @return string
	 */
	public static function pattern( $phrase ) {
		$parts = preg_split( '/\s+/u', trim( $phrase ), -1, PREG_SPLIT_NO_EMPTY );
		$quote = array();
		foreach ( (array) $parts as $part ) {
			$base = preg_replace( '/(?<=[^s])(?:es|s)$/iu', '', $part );
			$base = ( null === $base || self::len( $base ) < 3 ) ? $part : $base;
			$q    = preg_quote( $base, '/' );
			$q    = str_replace( array( "'", '’' ), "(?:'|’|&#8217;|&#039;|&#39;|&rsquo;)", $q );
			$q    = str_replace( '&', '(?:&|&amp;|&#038;|&#38;)', $q );
			// Allow the plural or singular of every word ("flea market" finds "flea markets").
			$quote[] = $q . ( preg_match( '/[\p{L}]$/u', $base ) ? '(?:es|s)?' : '' );
		}
		return '/(?<![\p{L}\p{N}&#])(' . implode( '(?:\s|&nbsp;|&#160;|-|‑|–)+', $quote ) . ')(?![\p{L}\p{N}])/iu';
	}

	/**
	 * Walk post HTML and act on the first place a phrase appears as plain text
	 * where a link can safely go.
	 *
	 * Skipped: existing links, headings, captions, code, buttons, scripts,
	 * shortcodes, and in block content anything outside paragraph and list blocks.
	 *
	 * @param string      $html   Post content.
	 * @param string      $phrase Phrase.
	 * @param string|null $link   null to only find; otherwise the opening <a> tag to insert.
	 * @return array|false { snippet, match } when finding; { content, match } when linking; false if not found.
	 */
	public static function walk( $html, $phrase, $link = null ) {
		$html     = (string) $html;
		$pattern  = self::pattern( $phrase );
		$is_block = false !== strpos( $html, '<!-- wp:' );
		$parts    = preg_split( '/(<!--.*?-->|<[^>]+>|\[\/?[a-zA-Z][\w-]*[^\]]*\])/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return false;
		}

		$skip_tags   = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'figcaption', 'code', 'pre', 'script', 'style', 'button', 'textarea', 'select', 'option', 'label', 'iframe', 'svg', 'math', 'title', 'caption', 'kbd', 'samp', 'noscript', 'summary', 'cite' );
		$ok_blocks   = array( 'core/paragraph', 'core/list', 'core/list-item', 'core/freeform' );
		$break_tags  = array( 'p', 'li', 'br', 'div', 'ul', 'ol', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'tr', 'td', 'th', 'figure', 'section' );
		$skip_depth  = array();
		$blocks      = array();
		$shortcodes  = array();
		$before      = '';
		$found       = null;
		$after       = '';
		$count       = count( $parts );

		for ( $i = 0; $i < $count; $i++ ) {
			$part = $parts[ $i ];
			if ( '' === $part ) {
				continue;
			}

			// Block comments.
			if ( 0 === strpos( $part, '<!--' ) ) {
				if ( preg_match( '/^<!--\s+(\/)?wp:([a-z0-9\-\/]+)(.*?)(\/)?-->$/s', $part, $m ) ) {
					$name = false === strpos( $m[2], '/' ) ? 'core/' . $m[2] : $m[2];
					if ( ! empty( $m[1] ) ) {
						array_pop( $blocks );
					} elseif ( empty( $m[4] ) ) {
						$blocks[] = $name;
					}
				}
				if ( null !== $found ) {
					break;
				}
				continue;
			}

			// Tags.
			if ( '<' === $part[0] ) {
				if ( preg_match( '/^<\s*(\/)?\s*([a-zA-Z][a-zA-Z0-9]*)/', $part, $m ) ) {
					$tag     = strtolower( $m[2] );
					$closing = ! empty( $m[1] );
					$self    = '/>' === substr( $part, -2 ) || in_array( $tag, array( 'br', 'img', 'hr', 'input', 'meta', 'link', 'source', 'wbr' ), true );
					if ( in_array( $tag, $skip_tags, true ) && ! $self ) {
						if ( $closing ) {
							if ( ! empty( $skip_depth[ $tag ] ) ) {
								--$skip_depth[ $tag ];
							}
						} else {
							$skip_depth[ $tag ] = isset( $skip_depth[ $tag ] ) ? $skip_depth[ $tag ] + 1 : 1;
						}
					}
					if ( in_array( $tag, $break_tags, true ) ) {
						if ( null !== $found ) {
							break;
						}
						$before = '';
					}
				}
				continue;
			}

			// Shortcodes.
			if ( '[' === $part[0] && preg_match( '/^\[(\/)?([a-zA-Z][\w-]*)/', $part, $m ) ) {
				$name = strtolower( $m[2] );
				if ( ! empty( $m[1] ) ) {
					$pos = array_search( $name, $shortcodes, true );
					if ( false !== $pos ) {
						$shortcodes = array_slice( $shortcodes, 0, $pos );
					}
				} elseif ( false !== stripos( $html, '[/' . $m[2] . ']' ) ) {
					$shortcodes[] = $name;
				}
				continue;
			}

			// Text.
			if ( null !== $found ) {
				$after .= $part;
				if ( self::len( $after ) > 160 ) {
					break;
				}
				continue;
			}

			$blocked = array_filter( $skip_depth ) || $shortcodes;
			if ( ! $blocked && $is_block ) {
				$inner   = end( $blocks );
				$blocked = ! $inner || ! in_array( $inner, $ok_blocks, true );
			}
			if ( $blocked || ! preg_match( $pattern, $part, $m, PREG_OFFSET_CAPTURE ) ) {
				$before .= ( empty( $skip_depth['script'] ) && empty( $skip_depth['style'] ) && ! $shortcodes ) ? $part : '';
				continue;
			}

			$offset = $m[1][1];
			$text   = $m[1][0];
			if ( null !== $link ) {
				$parts[ $i ] = substr( $part, 0, $offset ) . $link . $text . '</a>' . substr( $part, $offset + strlen( $text ) );
				return array(
					'content' => implode( '', $parts ),
					'match'   => html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ),
				);
			}
			$found = array( $before . substr( $part, 0, $offset ), $text );
			$after = substr( $part, $offset + strlen( $text ) );
		}

		if ( null === $found ) {
			return false;
		}
		$pre  = html_entity_decode( $found[0], ENT_QUOTES, 'UTF-8' );
		$post = html_entity_decode( $after, ENT_QUOTES, 'UTF-8' );
		// Classic editor paragraphs are separated by blank lines.
		$cut  = preg_split( '/\n\s*\n/u', $pre );
		$pre  = (string) end( $cut );
		$cut  = preg_split( '/\n\s*\n/u', $post );
		$post = (string) $cut[0];
		$pre  = preg_replace( '/\s+/u', ' ', $pre );
		$post = preg_replace( '/\s+/u', ' ', $post );
		// Cut at whole words.
		$pre  = self::len( $pre ) > 110 ? '…' . ltrim( (string) preg_replace( '/^\S*\s/u', '', self::cut( $pre, -110 ) ) ) : ltrim( $pre );
		$post = self::len( $post ) > 110 ? rtrim( (string) preg_replace( '/\s\S*$/u', '', self::cut( $post, 110 ) ) ) . '…' : rtrim( $post );
		return array(
			'snippet' => array( $pre, html_entity_decode( $found[1], ENT_QUOTES, 'UTF-8' ), $post ),
			'match'   => html_entity_decode( $found[1], ENT_QUOTES, 'UTF-8' ),
		);
	}

	/**
	 * Insert a new paragraph after the 2nd paragraph of a post
	 * (or at the end when the post is short).
	 *
	 * @param string $html      Post content.
	 * @param string $paragraph Inner HTML of the new paragraph.
	 * @return string
	 */
	public static function insert_paragraph( $html, $paragraph ) {
		$html = (string) $html;
		if ( false !== strpos( $html, '<!-- wp:' ) ) {
			$block = "\n\n<!-- wp:paragraph -->\n<p>" . $paragraph . "</p>\n<!-- /wp:paragraph -->";
			// Find top-level closed paragraphs.
			if ( preg_match_all( '/<!--\s+(\/)?wp:([a-z0-9\-\/]+)(?:\s+\{.*?\})?\s*(\/)?-->/s', $html, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
				$depth = 0;
				$seen  = 0;
				$last  = 0;
				foreach ( $m as $tag ) {
					$closing = '' !== $tag[1][0];
					$self    = isset( $tag[3] ) && '' !== $tag[3][0];
					$end     = $tag[0][1] + strlen( $tag[0][0] );
					if ( $self ) {
						if ( 0 === $depth ) {
							$last = $end;
						}
						continue;
					}
					if ( $closing ) {
						--$depth;
						if ( 0 === $depth ) {
							$last = $end;
							if ( 'paragraph' === $tag[2][0] && ++$seen >= 2 ) {
								return substr( $html, 0, $end ) . $block . substr( $html, $end );
							}
						}
					} else {
						++$depth;
					}
				}
				if ( $last ) {
					return substr( $html, 0, $last ) . $block . substr( $html, $last );
				}
			}
			return rtrim( $html ) . $block;
		}

		// Classic editor: paragraphs are <p> tags or blank-line separated text.
		$new = "\n\n<p>" . $paragraph . "</p>\n\n";
		if ( preg_match_all( '/<\/p>/i', $html, $m, PREG_OFFSET_CAPTURE ) && count( $m[0] ) >= 2 ) {
			$end = $m[0][1][1] + 4;
			return substr( $html, 0, $end ) . $new . ltrim( substr( $html, $end ) );
		}
		$parts = preg_split( '/(\n\s*\n)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE );
		$count = 0;
		foreach ( (array) $parts as $i => $part ) {
			if ( 1 === $i % 2 ) {
				continue;
			}
			$text = trim( $part[0] );
			// Count real text paragraphs, not headings, lists, images or shortcodes.
			if ( '' !== $text && ! preg_match( '/^(<h[1-6]|<ul|<ol|<table|<figure|<img|<div|\[)/i', $text ) && ++$count >= 2 ) {
				$end = $part[1] + strlen( $part[0] );
				return substr( $html, 0, $end ) . $new . ltrim( substr( $html, $end ) );
			}
		}
		return rtrim( $html ) . $new;
	}

	/**
	 * Strip tags (works without WordPress loaded, for tests).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function strip( $text ) {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return wp_strip_all_tags( (string) $text );
		}
		return trim( (string) preg_replace( '/<[^>]*>/', '', preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text ) ) );
	}

	/**
	 * Multibyte-safe cut: positive length from the start, negative from the end.
	 *
	 * @param string $s   String.
	 * @param int    $len Length.
	 * @return string
	 */
	private static function cut( $s, $len ) {
		if ( function_exists( 'mb_substr' ) ) {
			return $len < 0 ? mb_substr( $s, $len, null, 'UTF-8' ) : mb_substr( $s, 0, $len, 'UTF-8' );
		}
		return $len < 0 ? substr( $s, $len ) : substr( $s, 0, $len );
	}
}
