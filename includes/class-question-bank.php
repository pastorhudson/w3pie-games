<?php
/**
 * Shared question bank: the FCC amateur exam question pools.
 *
 * Every W3PIE game reads questions through this class, so a new pool only
 * needs a new data/pools/<level>.json file.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the pools and offers game-friendly views of them.
 */
class Question_Bank {

	/** Levels in exam order. */
	const LEVELS = array( 'technician', 'general', 'extra' );

	/** Default link to a question's explanation. Placeholders: {pool}, {section}, {id}. */
	const DEFAULT_HAMSTUDY_TEMPLATE = 'https://hamstudy.org/browse/{pool}/{section}';

	/** @var string */
	private $dir;

	/** @var array<string,array> */
	private $pools = array();

	/**
	 * @param string $dir Folder that holds <level>.json pool files.
	 */
	public function __construct( $dir ) {
		$this->dir = rtrim( $dir, '/\\' );
	}

	/**
	 * Human label for a level.
	 *
	 * @param string $level Level slug.
	 * @return string
	 */
	public static function level_label( $level ) {
		$labels = array(
			'technician' => 'Technician',
			'general'    => 'General',
			'extra'      => 'Extra',
		);
		return isset( $labels[ $level ] ) ? $labels[ $level ] : ucfirst( (string) $level );
	}

	/**
	 * Decoded pool data for a level.
	 *
	 * @param string $level Level slug.
	 * @return array
	 * @throws \InvalidArgumentException When the level or its file is missing.
	 */
	public function pool( $level ) {
		if ( ! in_array( $level, self::LEVELS, true ) ) {
			throw new \InvalidArgumentException( 'Unknown level: ' . $level );
		}
		if ( ! isset( $this->pools[ $level ] ) ) {
			$file = $this->dir . '/' . $level . '.json';
			if ( ! is_readable( $file ) ) {
				throw new \InvalidArgumentException( 'Missing pool file: ' . $file );
			}
			$data = json_decode( (string) file_get_contents( $file ), true );
			if ( ! is_array( $data ) || empty( $data['questions'] ) ) {
				throw new \InvalidArgumentException( 'Bad pool file: ' . $file );
			}
			$this->pools[ $level ] = $data;
		}
		return $this->pools[ $level ];
	}

	/**
	 * The question's pool section, e.g. T1A for T1A01.
	 *
	 * @param string $id Question id.
	 * @return string
	 */
	public static function section_of( $id ) {
		return substr( (string) $id, 0, 3 );
	}

