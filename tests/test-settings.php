<?php
use W3PIE\Games\Settings;

return array(
	'defaults are safe' => function () {
		$s = Settings::sanitize_values( array() );
		T::same( false, $s['crossword_auto_publish'], 'auto-publish starts off' );
		T::same( 12, $s['crossword_archive_weeks'] );
		T::same( 20, $s['crossword_words'] );
		T::same( array( 'technician', 'general', 'extra' ), $s['crossword_levels'] );
	},

	'bad input is cleaned' => function () {
		$s = Settings::sanitize_values(
			array(
				'crossword_auto_publish'  => '1',
				'crossword_archive_weeks' => '-5',
				'crossword_words'         => '500',
				'crossword_levels'        => array( 'extra', 'bogus', 'technician' ),
				'hamstudy_url_template'   => 'javascript:alert(1)',
			)
		);
		T::same( true, $s['crossword_auto_publish'] );
		T::same( 0, $s['crossword_archive_weeks'] );
		T::same( 30, $s['crossword_words'] );
		T::same( array( 'technician', 'extra' ), $s['crossword_levels'], 'exam order kept, unknown dropped' );
		T::same( 'https://hamstudy.org/browse/{pool}/{section}', $s['hamstudy_url_template'] );
		$ok = Settings::sanitize_values( array( 'hamstudy_url_template' => 'https://hamstudy.org/browse/{pool}/{id}' ) );
		T::same( 'https://hamstudy.org/browse/{pool}/{id}', $ok['hamstudy_url_template'], 'custom template kept' );
		$odd = Settings::sanitize_values( array( 'hamstudy_url_template' => 'https://x.test/{oops}"><script>' ) );
		T::same( 'https://hamstudy.org/browse/{pool}/{section}', $odd['hamstudy_url_template'], 'bad template replaced' );
		$none = Settings::sanitize_values( array( 'crossword_levels' => array() ) );
		T::same( array( 'technician', 'general', 'extra' ), $none['crossword_levels'], 'no levels falls back to all' );
	},
);
