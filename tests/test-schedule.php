<?php
use W3PIE\Games\Crossword\Schedule;

function w3pie_t( $s ) {
	return new DateTimeImmutable( $s, new DateTimeZone( 'America/New_York' ) );
}

return array(
	'week keys and Monday starts' => function () {
		T::same( '2026-W51', Schedule::week_key( w3pie_t( '2026-12-18 11:20' ) ) );
		T::same( '2026-12-14', Schedule::week_start( w3pie_t( '2026-12-18 11:20' ) )->format( 'Y-m-d' ) );
		// Sunday belongs to the week that started the Monday before.
		T::same( '2026-12-14', Schedule::week_start( w3pie_t( '2026-12-20 23:59' ) )->format( 'Y-m-d' ) );
		T::same( '2026-W53', Schedule::week_key( w3pie_t( '2027-01-01 09:00' ) ) );
		T::same( '2027-W01', Schedule::week_key( w3pie_t( '2027-01-04 00:00' ) ) );
	},

	'levels rotate one per week' => function () {
		$levels = array( 'technician', 'general', 'extra' );
		$seen   = array();
		$day    = w3pie_t( '2026-12-14 08:00' );
		for ( $i = 0; $i < 9; $i++ ) {
			$seen[] = Schedule::level_for( $day->modify( "+$i weeks" ), $levels );
		}
		for ( $i = 0; $i < 9; $i++ ) {
			T::ok( $seen[ $i ] !== $seen[ ( $i + 1 ) % 9 ] || 0 === ( $i + 1 ) % 9, "week $i differs from the next" );
			if ( $i >= 3 ) {
				T::same( $seen[ $i - 3 ], $seen[ $i ], "cycle of three at week $i" );
			}
		}
		// Rotation keeps going across the year boundary.
		T::ok( Schedule::level_for( w3pie_t( '2026-12-28' ), $levels ) !== Schedule::level_for( w3pie_t( '2027-01-04' ), $levels ), 'new year week changes level' );
		T::same( 'technician', Schedule::level_for( w3pie_t( '2026-01-05' ), $levels ), 'anchor week is the first level' );
		T::same( 'general', Schedule::level_for( w3pie_t( '2026-05-01' ), array( 'general' ) ), 'single level' );
	},

	'seeds are stable and change with the salt' => function () {
		T::same( Schedule::seed( '2026-W51', 'extra' ), Schedule::seed( '2026-W51', 'extra' ) );
		T::ok( Schedule::seed( '2026-W51', 'extra' ) !== Schedule::seed( '2026-W51', 'extra', 1 ), 'salt changes seed' );
	},
);
