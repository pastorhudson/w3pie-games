<p align="center">
  <img src="assets/icon/icon-256x256.png" width="128" height="128" alt="W3PIE Games icon: a crossword reading W3 / PIE with an antenna sending out radio waves">
</p>

# W3PIE Games

Ham radio games for the W3PIE club site (w3pie.org), as one WordPress plugin.

| Weekly Ham Exam Crossword | Call Sign of the Day |
|---|---|
| ![Weekly Ham Exam Crossword share picture](assets/share/crossword.png) | ![Call Sign of the Day share picture](assets/share/callsign.png) |

See [Screenshots](#screenshots) for the games on w3pie.org.

The first game is a **weekly ham exam crossword**: about 20 clues taken from the
FCC amateur exam question pools. Each week moves to the next level (Technician,
General, Extra), every clue links to that question's explanation on
hamstudy.org, and players' progress is saved in their own browser.

The second game is the **daily call sign game** (Call Sign of the Day): it shows
a club member's name and players have six tries to type that member's call
sign, with each try marked like the popular word game. See
[Call sign game](#call-sign-game) below.

The plugin is built so more games can be added later. Every game shares:

- the **question bank** (`includes/class-question-bank.php`, `data/pools/`),
- the **look** (`assets/css/w3pie-games.css`: level badges, buttons, colours),
- the **progress store** (`assets/js/w3pie-games-store.js`, `window.W3PIEGames.store`),
- the **W3PIE Games** admin menu and settings page.

There is no build step. The PHP, JavaScript and CSS run as they are.

## Screenshots

The games on w3pie.org, with the ColorMag theme.

| Call Sign of the Day | Weekly crossword | Printed crossword (PDF) |
|---|---|---|
| <img src="docs/screenshots/callsign-game.png" width="260" alt="A finished Call Sign of the Day game: six tries, the answer, stats, and the Copy my result and Practice buttons"> | <img src="docs/screenshots/crossword-web.png" width="260" alt="The General Exam Crossword for the week of December 14, 2026, with two words filled in and the clue list"> | <img src="docs/screenshots/crossword-print.png" width="260" alt="The printed edition: The W3PIE Crossword masthead, clues with question IDs, and the grid"> |

## Requirements

- WordPress 6.3 or newer, with the block editor
- PHP 7.4 or newer (64-bit, as almost every host is)
- WP-Cron running (the WordPress default) so the weekly puzzle is made

## Install

1. Open the repository's **Releases** page on GitHub
   (https://github.com/pastorhudson/w3pie-games/releases) and download the
   newest `w3pie-games-<version>.zip`. Don't unzip it.
2. In WordPress go to **Plugins > Add New Plugin > Upload Plugin**, choose the zip
   and activate **W3PIE Games**. After that, updates show on the Plugins screen
   (see below). Uploading a newer zip and choosing **Replace current with
   uploaded** also works.
3. The first time, go to **Settings > Permalinks** and press **Save Changes** once,
   so the new `/crossword/` and `/crosswords/` addresses work.

### Updates from WordPress

Once a release that includes the updater is installed (the first one has to be
uploaded by hand, as above), WordPress checks this repository's GitHub
releases for newer versions. A newer release shows on **Plugins** and
**Dashboard > Updates** like any other plugin update, and **Update now**
downloads the release zip and installs it. **View details** shows the release
notes.

- WordPress checks about twice a day, and the plugin keeps GitHub's answer for
  6 hours (1 hour after a failed check). **Dashboard > Updates > Check again**
  asks GitHub straight away.
- The repository is public, so no account or token is needed.
- A copy that's a git checkout (such as the Docker setup below, which mounts this
  repository) is never offered updates, so an update can't overwrite your work.
- Optional: if the repository is ever made private, add a fine-grained GitHub
  token with read-only **Contents** access to just this repository to
  `wp-config.php`:
  `define( 'W3PIE_GAMES_GITHUB_TOKEN', 'github_pat_...' );`
  It's sent only to api.github.com and never shown.

### Release zips

A GitHub Actions workflow (`.github/workflows/release.yml`) builds the zip:

- **Every push to `main`**, including a merged pull request, runs the PHP tests
  and publishes a release named for the date in New York time, such as
  `2026.12.18`. A second release on the same day is `2026.12.18.2`. The same
  version is written into the plugin header inside the zip, so WordPress shows it.
- **Every pull request** builds a test zip, versioned like `2026.12.18-dev-pr5`, as a
  download on the workflow run (**Actions** tab, then the run, then
  **Artifacts**). GitHub wraps it in a second zip, so unzip that download once
  to get the plugin zip. Nothing is published for a pull request.

The zip holds one `w3pie-games/` folder and leaves out the development files
(`tests/`, `tools/`, `docs/`, `.github/`, `docker-compose.yml`, `uploads.ini`). To build
one by hand: `tools/build-release-zip.sh 2026.12.18 dist`.

### Icon

<p>
  <img src="assets/icon/icon-128x128.png" width="96" height="96" alt="W3PIE Games icon in color">
  &nbsp;
  <img src="assets/icon/menu-icon.svg" width="40" height="40" alt="One-color admin menu icon">
</p>

The plugin's icon is in `assets/icon/`: a crossword that reads W3 / PIE with an
antenna sending out radio waves. `menu-icon.svg` is the one-color version
WordPress tints for the admin menu; the 128px and 256px PNGs show on the
Dashboard > Updates screen. To change them, edit `tools/build-icons.py` and run
`python3 tools/build-icons.py` (it needs `python3 -m pip install cairosvg`).

## First puzzle

The plugin checks once a day. It makes the current week's puzzle if it is
missing, and the coming weeks' puzzles too (next week's by default, see
**Weeks to make ahead** below). Weeks start on Monday in the site's time zone.

To make one straight away, go to **W3PIE Games > Settings**. The table under
**This week and coming weeks** lists this week and the next four (or more, if
you make more ahead). Press **Make it now** on any of those weeks.

Puzzles are saved as posts under **W3PIE Games > Crosswords**, each dated the
Monday its week starts. While auto-publish is off, each new puzzle is a draft:
open it under **W3PIE Games → Crosswords**. Under the title, in **Crossword clues**, find the
Across or Down number and use the displayed answer to clarify the wording.
Choose **Save draft**, then **Preview** to check the grid and clues. Edits apply
only to this puzzle and its PDF. Blank fields keep the saved clue. Generating
a new grid replaces the edits. When ready:

- **This week's puzzle:** press **Publish it** in the table (or **Publish** in
  the editor).
