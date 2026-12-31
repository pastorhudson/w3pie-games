<?php
/**
 * Turns pool questions into a stored crossword puzzle. Pure PHP.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Crossword;

use W3PIE\Games\Question_Bank;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the puzzle data saved with each weekly crossword.
 */
final class Puzzle_Builder {

	/** Data format version saved with each puzzle. */
	const FORMAT = 1;

	/** Keep at least this many candidates when leaving out recent questions. */
	const MIN_CANDIDATES = 60;

	/** @var Question_Bank */
	private $bank;

	/** @var Generator */
	private $generator;

	/**
	 * @param Question_Bank  $bank      Question bank.
	 * @param Generator|null $generator Layout generator.
	 */
	public function __construct( Question_Bank $bank, ?Generator $generator = null ) {
		$this->bank      = $bank;
		$this->generator = $generator ? $generator : new Generator();
	}

	/**
	 * Build one puzzle.
	 *
	 * @param string   $level      Level slug.
	 * @param string   $week_key   e.g. 2026-W51.
	 * @param string   $week_start Monday date, Y-m-d.
	 * @param int      $words      Entries wanted.
	 * @param int      $seed       Random seed.
	 * @param string[] $recent     Question ids used recently, newest puzzles first is fine.
	 * @return array
	 */
	public function build( $level, $week_key, $week_start, $words, $seed, array $recent = array() ) {
		$pool       = $this->bank->pool( $level );
		$candidates = $this->bank->crossword_candidates( $level );

		// Leave out recently used questions while enough remain.
		if ( $recent ) {
			$recent_set = array_flip( $recent );
			$fresh      = array_values(
				array_filter(
					$candidates,
					function ( $c ) use ( $recent_set ) {
						return ! isset( $recent_set[ $c['id'] ] );
					}
				)
			);
			if ( count( $fresh ) >= self::MIN_CANDIDATES ) {
				$candidates = $fresh;
			}
		}

		$layout  = $this->generator->generate( $candidates, (int) $words, (int) $seed );
		$entries = array();
		foreach ( $layout['entries'] as $e ) {
			$item      = $e['item'];
			$entries[] = array(
				'number'      => $e['number'],
				'direction'   => $e['direction'],
				'row'         => $e['row'],
				'col'         => $e['col'],
				'length'      => strlen( $e['answer'] ),
				'answer'      => $e['answer'],
				'display'     => $item['display'],
				'choices'     => $item['choices'],
				'enumeration' => Question_Bank::enumeration( $item['display'] ),
				'clue'        => $item['clue'],
				'questionId'  => $item['id'],
				'section'     => $item['section'],
			);
		}

		return array(
			'format'     => self::FORMAT,
			'key'        => $week_key . '-' . $level . '-' . $seed,
			'week'       => $week_key,
			'weekStart'  => $week_start,
			'level'      => $level,
			'levelLabel' => Question_Bank::level_label( $level ),
			'pool'       => array(
				'name'          => $pool['name'],
				'hamstudyPool'  => $pool['hamstudyPool'],
				'validFrom'     => $pool['validFrom'],
				'validUntil'    => $pool['validUntil'],
				'errataThrough' => isset( $pool['errataThrough'] ) ? $pool['errataThrough'] : null,
			),
			'seed'       => (int) $seed,
			'rows'       => $layout['rows'],
			'cols'       => $layout['cols'],
			'entries'    => $entries,
		);
	}

	/**
	 * Question ids in a puzzle.
	 *
	 * @param array $puzzle Puzzle data.
	 * @return string[]
	 */
	public static function question_ids( array $puzzle ) {
		$ids = array();
		if ( ! empty( $puzzle['entries'] ) ) {
			foreach ( $puzzle['entries'] as $e ) {
				$ids[] = $e['questionId'];
			}
		}
		return $ids;
	}
}
