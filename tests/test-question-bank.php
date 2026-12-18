<?php
use W3PIE\Games\Question_Bank;

return array(
	'pools load with current sizes and hamstudy codes' => function () {
		$bank   = w3pie_test_bank();
		$expect = array(
			'technician' => array( 409, 'E2_2026', '2026-07-01' ),
			'general'    => array( 423, 'E3_2023', '2023-07-01' ),
			'extra'      => array( 599, 'E4_2024', '2024-07-01' ),
		);
		foreach ( $expect as $level => $e ) {
			$pool = $bank->pool( $level );
			T::same( $e[0], count( $pool['questions'] ), "$level count" );
			T::same( $e[1], $pool['hamstudyPool'], "$level pool code" );
			T::same( $e[2], $pool['validFrom'], "$level valid from" );
		}
	},

	'withdrawn Extra questions are not in the pool' => function () {
		$ids = array_column( w3pie_test_bank()->pool( 'extra' )['questions'], 'id' );
		foreach ( array( 'E9E10', 'E2A13', 'E6D07', 'E4D05' ) as $gone ) {
			T::ok( ! in_array( $gone, $ids, true ), "$gone should be withdrawn" );
		}
	},

	'grid answers keep letters and digits only' => function () {
		T::same( 'THEFCC', Question_Bank::grid_answer( 'The FCC' ) );
		T::same( '10METERBANDONLY', Question_Bank::grid_answer( '10-meter band only' ) );
		T::same( 'OHMSLAW', Question_Bank::grid_answer( "Ohm's law" ) );
		T::same( '1500WATTS', Question_Bank::grid_answer( '1,500 watts' ) );
		T::same( 'CEPT', Question_Bank::grid_answer( 'CEPT' ) );
	},

	'grid answers reject meaning-changing punctuation and pointers' => function () {
		foreach ( array( '2.8 kHz', '- 43 dB', '-43 dB', '1/4 wavelength', '50 Ω', 'All these choices are correct', 'None of these choices is correct', 'Both A and B', 'A and C', 'Yes, but only', '12', 'AB', 'An answer that is far too long to fit' ) as $bad ) {
			T::same( null, Question_Bank::grid_answer( $bad ), "'$bad'" );
		}
	},

	'enumeration shows word lengths' => function () {
		T::same( '3,3', Question_Bank::enumeration( 'The FCC' ) );
		T::same( '2-5,4,4', Question_Bank::enumeration( '10-meter band only' ) );
		T::same( '4', Question_Bank::enumeration( 'CEPT' ) );
		T::same( '4,3', Question_Bank::enumeration( "Ohm's law" ) );
	},

	'clues are tidied and capped' => function () {
		T::same( 'Which frequency is in the 6-meter amateur band?', Question_Bank::shorten_clue( 'Which frequency is in the 6-meter amateur band?' ) );
		T::same( 'Which is a valid call sign?', Question_Bank::shorten_clue( 'Which of the following is a valid call sign?' ) );
		$long = Question_Bank::shorten_clue( str_repeat( 'word ', 60 ) . '?', 100 );
		T::ok( mb_strlen( $long ) <= 100, 'long clue capped' );
		T::ok( '…' === mb_substr( $long, -1 ), 'long clue ends with an ellipsis' );
	},

	'every level has plenty of crossword candidates' => function () {
		foreach ( Question_Bank::LEVELS as $level ) {
			$c = w3pie_test_bank()->crossword_candidates( $level );
			T::ok( count( $c ) >= 80, "$level has " . count( $c ) . ' candidates' );
			foreach ( $c as $item ) {
				T::ok( (bool) preg_match( '/^[A-Z0-9]{3,15}$/', $item['grid'] ), $item['id'] . ' grid ' . $item['grid'] );
				T::ok( false === strpos( $item['display'], '.' ), $item['id'] . ' has no decimal point' );
				T::same( Question_Bank::section_of( $item['id'] ), $item['section'], $item['id'] . ' section' );
			}
		}
	},

	'explanation links use the hamstudy template' => function () {
		T::same( 'https://hamstudy.org/browse/E2_2026/T1A', Question_Bank::explanation_url( 'E2_2026', 'T1A01' ) );
		T::same( 'https://hamstudy.org/browse/E4_2024/E1C10', Question_Bank::explanation_url( 'E4_2024', 'E1C10', 'https://hamstudy.org/browse/{pool}/{id}' ) );
		T::same( 'https://hamstudy.org/browse/E3_2023/G1A', Question_Bank::explanation_url( 'E3_2023', 'G1A03', '' ) );
	},
);
