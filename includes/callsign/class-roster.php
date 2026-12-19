<?php
/**
 * The member list for the call sign game: names and call signs that an
 * admin types, pastes or imports. Pure functions, used by tests.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Callsign;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and cleans the member list.
 */
final class Roster {

	/** Shortest and longest call sign the board takes. */
	const MIN_LENGTH = 3;
	const MAX_LENGTH = 7;

	/** Most members kept, so the settings option stays small. */
	const MAX_MEMBERS = 1000;

	/** Longest name kept. */
	const MAX_NAME = 60;

	/**
	 * Clean call sign, or '' when it isn't one.
	 *
	 * Letters and digits only, 3 to 7 long, with at least one letter and one
	 * digit (W3PIE, KA3ABC, N3RON, K3X). Portable suffixes such as /P are not
	 * taken, since the board has no slash key.
	 *
	 * @param string $raw Raw text.
	 * @return string
	 */
	public static function clean_call( $raw ) {
		$call = strtoupper( trim( (string) $raw ) );
		if ( ! preg_match( '/^[A-Z0-9]{' . self::MIN_LENGTH . ',' . self::MAX_LENGTH . '}$/', $call ) ) {
			return '';
		}
		if ( ! preg_match( '/[A-Z]/', $call ) || ! preg_match( '/[0-9]/', $call ) ) {
			return '';
		}
		return $call;
	}

