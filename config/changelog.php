<?php

/*
|--------------------------------------------------------------------------
| What's new
|--------------------------------------------------------------------------
|
| One source for the in-app "What's new" page and CHANGELOG.md (regenerate it with
| `php artisan changelog:export`; a test fails if the two drift apart).
|
| Newest release first. Write for the family, not for developers: say what a person can now
| do. Each item is [type, text] with type new | better | fixed. Anything only a developer
| cares about (refactors, tests, tooling, dependency bumps) goes in `behind`.
| `prs` are the GitHub pull request numbers the release is made of.
|
*/

return [
    [
        'id' => '2027-03-11-owned-books',
        'date' => '2027-03-11',
        'title' => 'Books we have at home',
        'summary' => 'Tell what is already on the shelf from what still needs getting.',
        'items' => [
            ['new', 'Bookshelf: mark a book "We have a copy at home", then show only what is at home or what you need to get.'],
        ],
        'behind' => [
            'New books.owned column (run migrate).',
        ],
        'prs' => [],
    ],
    [
        'id' => '2027-03-10-family-row',
        'date' => '2027-03-10',
        'title' => 'Family page tidy-up',
        'summary' => 'Names are readable again on phones.',
        'items' => [
            ['fixed', 'On the Family page, the role dropdown no longer covers people\'s names on a phone.'],
        ],
        'prs' => [],
    ],
    [
        'id' => '2027-03-09-invite-only-linking',
        'date' => '2027-03-09',
        'title' => 'Logins join by invite',
        'summary' => 'Only people who accept your invite can be linked to your family.',
        'items' => [
            ['better', 'To give someone a login, send them an invite. The Family page no longer lists other accounts on the site.'],
            ['fixed', 'An invite now works for someone who signed up first and has not added anything of their own.'],
        ],
        'behind' => [
            'linked_user_id is limited to the owner and accounts that accepted this family\'s invite. No migration.',
        ],
        'prs' => [174],
    ],
    [
        'id' => '2027-03-08-reset-password',
        'date' => '2027-03-08',
        'title' => 'Reset a family member\'s password',
        'summary' => 'Someone locked out? A family admin can give them a new password.',
        'items' => [
            ['new', 'On the Family page, a family admin can set a new password for someone in the family. That person is signed out everywhere and told who changed it.'],
        ],
        'behind' => [
            'Refused for the family owner, yourself, and logins that hold their own family data (unless they joined by invite). No migration.',
        ],
        'prs' => [173],
    ],
    [
        'id' => '2027-03-07-bookshelf',
        'date' => '2027-03-07',
        'title' => 'Family bookshelf',
        'summary' => 'Keep track of what everyone is reading, and pass the good ones on.',
        'items' => [
            ['new', 'Bookshelf: each person has Reading, Want to read and Finished shelves, with star ratings and short reviews the family can see.'],
            ['new', 'Add a book by searching its title or author, or by scanning the barcode on the back. Suggest it to someone, and set a yearly reading goal.'],
        ],
        'behind' => [
            'New books, shelf_entries and reading_goals tables (run migrate). Reuses the school permissions.',
        ],
        'prs' => [172],
    ],
    [
        'id' => '2027-03-06-todays-puzzles',
        'date' => '2027-03-06',
        'title' => 'Today\'s puzzles',
        'summary' => 'One Sudoku, one word and one cold case a day, the same for the whole family.',
        'items' => [
            ['new', 'Game night has Today\'s puzzles: see who has finished each one, their times, and how many days in a row everyone has played.'],
        ],
        'behind' => [
            'New daily_finishes table (run migrate). The puzzles are still built in the browser from the date.',
        ],
        'prs' => [164],
    ],
    [
        'id' => '2027-03-05-cold-case',
        'date' => '2027-03-05',
        'title' => 'Cold case: murder mystery puzzles',
        'summary' => 'Read what each suspect says, work out where everyone was, and name the killer.',
        'items' => [
            ['new', 'Game night has Cold case: place everyone on the floor plan, one per row and column, using their statements. Every case can be solved by logic.'],
            ['new', 'Six settings, each with its own suspects, drawn furniture and a feature of its own (fireplaces, airlocks, open decks, spotlights, snow, cameras), five difficulties from Junior to Expert, numbered cases, a daily case, hints, printing and best times.'],
        ],
        'behind' => [
            'Seeded generator and elimination solver in resources/js/lib/whodunit.ts, checked for uniqueness by check:games. No migration.',
        ],
        'prs' => [163],
    ],
    [
        'id' => '2027-03-04-kid-logins',
        'date' => '2027-03-04',
        'title' => 'Kids\' logins: a tighter default',
        'summary' => 'A child\'s login now sees what a child needs and nothing more: their day, chores, lists, games, photos, pets and school.',
        'items' => [
            ['better', 'Children no longer see recipes, meal plans, contacts, the family journal, places or any health page (growth, records, medications). Grown-ups are unchanged.'],
            ['better', 'Those pages are closed to a child even if they type the address.'],
        ],
        'behind' => [
            'Child role loses recipes, cookbooks, meal-plans, contacts, memories, places and growth permissions; their index/show routes now require the view permission. Existing installs run db:seed --class=RoleAndPermissionSeeder. ChildRoleTest added.',
        ],
        'prs' => [162],
    ],
    [
        'id' => '2027-03-03-game-night-2',
        'date' => '2027-03-03',
        'title' => 'More games: photo puzzles, crosswords, bingo, and new duels',
        'summary' => 'Game night keeps growing: puzzles from your own photos, a crossword, a scavenger hunt, three new head-to-head games and trivia about your family.',
        'items' => [
            ['new', 'Photo puzzle: slide the tiles or swap the pieces to put a family photo back together (3x3 to 5x5). Pick any photo from the gallery.'],
            ['new', 'Crossword: a fresh mini crossword each time, in three sizes, with a check button and a reveal.'],
            ['new', 'Scavenger bingo: a card of things to find at home, outside, on a road trip or in the kitchen. The card is the same for everyone each day.'],
            ['new', 'Duels: play Checkers, Dots and boxes, and Battleship against another family member, turn by turn.'],
            ['new', 'Trivia: a new About our family topic with questions made from your birthdays, quotes, places and pets.'],
            ['better', 'Photo puzzles and crosswords add your best times to the family leaderboard.'],
        ],
        'behind' => [
            'New DuelRules service (checkers, dots, battleship share grid_games; battleship never sends the other fleet), FamilyTriviaService (category 0 on the trivia page), engines for slide puzzle, crossword and scavenger covered by check:games. No migration.',
        ],
        'prs' => [161],
    ],
    [
        'id' => '2027-03-02-game-night',
        'date' => '2027-03-02',
        'title' => 'Five new games and a family leaderboard',
        'summary' => 'Game night grows: word puzzles, a mine field, tile sliding, quick sums, and a board that shows who is best at each.',
        'items' => [
            ['new', 'Word search: hunt for hidden words by dragging across the letters. Pick a theme or use words from your own spelling lists; Easy, Medium and Hard grids.'],
            ['new', 'Word guess: find the five-letter word in six tries. Today\'s word is the same for the whole family, and you can copy your result to share.'],
            ['new', 'Minesweeper with Easy, Medium and Hard fields. Your first tap is always safe, and press-and-hold flags a mine.'],
            ['new', '2048: swipe to slide and merge tiles. Your game is saved on the device and you can undo your last move.'],
            ['new', 'Math sprint: one minute of adding, subtracting or times tables. Beat your own best.'],
            ['new', 'Game night → Leaderboard: everyone\'s best time or score for each game and level. Sudoku and the new games add to it by themselves.'],
            ['better', 'Game night\'s page list is now grouped into Play together, Puzzles, Quick games and Learn & explore.'],
        ],
        'behind' => [
            'New game_scores table (migration) behind GameScoreController and config/games.php (the games, levels, direction and plausible ranges the server accepts). Game engines are pure TypeScript guarded by npm run check:games in CI.',
        ],
        'prs' => [160],
    ],
    [
        'id' => '2027-03-01-sudoku',
        'date' => '2027-03-01',
        'title' => 'Sudoku in Game night',
        'summary' => 'A new puzzle game that works on every phone, with levels from little-kid to expert.',
        'items' => [
            ['new', 'Game night → Sudoku: six levels, from a 4×4 Mini and a 6×6 Kids grid up to Easy, Medium, Hard and Expert 9×9 puzzles.'],
            ['new', 'Pencil notes, undo, and a Hint button that explains the next logical move instead of just giving the answer.'],
            ['new', 'Today\'s puzzle is the same for everyone in the family, so you can compare how you did.'],
            ['new', 'Your game is saved on the device, so closing the tab never loses a half-finished puzzle. Best times are kept per level.'],
            ['new', 'Sudoku Stats: puzzles solved, best and average time per level, mistakes, perfect games (no mistakes, no hints) and a daily-puzzle streak. Kept on your device.'],
            ['better', 'A wrong number turns red the moment you enter it, and the finish message tells you how many mistakes and hints it took.'],
        ],
        'behind' => [
            'Puzzles are generated in the browser (seeded generator, uniqueness proof by solution counting, a human-style solver that grades difficulty and powers the hints); no server work and no migration. npm run check:sudoku guards it in CI.',
        ],
        'prs' => [159],
    ],
    [
        'id' => '2027-02-28-care-and-feedback',
        'date' => '2027-02-28',
        'title' => 'Something looks wrong, rotation preview and a movement streak',
        'summary' => 'Small things that make the app easier to trust and to plan with.',
        'items' => [
            ['new', 'Account menu → Something looks wrong: send a note and we record the page and time for you.'],
            ['new', 'Rotating chores show who holds them over the next four weeks.'],
            ['new', 'The movement page shows how many days in a row the family has moved.'],
            ['new', 'Admins get a Monday message: all green, or what needs a look.'],
            ['better', 'The System health page lists reported problems you can mark as fixed.'],
        ],
        'behind' => [
            'Extracted SystemHealth; audit:ui --all walks every page from the route list; tests for each.',
        ],
        'prs' => [158],
    ],
    [
        'id' => '2027-02-27-timezone-sweep',
        'date' => '2027-02-27',
        'title' => 'Streaks and weekly points follow your clock',
        'summary' => 'Evening no longer counts as tomorrow for streaks and the weekly score.',
        'items' => [
            ['fixed', 'Chore streaks no longer show zero in the evening for families in the Americas; the streak looks at your yesterday, not UTC yesterday.'],
            ['fixed', 'My Day points no longer jump to the next week on Sunday evening.'],
        ],
        'behind' => [
            'ChoreScoreService.ownerNow(), whereCalendarDay for completed_date ranges, regression test.',
        ],
        'prs' => [157],
    ],
    [
        'id' => '2027-02-26-holiday-today',
        'date' => '2027-02-26',
        'title' => 'Dashboard no longer shows yesterday\'s holiday',
        'summary' => 'A public holiday now only appears on its own day.',
        'items' => [
            ['fixed', 'The dashboard Today list showed yesterday public holiday (Christmas on the 26th). Holidays now match your own calendar date.'],
        ],
        'behind' => [
            'EventController filters holidays by the viewer timezone dates instead of asking for the day before the window.',
        ],
        'prs' => [156],
    ],
    [
        'id' => '2027-02-25-followups',
        'date' => '2027-02-25',
        'title' => 'Movement on the report card, point values you can change',
        'summary' => 'Movement now shows up where the family already looks, and parents can set what school work is worth.',
        'items' => [
            ['new', 'The report card shows each person minutes of movement for the week or month.'],
            ['new', 'The Sunday recap tells you how many minutes the family moved and how the challenge is going.'],
            ['new', 'The wall display shows the current movement challenge as a progress bar.'],
            ['new', 'Parents can set what homework, forms and reading are worth from the School page (Points).'],
            ['better', 'Planning a visit from a place adds how far it is to the event details.'],
            ['fixed', 'Two parents approving the same homework at once no longer causes an error.'],
            ['fixed', 'Nobody can log more than 12 hours of movement in a single day.'],
        ],
        'behind' => [
            'Daily movement cap, school point rates in users.school_points, race-safe award insert.',
        ],
        'prs' => [155],
    ],
    [
        'id' => '2027-02-24-distances-report-card',
        'date' => '2027-02-24',
        'title' => 'How far is it, and a monthly report card',
        'summary' => 'See how far each place is from home, and look back over a whole month.',
        'items' => [
            ['new', 'Set your home address on the Places page and every place with a checked address shows how far it is and about how long the drive takes. Sort by Nearest first to pick something close.'],
            ['new', 'The report card has a Month view next to Week, so you can look back over a whole month.'],
            ['new', 'Parents can write a short note on a persons weekly report card. They can read it, and it prints with the card.'],
            ['better', 'The report card shows school points a child has earned.'],
        ],
        'behind' => [
            'Distances are a straight line from home with a rough drive estimate (no routing service), so they are labelled as estimates. New columns on places and users plus a report_card_notes table, so this release needs php artisan migrate.',
        ],
        'prs' => [154],
        'id' => '2027-02-23-movement',
        'date' => '2027-02-23',
        'title' => 'Move together, and a private weight log',
        'summary' => 'A family movement challenge, and a private place for an adult to log their own weight.',
        'items' => [
            ['new', 'Movement in Chores: tap in the minutes you walked, ran, biked or played and watch the family work toward a shared target, like 500 minutes this month. Parents set the challenge and the reward, and everyone gets a notification when you make it.'],
            ['new', 'Pet walks and visits to parks, playgrounds, trails and water count toward the challenge by themselves, labelled as estimates.'],
            ['new', 'A private weight log for adults, reachable from the Movement page. Only you can see it: it is not shared with the family, the recap or search, the numbers are stored encrypted, and there are no goals or targets.'],
        ],
        'behind' => [
            'New movement_logs, movement_challenges and personal_weights tables, so this release needs php artisan migrate. The challenge earns no points and tracks no weights, because children log their own minutes. Children do not get the private weight log.',
        ],
        'prs' => [153],
    ],
    [
        'id' => '2027-02-22-school-points',
        'date' => '2027-02-22',
        'title' => 'Points for homework and reading',
        'summary' => 'Finished school work now earns points once a parent approves it.',
        'items' => [
            ['new', 'Homework and permission slips earn points (5 for homework, 2 for a form), and reading earns a point for every 10 minutes. A parent approves finished work on the School page, and the points count toward the scoreboard and can be spent on rewards.'],
            ['new', 'Parents see a note on the dashboard when finished school work is waiting for approval.'],
            ['better', 'The scoreboard shows school points next to chore and bonus points.'],
        ],
        'behind' => [
            'New school_points ledger table, so this release needs php artisan migrate. Children cannot reopen approved work, and only work from the last two weeks can be approved.',
        ],
        'prs' => [152],
        'id' => '2027-02-21-service-checks',
        'date' => '2027-02-21',
        'title' => 'Spelling check catches common misspellings',
        'summary' => 'The spelling practice check now flags the mistakes people actually make.',
        'items' => [
            ['fixed', 'Spelling practice now flags common misspellings such as definately, occured and seperate and suggests the right word. Before, it only caught words the dictionary had never seen.'],
        ],
        'behind' => [
            'A new weekly check (services:canary, run by GitHub) asks each outside service a known question and opens an issue if one changes or goes away. No migration is needed.',
        ],
        'prs' => [151],
    ],
    [
        'id' => '2027-02-20-address-check',
        'date' => '2027-02-20',
        'title' => 'Check an address as you add it',
        'summary' => 'A Check address button on places and contacts that tidies a typed US address into its proper form.',
        'items' => [
            ['new', 'Check address button on places and contacts: it looks up what you typed and offers the properly written address (street, city, state and ZIP) to use, or you can keep it as typed.'],
        ],
        'behind' => [
            'Uses the free US Census Geocoder. Only the typed address is sent, and only when you press the button. No migration is needed.',
        ],
        'prs' => [150],
    ],
    [
        'id' => '2027-02-19-report-card-shopping-backups',
        'date' => '2027-02-19',
        'title' => 'Report card, shopping from the plan, and checked backups',
        'summary' => 'A printable week for each person, a clearer path from meal plan to store, and backups that prove they can be read.',
        'items' => [
            ['new', 'Report card in Chores: a printable week for each person, with chores done, points, streak, reading minutes and school work finished or still open. Browse earlier weeks, or look at one person at a time.'],
            ['new', 'The Sunday recap now has one line about each person, and its button opens the report card.'],
            ['better', 'Making a grocery list from the meal plan now tells you how many things are on it, which pantry staples were left off and which planned meals have no recipe. A Start shopping button opens the list straight in store mode.'],
            ['better', 'The system health page can read any backup back and compare it with the live data, and each nightly backup is checked automatically. Parents with admin access get an alert if one cannot be read.'],
        ],
        'behind' => [
            'Report card is ReportCardService over existing chore, school and reading data, each section gated by chores.view and school.view. The grocery generator now returns items, meals, skipped and no_recipe. DatabaseBackup::verify reads a backup without touching the database; db:backup stores the result in the cache and alerts roles.manage users on failure. No migration.',
        ],
        'prs' => [144],
    ],
    [
        'id' => '2027-02-18-nature-spelling-medicine',
        'date' => '2027-02-18',
        'title' => 'Nature bingo, spelling practice and medicine information',
        'summary' => 'Two new Game night activities, an About button on each medicine, and a fix for the Medications page.',
        'items' => [
            ['fixed', 'The Medications page failed to open after the recent update. It works again.'],
            ['new', 'Nature bingo in Game night: see the birds, plants, bugs and animals most often spotted near home this month, tap each one you see, and keep a family life list.'],
            ['new', 'Spelling practice in Game night: type in a weekly word list and practise it. The phone says each word aloud, there is a hint with the meaning, and tricky words come back for another go. The spelling check on a new list points out likely typos.'],
            ['new', 'An About button on each medicine shows a plain-language summary from MedlinePlus, with a link to the full page.'],
            ['better', 'Game night is now sorted into Play together and Learn and explore.'],
        ],
        'behind' => [
            'Medicine pages come from MedlinePlus Connect (only the medicine name is sent), species from iNaturalist (only your town approximate location), typo hints from Datamuse and hints from the Free Dictionary API (only the single word). All free, no keys. The Medications page crash was a variable used before it was declared in the name-suggestion code; an end-to-end test now opens that page. New tables nature_sightings and spelling_lists need php artisan migrate.',
        ],
        'prs' => [142],
    ],
    [
        'id' => '2027-02-17-sky-visuals',
        'date' => '2027-02-17',
        'title' => 'A clearer sun, moon and tide view',
        'summary' => 'Daylight, the moon and the tides are now small drawings instead of lines of text.',
        'items' => [
            ['better', 'Daylight is an arc from sunrise to sunset with the sun at its place right now, plus how long until sunset and how much longer or shorter the day is than yesterday.'],
            ['better', 'The moon is drawn at its real phase, with how lit it is and how many days until the next full moon.'],
            ['better', 'Tides are a curve for the day with the highs and lows marked, a line for now, and a note on whether the water is rising or falling and when the next tide comes.'],
            ['better', 'The wall display shows the sun arc and the moon too.'],
        ],
        'behind' => [
            'The drawings are plain SVG with no extra stylesheet, so the offline precache stays at 13 files. Every number in a drawing is also written out as text. The server now sends minutes since midnight, the moon phase fraction and the day counts the drawings need.',
        ],
        'prs' => [141],
    ],
    [
        'id' => '2027-02-16-sky-trivia',
        'date' => '2027-02-16',
        'title' => 'Daylight, moon, tides and trivia night',
        'summary' => 'The weather card now shows sunrise, sunset, the moon and (on the coast) the tides, and Game night has a Trivia quiz.',
        'items' => [
            ['new', 'Trivia in Game night: pick who is playing, a topic and how many questions, then pass the phone round. Harder questions score more.'],
            ['new', 'The weather card shows sunrise, sunset, hours of daylight and the moon phase with the next full moon. The wall display shows them too.'],
            ['new', 'Near a US coast, the weather card also lists the high and low tides for the day from the nearest NOAA station.'],
            ['better', 'The morning digest weather line now mentions sunset.'],
        ],
        'behind' => [
            'Sunrise, sunset and moon phase are calculated on the server, so they send nothing anywhere and can never be unavailable. Tides come from NOAA (free, no key) and trivia from Open Trivia DB (free, no key); only a station or topic choice is sent. Forecasts only look for tides when the weather card is shown.',
        ],
        'prs' => [140],
    ],
    [
        'id' => '2027-02-15-checklist-alerts',
        'date' => '2027-02-15',
        'title' => 'Checklists, storm alerts and quicker dose taps',
        'summary' => 'A Before we leave checklist for each person, severe-weather warnings, book suggestions for the reading log, school work on the week sheet, and a Mark given button on dose reminders.',
        'items' => [
            ['new', 'Before we leave: each person gets a short list for today (lunch box, library book, gym bag) on the days you choose. Homework or forms due today or tomorrow show up on their own.'],
            ['new', 'Severe-weather warnings for your area (US) appear in Heads up and arrive as an alert once, to everyone.'],
            ['new', 'Medicine reminders have a Mark given button, so a parent can log the dose without opening the app.'],
            ['new', 'The reading log suggests book titles as you type, or from an ISBN.'],
            ['better', 'The weekly family meeting page, which prints cleanly for the fridge, now shows homework and forms on the day they are due.'],
        ],
        'behind' => [
            'Weather warnings come from the US National Weather Service and book titles from Open Library (free, no key; only the typed text or rounded coordinates are sent). The notification button uses a signed link that expires after three hours and acts as the person it was made for. Existing installs need php artisan migrate.',
        ],
        'prs' => [139],
    ],
    [
        'id' => '2027-02-14-medicine-lookup',
        'date' => '2027-02-14',
        'title' => 'Medicine names and recall alerts',
        'summary' => 'Adding a medication now suggests names and strengths as you type, and the app watches the FDA recall list for the medicines you give.',
        'items' => [
            ['new', 'Start typing a medicine and pick it from the list. Common strengths are offered for the dose too.'],
            ['new', 'If the FDA reports a recall that mentions one of your medicines, parents get an alert on Monday morning. It says to check the package, because most recalls cover only certain batches.'],
        ],
        'behind' => [
            'Medicine names come from RxNorm and recalls from openFDA (free US government services). Only the medicine name is sent, never who takes it. Checks run weekly with the other recall checks.',
        ],
        'prs' => [138],
    ],
    [
        'id' => '2027-02-13-google-occurrences',
        'date' => '2027-02-13',
        'title' => 'Google Calendar: single changed days',
        'summary' => 'Moved or cancelled days of a repeating event now sync.',
        'items' => [
            ['better', 'With Google Calendar connected, a single moved or cancelled day of a repeating event now shows up here, and a day you change here reaches Google too.'],
        ],
        'behind' => [
            'Instances applied after their series; exception days kept on series updates; local exception events pushed as standalone events.',
        ],
        'prs' => [136],
    ],
    [
        'id' => '2027-02-12-vault-emergency',
        'date' => '2027-02-12',
        'title' => 'Emergency access for the password vault',
        'summary' => 'A safety net if every PIN is forgotten.',
        'items' => [
            ['new', 'In Passwords, a parent can name a trusted parent as emergency contact and get a one-time emergency code to keep offline. If it is ever needed, the contact asks, every parent is told, and after the waiting period they get their own PIN, unless a parent cancels.'],
        ],
        'behind' => [
            'vault_emergency table; code wraps the vault key with Argon2id; no server-side timed key release. Needs php artisan migrate.',
        ],
        'prs' => [135],
    ],
    [
        'id' => '2027-02-11-photo-frame',
        'date' => '2027-02-11',
        'title' => 'Photo frame for the wall display',
        'summary' => 'Turn the tablet into a family photo frame.',
        'items' => [
            ['new', 'On the wall display, tap the photo button for a full-brightness slideshow of your family photos with a small clock, captions and "years ago today" notes.'],
        ],
        'behind' => [
            'Presentation-only mode in display/Index.vue; adds the missing sr-only h1.',
        ],
        'prs' => [134],
    ],
    [
        'id' => '2027-02-10-csv-merchants',
        'date' => '2027-02-10',
        'title' => 'Bank imports learn your merchants',
        'summary' => 'Categorise once, never again.',
        'items' => [
            ['new', 'After a bank CSV import you review the merchants that were not filed automatically, pick a category for each, and the app remembers: next time Kroger goes to Groceries by itself.'],
            ['new', 'Optionally let Claude suggest categories for unfamiliar merchants. Only the merchant names are sent, and you approve the answers before they are remembered.'],
        ],
        'behind' => [
            'merchant_rules table; importer returns a review list; POST expenses/import/review. Needs php artisan migrate.',
        ],
        'prs' => [133],
    ],
    [
        'id' => '2027-02-09-family-goals',
        'date' => '2027-02-09',
        'title' => 'Family goals',
        'summary' => 'Work towards something together.',
        'items' => [
            ['new', 'Set a family goal on the Rewards page, like 500 chore points for pizza night. Everyone sees a shared progress bar, also on the wall display, and the whole family gets a notification when you reach it.'],
        ],
        'behind' => [
            'family_goals table, FamilyGoalService, goals:check every ten minutes. Needs php artisan migrate.',
        ],
        'prs' => [132],
    ],
    [
        'id' => '2027-02-08-dinner-ideas',
        'date' => '2027-02-08',
        'title' => 'Smarter dinner ideas',
        'summary' => 'Dinner ideas now look at your evening and your pantry.',
        'items' => [
            ['better', 'Dinner ideas notice a busy evening on the calendar and put quick recipes first.'],
            ['new', 'Each idea shows how many ingredients you still need, with a Shop button that adds just those to your grocery list.'],
        ],
        'behind' => [
            'Suggestions endpoint now takes a date and returns busy plus missing ingredients; reuses DailyDigestService::events and the add-to-list endpoint.',
        ],
        'prs' => [131],
    ],
    [
        'id' => '2027-02-07-paste-events',
        'date' => '2027-02-07',
        'title' => 'Paste a message, get calendar events',
        'summary' => 'Turn a school email into calendar entries.',
        'items' => [
            ['new', 'In the calendar, Scan a flyer now also takes pasted text: paste an email, newsletter or text message, tick the dates you want, and they go on the calendar.'],
        ],
        'behind' => [
            'POST scan/text reuses the flyer schema and validation; the pasted text is treated as material only and never stored.',
        ],
        'prs' => [130],
    ],
    [
        'id' => '2027-02-06-works-offline',
        'date' => '2027-02-06',
        'title' => 'Lists and chores keep working without signal',
        'summary' => 'Tick things off in the store even when the wifi drops.',
        'items' => [
            ['new', 'Add items to a list and tick them off with no signal; they are kept on your phone and sent when you are back online. Ticking a chore on My Day works the same way.'],
            ['new', 'Store mode on grocery and shopping lists: bigger rows, the screen stays on, and the extra buttons get out of the way.'],
            ['better', 'Pet notes (fed, walked) are also saved offline and sent later.'],
        ],
        'behind' => [
            'Offline queue learns PATCH and four more URLs; ticks are queued only with an explicit end state and both toggle endpoints accept it (set instead of flip). New e2e covers add and tick offline, then reconnect.',
        ],
        'prs' => [129],
    ],
    [
        'id' => '2027-02-05-emergency-sheet',
        'date' => '2027-02-05',
        'title' => 'An emergency sheet for sitters and grandparents',
        'summary' => 'One page with everything someone needs when you are not there.',
        'items' => [
            ['new', 'Family → Info has an Emergency sheet button: one printable page with emergency contacts, medical notes, each person\'s medicines, the pets and their vet, and a list of which important papers you keep (titles only, never the files). Door codes and Wi-Fi are left out unless you choose to include them.'],
            ['better', 'Settings → Integrations now has four step-by-step Siri Shortcut recipes: add to groceries, log that the dog was fed or walked, hear what is on today, and message the family.'],
        ],
        'behind' => [
            'EmergencySheetController assembles existing data under each part\'s own permission (family.view required; private lines need family.edit and ?secrets=1). EmergencySheetTest (3).',
        ],
        'prs' => [128],
    ],
    [
        'id' => '2027-02-04-heads-up-more',
        'date' => '2027-02-04',
        'title' => 'Heads up now watches more',
        'summary' => 'The dashboard tells you about a few more things before they bite.',
        'items' => [
            ['new', 'Family documents that have expired, or expire within a month, appear in Heads up for the people who can see documents.'],
            ['new', 'If an outside calendar can no longer be read, or the Google Calendar sync stops working, the people who manage the calendar see it in Heads up.'],
            ['new', 'Admins are warned on the dashboard if reminders may have stopped sending (the scheduler has not checked in).'],
        ],
        'behind' => [
            'HeadsUp gained docs-expired/docs-soon, subs-error, google-error and scheduler (stale heartbeat only). ESLint 9 → 10: eslint-plugin-import replaced by eslint-plugin-import-x (same import-x/order rule); TypeScript 7 still blocked by typescript-eslint (<6.1).',
        ],
        'prs' => [127],
    ],
    [
        'id' => '2027-02-03-google-calendar-sync',
        'date' => '2027-02-03',
        'title' => 'Google Calendar, both ways',
        'summary' => 'Events you add here show up in Google, and events added in Google show up here.',
        'items' => [
            ['new', 'Connect a Google calendar under Calendar → Google Calendar sync (or Settings → Household). New, changed and deleted events are copied in both directions every 15 minutes, or right away with "Sync now".'],
            ['better', 'If the same event was changed in both places, the family calendar wins.'],
            ['better', 'Savings now shows up with the money pages in the "More" grid and the command menu, as well as under Chores.'],
        ],
        'behind' => [
            'Needs a Google Cloud OAuth client (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET, redirect {APP_URL}/calendar/google/callback) and `php artisan migrate`; off and explained on the page until then. GoogleCalendarClient/GoogleCalendarSync, google:sync every 15 min, GoogleCalendarSyncTest (10 tests, Google faked). Single edited occurrences of repeating events are not synced yet.',
        ],
        'prs' => [126],
    ],
    [
        'id' => '2027-02-01-warmer-cards',
        'date' => '2027-02-01',
        'title' => 'Friendlier cards',
        'summary' => 'Lists, recipes and pets feel a bit more like a home.',
        'items' => [
            ['better', 'List and recipe cards lift slightly when you point at them on a computer.'],
            ['better', 'List names, recipe titles and pet names use the same soft serif as page titles.'],
            ['fixed', 'On a phone, the edit and delete buttons on a recipe card no longer cover the end of a long title.'],
        ],
        'behind' => [
            'New `.card-hover` utility in app.css (hover devices only; disabled by reduced motion and the in-app Animations setting).',
        ],
        'prs' => [125],
    ],
    [
        'id' => '2027-01-31-warmer-headings',
        'date' => '2027-01-31',
        'title' => 'Warmer headings and an easier way to the menu settings',
        'summary' => 'Small touches that make the app feel more like home.',
        'items' => [
            ['better', 'Card and section headings (Today, Weather, This Week\'s Top, Get set up and more) use the same soft serif as page titles, and are a touch larger.'],
            ['new', 'People who can edit the family see "Customize menu" at the bottom of the sidebar, which opens the checkboxes that hide pages your family does not use.'],
        ],
        'behind' => [
            'Two new browser smoke tests: the phone "More" launcher finds Recipes by name, and Ctrl+K jumps to Passwords and Household settings (13 e2e tests). Base-layer CSS gives `main h2` and card titles the display font.',
        ],
        'prs' => [124],
    ],
    [
        'id' => '2027-01-30-tooling-vite-8',
        'date' => '2027-01-30',
        'title' => 'Behind the scenes: faster builds',
        'summary' => 'Nothing changes on screen; the app is built with newer tools.',
        'items' => [
            ['better', 'The app is built with newer tools, so updates reach you a little sooner. Nothing looks different.'],
        ],
        'behind' => [
            'Vite 7 → 8 with laravel-vite-plugin 3, vite-plugin-pwa 2 and @vite-pwa/assets-generator 2 (service worker still controls scope /, precache 13 entries), @lucide/vue 1.96, spatie/laravel-permission 8.6.6. ESLint 10 (eslint-plugin-import has no ESLint 10 peer yet) and TypeScript 7 (typescript-eslint caps at <6.1) stay on hold.',
        ],
        'prs' => [123],
    ],
    [
        'id' => '2027-01-29-section-navigation',
        'date' => '2027-01-29',
        'title' => 'Easier to get around: command menu, sidebar sections and a page launcher',
        'summary' => 'Find any page in seconds, from the keyboard or your thumb.',
        'items' => [
            ['better', 'On a phone, the Family page shows a card with where you are; tap it and every page opens as a picture grid, sorted into Family life, Health & school, and Plans & paperwork, each with a one-line description.'],
            ['better', 'On a computer, all Family pages are visible at once in three labelled rows with icons, so nothing is hidden off the side.'],
            ['new', 'In the sidebar, Chores, Game night and Family now fold open to show their pages (Family grouped as Family life, Health & school, Plans & paperwork). It opens by itself when you are inside that section, and the arrow folds it any time.'],
            ['better', 'Because the sidebar shows those pages, the page-switcher rows at the top of each page are hidden on a computer. They come back if you collapse the sidebar.'],
            ['better', 'Chores and Game night use warmer rounded buttons that wrap instead of scrolling, with the current page filled in.'],
            ['new', 'Ctrl+K is now a command menu: open it and every page and setting you can use is listed. Type "budget", "passwords", "holidays" or "hide" and it jumps straight there, then also searches your recipes, events and photos. It remembers the last pages you opened.'],
            ['new', 'On a phone, "More" now opens a grid of every page with a box to find one, instead of a long scrolling list.'],
            ['new', 'Settings has a new Household tab (for people who can edit the family) that gathers the settings everyone shares: the family menu, weather, holidays, calendar subscriptions, invites, roles, your data download and integrations.'],
            ['better', 'The phone tab bar uses the same names as the sidebar (Dashboard, Meal Plans, Gallery, Game night), and the sidebar groups are tidier: People, Extras (Year in review, What\'s new).'],
        ],
        'behind' => [
            'lib/pageCatalog.ts is the single list of every page/setting (sidebar entries + hub tabs + extras with synonyms); usePageSearch filters it by permission and powers the Ctrl+K "Go to" results and the phone MoreLauncher sheet (kid mode and the simple menu keep the drawer). settings/household is a plain link hub behind family.edit.',
            'SectionTabs rewritten (pill row for small hubs; grouped rows on md+ and a Sheet switcher on phones for hubs whose tabs have `group`); SectionTab gained icon, blurb and group in lib/sections.ts. Hidden pages (Family menu) and permissions still filter every entry.',
        ],
        'prs' => [122],
    ],
    [
        'id' => '2027-01-28-vault-no-autofill',
        'date' => '2027-01-28',
        'title' => 'No autofill in the password vault',
        'summary' => 'Browsers and password managers are asked to keep out of the vault screens.',
        'items' => [
            ['better', 'The vault\'s fields (name, username, password, website, notes, search and PINs) ask browsers and password managers (Chrome, 1Password, LastPass, Bitwarden) not to autofill, suggest or offer to save.'],
        ],
        'behind' => [
            'noFill / noFillSecret attribute bundles on vault/Index.vue (autocomplete, data-lpignore, data-1p-ignore, data-bwignore, data-form-type; secrets use new-password). Browsers treat these as requests, not guarantees.',
        ],
        'prs' => [121],
    ],
    [
        'id' => '2027-01-27-vault-polish',
        'date' => '2027-01-27',
        'title' => 'Password vault tweaks',
        'summary' => 'See what you type, and new logins appear straight away.',
        'items' => [
            ['new', 'A Show / Hide eye next to the password field when you add or edit a login, and Show PIN when you set or enter a PIN.'],
            ['fixed', 'A login you add, edit or delete now appears in (or leaves) the list immediately.'],
        ],
        'behind' => [
            'The vault list is a local copy that re-syncs from page data; store/update return the saved item.',
        ],
        'prs' => [120],
    ],
    [
        'id' => '2027-01-26-vault-trail-pet-files',
        'date' => '2027-01-26',
        'title' => 'Vault activity, and encrypted pet files',
        'summary' => 'See who has been in the password vault; pet papers get the same protection as documents.',
        'items' => [
            ['new', 'The Passwords page has an Activity button: who unlocked the vault, entered a wrong PIN, added, edited or deleted a login, or changed someone\'s access. It never records a password or PIN.'],
            ['better', 'Vet papers, vaccine certificates and insurance cards attached to pets are now encrypted before they are stored; older ones are converted overnight.'],
            ['new', 'Opening, adding or deleting a pet file shows up in the Documents activity.'],
            ['fixed', 'The Passwords buttons no longer run off the edge of a phone screen.'],
        ],
        'behind' => [
            'DocumentAccessLog::note (vault_* and pet_* actions), shared ActivityTrail component, pet_documents.encrypted, DocumentVault now handles PetDocument, documents:secure converts pet files. Pet files are not behind the vault PIN on purpose: kids use them.',
        ],
        'prs' => [119],
    ],
    [
        'id' => '2027-01-25-password-vault',
        'date' => '2027-01-25',
        'title' => 'Password vault, and a PIN for your documents',
        'summary' => 'Keep shared logins safely, behind your own PIN.',
        'items' => [
            ['new', 'Passwords (Family): save logins for subscriptions, school portals and the Wi-Fi router, with copy buttons, a strong-password maker and search.'],
            ['new', 'Everything in the vault is sealed with a key that only a PIN opens. A copy of the database, a backup or the server\'s files can\'t read it, and it locks itself after 15 minutes.'],
            ['new', 'Every parent has their own PIN. A parent who is signed in to the vault can give another parent access, reset a forgotten PIN, or remove access.'],
            ['better', 'Once you have a PIN, opening a document file asks for the PIN instead of your account password.'],
        ],
        'behind' => [
            'VaultService (libsodium: random 32-byte vault key sealed per person under an Argon2id key from their PIN; items are secretbox-sealed JSON; the key lives in the session encrypted with the app key until idle), vault_keys / vault_items, RequireVaultPin (`vault.gate`) on documents/{id}/file, 5 wrong PINs → 15 minute lockout. Reuses documents.* permissions (parents only), so no seeder step. Needs php artisan migrate.',
        ],
        'prs' => [118],
    ],
    [
        'id' => '2027-01-24-documents-security',
        'date' => '2027-01-24',
        'title' => 'Safer family documents, and documents on vehicles',
        'summary' => 'Encrypted files, a password check before opening, and an activity trail.',
        'items' => [
            ['new', 'File a document under a vehicle: insurance and registration now show on the vehicle\'s card, with an expiry warning, and "Add a document" there opens the form already set up.'],
            ['better', 'Document files are now encrypted before they are stored, and notes are encrypted in the database. Older uploads are converted automatically overnight.'],
            ['better', 'Opening a document file asks for your password again (then remembers for a few hours), so an unlocked phone or laptop isn\'t enough.'],
            ['new', 'Activity on the Documents page shows who opened, added, replaced, edited or deleted a document, and when (kept for a year).'],
            ['new', 'Parents without two-factor sign-in see a reminder on the Documents page to turn it on.'],
            ['better', 'Search finds documents by title only now, because notes are encrypted.'],
        ],
        'behind' => [
            'DocumentVault (app-key encryption of files, `family_documents.encrypted`), SealedText cast (tolerates legacy plain notes), DocumentAccessLog, `password.confirm` on the file route, documents:secure (daily 03:40, idempotent), family_documents.vehicle_id (nullOnDelete). Keep APP_KEY backed up: without it encrypted files and notes cannot be read.',
        ],
        'prs' => [117],
    ],
    [
        'id' => '2027-01-23-discoverability',
        'date' => '2027-01-23',
        'title' => 'Easier to find',
        'summary' => 'Holidays are on the checklist, and new keyboard shortcuts.',
        'items' => [
            ['better', 'The Get set up checklist now suggests turning on public holidays (Calendar → filter menu → Holidays…).'],
            ['new', 'Keyboard shortcuts: g e opens Gatherings, g v opens Vehicles.'],
        ],
        'behind' => [
            'Browser smoke tests for Vehicles, Health records, Gatherings and the logged-out RSVP link.',
        ],
        'prs' => [115],
    ],
    [
        'id' => '2027-01-22-vehicle-lookup',
        'date' => '2027-01-22',
        'title' => 'VIN lookup and safety recalls',
        'summary' => 'Vehicle details and recalls from the free US NHTSA database.',
        'items' => [
            ['new', 'Adding a vehicle: type the VIN and tap Look up to fill in the year, make and model (and name it for you).'],
            ['new', 'Check for safety recalls on any vehicle, with what is affected, what to do about it, and whether to park outside.'],
            ['new', 'Every Monday morning the app checks your vehicles and alerts the parents when a new recall appears. A vehicle\'s first check only alerts about recalls from the past year, so older ones don\'t flood you.'],
        ],
        'behind' => [
            'VehicleLookup (NHTSA vPIC + recalls API: free, no key, fixed hosts, only the VIN or make/model/year is sent; outages are never cached and never shown as "no recalls"), vehicles:recalls hourly (Monday 9 am local, once per family), vehicles.recalls_seen/recalls_checked_at.',
        ],
        'prs' => [113],
    ],
    [
        'id' => '2027-01-21-family-menu',
        'date' => '2027-01-21',
        'title' => 'Choose what shows in the menu',
        'summary' => 'Hide the features your family doesn\'t use.',
        'items' => [
            ['new', 'Settings → Appearance → Family menu: untick any page you don\'t use (Gatherings, Vehicles, School, Gifts and more) and it disappears from the menu for everyone in the family. Tick it again any time to bring it back.'],
            ['new', 'It works for the sidebar, the phone bottom bar and the tabs inside Family, Chores and Game night. Nothing is deleted, and hidden pages still open from a link or search.'],
        ],
        'behind' => [
            'users.hidden_nav (on the family owner), App\\Support\\FamilyMenu::HIDEABLE, PUT /family-menu (family.edit), shared Inertia prop hiddenNav; the menu list moved to lib/navItems.ts so the sidebar and the settings screen share one source. FamilyMenuTest fails if the PHP list drifts from the JS catalogue.',
        ],
        'prs' => [112],
    ],
    [
        'id' => '2027-01-20-js-tooling',
        'date' => '2027-01-20',
        'title' => 'Front-end tooling update',
        'summary' => 'Developer-only.',
        'items' => [
            ['better', 'Updated the tools used to build and check the app\'s screens (no visible change).'],
        ],
        'behind' => [
            'eslint-plugin-vue 10, concurrently 10, icons moved from the deprecated lucide-vue-next to @lucide/vue. Not taken: TypeScript 7 (typescript-eslint supports only < 6.1), ESLint 10 (eslint-plugin-import only supports up to 9) and laravel-vite-plugin 3 (needs Vite 8).',
        ],
        'prs' => [110],
    ],
    [
        'id' => '2027-01-19-pest-5',
        'date' => '2027-01-19',
        'title' => 'Test tooling update',
        'summary' => 'Developer-only.',
        'items' => [
            ['better', 'Updated the automated test tooling (no change to how the app looks or works).'],
        ],
        'behind' => [
            'pestphp/pest ^5 and pest-plugin-laravel ^5; all 761 tests unchanged and passing. Stacked on the Laravel 13 PR.',
        ],
        'prs' => [109],
    ],
    [
        'id' => '2027-01-18-laravel-13',
        'date' => '2027-01-18',
        'title' => 'Laravel 13',
        'summary' => 'The framework underneath moved up a major version.',
        'items' => [
            ['better', 'Upgraded to the newest major version of Laravel, the framework the app runs on, for continued security fixes and speed.'],
        ],
        'behind' => [
            'laravel/framework ^13.0 (all 761 tests and PHPStan pass unchanged; no app code changes were needed). Builds on the dependency-update PR.',
        ],
        'prs' => [108],
    ],
    [
        'id' => '2027-01-17-visual-polish',
        'date' => '2027-01-17',
        'title' => 'Visual polish',
        'summary' => 'Calmer dashboard, one set of colours.',
        'items' => [
            ['better', 'The dashboard shows a single "Nothing scheduled today" line instead of four empty boxes when there is nothing on.'],
            ['better', 'Budget buttons, done checkmarks, warnings and error messages now use the app\'s own colours, so they follow your accent colour and look right in dark mode.'],
            ['better', 'The set-up checklist says how many steps are optional, and the "This week\'s top" card shows placeholders while it loads.'],
            ['better', 'Dashboard cards no longer stretch to match their neighbour\'s height.'],
        ],
        'behind' => [
            'Hard-coded Tailwind palette classes replaced with success/warning/destructive/primary tokens in budgeting, my-day, dashboard banners, InputError, DeleteUser, notification settings and health/pet icons. Categorical colours (member avatars, meal-type dots, podium medals) are intentionally unchanged.',
        ],
        'prs' => [107],
    ],
    [
        'id' => '2027-01-16-updates',
        'date' => '2027-01-16',
        'title' => 'Updates and security',
        'summary' => 'Behind-the-scenes updates.',
        'items' => [
            ['fixed', 'Updated the libraries the app is built on, including a fix for a security advisory in push-notification signing.'],
        ],
        'behind' => [
            'composer update (within constraints; clears the web-token/jwt-library advisory) and npm update (Inertia 3.12, TipTap 3.35.3, Prettier, Playwright, laravel-echo and others). Majors (Laravel 13, Pest 5, ESLint 10, TypeScript 7, lucide 1) deliberately left.',
        ],
        'prs' => [106],
    ],
    [
        'id' => '2027-01-15-rich-text-more',
        'date' => '2027-01-15',
        'title' => 'Formatting in more places',
        'summary' => 'Bold, lists and links for family info, board posts, chores and meal notes.',
        'items' => [
            ['new', 'Family info details, board posts, chore descriptions and meal plan notes now have the same formatting editor as recipes: bold, lists, headings and links. Older plain text keeps working.'],
            ['better', 'Board posts can be longer (up to 10,000 characters), and copying a family info line copies clean text.'],
            ['fixed', 'Dependency updates close all open security alerts and keep the offline app intact.'],
        ],
        'behind' => [
            'Rich text via RichTextCast on FamilyInfoEntry, BoardPost, Chore and MealPlanEntry; board posts lose the Ctrl+Enter shortcut (the editor swallows it). Security dependency overrides (terser, cross-spawn, minimatch via workbox-build glob).',
        ],
        'prs' => [40, 41],
    ],
    [
        'id' => '2027-01-14-birthday-countdown',
        'date' => '2027-01-14',
        'title' => 'Birthday countdown fix',
        'summary' => 'Birthday countdowns always point at the next birthday.',
        'items' => [
            ['fixed', 'The "birthday is in N days" hint on Gifts could show a wrong or negative number, counting from the last birthday. It now always counts to the next one, in your own timezone.'],
        ],
        'behind' => [
            'CalendarDate::nextAnnual compares plain calendar dates (Feb 29 falls back to Feb 28); used by gifts and the daily digest.',
        ],
        'prs' => [105],
    ],
    [
        'id' => '2027-01-13-gatherings',
        'date' => '2027-01-13',
        'title' => 'Plan a party',
        'summary' => 'A guest list, a link for RSVPs, and a potluck sign-up.',
        'items' => [
            ['new', 'Gatherings (Plan): set up a birthday or barbecue, keep a guest list, and see who is coming, who might and who has not answered.'],
            ['new', 'Share one link. Guests answer yes, maybe or no, say how many are coming and leave a note, without needing an account. They only see the party details, never your guest list or anything else about the family.'],
            ['new', 'Potluck: list the dishes you need, and guests pick one or add their own. Each dish can be claimed once, and if someone backs out their dish frees up.'],
            ['new', 'Add the party to the family calendar with one tap.'],
        ],
        'behind' => [
            'gatherings, gathering_guests and gathering_dishes; reuses events.* permissions. The public link is a 40-character token stored hashed (and encrypted so the host can copy it again); RSVP posts are throttled to 20/min.',
        ],
        'prs' => [104],
    ],
    [
        'id' => '2027-01-12-health-records',
        'date' => '2027-01-12',
        'title' => 'Health records for everyone',
        'summary' => 'Vaccines and visits, kept per person.',
        'items' => [
            ['new', 'Family → Records keeps each person\'s vaccines, check-ups, dental and eye visits, with the doctor and notes, and a "next due" date.'],
            ['new', 'Overdue and upcoming ones show in Heads up, and parents get a reminder 30 days, 7 days and the day before. Doing it again (a new flu shot) clears the old due date.'],
            ['new', 'Print one person\'s page when a school or camp asks for a vaccine record.'],
        ],
        'behind' => [
            'health_records table, reuses growth.* permissions (kids view; parents record); health:remind hourly (fires at local 9, parents only, deduped by due date).',
        ],
        'prs' => [103],
    ],
    [
        'id' => '2027-01-11-vehicles',
        'date' => '2027-01-11',
        'title' => 'Vehicles',
        'summary' => 'Service history and what is due next, for every car.',
        'items' => [
            ['new', 'Vehicles (Home & money, parents only): add each car, then log oil changes, tires, repairs, registration and insurance with date, odometer and cost. Set when it is due again.'],
            ['new', 'Overdue and coming-up jobs show in Heads up, and you get a reminder 14 days, 7 days and the day it is due. Logging the job again clears the old due date.'],
            ['new', 'Each car shows what you have spent on it this year.'],
        ],
        'behind' => [
            'vehicles and vehicle_records; vehicles.* is parents-only (run the RoleAndPermissionSeeder); vehicles:remind hourly (fires at local 9, deduped by due date).',
        ],
        'prs' => [102],
    ],
    [
        'id' => '2027-01-10-gifts',
        'date' => '2027-01-10',
        'title' => 'Gift ideas and holiday shopping',
        'summary' => 'A private list so nothing gets forgotten.',
        'items' => [
            ['new', 'Family → Gifts (parents only, so surprises stay secret): jot down ideas for family and friends, with occasion, date, price and a link.'],
            ['new', 'Move each gift from idea to bought to wrapped to given, and see what is still left to buy and what you have spent.'],
            ['new', 'Upcoming birthdays offer a one-tap \"add an idea\", and Heads up warns when a gift is not bought yet and the day is close.'],
        ],
        'behind' => [
            'gift_ideas table; gifts.* permissions are parents-only (child role has none; run the RoleAndPermissionSeeder); url validated as http/https.',
        ],
        'prs' => [101],
    ],
    [
        'id' => '2027-01-09-cast',
        'date' => '2027-01-09',
        'title' => 'Play videos on the TV',
        'summary' => 'A cast button for gallery videos.',
        'items' => [
            ['new', 'Open a video in the gallery and tap the cast icon to play it on a Chromecast, Google TV or Cast-enabled TV (Chrome and Android), or an Apple TV (Safari). The button only shows when a TV is nearby. Roku and LG TVs without Cast built in won\'t appear; use your phone\'s screen mirroring for those.'],
        ],
        'behind' => [
            'Uses the browser\'s Remote Playback API / AirPlay picker on the lightbox <video>; no SDK, nothing external loaded, no CSP change.',
        ],
        'prs' => [100],
    ],
    [
        'id' => '2027-01-08-school',
        'date' => '2027-01-08',
        'title' => 'School, in one place',
        'summary' => 'Homework, permission slips and reading, with reminders.',
        'items' => [
            ['new', 'Family → School keeps each child\'s homework (with subject and due date), forms to sign and return, and a reading log with minutes for the week.'],
            ['new', 'Kids can add things and tick them off themselves; parents edit and delete.'],
            ['new', 'Anything past due or due today or tomorrow appears in Heads up on the dashboard, and you get a morning reminder at 7:00.'],
        ],
        'behind' => [
            'school_items (assignment|form) and reading_logs; new school.* permissions (run the RoleAndPermissionSeeder); school:remind hourly (fires at local 7, once a day per person).',
        ],
        'prs' => [99],
    ],
    [
        'id' => '2027-01-07-pets-in-photos',
        'date' => '2027-01-07',
        'title' => 'Pets in your photos',
        'summary' => 'Tag the dog and the cat, too.',
        'items' => [
            ['new', 'Pets now appear under \"Who\'s in it\" on every photo, next to family and friends. Tag one photo or select many and tag them together.'],
            ['new', 'Filter the gallery by pet, and open \"Photos of Biscuit\" straight from a pet\'s page.'],
        ],
        'behind' => [
            'media_item_pet pivot (deleting a pet just detaches); pet_ids are scoped to the family and only read or written by people with pets.view.',
        ],
        'prs' => [98],
    ],
    [
        'id' => '2027-01-06-holidays',
        'date' => '2027-01-06',
        'title' => 'Holidays on the calendar',
        'summary' => 'Public holidays now show up by themselves.',
        'items' => [
            ['new', 'Pick your country once (calendar filter menu → Holidays…) and public holidays appear on the calendar for the whole family, every year, with nothing to type in. Hide them any time from the same menu.'],
        ],
        'behind' => [
            'HolidayService reads Nager.Date (free, no key; only a country code and year leave the server; cached 30 days, failures 10 minutes). Holidays are read-only pseudo events (source holiday) added to the /events feed, never stored; users.holiday_country is set by family.edit.',
        ],
        'prs' => [97],
    ],
    [
        'id' => '2027-01-05-recurring-costs',
        'date' => '2027-01-05',
        'title' => 'What your subscriptions really cost',
        'summary' => 'Your recurring bills, added up for a year.',
        'items' => [
            ['new', 'On the Budget page, a new Recurring costs card adds up your active bills (streaming, insurance, memberships…) into a yearly and monthly total, biggest first, so a yearly \"$139\" and a monthly \"$15.99\" can be compared.'],
        ],
        'behind' => [
            'BudgetInsightsService::recurring() scales weekly/biweekly/monthly/quarterly/yearly bills to a year; one-off and paused bills are skipped.',
        ],
        'prs' => [96],
    ],
    [
        'id' => '2027-01-04-family-meeting',
        'date' => '2027-01-04',
        'title' => 'Family meeting',
        'summary' => 'The week ahead on one page, with room for decisions.',
        'items' => [
            ['new', 'Family → Meeting shows the whole week at a glance: each day\'s events and dinners, birthdays and bills due. From Friday it opens on the coming week.'],
            ['new', 'A shared notes box for each week, so what you decide on Sunday night is still there on Wednesday. Print it for the fridge.'],
        ],
        'behind' => [
            'family_meetings (one row per family per Monday, looked up with whereCalendarDay), FamilyMeetingService reusing the digest\'s events/birthdays, realtime-enabled.',
        ],
        'prs' => [95],
    ],
    [
        'id' => '2027-01-03-find-a-time',
        'date' => '2027-01-03',
        'title' => 'No more double-booking',
        'summary' => 'The calendar now tells you who is busy, and finds a time that works.',
        'items' => [
            ['new', 'When you tag people on a new event, a yellow heads-up appears if any of them is already busy at that time (nothing is blocked; it just tells you).'],
            ['new', 'Find a time: from the calendar menu, pick who needs to be there and how long, and see the open slots. Tap one and the event form opens already filled in.'],
        ],
        'behind' => [
            'Availability service (timed events only; all-day items never block; repeating events expanded), GET /events/conflicts and /events/free-times, scoped to the family and throttled.',
        ],
        'prs' => [94],
    ],
    [
        'id' => '2027-01-02-checklist',
        'date' => '2027-01-02',
        'title' => 'Get set up, with the new stuff',
        'summary' => 'The setup checklist now points at the newer features.',
        'items' => [
            ['better', 'The "Get set up" card now suggests (as optional extras) adding your town for the weather, filling in the family cheat sheet and storing important documents. They never bring the checklist back if you had already finished it.'],
        ],
        'behind' => [
            'GetStarted steps gain an `optional` flag: listed and ticked off, excluded from total/done/completion.',
        ],
        'prs' => [93],
    ],
    [
        'id' => '2027-01-01-info-contacts',
        'date' => '2027-01-01',
        'title' => 'Family info and Contacts, together',
        'summary' => 'One place for each person\'s number.',
        'items' => [
            ['new', 'On Family info you can now pick someone from your Contacts for a line (the pediatrician, Grandma, the neighbour). Their phone, email and address stay up to date, and the phone number is tap-to-call.'],
            ['new', 'Already typed a number into Family info? Tap the new person icon to add it to Contacts, and the two stay linked.'],
        ],
        'behind' => [
            'family_info_entries.contact_id (nullOnDelete; value keeps a text snapshot), POST /info/{entry}/contact reusing ContactRequest. Linking needs contacts.view, saving as a contact needs family.edit and contacts.create.',
        ],
        'prs' => [92],
    ],
    [
        'id' => '2026-12-31-sheets',
        'date' => '2026-12-31',
        'title' => 'Forms within thumb reach',
        'summary' => 'On a phone, forms now rise from the bottom of the screen.',
        'items' => [
            ['better', 'On phones, dialogs and side panels now slide up from the bottom as sheets, so the buttons and fields are where your thumb already is. Desktop is unchanged.'],
        ],
        'behind' => [
            'Dialog and right-side Sheet components use max-sm bottom-sheet classes (rounded top, 90dvh max, safe-area padding).',
        ],
        'prs' => [91],
    ],
    [
        'id' => '2026-12-30-my-menu',
        'date' => '2026-12-30',
        'title' => 'Make the menu yours',
        'summary' => 'Show less, reach the things you use faster.',
        'items' => [
            ['new', 'Simple menu: in Settings → Appearance, switch the sidebar down to just Home, Calendar, My Day, Lists, Photos, Recipes and Meals. Everything else is still one search away.'],
            ['new', 'Pick your own phone bottom bar: choose up to four places (Chores, Photos, Meals, Budget, Pets…) instead of the default four.'],
        ],
        'behind' => [
            'users.nav_prefs JSON ({simple, tabs}) validated by PUT /settings/navigation, shared as the navPrefs Inertia prop; presentation only.',
        ],
        'prs' => [90],
    ],
    [
        'id' => '2026-12-29-card-polish',
        'date' => '2026-12-29',
        'title' => 'Softer cards everywhere',
        'summary' => 'The warm look now reaches the dashboard, lists, recipes and more.',
        'items' => [
            ['better', 'Panels across the app now share the same soft, rounded, gently raised look, so pages feel like one app.'],
            ['better', 'List cards are calmer: pin, edit and delete now live in one "⋯" menu instead of three icons on every card.'],
            ['better', 'The menu groups Budget and Maintenance under "Home & money", and the first group is now called "Plan", so Family is shorter.'],
        ],
        'behind' => [
            'Replaced 40 hand-rolled `rounded-lg border p-3/p-4` boxes with the card tokens (bg-card, shadow-card, larger radius).',
        ],
        'prs' => [89],
    ],
    [
        'id' => '2026-12-28-quick-add',
        'date' => '2026-12-28',
        'title' => 'One + to add anything',
        'summary' => 'Jot it down without hunting for the right page.',
        'items' => [
            ['new', 'A + button on every screen. Tap it to add an event, put something on a list, or save a memory in a few seconds, or jump straight to adding a chore, expense or photo.'],
        ],
        'behind' => [
            'QuickAdd.vue (bottom sheet) posts to the existing /events, /lists/{id}/items and /memories endpoints; GET /quick-add/options returns the lists the person may add to. Page bottom padding grew so the button never covers content.',
        ],
        'prs' => [88],
    ],
    [
        'id' => '2026-12-27-warm-look',
        'date' => '2026-12-27',
        'title' => 'A warmer, friendlier look',
        'summary' => 'Same app, but it now feels like home.',
        'items' => [
            ['new', 'A fresh look: warm paper-cream backgrounds, softer rounded corners and gentle shadows, and a friendly serif for page titles. Dark mode is warm too.'],
            ['new', 'A new default colour, Clay (a warm terracotta). Pick any other colour, including the old blue, in Settings → Appearance.'],
            ['better', 'Buttons and fields are a little taller and rounder, and press in when you tap them.'],
        ],
        'behind' => [
            'Warm neutral tokens in app.css, Fraunces (self-hosted) for h1/.font-display, shadow-card/shadow-lift utilities, a clay accent and a real graphite accent block.',
        ],
        'prs' => [87],
    ],
    [
        'id' => '2026-12-26-barcodes',
        'date' => '2026-12-26',
        'title' => 'Scan a barcode',
        'summary' => 'Fill in groceries from the package.',
        'items' => [
            ['new', 'Barcode button on lists and the pantry: point the camera at a package (or type the digits under the barcode) and the item name and size are filled in for you. The camera scan works in Chrome on Android; elsewhere type the number.'],
        ],
        'behind' => [
            'Product names come from Open Food Facts (free, no account); only the barcode number is sent and answers are cached for a week.',
            'The Permissions-Policy header now allows the camera for this site only.',
        ],
        'prs' => [86],
    ],
    [
        'id' => '2026-12-25-driving-tally',
        'date' => '2026-12-25',
        'title' => 'Fair share of the driving',
        'summary' => 'See at a glance who has been driving.',
        'items' => [
            ['new', 'Rides now shows "Who\'s been driving": drives per person over the last eight weeks, counting swaps, so it is easy to see whose turn it is.'],
        ],
        'behind' => [
            'RideSchedule::tally counts finished occurrences only (today and later are excluded).',
        ],
        'prs' => [85],
    ],
    [
        'id' => '2026-12-24-documents',
        'date' => '2026-12-24',
        'title' => 'Documents',
        'summary' => 'Passports, insurance cards and records, all in one private place.',
        'items' => [
            ['new', 'Documents: keep passports, insurance cards, vaccination records and school forms (a photo or PDF, plus notes like a policy number) under Family → Documents, filed by person and type. Only parents can see them.'],
            ['new', 'Renewal reminders: give a document an expiry date and you get a nudge 60 days, 30 days and 7 days before, and on the day.'],
        ],
        'behind' => [
            'New documents.* permissions (parents only); reseed with RoleAndPermissionSeeder on existing installs.',
            'The test suite now runs with a 512 MB memory limit.',
        ],
        'prs' => [84],
    ],
    [
        'id' => '2026-12-23-scanning',
        'date' => '2026-12-23',
        'title' => 'Scan it instead of typing it',
        'summary' => 'Take a photo; check it; save it.',
        'items' => [
            ['new', 'Scan a receipt: on the Budget page take a photo of a receipt and the expense form opens already filled in (shop, date, total and a suggested category) for you to check and save.'],
            ['new', 'Scan a flyer: from the calendar\'s filter menu, photograph a school note or flyer and tick which dates to put on the calendar.'],
            ['better', 'Scanning needs an API key to be switched on, and photos are read once and never kept.'],
        ],
        'behind' => [
            'Photo scanning uses the Claude API through the official PHP SDK. It only proposes: everything saved goes through the existing expense and event endpoints.',
        ],
        'prs' => [83],
    ],
    [
        'id' => '2026-12-22-automations',
        'date' => '2026-12-22',
        'title' => 'Automations',
        'summary' => 'Hook the family app up to the rest of your home.',
        'items' => [
            ['new', 'Webhooks: a token can now send the whole family a notification, so Home Assistant or any service can say "garage door open" or "package delivered". Settings → Integrations has copy-and-paste setups for Home Assistant and Siri Shortcuts.'],
        ],
        'behind' => [
            'New token ability notify:send and POST /api/v1/notify (needs a parent account).',
        ],
        'prs' => [82],
    ],
    [
        'id' => '2026-12-21-connections',
        'date' => '2026-12-21',
        'title' => 'Connections',
        'summary' => 'Bring the outside world into the family app.',
        'items' => [
            ['new', 'Subscribe to school, sports and holiday calendars: paste the calendar link (https or webcal) under Calendar → Filter → Subscribe to a calendar, pick a colour, and its events appear on the family calendar and in the daily digest. They refresh every hour and can be hidden from the filter menu. They are read-only here, so changes made by the school show up on their own.'],
            ['new', 'Weather: pick your town once on the dashboard and see the current temperature and the next five days, with rain chances. "Plan a visit" shows the forecast for the day you choose and warns if rain or storms are likely, and the daily email starts with the day\'s weather. Anyone who can edit the family can change the town or switch °F/°C.'],
            ['new', 'Integrations: create a personal token under Settings → Integrations and let Home Assistant, Siri Shortcuts or a voice assistant add items to a list ("add milk to Groceries"), log that the dog was fed or walked, or read what is on today. A token can only do what you can, only the things you tick, can expire, and can be deleted any time.'],
        ],
        'behind' => [
            'Shared the guarded URL fetcher (public addresses only, pinned resolve, manual redirects) between recipe import and calendar subscriptions.',
            'Forecasts come from Open-Meteo (free, no account or key). Only the town name you search for and its coordinates rounded to about a kilometre are sent, forecasts are cached for 30 minutes, and an outage just hides the card.',
            'A small token API at /api/v1 (hashed bearer tokens, per-token rate limit, abilities today:read / lists:add / pets:log), with the same family scoping and permission checks as the app.',
        ],
        'prs' => [79, 80, 81],
    ],
    [
        'id' => '2026-12-21-memories-places',
        'date' => '2026-12-21',
        'title' => 'Memories and places',
        'summary' => 'Keep the things the kids say and the places you love.',
        'items' => [
            ['new', 'Memories: write down the funny things the kids say, little moments and milestones. A quote shows who said it and how old they were that day ("Sam, 4y 2m"). Tag who was there, attach photos from the gallery, search and filter, and print the lot.'],
            ['new', 'Places: remember parks, playgrounds, trails and favourite spots with notes, good-to-know ticks (restrooms, shade, fenced…), photos, links, ratings and a log of every visit.'],
            ['new', '"Pick one for us" suggests a favourite or wish-list place, "Open in Maps" jumps to directions, and "Plan a visit" puts it on the family calendar.'],
            ['new', 'A "Remember this?" card on the dashboard shows what was said or remembered on this day in earlier years.'],
            ['better', 'Year in review now has "Said & remembered" and "Places" cards, and the Sunday recap includes the week\'s quotes and an idea for a place to try.'],
            ['new', 'What\'s new: a plain-language history of every change, newest first, with a dot in the menu when there is something you haven\'t seen.'],
            ['better', 'Search (Ctrl+K) also finds pets, places, memories and family members.'],
            ['better', 'No signal at the park? Memories and visits you write offline are kept on the phone and sent as soon as you\'re back online.'],
        ],
        'behind' => [
            'Form Requests for savings, rewards, cookbooks, recipes, contacts, chores, bills and income.',
            'A backup restore drill (backup, wipe every table, restore, compare) now runs in the test suite.',
            'The frontend is formatted with Prettier once and CI now enforces it.',
        ],
        'prs' => [68, 69, 70, 71, 72, 73, 74, 75, 76, 77, 78],
    ],
    [
        'id' => '2026-12-20-speed-polish',
        'date' => '2026-12-20',
        'title' => 'Faster and calmer',
        'summary' => 'A site-wide tune-up: quicker pages, a snappier calendar and clearer screens.',
        'items' => [
            ['better', 'The calendar loads far faster (a busy month went from about two seconds to a third of a second) and nearby months are ready before you flip to them.'],
            ['fixed', 'Daily repeating events that started more than two years ago no longer vanish from the calendar.'],
            ['better', 'The dashboard shows "Heads up" first, loads its heavier cards a moment later, and keeps the set-up checklist small. Pages open faster when you tap a tab, and the font is now served by us instead of an outside site.'],
            ['better', 'The agenda says "Today — nothing planned" on quiet days, and "Add chore" is a clearly labelled button.'],
            ['better', 'Success, warning and error colours are consistent in light and dark mode and stay readable at the largest text size.'],
            ['new', 'Pets: record a pet\'s parents and where it came from (the breeder, shelter or person, with their contact details) for your records.'],
        ],
        'behind' => [
            'Safety net: a family\'s data can never be reached from another family\'s account, even by a coding mistake, and a test checks every route.',
            'Browser smoke tests, a clean type check and Form Requests for pets and the gallery.',
            'Grocery list generation moved into its own service; the gallery album actions were split out of the gallery controller; deploy steps added to the README.',
        ],
        'prs' => [56, 57, 58, 59, 60, 61, 62, 63, 64, 65, 66, 67],
    ],
    [
        'id' => '2026-12-19-pets',
        'date' => '2026-12-19',
        'title' => 'Pet tracking',
        'summary' => 'Everything for the family pets in one place.',
        'items' => [
            ['new', 'Pets: a profile for each pet with a photo, vet, insurance, microchip, food and allergies.'],
            ['new', 'Vaccines, vet visits, grooming and supplies with costs and "next due" dates that appear on the calendar and can be booked as budget expenses.'],
            ['new', 'Medicines with dose reminders (and a nudge if one is still not given), plus mealtime reminders.'],
            ['new', 'One-tap logs for fed, walked and potty (the kids can do these), weight tracking, and private documents such as vaccine certificates.'],
            ['better', 'The dashboard "Heads up" and the weekly recap mention overdue vet items and unfed pets, and "Make it a chore" turns a walk into a chore.'],
            ['fixed', 'Birthdays that had already passed this year now roll over to next year in the daily digest.'],
            ['fixed', 'Pet dates showed as "NaN" and the pet tab bar was clipped on phones.'],
        ],
        'behind' => [
            'Dependency updates (security and minor versions) for PHP and JavaScript packages and GitHub Actions.',
        ],
        'prs' => [38, 39, 46, 49, 51, 52, 53, 54, 55],
    ],
    [
        'id' => '2026-12-01-rich-text-recipes',
        'date' => '2026-12-01',
        'title' => 'Better recipes, kid mode and a richer recap',
        'summary' => 'Recipes got a real editor, and kids get a simpler app.',
        'items' => [
            ['new', 'A rich-text editor (bold, lists, headings, links) for recipe instructions and notes, event descriptions, and maintenance and contact notes. Older plain text still works.'],
            ['new', 'Recipes: upload your own photo, save a copy, scale ingredients with a servings stepper, add them to a shopping list (skipping pantry staples), and print cleanly. Imported recipes arrive as numbered steps.'],
            ['new', 'Kid mode: children land on a simple My Day screen with just their chores, rewards, games and photos.'],
            ['better', 'The Sunday recap now covers savings goals reached, photos added, and next week\'s events and birthdays.'],
        ],
        'behind' => [
            'Content-Security-Policy added (report-only first) to harden the site against injected scripts.',
            'A backup restore into an empty database was checked table by table.',
        ],
        'prs' => [36, 37],
    ],
    [
        'id' => '2026-11-30-look-feel',
        'date' => '2026-11-30',
        'title' => 'Look and feel',
        'summary' => 'Faces, celebrations and personal touches.',
        'items' => [
            ['new', 'A new family logo and branded sign-in pages.'],
            ['new', 'Avatars: everyone gets coloured initials, or a photo you upload on the Family page.'],
            ['new', 'Celebrations: floating "+points" when you tick a chore and confetti when you finish the day or reach a savings goal (switch them off in settings).'],
            ['new', 'Swipe a list row to tick or remove it, swipe the calendar to change period, and pull down to refresh.'],
            ['new', 'Make it yours: reorder or hide dashboard cards, pick a text size, and reduce animations.'],
            ['better', 'Friendlier "nothing here yet" screens, an offline banner and a page-load bar.'],
        ],
        'behind' => [
            'A repeatable UI audit (`npm run audit:ui`) that checks overflow, accessibility, titles and console errors on every page.',
        ],
        'prs' => [35],
    ],
    [
        'id' => '2026-11-29-navigation-themes',
        'date' => '2026-11-29',
        'title' => 'Simpler navigation and colour themes',
        'summary' => 'The menu went from 33 entries to 19, and the app can wear your colour.',
        'items' => [
            ['new', 'Related pages share one menu entry with tabs: Chores (Chores, Scoreboard, Rewards, Savings), Game night and Family.'],
            ['new', 'Eight accent colours, in light and dark, chosen per device in Settings → Appearance.'],
            ['new', 'A phone tab bar (Home, Calendar, My Day, Lists, More), a "Heads up" card for things that need a person, and a first-run set-up checklist.'],
            ['new', 'Keyboard shortcuts (press ? to see them) and tidy confirmation pop-ups instead of the browser\'s.'],
            ['better', 'Forms and pop-ups now scroll on small screens, fields no longer make iPhones zoom, and tap targets are bigger.'],
            ['better', 'The Family page records birth dates and sex, which adds birthdays to the calendar and powers growth charts.'],
        ],
        'behind' => [],
        'prs' => [34],
    ],
    [
        'id' => '2026-11-29-big-batch',
        'date' => '2026-11-29',
        'title' => 'Growth, health, rides and more',
        'summary' => 'A big batch of new tools for running the household.',
        'items' => [
            ['new', 'Growth: height, weight and head size charts compared with CDC percentiles, in ft/lb or cm/kg.'],
            ['new', 'Medications with a shared dose log and reminders.'],
            ['new', 'Rides: a carpool schedule with per-day swaps and driver reminders.'],
            ['new', 'Maintenance tracker for the home, car, pets and health, with reminders.'],
            ['new', 'Plan a trip: builds a packing list for each person.'],
            ['new', 'Chore weekly rotation, photo proof for chores that need approval, and a weekly allowance that pays itself into savings with goals to save towards.'],
            ['new', 'Event reminders, birthdays from family members, drag an event to another day, and assignable list items with due dates.'],
            ['new', 'Board polls, a family info cheat sheet, recipe cooking mode (steps, timers, stay-awake), and "what can I cook?" from your pantry.'],
            ['new', 'Receipt photos on expenses, a wall-tablet display, global search (Ctrl+K), a notification centre, and a year in review.'],
            ['better', 'Gallery: tag people who aren\'t family, private albums for chosen members, comment alerts, and share photos straight from your phone\'s Share menu.'],
            ['fixed', 'The installed-app (PWA) setup was quietly broken and now works, so notifications and the app shell behave properly. Reinstall or reopen the app once.'],
        ],
        'behind' => [
            'Nightly database backups to the photo storage with a restore command, and an admin health page (scheduler, queue, backups).',
        ],
        'prs' => [33],
    ],
    [
        'id' => '2026-11-28-gallery',
        'date' => '2026-11-28',
        'title' => 'Photo and video gallery',
        'summary' => 'Private family photos and videos, stored on Backblaze.',
        'items' => [
            ['new', 'Upload photos and videos (up to 4 GB each) straight from the browser, with duplicates spotted.'],
            ['new', 'Albums, tags and "who\'s in it", favourites, bulk actions, filters that live in the address bar, and endless scrolling.'],
            ['new', 'A viewer and slideshow for photos and video, comments and emoji reactions, and monthly auto-albums.'],
            ['new', 'Share links for people outside the family (with optional expiry and no location exposed), and zip downloads.'],
            ['new', 'Photos can link to events and recipes, locations are read from the photo, and the dashboard has an "On this day" card.'],
        ],
        'behind' => [
            'Upgraded to Inertia v3 and a bundle of tested dependency updates.',
        ],
        'prs' => [22, 30, 31, 32],
    ],
    [
        'id' => '2026-11-21-engagement-games',
        'date' => '2026-11-21',
        'title' => 'Reminders, rewards and game night',
        'summary' => 'The app now reaches out instead of waiting to be opened.',
        'items' => [
            ['new', 'A daily digest and a Sunday recap by email or push notification, plus alerts for reward requests.'],
            ['new', 'My Day for kids and a rewards shop where points can be spent.'],
            ['new', 'A calendar feed you can subscribe to from your phone\'s calendar app.'],
            ['new', 'Shopping lists with aisles and live updates, and a dinner helper (copy a week, get ideas, rate meals, import a recipe from a web page).'],
            ['new', 'Game night: a scorekeeper (with a Farkle preset), Connect Four, tic-tac-toe duels, a memory-match game and a wins leaderboard.'],
            ['better', 'Pages update live when someone else makes a change (optional).'],
        ],
        'behind' => [
            'Static analysis, linting and CI; a security-hardening and accessibility pass; workflow hardening and repo files.',
        ],
        'prs' => [18, 19],
    ],
    [
        'id' => '2026-05-12-yahtzee',
        'date' => '2026-05-12',
        'title' => 'Yahtzee',
        'summary' => 'Play Yahtzee against another family member.',
        'items' => [
            ['new', 'Yahtzee with proper scorecards: roll, hold the dice you want to keep, and score each category, with the Yahtzee bonus.'],
        ],
        'behind' => [],
        'prs' => [17],
    ],
    [
        'id' => '2026-02-25-chore-points',
        'date' => '2026-02-25',
        'title' => 'Chore points and leaderboards',
        'summary' => 'Chores became a game.',
        'items' => [
            ['new', 'Earn points for chores, with streak bonuses and a family leaderboard.'],
            ['fixed', 'Permission and dashboard problems for family members.'],
            ['better', 'Faster pages from fewer database queries and a front-end clean-up.'],
        ],
        'behind' => [],
        'prs' => [13, 14, 15, 16],
    ],
    [
        'id' => '2026-02-23-first-release',
        'date' => '2026-02-23',
        'title' => 'The first release',
        'summary' => 'Calendar, lists and the first round of polish.',
        'items' => [
            ['new', 'Calendar event types with filtering.'],
            ['new', 'Pin your important lists, and more ways to repeat a bill.'],
            ['new', 'Install it as an app on your phone (PWA), with faster loading from caching.'],
            ['better', 'A much better phone layout and readability, including the chore chart.'],
            ['fixed', 'A handful of early bugs on the homepage and calendar.'],
        ],
        'behind' => [
            'Automated tests, PHPStan and code-style linting were added.',
        ],
        'prs' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12],
    ],
];