	/**
	 * Turn an answer into crossword letters, or null when it can't go in a grid.
	 *
	 * Letters and digits are kept and spaces, hyphens and apostrophes dropped.
	 * Answers whose meaning would change without their punctuation (2.8 kHz,
	 * -43 dB, 1/4 wave), answers with symbols, and answers that point at the
	 * other choices are rejected.
	 *
	 * @param string $answer Correct answer text.
	 * @param int    $min    Shortest grid answer.
	 * @param int    $max    Longest grid answer.
	 * @return string|null
	 */
	public static function grid_answer( $answer, $min = 3, $max = 15 ) {
		$answer = trim( preg_replace( '/\s+/u', ' ', (string) $answer ) );
		$answer = str_replace( array( '’', '‘' ), "'", $answer );

		if ( preg_match( '/\b(all|none|both|either|neither)\b.*\b(choices|these|above|answers)\b/i', $answer ) ) {
			return null;
		}
		// Answers that name other choices: "A and C", "Both A and B", "Answers B and D".
		if ( preg_match( '/\b[A-D](,? (and|or) [A-D])+\b/', $answer ) || preg_match( '/^(answers?|choices?) [A-D]\b/i', $answer ) ) {
			return null;
		}
		// Only plain letters, digits, spaces, hyphens, apostrophes and thousands commas.
		if ( ! preg_match( "/^[A-Za-z0-9 '\\-,]+$/", $answer ) ) {
			return null;
		}
		// A comma is fine only inside a number like 1,500.
		if ( preg_match( '/,(?!\d{3}\b)|(?<!\d),/', $answer ) ) {
			return null;
		}
		// A hyphen right before a digit at the start of a token reads as minus.
		if ( preg_match( '/(^|\s)-\s*\d/', $answer ) ) {
			return null;
		}
		$letters = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $answer ) );
		$len     = strlen( $letters );
		if ( $len < $min || $len > $max ) {
			return null;
		}
		// Need at least one letter; a bare number is a poor crossword entry.
		if ( ! preg_match( '/[A-Z]/', $letters ) ) {
			return null;
		}
		return $letters;
	}

	/**
	 * Word lengths shown after a clue, e.g. "3,3" for THE FCC or "2-5,4,4".
	 *
	 * @param string $answer Display answer.
	 * @return string
	 */
	public static function enumeration( $answer ) {
		$parts = array();
		foreach ( preg_split( '/\s+/', trim( (string) $answer ) ) as $token ) {
			$pieces = array();
			foreach ( explode( '-', $token ) as $piece ) {
				$n = strlen( preg_replace( '/[^A-Za-z0-9]/', '', $piece ) );
				if ( $n > 0 ) {
					$pieces[] = $n;
				}
			}
			if ( $pieces ) {
				$parts[] = implode( '-', $pieces );
			}
		}
		return implode( ',', $parts );
	}

	/**
	 * Shorten an exam question into a clue.
	 *
	 * @param string $question Question text.
	 * @param int    $max      Longest clue in characters.
	 * @return string
	 */
	public static function shorten_clue( $question, $max = 160 ) {
		$clue = trim( preg_replace( '/\s+/u', ' ', (string) $question ) );
		$clue = preg_replace( '/^Which of the following\s+/i', 'Which ', $clue );
		$clue = preg_replace( '/\s*\?$/', '?', $clue );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $clue ) > $max : strlen( $clue ) > $max ) {
			$cut  = function_exists( 'mb_substr' ) ? mb_substr( $clue, 0, $max - 1 ) : substr( $clue, 0, $max - 1 );
			$last = strrpos( $cut, ' ' );
			if ( false !== $last && $last > $max / 2 ) {
				$cut = substr( $cut, 0, $last );
			}
			$clue = rtrim( $cut, " ,;:" ) . '…';
		}
		return $clue;
	}

	/**
	 * Questions from a level that can be crossword entries.
	 *
	 * @param string $level Level slug.
	 * @param int    $min   Shortest grid answer.
	 * @param int    $max   Longest grid answer.
	 * @return array<int,array{id:string,section:string,clue:string,display:string,grid:string}>
	 */
	public function crossword_candidates( $level, $min = 3, $max = 15 ) {
		$pool = $this->pool( $level );
		$out  = array();
		foreach ( $pool['questions'] as $q ) {
			if ( ! empty( $q['figure'] ) ) {
				continue; // The clue would need a diagram.
			}
			$grid = self::grid_answer( $q['answer'], $min, $max );
			if ( null === $grid ) {
				continue;
			}
			// Skip clues that give the answer away.
			if ( false !== stripos( $q['question'], $q['answer'] ) ) {
				continue;
			}
			$out[] = array(
				'id'      => $q['id'],
				'section' => self::section_of( $q['id'] ),
				'clue'    => self::shorten_clue( $q['question'] ),
				'display' => $q['answer'],
				'choices' => $q['choices'] ?? array(),
				'grid'    => $grid,
			);
		}
		return $out;
	}

	/**
	 * Link to a question's explanation on hamstudy.org.
	 *
	 * @param string $pool_code hamstudy.org pool code, e.g. E2_2026.
	 * @param string $id        Question id.
	 * @param string $template  URL template with {pool}, {section} and {id}.
	 * @return string
	 */
	public static function explanation_url( $pool_code, $id, $template = self::DEFAULT_HAMSTUDY_TEMPLATE ) {
		if ( '' === trim( (string) $template ) ) {
			$template = self::DEFAULT_HAMSTUDY_TEMPLATE;
		}
		return strtr(
			$template,
			array(
				'{pool}'    => rawurlencode( (string) $pool_code ),
				'{section}' => rawurlencode( self::section_of( $id ) ),
				'{id}'      => rawurlencode( (string) $id ),
			)
		);
	}
}
