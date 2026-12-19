#!/usr/bin/env python3
"""Draw the share pictures for the W3PIE games.

Writes assets/share/crossword.png and assets/share/callsign.png, 1200x630,
the size Facebook, Discord, Slack, X and text messages show for a link.
They use the plugin's icon art (assets/icon/icon.svg, from build-icons.py).

Needs cairosvg (python3 -m pip install cairosvg). Run from the repo root
after build-icons.py.
"""
import os
import re

import cairosvg

ROOT = os.path.join(os.path.dirname(__file__), '..')
ICON = os.path.join(ROOT, 'assets', 'icon', 'icon.svg')
OUT = os.path.join(ROOT, 'assets', 'share')

W, H = 1200, 630
NAVY_TOP = '#164a84'
NAVY_BOTTOM = '#0a2442'
PAPER = '#f6f0e1'
AMBER = '#f5b301'
TEAL = '#3fd0c9'
RIGHT = '#2e7d32'
PLACE = '#c9971c'
NONE = '#6b7280'
FONT = "Inter, 'DejaVu Sans', Arial, sans-serif"

GAMES = {
	'crossword': {
		'title': ['Weekly Ham Exam', 'Crossword'],
		'lines': ['Clues from the Technician, General and', 'Extra exam pools. A new puzzle every week.'],
		'extra': 'grid',
	},
	'callsign': {
		'title': ['Call Sign', 'of the Day'],
		'lines': ['Name the club member\u2019s call sign in six', 'tries. A new member every day.'],
		'extra': 'tiles',
	},
}


def icon(x, y, size):
	"""The plugin icon, placed as a nested picture."""
	with open(ICON) as f:
		svg = f.read().strip()
	svg = svg.replace('id="bg"', 'id="iconbg"').replace('url(#bg)', 'url(#iconbg)')
	return re.sub(r'^<svg [^>]*>', f'<svg x="{x}" y="{y}" width="{size}" height="{size}" viewBox="0 0 256 256">', svg)


def waves(cx, cy):
	"""Faint radio waves spreading out from the icon's antenna."""
	out = []
	for i, r in enumerate(range(260, 1400, 120)):
		op = max(0.03, 0.16 - i * 0.015)
		out.append(f'<circle cx="{cx}" cy="{cy}" r="{r}" fill="none" stroke="{TEAL}" stroke-width="10" opacity="{op:.3f}"/>')
	return ''.join(out)


def tiles(x, y):
	"""A row of game tiles spelling W3PIE, scored like the game."""
	out = []
	size, gap = 66, 10
	for i, (ch, color) in enumerate(zip('W3PIE', (RIGHT, PLACE, RIGHT, NONE, RIGHT))):
		tx = x + i * (size + gap)
		out.append(f'<rect x="{tx}" y="{y}" width="{size}" height="{size}" rx="6" fill="{color}"/>')
		out.append(f'<text x="{tx + size / 2}" y="{y + size / 2 + 15}" text-anchor="middle" font-family="{FONT}" '
			f'font-weight="800" font-size="42" fill="#fff">{ch}</text>')
	return ''.join(out)


def grid(x, y):
	"""A strip of crossword squares spelling OHMS, with a clue number."""
	out = []
	size, gap = 66, 6
	for i, ch in enumerate('OHMS'):
		tx = x + i * (size + gap)
		out.append(f'<rect x="{tx}" y="{y}" width="{size}" height="{size}" rx="3" fill="{PAPER}"/>')
		out.append(f'<text x="{tx + size / 2}" y="{y + size / 2 + 15}" text-anchor="middle" font-family="{FONT}" '
			f'font-weight="800" font-size="40" fill="{NAVY_BOTTOM}">{ch}</text>')
	out.append(f'<text x="{x + 5}" y="{y + 16}" font-family="{FONT}" font-weight="700" font-size="13" fill="{NAVY_BOTTOM}">7</text>')
	return ''.join(out)


def share_svg(game):
	g = GAMES[game]
	ix, iy, isize = 70, 150, 330
	parts = [
		f'<svg xmlns="http://www.w3.org/2000/svg" width="{W}" height="{H}" viewBox="0 0 {W} {H}">',
		'<defs><linearGradient id="sky" x1="0" y1="0" x2="1" y2="1">'
		f'<stop offset="0" stop-color="{NAVY_TOP}"/><stop offset="1" stop-color="{NAVY_BOTTOM}"/>'
		'</linearGradient></defs>',
		f'<rect width="{W}" height="{H}" fill="url(#sky)"/>',
		# Waves start at the icon's antenna tip (about 3/4 across, 1/5 down the icon).
		waves(ix + isize * 0.73, iy + isize * 0.2),
		f'<rect x="0" y="{H - 14}" width="{W}" height="14" fill="{AMBER}"/>',
		icon(ix, iy, isize),
	]
	tx = 470
	parts.append(f'<text x="{tx}" y="118" font-family="{FONT}" font-weight="800" font-size="30" '
		f'letter-spacing="6" fill="{AMBER}">W3PIE GAMES</text>')
	title_size = 76 if max(len(t) for t in g['title']) < 14 else 70
	for i, line in enumerate(g['title']):
		parts.append(f'<text x="{tx - 4}" y="{205 + i * 82}" font-family="{FONT}" font-weight="800" '
			f'font-size="{title_size}" fill="{PAPER}">{line}</text>')
	for i, line in enumerate(g['lines']):
		parts.append(f'<text x="{tx}" y="{355 + i * 40}" font-family="{FONT}" font-weight="500" '
			f'font-size="29" fill="#cfe3f5">{line}</text>')
	parts.append(tiles(tx, 450) if g['extra'] == 'tiles' else grid(tx, 450))
	parts.append(f'<text x="{W - 50}" y="{H - 46}" text-anchor="end" font-family="{FONT}" font-weight="700" '
		f'font-size="28" fill="{PAPER}" opacity="0.9">w3pie.org</text>')
	parts.append('</svg>')
	return ''.join(parts)


def main():
	os.makedirs(OUT, exist_ok=True)
	for game in GAMES:
		cairosvg.svg2png(bytestring=share_svg(game).encode(), write_to=os.path.join(OUT, f'{game}.png'),
			output_width=W, output_height=H)


if __name__ == '__main__':
	main()