- **A coming week's puzzle:** press **Schedule it** in the table (or
  **Schedule** in the editor). It stays hidden from visitors and goes live by
  itself at midnight on its Monday.

Editors see a reminder at the top of the dashboard while this week's puzzle,
or a coming week's, is a draft waiting for a check. To get a different grid for
a puzzle that isn't live yet, press **Make a new grid**. A new grid for a
scheduled puzzle goes back to a draft so it gets checked again, unless
auto-publish is on.

With auto-publish on, this week's puzzle publishes itself and coming weeks'
puzzles are scheduled for their Mondays, so they still stay hidden until then.

WordPress puts scheduled posts live with its own scheduler, which can run late
on a quiet site. The plugin's daily check also puts live any scheduled puzzle
whose week has started, as a backup.

## Putting the puzzle on the site

Add the **W3PIE Crossword** block to any page (for example a "Weekly Crossword"
page). It shows the newest published puzzle and changes each week by itself.
In the block's sidebar you can set a **Puzzle ID** to pin one puzzle instead.

Add the **W3PIE Crossword Archive** block to list past puzzles. Each puzzle also
has its own page at `/crossword/<name>/`, and `/crosswords/` lists them all.

Shortcodes work too, for places without blocks:

- `[w3pie_crossword]` or `[w3pie_crossword id="123"]`
- `[w3pie_crossword_archive count="10"]`

## Settings

**W3PIE Games > Settings**:

| Setting | Default | What it does |
| --- | --- | --- |
| Publish each new puzzle automatically | Off | Off: new puzzles are drafts for review. On: this week's publishes itself and coming weeks' are scheduled for their Mondays. |
| Weeks to make ahead | 1 | How many coming weeks' puzzles the daily check keeps ready, 0 to 8. 0 makes only the current week's. |
| Weeks to keep | 12 | Puzzles older than this move to the trash (WordPress keeps the trash for 30 days). 0 keeps all. |
| Words per puzzle | 20 | 8 to 30. |
| Levels to rotate | All three | Untick a level to leave it out of the rotation. |
| Explanation link | `https://hamstudy.org/browse/{pool}/{section}` | Where each clue links. See below. |
| Club name | Uniontown Amateur Radio Club | Printed under the nameplate and in the footer of the PDF. |
| Call sign | W3PIE | Printed in the masthead when there's no logo. |
| Place | Uniontown, Pennsylvania | Printed beside the club name. |
| Logo | Empty | Address of a JPEG or PNG in the Media Library for the PDF masthead. Empty uses the site logo, then the site icon, then the call sign. |

### Explanation links

hamstudy.org's address for a question's pool section is checked and works, for
example `https://hamstudy.org/browse/E2_2026/T1A` lists T1A01 to T1A11 with
their explanations. An address for a single question could not be confirmed,
so clues link to their section page by default. If hamstudy.org offers
single-question links, change the setting to use `{id}`, for example
`https://hamstudy.org/browse/{pool}/{id}`.

Pool codes: Technician `E2_2026`, General `E3_2023`, Extra `E4_2024`.

## How a puzzle is made

1. The level comes from the week number, so Technician, General and Extra take
   turns.
2. Clues are exam questions and answers are the correct choices. An answer is
   used only if it fits a grid: 3 to 15 letters and digits once spaces, hyphens
   and apostrophes are dropped. Answers that would change meaning without their
   punctuation (2.8 kHz, -43 dB), answers with symbols, answers like "All these
   choices are correct", and questions that need a diagram are skipped. That
   leaves about 95 to 130 usable questions per level.
3. Questions used in that level's previous two puzzles are avoided.
4. The grid is built from a seed made from the week and level, so the same week
   always gives the same puzzle, and everyone sees the same one.
5. After each clue, the word lengths are shown, like (3,3) for THE FCC.

Long questions are trimmed to about 160 characters, and "Which of the
following" is shortened to "Which".

## Playing

- Tap or click a square and type. Tap the same square again to switch between
  Across and Down. Arrow keys, Tab (next clue), Backspace and Space work on a
  keyboard.
- Tap a clue to jump to its word. The current clue stays above the grid on phones.
- **Check word**, **Check puzzle** and **Clear** on every puzzle. **Reveal word**
  and **Reveal puzzle** show only on past weeks' puzzles. A week ends at midnight
  on Monday morning in the site's time zone (Settings > General), and the buttons
  appear by themselves on a page that's already open when the week ends.
- Checking is animated: a highlight runs along the word (or quickly across the
  whole grid), then a red X pops on each wrong letter, or a finished, correct
  word or puzzle glows green with a little confetti. With "reduce motion" turned
  on in the visitor's device settings, the result shows at once with no
  animation.
- Progress is saved in the browser (localStorage) for each puzzle, so players
  can come back later on the same device. Nothing is sent to the server.

The answers are in the page so checking works without the server. That is fine
for a club puzzle, but it means a determined player can find them, even on the
current week's puzzle where the reveal buttons are hidden.

## Printing

Every puzzle has a **Print (PDF)** button. It opens a letter-size PDF, usually one page,
laid out like an old newspaper crossword: a W3PIE masthead with the club's logo
and name, the grid, and the clues in ruled columns. Each clue ends with its
question ID (such as G2E01) so solvers can look it up later, since paper can't
link. The footer says where the questions come from.

- **This week's puzzle** prints without answers.
- **Past weeks' puzzles** add a second page with the filled grid and an answer
  list, the same time the Reveal buttons appear.
- Drafts print only for editors, like the page itself.

