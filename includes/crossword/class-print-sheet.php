<?php
/**
 * Lays out a crossword as a printable PDF in an old newspaper style: a
 * masthead with the club's name, a black-and-white grid with numbered
 * squares, and ruled columns of Across and Down clues.
 *
 * Pure PHP apart from the PDF writer, so it can be tested without WordPress.
 *
 * @package W3PIE_Games
 */

namespace W3PIE\Games\Crossword;

use W3PIE\Games\Pdf\Pdf_Document;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the printed page.
 */
class Print_Sheet {

	const MARGIN  = 36;
	const GUTTER  = 14;
	const CLUE_PT = 8.6;
	const LEADING = 10.2;

	/** @var Pdf_Document */
	private $pdf;

	/** @var array Puzzle data. */
	private $puzzle;

	/** @var array Club details and labels. */
	private $brand;

	/**
	 * @param array $puzzle Puzzle data.
	 * @param array $brand  club (name), call (call sign), place, site (address to show),
	 *                      logo (picture file path or ''), date (formatted week date).
	 */
	public function __construct( array $puzzle, array $brand ) {
		$this->puzzle = $puzzle;
		$this->brand  = array_merge(
			array(
				'club'  => '',
				'call'  => 'W3PIE',
				'place' => '',
				'site'  => '',
				'logo'  => '',
				'date'  => $puzzle['weekStart'],
			),
			$brand
		);
		$this->pdf    = new Pdf_Document();
	}

	/**
	 * Letters of the solution by cell, "row,col" => letter.
	 *
	 * @param array $puzzle Puzzle data.
	 * @return array
	 */
	public static function cells( array $puzzle ) {
		$cells = array();
		foreach ( $puzzle['entries'] as $e ) {
			for ( $i = 0; $i < $e['length']; $i++ ) {
				$r                     = $e['row'] + ( 'down' === $e['direction'] ? $i : 0 );
				$c                     = $e['col'] + ( 'across' === $e['direction'] ? $i : 0 );
				$cells[ $r . ',' . $c ] = substr( $e['answer'], $i, 1 );
			}
		}
		return $cells;
	}

	/**
	 * The finished PDF.
	 *
	 * @param bool $with_answers Add a solution page.
	 * @return string
	 */
	public function render( $with_answers = false ) {
		$p = $this->pdf;
		$p->set_title( $this->title() );
		$p->add_page();
		$top = $this->masthead();

		$content_w = $p->width - 2 * self::MARGIN;
		$bottom    = $p->height - self::MARGIN - 26; // Room for the footer.

		// Grid in the top right, as in a newspaper, clues flowing round it.
		$size   = max( (int) $this->puzzle['rows'], (int) $this->puzzle['cols'] );
		$cell   = min( 20.0, floor( 300 / max( 1, $size ) * 10 ) / 10 );
		$grid_w = $cell * $this->puzzle['cols'];
		$grid_h = $cell * $this->puzzle['rows'];
		$grid_x = $p->width - self::MARGIN - $grid_w;
		$this->grid( $grid_x, $top + 4, $cell, false );

		$side_w   = $content_w - $grid_w - self::GUTTER;
		$under    = $top + 4 + $grid_h + 14;
		$col_w    = ( $content_w - 2 * self::GUTTER ) / 3;
		$regions  = array();
		$regions[] = array( self::MARGIN, $top + 4, $side_w, $under - 6 );
		for ( $i = 0; $i < 3; $i++ ) {
			$regions[] = array( self::MARGIN + $i * ( $col_w + self::GUTTER ), $under, $col_w, $bottom );
		}
		$p->line( $grid_x - self::GUTTER / 2, $top + 4, $grid_x - self::GUTTER / 2, $under - 8, 0.4 );
		$p->line( self::MARGIN, $under - 6, $p->width - self::MARGIN, $under - 6, 0.4 );
		for ( $i = 1; $i < 3; $i++ ) {
			$x = self::MARGIN + $i * ( $col_w + self::GUTTER ) - self::GUTTER / 2;
			$p->line( $x, $under, $x, $bottom, 0.4 );
		}

		$this->clues( $regions, $bottom );
		if ( $with_answers ) {
			$this->solution();
		}
		$total = $p->page_count();
		for ( $n = 1; $n <= $total; $n++ ) {
			$p->go_to_page( $n );
			$this->footer( $n, $total );
		}
		return $p->output();
	}