	/**
	 * Clean name: one line of plain text.
	 *
	 * @param string $raw Raw text.
	 * @return string
	 */
	public static function clean_name( $raw ) {
		$name = preg_replace( '/[\x00-\x1F\x7F<>]+/u', ' ', (string) $raw );
		$name = trim( preg_replace( '/\s+/u', ' ', $name ), " \t\"'" );
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, self::MAX_NAME ) : substr( $name, 0, self::MAX_NAME );
	}

	/**
	 * Read members from text: one member per line, the name and the call sign
	 * separated by a comma or a tab, in either order. A CSV export with more
	 * columns also works: the first column that is a call sign is the call
	 * sign, and the first other column with text in it is the name (a column
	 * holding only a number, such as a row number, is passed over). A header
	 * row, blank lines and lines starting with # are skipped.
	 *
	 * @param string $text Pasted text or file contents.
	 * @return array{members: array, skipped: string[]} Members as
	 *               [ 'name' => ..., 'call' => ... ], and the lines that were
	 *               not understood.
	 */
	public static function parse( $text ) {
		$text    = (string) $text;
		$text    = preg_replace( '/^\xEF\xBB\xBF/', '', $text ); // Byte order mark from spreadsheet exports.
		$lines   = preg_split( '/\r\n|\r|\n/', $text );
		$members = array();
		$skipped = array();
		foreach ( $lines as $n => $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			$sep    = false !== strpos( $line, "\t" ) ? "\t" : ( false !== strpos( $line, ',' ) ? ',' : ( false !== strpos( $line, ';' ) ? ';' : '' ) );
			$fields = '' === $sep ? self::split_plain( $line ) : str_getcsv( $line, $sep, '"', '\\' );
			$call   = '';
			$name   = '';
			foreach ( $fields as $field ) {
				$maybe = '' === $call ? self::clean_call( $field ) : '';
				if ( '' !== $maybe ) {
					$call = $maybe;
				} elseif ( '' === $name && '' !== self::clean_name( $field ) && ! preg_match( '/^\s*#?\d+\.?\s*$/', $field ) ) {
					$name = self::clean_name( $field );
				}
			}
			if ( '' === $call || '' === $name ) {
				if ( 0 === $n && '' === $call ) {
					continue; // Header row, such as "Name,Call sign".
				}
				$skipped[] = $line;
				continue;
			}
			$members[] = array(
				'name' => $name,
				'call' => $call,
			);
		}
		return array(
			'members' => self::clean_list( $members ),
			'skipped' => $skipped,
		);
	}

	/**
	 * Read members from the tables on a page, such as a block-editor Table
	 * block on the membership roster page.
	 *
	 * When a table's first row has a "Call" or "Call sign" column and a
	 * "Name" column, or "First" and "Last" (or "First name" and "Last name")
	 * columns, those are used, first name first. Other columns (a row
	 * number, GMRS, license class, dates) are ignored. A table
	 * without such headings is read row by row the same way as pasted lines.
	 *
	 * @param string $html Page content.
	 * @return array{members: array, skipped: string[]}
	 */
	public static function parse_tables( $html ) {
		$members = array();
		$skipped = array();
		preg_match_all( '#<table\b[^>]*>(.*?)</table>#is', (string) $html, $tables );
		foreach ( $tables[1] as $table ) {
			$rows = array();
			preg_match_all( '#<tr\b[^>]*>(.*?)</tr>#is', $table, $trs );
			foreach ( $trs[1] as $tr ) {
				preg_match_all( '#<(td|th)\b[^>]*>(.*?)</\1>#is', $tr, $cells );
				$rows[] = array_map( array( __CLASS__, 'cell_text' ), $cells[2] );
			}
			if ( ! $rows ) {
				continue;
			}
			$cols = self::header_columns( $rows[0] );
			if ( ! $cols ) {
				$lines  = array_map(
					function ( $row ) {
						return implode( "\t", $row );
					},
					$rows
				);
				$parsed  = self::parse( implode( "\n", $lines ) );
				$members = array_merge( $members, $parsed['members'] );
				$skipped = array_merge( $skipped, $parsed['skipped'] );
				continue;
			}
			foreach ( array_slice( $rows, 1 ) as $row ) {
				$parts = array();
				foreach ( $cols['name'] as $i ) {
					if ( isset( $row[ $i ] ) && '' !== $row[ $i ] ) {
						$parts[] = $row[ $i ];
					}
				}
				$name = self::clean_name( implode( ' ', $parts ) );
				$call = self::clean_call( isset( $row[ $cols['call'] ] ) ? $row[ $cols['call'] ] : '' );
				if ( '' === implode( '', $row ) ) {
					continue;
				}
				if ( '' === $name || '' === $call ) {
					$skipped[] = implode( ' | ', $row );
					continue;
				}
				$members[] = array(
					'name' => $name,
					'call' => $call,
				);
			}
		}
		return array(
			'members' => self::clean_list( $members ),
			'skipped' => $skipped,
		);
	}

	/**
	 * Plain text of a table cell.
	 *
	 * @param string $html Cell markup.
	 * @return string
	 */
	private static function cell_text( $html ) {
		$text = preg_replace( '#<br\s*/?>#i', ' ', (string) $html );
		$text = html_entity_decode( strip_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
	}

	/**
	 * Which columns hold the name and the call sign, from a heading row.
	 *
	 * @param string[] $head Heading cells.
	 * @return array{name: int[], call: int}|null
	 */
	private static function header_columns( array $head ) {
		$call  = null;
		$names = array();
		$first = null;
		$last  = null;
		foreach ( $head as $i => $text ) {
			// "First Name", "first_name", "Last:" all read as words.
			$t = trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( $text ) ) );
			if ( null === $call && preg_match( '/\bcall\b|callsign|call sign/', $t ) ) {
				$call = $i;
			} elseif ( null === $first && preg_match( '/^(first|given|fname)\b|\bfirst name\b/', $t ) ) {
				$first = $i;
			} elseif ( null === $last && preg_match( '/^(last|surname|family name|lname)\b|\blast name\b/', $t ) ) {
				$last = $i;
			} elseif ( preg_match( '/\bname\b/', $t ) ) {
				$names[] = $i;
			}
		}
		if ( null !== $first ) {
			array_unshift( $names, $first );
		}
		if ( null !== $last ) {
			$names[] = $last;
		}
		if ( null === $call || ! $names ) {
			return null;
		}
		return array(
			'name' => $names,
			'call' => $call,
		);
	}

	/**
	 * A line with no comma or tab: "Jane Doe KA3ABC" or "KA3ABC Jane Doe".
	 *
	 * @param string $line Line.
	 * @return string[] Fields.
	 */
	private static function split_plain( $line ) {
		$words = preg_split( '/\s+/', $line );
		if ( count( $words ) < 2 ) {
			return $words;
		}
		if ( '' !== self::clean_call( end( $words ) ) ) {
			$call = array_pop( $words );
			return array( implode( ' ', $words ), $call );
		}
		$call = array_shift( $words );
		return array( $call, implode( ' ', $words ) );
	}

	/**
	 * Clean a stored list: valid entries only, one per call sign (the first
	 * one wins), at most MAX_MEMBERS.
	 *
	 * @param mixed $list Stored or parsed list.
	 * @return array
	 */
	public static function clean_list( $list ) {
		$out  = array();
		$seen = array();
		foreach ( is_array( $list ) ? $list : array() as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$call = self::clean_call( isset( $m['call'] ) ? $m['call'] : '' );
			$name = self::clean_name( isset( $m['name'] ) ? $m['name'] : '' );
			if ( '' === $call || '' === $name || isset( $seen[ $call ] ) ) {
				continue;
			}
			$seen[ $call ] = true;
			$out[]         = array(
				'name' => $name,
				'call' => $call,
			);
			if ( count( $out ) >= self::MAX_MEMBERS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Members as text for the settings box, one "Name, CALL" per line.
	 *
	 * @param array $members Clean list.
	 * @return string
	 */
	public static function to_text( array $members ) {
		$lines = array();
		foreach ( $members as $m ) {
			// Quote a name with a comma so it reads back the same way.
			$name    = false !== strpos( $m['name'], ',' ) ? '"' . str_replace( '"', '""', $m['name'] ) . '"' : $m['name'];
			$lines[] = $name . ', ' . $m['call'];
		}
		return implode( "\n", $lines );
	}

	/**
	 * Merge two lists. Members in $add replace members in $list with the same
	 * call sign; new ones go at the end.
	 *
	 * @param array $list Current list.
	 * @param array $add  Members to add.
	 * @return array
	 */
	public static function merge( array $list, array $add ) {
		$by_call = array();
		foreach ( self::clean_list( $list ) as $m ) {
			$by_call[ $m['call'] ] = $m;
		}
		foreach ( self::clean_list( $add ) as $m ) {
			$by_call[ $m['call'] ] = $m;
		}
		return self::clean_list( array_values( $by_call ) );
	}
}
