#!/usr/bin/env python3
"""Draw the W3PIE Games icons.

Writes assets/icon/icon.svg (full color), icon-128x128.png and
icon-256x256.png for the WordPress Updates screen, and menu-icon.svg, a
one-color 20x20 shape that WordPress tints to match the admin menu.

Needs cairosvg (python3 -m pip install cairosvg). Run from the repo root.
"""
import math
import os

import cairosvg

OUT = os.path.join(os.path.dirname(__file__), '..', 'assets', 'icon')

NAVY_TOP = '#123d6e'
NAVY_BOTTOM = '#0a2442'
PAPER = '#f6f0e1'
INK = '#0a2442'
AMBER = '#f5b301'
TEAL = '#3fd0c9'


def arc_band(cx, cy, r_in, r_out, a0, a1):
	"""A filled ring segment between angles a0 and a1 (degrees, 0 = right, clockwise)."""
	def pt(r, a):
		t = math.radians(a)
		return cx + r * math.cos(t), cy + r * math.sin(t)
	large = 1 if abs(a1 - a0) > 180 else 0
	x0, y0 = pt(r_out, a0)
	x1, y1 = pt(r_out, a1)
	x2, y2 = pt(r_in, a1)
	x3, y3 = pt(r_in, a0)
	return (f'M{x0:.2f} {y0:.2f}A{r_out} {r_out} 0 {large} 1 {x1:.2f} {y1:.2f}'
		f'L{x2:.2f} {y2:.2f}A{r_in} {r_in} 0 {large} 0 {x3:.2f} {y3:.2f}Z')


def color_svg():
	# A 3x3 crossword reading W3 / PIE, with an antenna rising from its
	# corner square and sending out radio waves.
	cell, gap = 42, 5
	gx, gy = 40, 94
	grid = [
		['W', '3', None],
		['P', 'I', 'E'],
		[None, '', ''],
	]
	parts = []
	for r, row in enumerate(grid):
		for c, ch in enumerate(row):
			x = gx + c * (cell + gap)
			y = gy + r * (cell + gap)
			if ch is None:
				continue
			parts.append(f'<rect x="{x}" y="{y}" width="{cell}" height="{cell}" rx="4" fill="{PAPER}"/>')
			if ch:
				parts.append(
					f'<text x="{x + cell / 2}" y="{y + cell / 2 + 11}" text-anchor="middle" '
					f'font-family="DejaVu Sans, Arial, sans-serif" font-weight="700" font-size="30" '
					f'fill="{INK}">{ch}</text>')
	# Antenna: the mast stands where the top-right square would be.
	mx = gx + 2 * (cell + gap) + cell / 2
	top = 50
	parts.append(f'<rect x="{mx - 4}" y="{top}" width="8" height="{gy + cell - top}" rx="3" fill="{AMBER}"/>')
	parts.append(f'<path d="M{mx - 18} {gy + cell}L{mx} {gy + 6}L{mx + 18} {gy + cell}Z" fill="{AMBER}"/>')
	parts.append(f'<circle cx="{mx}" cy="{top}" r="10" fill="{AMBER}"/>')
	waves = []
	for r_in, r_out, color in ((22, 31, TEAL), (40, 49, TEAL)):
		waves.append(f'<path d="{arc_band(mx, top, r_in, r_out, -50, 50)}" fill="{color}"/>')
		waves.append(f'<path d="{arc_band(mx, top, r_in, r_out, 130, 230)}" fill="{color}"/>')
	return (
		'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="256" height="256">'
		'<defs><linearGradient id="bg" x1="0" y1="0" x2="0" y2="1">'
		f'<stop offset="0" stop-color="{NAVY_TOP}"/><stop offset="1" stop-color="{NAVY_BOTTOM}"/>'
		'</linearGradient></defs>'
		'<rect width="256" height="256" rx="52" fill="url(#bg)"/>'
		+ ''.join(waves) + ''.join(parts) + '</svg>\n')


def menu_svg():
	# One color, filled shapes only: WordPress repaints the fill to match the
	# admin color scheme. Three squares, a mast with a tip, and two waves.
	cx, cy = 13.5, 4.5
	shapes = [
		'<rect x="2" y="9" width="4.5" height="4.5" rx="0.6"/>',
		'<rect x="7.5" y="9" width="4.5" height="4.5" rx="0.6"/>',
		'<rect x="2" y="14.5" width="4.5" height="4.5" rx="0.6"/>',
		'<rect x="7.5" y="14.5" width="4.5" height="4.5" rx="0.6"/>',
		'<rect x="13" y="14.5" width="4.5" height="4.5" rx="0.6"/>',
		f'<rect x="{cx - 0.75}" y="{cy}" width="1.5" height="9" rx="0.5"/>',
		f'<circle cx="{cx}" cy="{cy}" r="1.6"/>',
		f'<path d="{arc_band(cx, cy, 2.8, 3.9, -55, 55)}"/>',
		f'<path d="{arc_band(cx, cy, 2.8, 3.9, 125, 235)}"/>',
	]
	return ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="20" height="20" fill="black">'
		+ ''.join(shapes) + '</svg>\n')


def main():
	os.makedirs(OUT, exist_ok=True)
	svg = color_svg()
	with open(os.path.join(OUT, 'icon.svg'), 'w') as f:
		f.write(svg)
	for size in (128, 256):
		cairosvg.svg2png(bytestring=svg.encode(), write_to=os.path.join(OUT, f'icon-{size}x{size}.png'),
			output_width=size, output_height=size)
	with open(os.path.join(OUT, 'menu-icon.svg'), 'w') as f:
		f.write(menu_svg())


if __name__ == '__main__':
	main()