	/**
	 * Document title.
	 *
	 * @return string
	 */
	private function title() {
		return sprintf( 'The %s Crossword: %s Exam, %s', $this->brand['call'], $this->puzzle['levelLabel'], $this->brand['date'] );
	}

	/**
	 * Masthead across the top of the first page.
	 *
	 * @return float Y where the body starts.
	 */
	private function masthead() {
		$p     = $this->pdf;
		$left  = self::MARGIN;
		$right = $p->width - self::MARGIN;
		$mid   = $p->width / 2;
		$y     = self::MARGIN;

		// Edition line.
		$p->set_font( 'Times-Italic', 8.5 );
		$p->text( $left, $y + 8, sprintf( 'Vol. %s · No. %s', substr( $this->puzzle['week'], 0, 4 ), ltrim( substr( $this->puzzle['week'], 6 ), '0' ) ) );
		$p->text( $mid, $y + 8, 'Weekly Ham Exam Puzzle', 'center' );
		$p->text( $right, $y + 8, 'Printed Edition', 'right' );
		$p->line( $left, $y + 12, $right, $y + 12, 0.5 );

		// Ears: logo on the left, level on the right.
		$ear_w = 86;
		$ear_t = $y + 18;
		$ear_h = 64;
		$p->rect( $left, $ear_t, $ear_w, $ear_h, null, 0.75 );
		if ( ! $this->brand['logo'] || ! $p->image( $this->brand['logo'], $left + 6, $ear_t + 5, $ear_w - 12, $ear_h - 10 ) ) {
			$p->set_font( 'Times-Bold', 17 );
			$p->text( $left + $ear_w / 2, $ear_t + 30, $this->brand['call'], 'center' );
			$p->set_font( 'Times-Italic', 7.5 );
			$p->text( $left + $ear_w / 2, $ear_t + 44, 'Amateur Radio', 'center' );
		}
		$p->rect( $right - $ear_w, $ear_t, $ear_w, $ear_h, null, 0.75 );
		$p->set_font( 'Times-Roman', 7 );
		$p->spaced_text_center( $right - $ear_w / 2, $ear_t + 13, 'THIS WEEK', 1.2 );
		$p->set_font( 'Times-Bold', 15 );
		$p->text( $right - $ear_w / 2, $ear_t + 33, $this->puzzle['levelLabel'], 'center' );
		$p->set_font( 'Times-Italic', 7.5 );
		$p->text( $right - $ear_w / 2, $ear_t + 46, 'Exam questions', 'center' );
		$p->set_font( 'Times-Roman', 6.5 );
		$p->text( $right - $ear_w / 2, $ear_t + 56, $this->pool_years(), 'center' );

		// Nameplate.
		$title = 'The ' . $this->brand['call'] . ' Crossword';
		$size  = 40;
		$space = $right - $left - 2 * $ear_w - 20;
		while ( $size > 20 && $p->text_width( $title, 'Times-Bold', $size ) > $space ) {
			--$size;
		}
		$p->set_font( 'Times-Bold', $size );
		$p->text( $mid, $ear_t + 38, $title, 'center' );
		if ( '' !== $this->brand['club'] ) {
			$line = strtoupper( $this->brand['club'] . ( '' !== $this->brand['place'] ? ' · ' . $this->brand['place'] : '' ) );
			$pt   = 8.5;
			while ( $pt > 6 && $p->text_width( $line, 'Times-Roman', $pt ) + 1.5 * strlen( $line ) > $space ) {
				$pt -= 0.25;
			}
			$p->set_font( 'Times-Roman', $pt );
			$p->spaced_text_center( $mid, $ear_t + 56, $line, 1.5 );
		}

		// Double rule and dateline.
		$y = $ear_t + $ear_h + 8;
		$p->line( $left, $y, $right, $y, 2.2 );
		$p->line( $left, $y + 3, $right, $y + 3, 0.5 );
		$p->set_font( 'Times-Roman', 9 );
		$p->text( $left, $y + 14, 'Week of ' . $this->brand['date'] );
		$p->set_font( 'Times-Bold', 9 );
		$p->text( $mid, $y + 14, $this->puzzle['levelLabel'] . ' Exam Crossword', 'center' );
		$p->set_font( 'Times-Roman', 9 );
		$p->text( $right, $y + 14, $this->brand['site'], 'right' );
		$p->line( $left, $y + 19, $right, $y + 19, 0.5 );
		return $y + 26;
	}