The PDF is made on the server by a small PDF writer in `includes/pdf/`. It uses
the PDF standard fonts (Times and Helvetica), so there's no library to install
and no fonts to embed. The address is the site's home page with
`?w3pie_crossword_pdf=` and the puzzle's ID.

## Call sign game

Each day the game shows one club member's name. Players type that member's
call sign on the board, with their own keyboard or the on-screen keys. Every
try marks each character:

- **green**: right character, right place;
- **yellow**: in the call sign, but in another place;
- **grey**: not in the call sign (or not that many times).

The board has one box per character of the day's call sign (3 to 7 letters
and digits), so a 4-character call like N3QQ gets 4 boxes and a 6-character
call like KA3XYZ gets 6. That gives away the length, which is fair since call
signs vary. A try must fill every box and have a letter and a digit. Players
get 6 tries (4 to 8 in the settings). After the game they see the answer, their
played/won/streak numbers and a **Copy my result** button. It copies the day
in the club's format, with no call sign in it:

```
W3PIE Call Sign Wordle 12.19.26
Pat Lee 3/6
⬜🟨⬜⬜⬜
🟩🟩⬜🟩⬜
🟩🟩🟩🟩🟩
```

A lost day shows X/6. To put the game's link on the last line, tick **Copied
result** under Daily call sign game in Settings (off by default). The link is
the address of the page the game is on, for example
`https://w3pie.org/index.php/w3pie-call-sign-wordle/`. Purge the page cache
after changing it.
Practice results aren't copied.

Tries and stats are saved in the player's own browser, like the crossword.

### Fits the screen

The whole game, from the question to the bottom row of the keyboard, is sized
to fit on the screen, on a phone or a desktop. The script measures the space
between the theme's menu bar (when it sticks to the top) and the bottom of the
window, then picks the largest tiles and keys that fit there and that the
column's width allows (tiles up to 80px, keys up to 58px). It does this again
when the window changes size or the phone turns. When the page opens and the
game runs off the bottom of the screen, the page scrolls so the game sits just
under the menu bar. Once the day's game is over, the keyboard hides so the
result has room; it comes back for practice.

### Practice