	/**
	 * Years in the pool name, such as "2026-2030 pool".
	 *
	 * @return string
	 */
	private function pool_years() {
		$name = isset( $this->puzzle['pool']['name'] ) ? (string) $this->puzzle['pool']['name'] : '';
		return preg_match( '/(\d{4})\s*[-–]\s*(\d{4})/u', $name, $m ) ? $m[1] . '-' . $m[2] . ' pool' : 'NCVEC pool';
	}

	/**
	 * Draw the grid.
	 *
	 * @param float $x       Left.
	 * @param float $y       Top.
	 * @param float $cell    Square size.
	 * @param bool  $letters Fill in the answers.
	 */
	private function grid( $x, $y, $cell, $letters ) {
		$p       = $this->pdf;
		$cells   = self::cells( $this->puzzle );
		$numbers = array();
		foreach ( $this->puzzle['entries'] as $e ) {
			$numbers[ $e['row'] . ',' . $e['col'] ] = $e['number'];
		}
		$rows = (int) $this->puzzle['rows'];
		$cols = (int) $this->puzzle['cols'];
		for ( $r = 0; $r < $rows; $r++ ) {
			for ( $c = 0; $c < $cols; $c++ ) {
				$cx = $x + $c * $cell;
				$cy = $y + $r * $cell;
				$k  = $r . ',' . $c;
				if ( ! isset( $cells[ $k ] ) ) {
					$p->rect( $cx, $cy, $cell, $cell, 0.0, 0.5 );
					continue;
				}
				$p->rect( $cx, $cy, $cell, $cell, null, 0.5 );
				if ( isset( $numbers[ $k ] ) ) {
					$p->set_font( 'Times-Roman', max( 4.5, $cell * 0.3 ) );
					$p->text( $cx + 1.2, $cy + max( 4.5, $cell * 0.3 ) * 0.85 + 0.6, (string) $numbers[ $k ] );
				}
				if ( $letters ) {
					$p->set_font( 'Times-Bold', $cell * 0.6 );
					$p->text( $cx + $cell / 2, $cy + $cell * 0.82, $cells[ $k ], 'center' );
				}
			}
		}
		$p->rect( $x, $y, $cols * $cell, $rows * $cell, null, 1.6 );
	}

	/**
	 * Flow the clues through the regions, adding pages as needed.
	 *
	 * @param array $regions Regions: left, top, width, bottom.
	 * @param float $bottom  Lowest line on a continuation page.
	 */
	private function clues( array $regions, $bottom ) {
		$p    = $this->pdf;
		$item = array();
		foreach ( array( 'across' => 'ACROSS', 'down' => 'DOWN' ) as $dir => $heading ) {
			$item[] = array( 'heading' => $heading );
			foreach ( $this->puzzle['entries'] as $e ) {
				if ( $e['direction'] === $dir ) {
					$item[] = $e;
				}
			}
		}

		$r = 0;
		$y = $regions[0][1];
		$n = count( $item );
		for ( $i = 0; $i < $n; $i++ ) {
			$it = $item[ $i ];
			while ( true ) {
				list( $rx, $rt, $rw, $rb ) = $regions[ $r ];
				if ( isset( $it['heading'] ) ) {
					// Keep a heading with its first clue.
					$need = 16 + $this->clue_height( $item[ $i + 1 ], $rw );
				} else {
					$need = $this->clue_height( $it, $rw );
				}
				if ( $y + $need <= $rb || $y === $rt && $rw > 0 ) {
					break;
				}
				++$r;
				if ( ! isset( $regions[ $r ] ) ) {
					$regions = $this->continuation_page( $bottom );
					$r       = 0;
				}
				$y = $regions[ $r ][1];
			}
			list( $rx, $rt, $rw ) = $regions[ $r ];
			if ( isset( $it['heading'] ) ) {
				$p->set_font( 'Times-Bold', 10.5 );
				$p->spaced_text_center( $rx + $rw / 2, $y + 9, $it['heading'], 2 );
				$p->line( $rx + $rw / 2 - 30, $y + 12.5, $rx + $rw / 2 + 30, $y + 12.5, 0.5 );
				$y += 16;
			} else {
				$y = $this->draw_clue( $it, $rx, $y, $rw );
			}
		}
	}