Once today's game is over, won or lost, a **Practice** button shows under the
result. Practice gives the other members one at a time in a random order,
with the same board and tries, and a new shuffle once everyone has had a turn.
**Skip** moves on and shows who it was (for members you don't know), **Next
member** follows a finished one (Enter works too), and **Back to today's
game** returns to the day's result. Practice doesn't count toward the daily
stats or change the copied result, and today's member is left out of it so it
can't give the day away. The list comes from
`/wp-json/w3pie-games/v1/callsign/practice?date=YYYY-MM-DD`.

### Putting it on a page

Add the **W3PIE Call Sign of the Day** block, or the shortcode
`[w3pie_callsign]`. With no members it shows "isn't ready yet".

**W3PIE Games > Callsign Wordle**, right under Crosswords in the admin menu,
opens the published page that has the block or shortcode. If more than one
does, a page wins over a post, then the one changed most recently. Before any
published page has the game, it shows how to add it.

### The members list

Under **W3PIE Games > Settings > Daily call sign game**:

- **Members**: one member per line, the name, a comma, then the call sign
  (`Jane Doe, KA3XYZ`). Lines pasted from a spreadsheet (tab between columns)
  work too, in either order. Lines without a name or a valid call sign are
  left out and listed in a notice. A call sign with a `/` suffix isn't taken.
- **Import members from a CSV file**: a name column and a call sign column in
  any order; other columns and a header row are ignored. Add to the list, or
  replace it.
- **Roster page**: pick the site's membership roster page. **Read the roster
  page now** replaces the list with the members in that page's table, and
  **Update the members list each time the roster page is saved** keeps it in
  step. If the page has no table the game can read, the list is left alone, so
  editing the page never empties the game. A picture of the roster can't be read.

The table on the roster page needs a heading row (a Table block with
**Header section** turned on works, and so does a plain first row):

| First Name | Last Name | Call Sign | License |
|------------|-----------|-----------|---------|
| Jane       | Doe       | KA3XYZ    | General |

The "Call" or "Call Sign" column is the call sign. A "Name" column is the
name, or "First" and "Last" columns (also "First Name" and "Last Name") are
joined, first name first. Other columns, such as a "#" row number, GMRS,
category or dates, are ignored, and so are rows without a valid call sign
(for example a family member without a licence, or "pending"). When two rows
have the same call sign, only the first is used. A table without such headings is read row by row, finding
the call sign in each row.

### The daily member

Everyone sees the same member on the same day, in the site's time zone
(**Settings > General > Timezone**). The members are shuffled once per round,
so everyone comes up once before anyone comes up twice, and the same member
never shows two days in a row. Adding or removing members changes the order
from then on. The settings page lists the next 7 days' members for checking.

If a page cache (such as LiteSpeed Cache) serves an earlier day's page, the
game notices and loads today's member from
`/wp-json/w3pie-games/v1/callsign?date=YYYY-MM-DD`. That address never gives a
day after today.

The day's call sign is in the page in a lightly scrambled form so it doesn't
show in a quick look at the page source. It isn't a secret: call signs are
public, and anyone who reads the code can find it.

## Games page

The **W3PIE Games List** block (or the shortcode `[w3pie_games_list]`) lists
every game on one page, for a "Games" link in the site's menu. Each game gets
a card with its picture, how often it changes, what it is, a line about the
current round ("Today: do you know the call sign of …?" or "This week: General
exam"), and a button to play.

- Make a page called Games, add the block, publish it, and add the page to
  the menu under Appearance > Menus (or the Site Editor's navigation).
- The block has an optional introduction line in its settings. The shortcode
  takes it as `[w3pie_games_list intro="Free games from the club."]`.
- The crossword card also links to past puzzles: the page with the
  W3PIE Crossword Archive block if there is one, or else `/crosswords/`.
- A game that isn't set up yet (no members, no game page or no published
  puzzle) is left out.
- A game added later can add its own card with the `w3pie_games_list` filter.

## Games preview (home page or sidebar)

A preview shows today's call sign game and this week's crossword as two cards
that link to the games. Visitors play on the game pages, not in the preview.

- **Block:** add **W3PIE Games Preview** to the home page, in a "games"
  section or anywhere else. It has an optional heading.
- **Sidebar:** add the **W3PIE Games** widget under Appearance > Widgets
  (classic widgets), or put the block in a block sidebar.
- **Shortcode:** `[w3pie_games title="Play W3PIE Games"]`.

Each card shows the visitor's own saved progress from this browser:

- **Call sign card:** today's member name and the whole board: the coloured
  squares from their tries so far (no letters, so nothing gives the answer
  away) and the tries left as outlines. It also says solved, out of tries, or
  not started, and shows their streak.
- **Crossword card:** the exam level, the week, and a small copy of this
  week's grid with the letters they've typed so far (never the answers), plus
  how much they've filled in, or that they solved it.

The cards sit side by side when there's room and stack in a narrow sidebar.
A card is left out when its game isn't set up (no members, no game page, or
no published puzzle). Today's member is checked again in the browser, so a
cached home page still shows the right day. The crossword card shows the
newest published puzzle as of the last cache purge, so purge LiteSpeed after a
new puzzle goes live if the home page is cached for long.

### Crossword on another website

A preview of this week's crossword can go on any other website, such as a
member's own site. **W3PIE Games > Settings** has the code to paste, under
"Put the crossword on another website":

```html
<iframe src="https://w3pie.org/?w3pie-games-embed=1" title="W3PIE Games" data-w3pie-games loading="lazy" style="display:block;width:100%;max-width:460px;height:560px;border:0;"></iframe>
<script src="https://w3pie.org/wp-content/plugins/w3pie-games/assets/js/embed.js" async></script>
```

- It shows the newest published crossword and moves to the new one each week.
  Clicking it opens the puzzle on w3pie.org in a new tab.
- A line with the W3PIE icon says who made it: "A game from W3PIE · Uniontown
  Amateur Radio Club", from the club name and call sign in Settings.
- The script fits the frame's height to the preview. Without it the frame
  stays 560px tall.
- Add `&title=Play%20the%20W3PIE%20Crossword` to the frame's address for a
  heading.
- The page in the frame (`?w3pie-games-embed=1`) has no theme around it, a
  clear background, and tells search engines not to list it. It allows any
  website to show it in a frame.
- Browsers keep w3pie.org's saved games apart from frames on other sites, so
  the preview there invites people to play but usually doesn't show their
  progress.

## Share pictures

When someone posts a link to a crossword or the call sign game on Facebook,
Discord, Slack, X or in a text message, the link shows a 1200x630 picture made
from the W3PIE Games art, with the game's name:

<p>
  <img src="assets/share/crossword.png" width="400" alt="Crossword share picture">
  <img src="assets/share/callsign.png" width="400" alt="Call Sign of the Day share picture">
</p>

- `assets/share/crossword.png` on crossword puzzles, the crossword archive,
  and any page with the crossword or archive block or shortcode;
- `assets/share/callsign.png` on any page with the call sign game.

The plugin adds the Open Graph and Twitter card tags to those pages only. If
Yoast SEO, Rank Math, All in One SEO or Jetpack writes these tags, the plugin
gives them the picture through their own filters instead, so the page doesn't
get two sets. With SEOPress or The SEO Framework it adds nothing. Another
picture can be used with the `w3pie_games_share_image` filter. To change the
pictures, edit `tools/build-share-images.py` and run it (it needs cairosvg).
Facebook keeps a page's picture for a while; its Sharing Debugger's **Scrape
Again** button fetches it fresh.

## Later additions

Planned and left room for:

- **Timer**: the saved progress record has room for elapsed time.
- **Scoreboard**: the puzzle fires a `w3pie:solved` browser event with the
  puzzle key and how many letters were revealed, which a scoreboard can listen for.

New games go in `includes/<game>/` and `blocks/<game>/`, read questions through
`Question_Bank`, save progress through `W3PIEGames.store`, and add their admin
pages under `Plugin::MENU_SLUG`.

## Development

```
php tests/run.php              # PHP tests, no other tools needed
npm install --no-save jsdom    # once, for the browser tests
node --test tests/js/*.test.js  # crossword and call sign game in a simulated browser
```

Updating the question pools: see `data/pools/SOURCES.md`.

### Local WordPress with Docker (optional)

`docker-compose.yml` and `uploads.ini` are only for trying the plugin on your
own computer. The live site doesn't use them.

```
docker compose up -d
```

Open http://localhost:8080, finish the WordPress setup, then turn on
**W3PIE Games** under Plugins. This repository is mounted as the plugin folder,
so code changes show after a reload. `uploads.ini` raises the upload limit to
1 GB so a copy of the live site can be imported. If you import one, turn off
outgoing email on the copy first. `docker compose down -v` deletes the local
site.

## Files

```
w3pie-games.php                      plugin header and loader
includes/class-plugin.php            shared assets and module wiring
includes/class-question-bank.php     question pools for every game
includes/class-settings.php          settings page
includes/class-updater.php           updates from GitHub releases on the Plugins screen
includes/crossword/                  crossword: generator, schedule, posts, rendering, printed sheet
includes/callsign/                   call sign game: members list, daily pick, scoring, rendering
includes/class-games-preview*.php    games preview block, shortcode and sidebar widget
includes/class-games-list.php        games list block and shortcode
includes/pdf/                        small PDF writer and font widths for printing
blocks/crossword/                    crossword block (editor + front end)
blocks/crossword-archive/            archive list block
blocks/callsign/                     call sign game block (editor + front end)
blocks/games-preview/                games preview block for the home page or sidebar
blocks/games-list/                   games list block for a Games page
assets/                              shared CSS, progress store and the embed scripts
data/pools/                          Technician, General and Extra pools (JSON)
tools/build_pools.py                 rebuilds data/pools
tools/build-release-zip.sh           builds the WordPress zip (used by the release workflow)
.github/workflows/release.yml        release zips on push to main, test zips on pull requests
tests/                               PHP and browser tests
```