	/**
	 * A fresh page of three columns for clues that didn't fit.
	 *
	 * @param float $bottom Lowest line.
	 * @return array Regions.
	 */
	private function continuation_page( $bottom ) {
		$p = $this->pdf;
		$p->add_page();
		$left  = self::MARGIN;
		$right = $p->width - self::MARGIN;
		$p->set_font( 'Times-Bold', 14 );
		$p->text( $p->width / 2, self::MARGIN + 12, 'The ' . $this->brand['call'] . ' Crossword, continued', 'center' );
		$p->line( $left, self::MARGIN + 18, $right, self::MARGIN + 18, 2.2 );
		$p->line( $left, self::MARGIN + 21, $right, self::MARGIN + 21, 0.5 );
		$top   = self::MARGIN + 30;
		$col_w = ( $right - $left - 2 * self::GUTTER ) / 3;
		$out   = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$out[] = array( $left + $i * ( $col_w + self::GUTTER ), $top, $col_w, $bottom );
			if ( $i ) {
				$x = $left + $i * ( $col_w + self::GUTTER ) - self::GUTTER / 2;
				$p->line( $x, $top, $x, $bottom, 0.4 );
			}
		}
		return $out;
	}

	/**
	 * Lines of one clue.
	 *
	 * @param array $e     Entry.
	 * @param float $width Column width.
	 * @return array Lines of clue text, and whether the question ID needs its own line.
	 */
	private function clue_lines( array $e, $width ) {
		$p      = $this->pdf;
		$indent = $this->indent();
		$text   = $e['clue'] . ' (' . $e['enumeration'] . ')';
		$lines  = $p->wrap( $text, $width - $indent, 'Times-Roman', self::CLUE_PT );
		$last   = end( $lines );
		$id_w   = $p->text_width( ' ' . $e['questionId'], 'Times-Italic', self::CLUE_PT - 1.4 );
		$own    = $p->text_width( $last, 'Times-Roman', self::CLUE_PT ) + $id_w > $width - $indent;
		return array( $lines, $own );
	}

	/**
	 * Height a clue takes.
	 *
	 * @param array $e     Entry.
	 * @param float $width Column width.
	 * @return float
	 */
	private function clue_height( array $e, $width ) {
		list( $lines, $own ) = $this->clue_lines( $e, $width );
		return ( count( $lines ) + ( $own ? 1 : 0 ) ) * self::LEADING + 3.5;
	}

	/**
	 * Width of the hanging clue number.
	 *
	 * @return float
	 */
	private function indent() {
		return $this->pdf->text_width( '88 ', 'Times-Bold', self::CLUE_PT ) + 1;
	}

	/**
	 * Draw one clue.
	 *
	 * @param array $e     Entry.
	 * @param float $x     Left.
	 * @param float $y     Top.
	 * @param float $width Column width.
	 * @return float Y below it.
	 */
	private function draw_clue( array $e, $x, $y, $width ) {
		$p                   = $this->pdf;
		$indent              = $this->indent();
		list( $lines, $own ) = $this->clue_lines( $e, $width );
		$p->set_font( 'Times-Bold', self::CLUE_PT );
		$p->text( $x + $indent - 3, $y + self::CLUE_PT, (string) $e['number'], 'right' );
		$p->set_font( 'Times-Roman', self::CLUE_PT );
		foreach ( $lines as $k => $line ) {
			$p->text( $x + $indent, $y + self::CLUE_PT + $k * self::LEADING, $line );
		}
		$k   = count( $lines ) - 1;
		$idx = $x + $indent + $p->text_width( end( $lines ) . ' ', 'Times-Roman', self::CLUE_PT );
		if ( $own ) {
			++$k;
			$idx = $x + $indent;
		}
		$p->set_font( 'Times-Italic', self::CLUE_PT - 1.4 );
		$p->text( $idx, $y + self::CLUE_PT + $k * self::LEADING, $e['questionId'] );
		return $y + ( $k + 1 ) * self::LEADING + 3.5;
	}

	/**
	 * Solution page.
	 */
	private function solution() {
		$p     = $this->pdf;
		$left  = self::MARGIN;
		$right = $p->width - self::MARGIN;
		$p->add_page();
		$p->set_font( 'Times-Bold', 22 );
		$p->text( $p->width / 2, self::MARGIN + 20, 'Solution', 'center' );
		$p->set_font( 'Times-Italic', 9.5 );
		$p->text( $p->width / 2, self::MARGIN + 34, 'The ' . $this->brand['call'] . ' Crossword · ' . $this->puzzle['levelLabel'] . ' Exam · Week of ' . $this->brand['date'], 'center' );
		$p->line( $left, self::MARGIN + 40, $right, self::MARGIN + 40, 2.2 );
		$p->line( $left, self::MARGIN + 43, $right, self::MARGIN + 43, 0.5 );

		$size = max( (int) $this->puzzle['rows'], (int) $this->puzzle['cols'] );
		$cell = min( 22.0, floor( 380 / max( 1, $size ) * 10 ) / 10 );
		$gx   = ( $p->width - $cell * $this->puzzle['cols'] ) / 2;
		$this->grid( $gx, self::MARGIN + 54, $cell, true );

		$y     = self::MARGIN + 54 + $cell * $this->puzzle['rows'] + 20;
		$col_w = ( $right - $left - 2 * self::GUTTER ) / 3;
		$list  = array();
		foreach ( array( 'across' => 'Across', 'down' => 'Down' ) as $dir => $label ) {
			foreach ( $this->puzzle['entries'] as $e ) {
				if ( $e['direction'] === $dir ) {
					$list[] = $e['number'] . ' ' . $label . ': ' . $e['display'] . '  (' . $e['questionId'] . ')';
				}
			}
		}
		$per = (int) ceil( count( $list ) / 3 );
		$p->set_font( 'Times-Roman', 8.5 );
		foreach ( $list as $i => $line ) {
			$col = (int) floor( $i / max( 1, $per ) );
			$row = $i % max( 1, $per );
			$p->text( $left + $col * ( $col_w + self::GUTTER ), $y + $row * 11, $line );
		}
	}

	/**
	 * Footer on one page.
	 *
	 * @param int $n     Page number.
	 * @param int $total Pages in all.
	 */
	private function footer( $n, $total ) {
		$p     = $this->pdf;
		$y     = $p->height - self::MARGIN - 12;
		$left  = self::MARGIN;
		$right = $p->width - self::MARGIN;
		$p->line( $left, $y - 10, $right, $y - 10, 0.5 );
		$p->set_font( 'Times-Italic', 7.5 );
		$pool = isset( $this->puzzle['pool']['name'] ) ? $this->puzzle['pool']['name'] : '';
		$p->text( $left, $y, 'Questions from the NCVEC ' . $pool . ' question pool (public domain). Look up any question by its ID, such as ' . $this->first_id() . ', at hamstudy.org.' );
		if ( $total > 1 ) {
			$p->text( $right, $y + 9, 'Page ' . $n . ' of ' . $total, 'right' );
		}
		if ( '' !== $this->brand['club'] ) {
			$p->text( $left, $y + 9, $this->brand['club'] . ( '' !== $this->brand['site'] ? ' · ' . $this->brand['site'] : '' ) );
		}
	}

	/**
	 * First question ID, for the footer's example.
	 *
	 * @return string
	 */
	private function first_id() {
		return isset( $this->puzzle['entries'][0]['questionId'] ) ? $this->puzzle['entries'][0]['questionId'] : 'T1A01';
	}
}
