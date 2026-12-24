# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Family management app (calendar, chores, recipes, meal plans, budgeting, lists, contacts) built with Laravel 12, Inertia.js, and Vue 3 + TypeScript. UI uses shadcn-vue (reka-ui v2.8.0). Auth via Laravel Fortify with Spatie Laravel Permission for role-based access.

## Commands

```bash
# Development (starts server, queue, logs, and Vite concurrently)
composer dev

# Run tests
./vendor/bin/pest
./vendor/bin/pest tests/Feature/CalendarTest.php          # single file
./vendor/bin/pest --filter=test_name                       # single test

# Linting
composer lint              # PHP (Pint; `fully_qualified_strict_types` disabled in pint.json to avoid mass churn)
composer analyse           # PHPStan level 5 (existing issues in phpstan-baseline.neon)
npm run lint               # ESLint (JS/TS/Vue)
npm run format             # Prettier

# Build
npm run build              # Production build (includes PWA assets)

# Migrations
php artisan migrate
```

## Architecture

### Multi-Family Ownership Model

All resources are scoped to a "family owner" user. The `User` model has key methods:
- `familyOwnerId()` — returns the owning user's ID (self for owners, linked user's owner for members)
- `familyOwner()` — returns the owning User instance
- `linkedFamilyMember()` — returns the FamilyMember record linking this user into another family

**Always scope resource queries with `$user->familyOwnerId()`**, never assume `$user->id` owns resources. When creating resources, use `$user->familyOwner()->chores()->create(...)`.

### Inertia Data Flow

Controllers return `Inertia::render('PageName', [...props])`. The `HandleInertiaRequests` middleware shares global props: `auth.user`, `permissions` (array of permission names), `familyRole`, `userRole`, `sidebarOpen`.

Vue pages live in `resources/js/pages/` and receive props from their controller. No separate API routes for main flows.

### Permission System

Uses Spatie Laravel Permission. Format: `resource.action` (e.g., `chores.create`, `budgeting.view`).
- Routes: `->middleware('permission:chores.create')`
- Controllers: `$user->can('chores.edit')`
- Frontend: permissions array is shared via Inertia props

The `family` middleware alias (`EnsureFamilyMember`) ensures the user belongs to a family before accessing protected routes.

### Notifications & Scheduling

- Scheduler (`routes/console.php`): `digest:send` and `recap:send` run **hourly** and send to users whose *local* hour matches (per-user `timezone` + `notification_preferences` JSON on `users`; read with `$user->notificationPreference($key)`, defaults in `User::DEFAULT_NOTIFICATION_PREFERENCES`).
- Notifications live in `app/Notifications/` (`DailyDigest`, `WeeklyRecap`, `PushAlert`). Web push uses `laravel-notification-channels/webpush` (VAPID keys in `.env`; service worker handler in `public/push-sw.js`, loaded via Workbox `importScripts`).
- Production needs: real `MAIL_*`, a queue worker, and the `schedule:run` cron. `Notification::fake()` ignores notifications whose `via()` is empty — give test users a push subscription.
- Calendar feed: `users.calendar_token` → public `/calendar/feed/{token}.ics` (`CalendarFeedService`). Bill/income events are hidden from users without `budgeting.view`.

### Visibility (lists, cookbooks)

Use the `HasFamilyVisibility` trait (`Model::visibleTo($user)` scope, `$model->isVisibleTo($user)`) — don't hand-roll visibility queries.

### Rewards & My Day

Spendable balance = all-time chore + bonus points − pending/approved redemptions (`RewardService`); the scoreboard is unaffected. Rewards reuse `chores.view` (redeem) / `chores.edit` (manage + approve).

### Recipe import

`RecipeImporter` fetches user-supplied URLs — keep its SSRF guards (public IPs only, pinned resolve, manual redirects) intact.

### Chores: weekly rotation

`chores.rotates_weekly` + an ordered pool (`chore_rotation_members`). `chores:rotate` (hourly, `ChoreRotationService`) moves every assignment held by a pool member to the **next pool member**, once per local week (`last_rotated_on`; a missed Monday is caught up). Rows are updated **in place** (completions hang off them) and the previous holder is written to `chore_assignment_holders` (`held_until`) — `ChoreScoreService` streaks read that history, so **anything judging a past day must go through it, never today's assignments alone**. Completions dated before `last_rotated_on` are refused on rotating chores (they'd be credited to the new holder). Turning rotation on/resuming sets `last_rotated_on` to today so it never rotates immediately.

### PWA / service worker

`package.json` `overrides` pins `workbox-build`'s `glob` to `^14.0.6` so it uses the patched `minimatch@11`. Don't override only `minimatch` under glob 11 — it builds fine but **silently empties the precache** (8 entries → 2). After touching workbox/glob/minimatch, run `npm run build` and check the log says `precache  8 entries`.

`public/sw.js` is generated (Workbox via vite-plugin-pwa, copied there by `npm run build`) and **must control scope `/`**. Gotchas learned the hard way: `importScripts` only works at the worker's top level (hence `inlineWorkboxRuntime: true`), precache URLs are rewritten to `/build/…`, `/offline` is precached, and `navigateFallback` must stay `null` (it would serve the offline page for every navigation). Pages/Inertia JSON are deliberately **not** cached (per-user data). Only the shell (`app-*.js`, CSS, fonts, `/offline`) is precached; hashed page chunks are cached on first use (`build-assets` CacheFirst), so don't add broad `globPatterns`. `public/push-sw.js` holds the push handler, the offline fallback for failed navigations and the **share target** (`POST /share-target` → files parked in the `share-target` cache → `/gallery?shared=N` uploads them).

### Weekly recap & kid mode

`WeeklyRecapService` (Sunday 18:00 local, `recap:send`) covers the week's chore leaders, bills paid, **savings goals reached, photos added** and **next week's events/birthdays** (reusing the public `DailyDigestService::events/birthdays`) plus meals planned; each section respects the reader's permissions. **Kid mode** = the Spatie `child` role (shared Inertia prop `kidMode`): the sidebar/`MobileTabBar` show only My Day, Rewards, Games, Photos (+ Calendar/Lists/Chores in the drawer) and `/dashboard` redirects to `/my-day`. It is presentation only — permissions are untouched; give a teen another role to restore the full app.

### Rich text (TipTap)

Rich text fields — recipe `instructions`/`notes`, event `description`, maintenance and contact `notes`, family info `value`, board post `body`, chore and meal-plan entry `description` — store the editor's **sanitised HTML**. `RichTextCast` (→ `App\Support\RichText::sanitize`) rebuilds the markup from an allowlist on every write (p, br, hr, strong/em/u/s, h2/h3, lists, blockquote, `a` with http/https/mailto/tel only, forced `rel`/`target`); nothing from the input tree is copied through, so `v-html` of stored values is safe. A value that doesn't start with a tag is **legacy plain text** and is stored untouched (the UI escapes it via `lib/richtext.ts: asHtml`). Anything that can't show markup (ICS feed, push, previews) uses `RichText::text()/excerpt()` — never echo the raw HTML. Validate rich fields with `max:20000+` (markup eats length) and reject "empty" HTML (`RichText::text($v) === ''`) before it sanitises to null on a NOT NULL column. Frontend: `<RichTextEditor v-model>` (lazy-loads TipTap; v-model is HTML or `null` when empty; toolbar buttons use `@mousedown.prevent` to keep editor focus) and `<RichText :value>` for display (`.rich` styles in `app.css`, `steps` variant = numbered badges). Compact spots (lists, previews, dashboard/kiosk/push) use `htmlToText` (client) or `RichText::excerpt` (server); the info page's copy button copies plain text. Add a field by giving the model the cast, swapping the Textarea, and rendering with `RichText`.

### Recipe extras

`recipes.photo_path` is the family's own photo (private, streamed by `RecipePhotoController`; `photo_url` is appended, `photo_path` hidden) and wins over the imported `image_url`. `RecipeActionsController`: **save a copy** (`recipes/{id}/duplicate`, redirects to edit) and **add to list** (client sends already-scaled ingredients; server skips pantry staples and items already waiting on the list). The recipe page scales ingredients with a servings stepper (`lib/cooking.ts: scaleText`) and prints cleanly (`print:hidden` on controls).

### Calendar performance & recurrence

`RecurringEventService::expandEventsForRange` (calendar, digest, reminders) expands plain DAILY/WEEKLY/MONTHLY/bare-YEARLY rules itself (`simpleStarts`: INTERVAL, BYDAY, one BYMONTHDAY, UNTIL; wall-clock time kept across DST; missing days like the 31st are skipped) and falls back to Recurr for anything else (COUNT, BYSETPOS, WKST…), after fast-forwarding DTSTART to just before the range. Recurr costs 20–30 ms per series and silently drops a series once it has generated ~730 occurrences from DTSTART (a daily event older than ~2 years used to vanish) — don't send simple rules back through it. `RecurringEventServiceTest` checks the direct path against plain Recurr across rules/timezones; add a rule shape there when you teach `simpleStarts` a new one. `GET /events` caches the **encoded JSON** (key `calendar:json:…`, busted by the family's `calendar:v:` version); the client (`useCalendar`) keeps fetched months for 60 s and prefetches the neighbours when idle, clearing the cache on any save/delete.

### Calendar subscriptions (outside .ics feeds)

`calendar_subscriptions` (owner `user_id`, name, url, colour, `last_synced_at`, `last_error`) → `CalendarSubscriptionSync` fetches the feed through `SafeFetcher` (the SSRF-guarded fetcher shared with `RecipeImporter` — keep it as the only way to fetch user URLs), `IcsParser` reads VEVENTs, and events are upserted as `events.source = 'subscription'` keyed by `external_uid` (+ `calendar_subscription_id`, DB cascade on delete). `calendars:sync` runs hourly (feeds older than ~100 min; one broken feed records `last_error` and never stops the rest). The feed is the source of truth: `EventController` refuses update/move/destroy on `source = 'subscription'` (422), and the family's own ICS feed excludes them (no loop). RRULE/EXDATE are stored as-is; a RECURRENCE-ID override becomes an exdate on the series plus its own one-off event. One-off events older than 60 days are skipped. Managing needs `events.edit`; the page is `calendar/Subscriptions.vue`, linked from the calendar filter menu.

### Google Calendar sync (two-way)

`google_calendar_connections` (family owner `user_id`, unique; `refresh_token` **encrypted** cast, hidden; `sync_token`, `last_synced_at`, `last_error`) is connected by someone with `family.edit` at `/calendar/google` (OAuth web flow: `GoogleCalendarController` connect/callback with a session `google_state` check; scopes `openid email calendar.events`, offline access). Off unless `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET` are set (the page then shows the one-time Google Cloud setup, redirect URI `{APP_URL}/calendar/google/callback`). `GoogleCalendarSync` (`google:sync`, every 15 min, plus "Sync now") **pulls first** (incremental with the sync token; 410 → full pull) then **pushes**. Events map by `events.google_event_id` (+ `google_etag`, `google_synced_at`). **The family copy wins**: a local event with changes newer than `google_synced_at` is skipped by the pull and then overwrites Google; the stored etag and stamping `google_synced_at` with `saveQuietly()` (no `updated_at` bump) stop echoes. Imported events are `source = 'google'` and editable. Local deletes leave a row in `google_calendar_deletions` (Event `deleted` hook) so the next push deletes remotely — **remove Google-side deletions with a query delete, never a model delete, or they would be queued back**. A single edited/cancelled occurrence now syncs both ways: Google's instance item (`recurringEventId` + `originalStartTime`) becomes an exception day on the series (written with a query update so it isn't pushed back) plus a one-off event with `recurring_event_id`/`original_start`, exactly what "this one only" makes in the app; instances are applied after their series within a batch, and a series update from Google keeps the exception days we already hold; a local exception event is pushed as its own Google event next to the series' EXDATE. Not synced on purpose: birthdays (`family_member_id`), `pet`/`subscription` events, holidays. All-day events use the same convention as the ICS code (start = local midnight, end = end of the last day; Google's end date is exclusive). Only fixed Google hosts are called. Disconnecting revokes the grant and keeps every event. Tests fake Google with one `Http::fake` closure (the first stub wins). Existing installs need `php artisan migrate`.

### Offline queue (taps without signal)

`lib/offlineQueue.ts` keeps a few requests on the device when `api()` finds no network and replays them when it returns (`useOfflineSync`, mounted in the layout). Entries are method + URL patterns in `QUEUEABLE`: creations (memory, place visit, list item, pet log) and two "tick" requests. **A tick is queued only when its body states the end result** (`is_completed` on `PATCH /list-items/{id}/toggle`, `completed` on `POST /chore-completions/toggle`; both endpoints accept it and then set rather than flip), so a replayed or double-sent tap can never undo itself. Never queue a plain toggle. Pages that use raw `fetch` (chores grid, dashboard) are not queued. The list page also shows an offline-added item immediately (negative temporary id, not tickable until sent) and has a **Store mode** (grocery/shopping lists: big rows, screen kept awake, clutter hidden).

### Weather (Open-Meteo)

`WeatherService` reads forecasts from Open-Meteo (free, no key): the family's location is on the **owner** (`users.weather_location/lat/lon/unit`, coordinates rounded to 2 decimals ≈ 1 km; `family.edit` sets it through `WeatherController`, place search via Open-Meteo geocoding). Forecasts are cached 30 min per rounded coordinate+unit; a failure is cached 5 min and everything degrades to "no weather" (never an error page). Surfaces: the dashboard `WeatherCard` (deferred `weather` prop), the "Plan a visit" hint on a place, and one line in the daily digest email (`weather` is excluded from `DailyDigestService::isEmpty`, so it never triggers a digest by itself). Only fixed Open-Meteo hosts are called server-side — no CSP change needed and no user-supplied URLs.

### API tokens (/api/v1)

Personal tokens (`api_tokens`: `czt_` + 40 random chars, only the **sha256 hash** stored, shown once; per-user cap 10; optional expiry) are created under Settings → Integrations (`Settings\ApiTokenController`). `routes/api.php` (prefix `/api/v1`, no session/CSRF) puts `throttle:api-token` (60/min **per token**) in front of `api.token:{ability}` (`AuthenticateApiToken`), which sets the token's owner as the request user — so Spatie permissions and `familyOwnerId()` scoping apply exactly as in the app and the token only *narrows* them (abilities in `ApiToken::ABILITIES`: `today:read`, `lists:add`, `pets:log`, `notify:send` — an incoming webhook that pushes a `PushAlert` to the whole family, parent tokens only). `ApiV1Controller` resolves lists/pets by id or case-insensitive exact name (404 unknown, 422 ambiguous — never guess, a wrong list is worse than an error). To add an endpoint: add an ability to `ApiToken::ABILITIES`, a route with `api.token:ability`, check the owner's own permission in the controller, and a test in `ApiTokenTest` (family isolation + permission + wrong ability).

### Event reminders & birthdays

`events.reminder_minutes` (timed: minutes before; all-day: whole days before, fired 9:00 local). `events:remind` runs every 5 min (`EventReminderService`, cache-deduped, owner + attendees + tagged members' linked users). Family members' birth dates create a yearly birthday event (`events.family_member_id`, `FamilyMember::syncBirthdayEvent`); contacts do too.

### Backups & health

`db:backup` (nightly 03:15) writes every table as JSON lines (gzip) to the gallery disk under `backups/` (keep 14) via `DatabaseBackup`; `db:restore [path]` loads one (clears all tables first, then inserts — never clear a parent after loading children). `DatabaseBackupTest` runs a restore drill: seed everything, back up, wipe every table, restore, and compare a fingerprint of every table (SQLite by default; **also verified on MySQL 8.4** — all of `DatabaseBackupTest` passes against a throwaway container: `docker run -d --name drill -e MYSQL_ROOT_PASSWORD=drill -e MYSQL_DATABASE=czirr_drill -p 127.0.0.1:33306:3306 mysql:8.4`, then `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=33306 DB_DATABASE=czirr_drill DB_USERNAME=root DB_PASSWORD=drill ./vendor/bin/pest tests/Feature/DatabaseBackupTest.php` (~3 min, because every test migrates MySQL afresh). Re-run it after changing `DatabaseBackup` or adding a table with an unusual column type; real env vars beat the `phpunit.xml` SQLite defaults). `/admin/health` (roles.manage) reports scheduler heartbeat (cache key `scheduler:heartbeat`, written every minute by the scheduler), queue, backups and config smells. Eloquent `date` casts store `Y-m-d H:i:s` in SQLite, so never compare a date column with `=`; use the sargable helpers `whereCalendarDay($col, [$op,] $date)` / `whereInMonth($col, $y, $m)` (AppServiceProvider macros) instead of `whereDate`/`whereMonth`/`whereYear`, which wrap the column in a function and defeat MySQL indexes.

### Reminders & schedules (scheduler commands)

`events:remind` (5 min), `medications:remind` (5 min, due + "still not given" at +30), `rides:remind` (5 min, 30 min before; unassigned → parents), `maintenance:remind` / `lists:remind` / `allowance:pay` (hourly, fire at local 9 / 9 / 7 am). All dedupe through `Cache::add`. "My family member" for a user who may be the owner is `FamilyMember::where('linked_user_id', $u->id)->where('user_id', $u->familyOwnerId())` — `User::linkedFamilyMember()` deliberately excludes an owner's own entry.

### Pets

`pets` (owner `user_id`) with child tables `pet_records` (vaccines, vet visits, grooming, supplies… with optional `cost_cents` and `next_due_on`), `pet_medications` + `pet_medication_doses`, `pet_logs` (fed/walked/potty… quick taps) and `pet_weights` (always **metric**, converted in the browser by `lib/pets.ts`, sharing the Growth page's `growth-units` choice). Permissions `pets.*`: kids hold view + create (they can tap "fed"/"walked" and tick off doses) but not edit/delete. All routes live in `PetController` (profile + private photo) and `PetCareController` (everything hanging off a pet); child rows are authorised by their own `user_id` against `familyOwnerId()`, and `user_id` isn't fillable (set it after `make()`). `pets:remind` (5 min) covers medication doses (due, then "still not given?" at +30), mealtimes from `pets.feeding_times` (silenced by any `feeding` log within an hour of the slot) and `next_due_on` dates (a week ahead and the day, 9:00 local); the Heads up card shows overdue vet items (a newer record with the same title retires an old due date), waiting doses and unfed pets. "Today" for logs is the user's local midnight converted to UTC. Extras: a record's `next_due_on` keeps an all-day calendar event (`events.pet_record_id`, `source='pet'`, hidden from the ICS feed/reminders for users without `pets.view`; only the newest record per title keeps one); a record cost can also be booked as a budget `Expense` (create-only, needs `budgeting.create`, `pet_records.expense_id` keeps later cost edits in step); `pet_documents` are private files (pdf/jpg/png/webp ≤10 MB on the gallery disk — `Pet::deleting` removes them because the DB cascade skips model events); "Make it a chore" just creates a plain `Chore` to assign; the weekly recap lists walks and next week's vet items. Record-keeping only (no reminders, no sharing): `sire_name`/`dam_name`/`lineage_notes` and the `source_*` columns (business, contact, phone, email, address, notes — who the pet came from) live on `pets` and are edited in the About dialog. Existing installs need `php artisan db:seed --class=RoleAndPermissionSeeder` to create the new permissions.

### Memories (family journal)

`memories` (owner `user_id`, `author_id`, `kind` = quote|memory|milestone, `happened_on`, plain-text `body` ≤2000) + `memory_family_member` pivot ("who was there"). A **quote** needs `family_member_id` (the speaker); `Memory::speakerAge()` works out their age *on that day* from `birthdate` ("4y 2m", "6 months"). Permissions `memories.*`: kids hold view + create (they can add, not edit/delete). One page, `MemoryController` → `memories/Index` (Family hub tab; filters person/kind/year/search live in the URL, "show more" raises `limit`; print view hides controls). Surfaces: the dashboard's deferred `memoryThrowbacks` ("Remember this?", same month/day in earlier years, shares the `photos` layout slot) and the weekly recap's `quotes`. Existing installs need `php artisan migrate` and `php artisan db:seed --class=RoleAndPermissionSeeder`. **Photos**: an entry links existing Gallery items through the `memory_media_item` pivot (≤12, own `ready` items only; the files stay in the gallery, so deleting an item just detaches it). Photos are only serialised and only synced for users with `gallery.view` (an update without the `photos` key leaves them alone). The form's `GalleryPicker` pages through `/gallery/items?type=image`.

### Places to remember

`places` (owner `user_id`, `author_id`; category park|playground|trail|water|restaurant|family|other, status want|been, favourite, 1–5 `rating` only while `been`, `address`, `best_for`, `amenities` JSON from `Place::AMENITIES`, plain-text `notes`) with children `place_photos` (private files on the gallery disk via `PrivatePhoto`, ≤12, first becomes `cover_photo_id`; `PlacePhoto::deleting` removes the file and re-points the cover, and `Place::deleting` deletes the photos because the DB cascade skips model events), `place_links` (label + **http/https only** URL, shown as `rel=noopener` anchors) and `place_visits` (date + note; logging one flips a wish to `been`). `PlaceController` = pages + CRUD, `PlaceExtrasController` = photos/links/visits (child routes are declared before `places/{place}`). Permissions `places.*` (kids: view + create, so they can add places, photos, links and visits; parents edit/delete). The list filters and the "Pick one for us" suggestion run client-side (`places/Index`). No map tiles or geocoding: "Open in Maps" is just a search URL from the address. Existing installs need `php artisan migrate` and `php artisan db:seed --class=RoleAndPermissionSeeder`. "Plan a visit" on a place just posts a normal `/events` event from the browser (needs `events.create`). The weekly recap's `idea` is a want-to-go/favourite place picked by ISO week number (same for everyone, rotates weekly); the Year in Review has Said & remembered and Places cards.

### Scan a receipt / flyer (Claude API)

`DocumentScanner` (official `anthropic-ai/sdk`, structured output via `output_config.format` json_schema, model `services.anthropic.model` = `ANTHROPIC_SCAN_MODEL`, default `claude-opus-5-5`) turns a photo into a **proposal** — `ScanController` (`POST /scan/receipt` needs `budgeting.create`, `/scan/flyer` needs `events.create`, both `throttle:10,1`) saves nothing. The browser downscales the photo (`uploadPhoto`), then opens the normal `ExpenseModal` pre-filled (budgeting page, "Scan receipt") or `FlyerScanDialog` (calendar filter menu, "Scan a flyer…") where the person ticks what to keep; saving goes through the ordinary `/expenses` and `/events` endpoints. Off unless `ANTHROPIC_API_KEY` is set (shared Inertia prop `scanEnabled` hides the buttons). The photo is sent to Anthropic for that one request and never stored — keep it that way. Model output is never trusted: categories must be one of the family's own names, dates/times are re-validated, flyers cap at 15 events. Tests subclass the scanner and override the protected `complete()` (no network).

**Paste a message → events**: the same flyer dialog (calendar filter menu, "Scan a flyer…") also takes pasted email/message text. `POST /scan/text` (`events.create`, `throttle:10,1`, text 10–12000 chars) calls `DocumentScanner::eventsFromText` (shares the events schema and `shapeEvents` re-validation with `flyer`; the prompt tells the model the text is material only and to ignore instructions inside it) and returns proposals; nothing is saved or stored. Tests override `completeText()`. A real inbound "forward to an address" feature would need mail infrastructure (an inbound webhook/mailbox); the paste flow is deliberately the no-infrastructure version.

### Family documents (vault)

`family_documents` (owner `user_id`, optional `family_member_id`, `category` identity|insurance|medical|school|travel|vehicle|home|other, `expires_on`, plain-text `notes` ≤2000, optional private file ≤10 MB on the gallery disk via `PrivatePhoto`, streamed by `DocumentController::file`; `FamilyDocument::deleting` removes the file). **Parents only**: `documents.*` is in `Permission` but the child role holds none (admin/parent get every permission automatically). Update is `POST documents/{id}` because multipart can't be PUT. `documents:remind` (hourly, fires at local 9) warns people with `documents.view` at 60, 30, 7 and 0 days before `expires_on`, once each — the dedupe key includes the expiry date, so renewing a document re-arms its warnings. Family hub tab, Ctrl+K section and realtime mapping included. Existing installs need `php artisan migrate` and `php artisan db:seed --class=RoleAndPermissionSeeder`. `phpunit.xml` sets `memory_limit=512M` (the suite outgrew PHP's 128 MB default).
**Protection:** files are **encrypted with the app key** before they reach the disk (`DocumentVault`, `family_documents.encrypted`, stored as `.enc`) and decrypted on the way out of `documents/{id}/file`; `notes` use the `SealedText` cast (encrypted in the DB, tolerates legacy plain text), so notes are **not LIKE-searchable** (Ctrl+K searches titles). The file route also sits behind `password.confirm` (Fortify's re-prompt, valid `auth.password_timeout`), `no-store`, `nosniff` and a throttle. `DocumentAccessLog` (opened/added/replaced/edited/deleted, title snapshot, no FK to the document so it outlives it, kept 1 year) feeds the page's Activity dialog (`GET documents/activity`). `documents:secure` (daily 03:40, idempotent) encrypts older files/notes and prunes the log. **APP_KEY is now critical**: losing or rotating it makes encrypted files and notes unreadable (back it up with the database backups, which hold only the ciphertext of notes; the files live on the gallery disk). The page nudges parents without two-factor sign-in. `vehicle_id` (validated against the owner's vehicles, `nullOnDelete`) files a document under a vehicle: the Vehicles page lists them (for `documents.view`) and "Add a document" opens `/documents?vehicle=ID` prefilled. Pet documents are encrypted the same way (`pet_documents.encrypted`, converted by `documents:secure`) and their opens/adds/deletes are logged, but they are deliberately **not** behind the vault PIN (kids use them).

### Password vault (/vault, parents only)

Reuses `documents.*` (so the child role has none and no seeder step), Family hub tab "Passwords" (`/vault` is in `FamilyMenu::HIDEABLE`). `VaultService`: a random 32-byte **vault key** seals every item (`vault_items.payload` = sodium secretbox of a JSON blob: title, username, password, url, notes — nothing readable in the DB). The key is stored only as per-person copies in `vault_keys`, each locked with an **Argon2id** key derived from that person's PIN (`ops`/`mem` stored per row, defaults in `config/vault.php`; ≥6 characters). So a database copy, a backup, or the app key *alone* reveals nothing; the server can read items only while someone has unlocked: unlocking puts the vault key in the session (encrypted with the app key) until `vault.idle_minutes` (15) of no use. 5 wrong PINs → 15-minute lockout (`RateLimiter` `vault-pin:{user}`). **No recovery**: if every PIN is forgotten the items are gone; a parent who is unlocked can *give access*/*reset a PIN* for another parent (`POST vault/access`; re-wraps the same key) or remove them (the last copy can't be removed). Removing access doesn't rotate the key (other copies can't be re-wrapped without their PINs). Session key `vault_next` (not nested under `vault`, which unlock overwrites). `RequireVaultPin` (`vault.gate`) sits on `documents/{id}/file`: people with a vault PIN must have it unlocked (redirect to /vault and back), everyone else is asked for the account password (`password.confirm`). Items are decrypted only into the Inertia props of an unlocked page; Ctrl+K and the backup never see plaintext. Tests set `vault.ops/mem` to the cheap level. The trail (`DocumentAccessLog::note`, actions `vault_created/unlocked/failed/added/edited/deleted/access/removed`, titles only — never a password or PIN) shows in the vault's Activity dialog (`ActivityTrail` component, `scope="vault"`; the Documents page shows the non-vault rows of the same log). Pet files and the gallery aren't gated by the PIN.

**Emergency access** (`vault_emergency`, one row per family; `VaultEmergencyController`): an unlocked parent names a trusted parent (not themself) and a wait of 1–14 days; the server makes a 24-character random **emergency code**, locks the vault key under it with Argon2id exactly like a PIN copy, and shows the code **once** (to be kept offline). Nothing about the code is stored, so a database copy or the app key alone still reveal nothing — the same property as PINs. Using it takes three things: the code, `POST vault/emergency/request` (the family's parents are all notified, `available_at` = now + wait), and — once the wait is over, unless a parent **with a vault key** hit `POST vault/emergency/cancel` — `POST vault/emergency/open` with the code and a new PIN, which writes the trusted parent's own `vault_keys` copy and spends the slot. Codes are rate limited like PINs (`vault-emergency:{user}`), every step is in the Activity trail (`vault_emergency_*`), and it doubles as the "everyone forgot their PIN" route. It deliberately does **not** let the server release the key by itself after a delay (that would make a database + app key copy enough). Existing installs need `php artisan migrate`.

### Medicine names & FDA recalls

`DrugLookup` (free US government services, no key, fixed hosts, generic `FamilyApp/1.0` agent, **only a drug name leaves the server**): `suggest()` completes a typed name from RxNorm/RxNav (`drugs.json`, SCD/SBD concepts split into a name + strengths, cached 7 days; `GET health/medications/lookup?q=`, `growth.create`, `throttle:30,1`, 503 on an outage, never cached) and feeds the name and dose `<datalist>`s on the Medications form. `recalls()` asks openFDA's drug enforcement list for the last 90 days (a 404 means "none", a real answer; any other failure throws and is never cached). `medications:recalls` (hourly, **Mondays 9 am local, once per family**) alerts parents (`growth.edit`) once per recall number (`Cache::add`, a year) and words it as "check the package": recalls usually cover particular lots, so never say a person's own supply is affected. NLM's interaction checker and RxImage are retired, so there is deliberately no interaction check.

### Checklist, weather warnings, books, push buttons

- **Checklist** (`/checklist`, Chores hub tab; reuses `chores.*` so there is no seeder step): `checklist_items` (owner `user_id`, `family_member_id`, `title`, `days` = ISO weekdays or null for every day) + `checklist_ticks` (item + `on`, unique). Kids view and tick (`POST checklist/items/{id}/tick` with an explicit `done`, so a replay can't undo itself), `chores.edit` writes the lists. School items due today/tomorrow for the selected person show up by themselves. "Today" is the viewer's local date.
- **Weather warnings** (`WeatherAlerts`, NWS `api.weather.gov`, US only, no key; only the rounded coordinates the weather card uses are sent; 404/400 = "none"): `weather:alerts` (every 15 min) is the **only** caller, caches Severe/Extreme warnings (45 min) and pushes each warning once (`Cache::add`) to the whole family; Heads up only **reads the cache**, so the dashboard never waits on the network.
- **Books** (`BookLookup`, Open Library, no key; only the typed text or ISBN is sent, 503 on an outage, never cached): `GET school/books?q=` (`school.create`) fills a `<datalist>` on the reading-log title.
- **Push buttons**: `PushAlert` takes `actions` (key => title + signed URL); the service worker posts the URL on a button tap. `POST push-action/dose/{id}/{user}` is signed, expires after 3 h, excluded from CSRF, and runs as the named person (their permission + family). It only ever *sets* "given", so repeats are harmless. Only family medication reminders have a button so far (not pets).
- The Family meeting page (`/meeting`, prints for the fridge) also lists unfinished school work on its due day.

### Sky (daylight, moon, tides) and Trivia

`SkyService` adds a `sky` block to `WeatherService::forecast()` and the wall display: **sunrise/sunset and the moon phase are calculated locally** (NOAA's sunrise equation and a synodic-month formula; no service, nothing sent, can't be down; shown in the viewer's timezone; tests check them against published times) for the owner's weather coordinates. **Tides** come from NOAA CO-OPS (free, no key, US coast): the station list is cached 30 days, the nearest tide-prediction station within 60 km is picked (inland = no tide line), and today's high/low are cached 12 h; an outage is never cached. `forecast($user, withTides: true)` is used only by `/weather` and the dashboard card, so the digest and the display never trigger a tide call. The card draws it with `components/weather/{SunArc,MoonPhase,TideChart}.vue` inside `SkyPanel` (the display reuses SunArc + MoonPhase): plain SVG using `currentColor` and presentation attributes, **no `<style>` blocks** (a scoped style becomes its own CSS file and is precached, taking the precache from 13 entries to 15), every figure repeated as text, "now" comes from the device clock, and the moon is mirrored for waning phases and the southern hemisphere (`moon.flip`). Tests that touch forecasts should fake `api.tidesandcurrents.noaa.gov` (see `WeatherTest`'s `beforeEach`).

`TriviaService`/`TriviaController` (Game night tab `/games/trivia`, `lists.view`): `GET games/trivia/questions` (`throttle:12,1`) fetches Open Trivia DB (free, no key; multiple choice, `encode=url3986`; one request per ~5 s upstream, so 503 with a friendly message), rebuilds each question from an allowlist, shuffles answers server-side and returns the correct index. Topics are an allowlist (`TriviaService::CATEGORIES`). The game (players, turns, scores: 1/2/3 points by difficulty) lives in the browser; nothing is stored.

### Medicine info, Nature bingo, Spelling (Game night)

- **About this medicine**: `DrugLookup::about()` matches a medication's name to an RxNorm id (`rxcui.json?search=2`) and asks MedlinePlus Connect for the patient-friendly page (`GET health/medications/{id}/about`, `growth.view`); only the name, then the id, leaves the server; the link is accepted only if it is `https://medlineplus.gov/…`; cached 30 days (2 for "none"); no column stores the id, so it can't go stale.
- **Nature bingo** (`/games/nature`, `NatureService`, iNaturalist, no key): the most-seen research-grade species within 10 km of the family's weather location **this month** per group (birds, plants, insects, mammals, reptiles & frogs); only rounded coordinates, group and month are sent; photos must be on iNaturalist's own hosts. `nature_sightings` (one row per species per family) is written from the server's own species list, never browser text (`POST games/nature/sightings` sets seen true/false; a species not on this month's list is refused). Kids tick (`lists.create`). Needs the weather location.
- **Spelling** (`/games/spelling`, `WordLookup`): `spelling_lists` (words cleaned to letters/apostrophes/hyphens, ≤30 per list); adding needs `school.create` (kids hold it), deleting `school.delete`. The device reads words aloud with the browser's `speechSynthesis` (no API); Datamuse flags likely typos on a draft list (`POST games/spelling/check`, one word each, pooled) and the Free Dictionary API gives a hint with the word itself masked as `____`.
- Game night now has two tab groups (Play together / Learn & explore, ≤4 each); a new Games page belongs in `FamilyMenu::HIDEABLE`.
- **Pitfall (broke the Medications page once):** a `watch(() => form.value…)` getter runs immediately, so the `ref` it reads must be declared above it. `tests/e2e/smoke.test.mjs` now opens `/health` and types in the add form; run `npm run audit:ui` on every page you touch.

### Report card, shopping flow, backup check

- **Report card extras**: `?month=YYYY-MM` shows the same cards for a calendar month (`ReportCardService::month`; points there = chore completions + approved school points, the streak is omitted because it is a "right now" figure; never the future, 24 months back). A parent (`chores.edit`) can write a 500-character **note** on a person's *week* (`report_card_notes`, unique per member + Monday, `PUT report-card/notes`, empty removes it, look the week up with `whereCalendarDay`); everyone with `chores.view` reads it and it prints. School points appear in the school block and the highlight.
- **Report card** (`/report-card`, Chores hub tab "Progress", `chores.view`): `ReportCardService::week($user, $monday)` assembles each person's week from existing data (approved chore completions, `ChoreScoreService` points/streak, school items finished/open, reading minutes); the school part needs `school.view` and members with nothing to show are dropped. `?week=` picks an earlier Monday (never the future, 104 weeks max). The Sunday recap carries `report` (one highlight line per person) and links to the page. The Chores hub tabs are now grouped (Day to day / Progress / Rewards & money).
- **Meal plan to shopping**: `GroceryListGenerator` answers with `items`, `meals`, `skipped` (pantry staples) and the controller adds `no_recipe` (planned meals with nothing to buy); the meal plan page shows them in a "ready" dialog with **Start shopping** → `/lists/{id}?store=1`, which `lists/Show` turns into store mode on mount.
- **Backup check**: `DatabaseBackup::verify($path)` reads a backup back without touching the database (every line parses, end marker + row count agree, tables with live data are present, not under half the live row count). `db:backup` verifies each new file, stores the result in cache `backup:verified` and alerts `roles.manage` users on failure; `/admin/health` shows it and has a per-file **Check** button (`POST admin/health/backup/verify`). It is the safe half of a drill; the wipe-and-restore proof stays in `DatabaseBackupTest`.

### Address check (US Census Geocoder)

`AddressLookup` standardises a typed US address through the Census Geocoder (`onelineaddress`, free government service, no key, fixed host, generic `FamilyApp/1.0` agent). **Only the typed address leaves the server, and only when the person presses "Check address"** (`AddressCheckButton`, used by the place form and the contact form); there is deliberately no type-ahead, which would send partial home addresses on every keystroke. `GET /address/check?q=` (places or contacts create/edit permission, `throttle:20,1`): 200 `{matches[]}` (up to 3: `formatted`, `line1`, `city`, `state`, `zip`; the Census answers in capitals, so `tidy()` rewrites them), 404 no match (a vague "north side of the lake" is fine and stays as typed), 503 when the service is slow or down (never cached). Cache keys are a hash of the address. The person always accepts or ignores a suggestion; a place takes the one-line form, a contact fills line 1, city, state and zip and leaves line 2 alone. The match also carries `lat`/`lon` (Census `y`/`x`); a **place** stores them only when its address was picked from a check (editing the address text by hand clears them), and the family's **home** stores them (see Distances). Cache key prefix is `address2:` (bumped when coordinates were added).

### School points (parent-approved)

`school_points` is a **ledger** (owner `user_id`, `family_member_id`, unique `school_item_id` / `reading_log_id` so there is one award each, `points`, `reason`, `approved_by`, `awarded_at`; the item/log FKs are `nullOnDelete` so deleting finished work never takes earned, possibly spent, points away). `SchoolPointsService` is the only writer (`SchoolPoint` has no fillable). Values live in `config/school.php`: assignment 5, form 2, reading 1 point per 10 minutes capped at 5 per log. **Children add and tick their own items, so nothing counts until a parent approves**: a child's tick (or reading entry) shows "Waiting for a parent"; a user with `school.edit` approves it (`POST school/items/{id}/approve`, `school/reading/{id}/approve`; no new permission, no seeder step), and a parent's own tick or reading entry is approved on the spot (like chores). Once approved a child can't reopen the item (403); a parent reopening revokes the points. Only work from the last 14 days (`school.approve_within_days`) can be approved, so turning this on never floods the queue with old items. Points feed `ChoreScoreService` (`school_points` in weekly/overall scores, so the scoreboard, rewards balance and recap all see them; **streaks are unaffected**), the school page (chips, Approve buttons, a waiting banner) and Heads up (`school-approve`, parents only). Existing installs need `php artisan migrate`.
### Services canary (outside APIs)

`php artisan services:canary` (`ServicesCanary`) asks every outside service the app uses (RxNorm, MedlinePlus, openFDA, iNaturalist, Datamuse, Free Dictionary, Open Library, Open Trivia DB, NHTSA x2, Nager.Date, Open-Meteo x2, NOAA tides, NWS, Census, Open Food Facts) a known question **through the app's own service classes**, so a changed answer shape fails there instead of in a family's browser. Array cache, a throwaway unsaved user with a fixed location, nothing stored or pushed, one retry per check (`config('canary.pause')`, 6 s, also keeps Open Trivia DB under its rate limit). Exit 1 on any failure. `.github/workflows/services-canary.yml` runs it **weekly (Mondays) and on demand** and opens or comments on a `service-canary` issue. **A new outside service gets a check here.** It found a real bug on its first run: Datamuse lists a word first when it knows it (it knows "definately"), so the spelling check never flagged common misspellings; `WordLookup::likelyTypo` now also flags a rare word (< 0.5 per million) with a far commoner one (40x) within two letters. Datamuse cache keys are `datamuse2:`; bump the prefix when the rule changes or 30-day-old answers hide it. NWS is asked directly because `WeatherAlerts::refresh` swallows failures.

### Distances (straight line from home)

`users.home_address/home_lat/home_lon` (on the **family owner**, set by `family.edit` through the Places page's "Set home" dialog → `PUT places/home`, which only accepts coordinates produced by the Check address button) and `places.lat/lon` give each place `distance` = `{miles, minutes, walkable}` (`App\Support\Distance`, haversine). **There is no routing service**: the drive time is the straight line × `config('distance.road_factor')` (1.3) driven at tiered speeds (`config('distance.speeds')`: first 10 road miles at 25 mph, next 50 at 40, the rest at 55; the page shows hours past 90 minutes), so the UI always says "about … (rough)". Places without a checked address show nothing and sort last under "Nearest first". Only the typed address ever leaves the server (to the Census geocoder, when a button is pressed). Events do not use it yet (they have free-text locations, no coordinates). Existing installs need `php artisan migrate`.
### Movement challenge & private weight log

**Movement** (`/movement`, Chores hub tab under "Progress", reuses `chores.view` to see/log and `chores.edit` to set challenges, so no seeder step): `movement_logs` (owner `user_id`, `family_member_id`, `logged_on`, `kind`, `minutes` 1–600, `created_by`) and `movement_challenges` (`target_minutes`, `starts_on`/`ends_on`, optional `reward`, `completed_at`). Like chores, a user without `chores.edit` can log **only for their own family member** (`myFamilyMember()`), and only the author or a parent can remove an entry. `MovementService::entries()` merges taps with what the family already records, as **labelled estimates**: pet walks (`pet_logs.kind = walk`, credited to the member linked to `logged_by`, `movement.pet_walk_minutes` when no minutes were given) and visits to park/playground/trail/water places (`movement.outing_minutes`, credited to nobody, shown as "Outings"); names of pets/places are shown only with `pets.view` + `places.view`. Progress = minutes in the challenge window across the whole family; `check()` (after every tap, on the page, and `movement:check` every 30 min for pet walks/visits) completes a challenge with a conditional update and pushes the family once. **Deliberately no points, no weights, no calories, no per-person targets**: children log their own minutes, so nothing here is spendable. Tunables are in `config/movement.php`. Existing installs need `php artisan migrate`.

**Private weight log** (`/my-weight`, linked only from the movement page, hidden from the `child` role with a 403): `personal_weights` is keyed by the **login** (`user_id` = the signed-in person, never `familyOwnerId()`), one row per day (look it up with `whereCalendarDay`, not `=`), `weight_kg` uses the `encrypted` cast. Nothing else reads the table: no family view, Ctrl+K, recap, report card, digest or realtime, and there are no goals, BMI or "target weight" on purpose (teens, body image). The Growth page remains the place for children's measurements. The backup holds only the ciphertext, so **APP_KEY matters here too**.

### Barcode lookup (Open Food Facts)

`ProductLookup` turns a barcode (8–14 digits, validated before anything leaves the server) into a product name via Open Food Facts (free, no key, fixed host, generic `FamilyApp/1.0` user agent — nothing about the family is sent). `GET /products/barcode/{code}` (`lists.view`, `throttle:30,1`): 200 product, 404 unknown (cached 1 h), **503 when Open Food Facts is slow or down (never cached — an outage must not be remembered as "no such product")**; found products are cached 7 days. `BarcodeScanButton` (list add row + pantry add row) uses the camera with `BarcodeDetector` where the browser has it (Chromium; not iOS Safari) and always offers typed digits; the list gets "Generic name (Brand)" + quantity, the pantry gets the generic name because staples match by name. The `Permissions-Policy` header allows `camera=(self)` for this.

### Design language & quick add

Warm paper palette (cream background, warm greys, 14px `--radius`), `shadow-card`/`shadow-lift` utilities, and **Fraunces** (self-hosted) for page titles: every `h1` and anything with `font-display` uses it. The default accent is **Clay**; every accent (including `graphite`, which now has its own block) only overrides the primary/tints, so the warm neutrals stay. Don't hard-code greys; use the tokens. `QuickAdd.vue` is the global "+" (bottom sheet, mounted in `AppSidebarLayout`): event, list item and memory are inline forms that post to the normal endpoints, everything else links to its page. To add an action, gate it with `can()` and keep forms to two or three fields; `GET /quick-add/options` supplies the lists. Per-person menu choices (`users.nav_prefs`: simple sidebar + up to four phone tabs, `App\Support\NavPrefs` / `lib/navCatalog.ts`) are presentation only, like kid mode; add a pinnable page to both `NavPrefs::TABS` and `TAB_CHOICES`. AppContent keeps `pb-28` on phones so the button never covers the last row.

### Family info ↔ Contacts

`family_info_entries` (the cheat sheet) can point at a `Contact` (`contact_id`, `nullOnDelete`). A linked line shows the contact's **live** phone/email/address (tap-to-call) to people with `contacts.view`; `value` keeps a text snapshot taken when it was linked (what everyone else sees, and what survives deleting the contact). `POST /info/{entry}/contact` turns a typed line into a new contact (pre-filled by the page, checked by the person) and links it; it needs `family.edit` + `contacts.create`. Family members are a separate list and aren't contacts.

### Availability (conflicts & find a time)

`Availability` says who is busy when: a person is busy during every **timed** event that tags them (or that their linked login attends); all-day items never block and an event tagging nobody says nothing about anybody. Repeating events are expanded through `RecurringEventService` starting a day early (an occurrence that began before the window can still overlap it). `GET /events/conflicts` feeds the warning in the event form (warn, never block; `exclude` = the event being edited) and `GET /events/free-times` the calendar's "Find a time" dialog (8am–9pm local, one suggestion per gap). Member ids are validated against the viewer's family.
### Family meeting

`family_meetings` (owner `user_id`, `week_of` = the Monday, free-text `notes` ≤10000, unique per family+week) behind `/meeting` (`family.view`; notes need `family.edit`). `FamilyMeetingService::week()` just assembles the week from existing data (`DailyDigestService::events/birthdays`, meal plan entries, `Bill::nextDueDate`), each part gated by the viewer's permissions. The page opens on the coming week from Friday; `?week=` overrides. Look the week up with `whereCalendarDay`, never `=`.
### Public holidays

`users.holiday_country` (owner, two letters from `HolidayService::COUNTRIES`, `family.edit` sets it via `PUT /holidays`, which also bumps `calendar:v:`) → `GET /events` appends the country's nationwide public holidays as **read-only, all-day pseudo events** (`source = 'holiday'`, string id, midday UTC like every all-day event; never stored, so they're not in the ICS feed, reminders or the Availability checks). `HolidayService` calls Nager.Date (free, no key, fixed host; only country + year are sent), caches a year for 30 days and a failure for 10 minutes — an outage just means no holidays. The calendar filter menu has a "Holidays" toggle (hide) and "Holidays…" (choose country; preselected from the browser locale).

### School tracker

`school_items` (owner `user_id`, `family_member_id`, `kind` = assignment|form, `due_on` — required for homework, optional for forms —, plain-text `notes`, `done_at`) and `reading_logs` (title, `read_on`, optional minutes) behind `SchoolController` → `school/Index` (Family hub tab). Permissions `school.*`: kids hold view + create, and tick items off through `POST school/items/{id}/toggle` (needs `school.create`, deliberately not `school.edit`); editing/deleting stay with parents. `done_at` isn't fillable. Surfaces: Heads up (`school-late` / `school-soon`), `school:remind` (hourly, 7 am local, one alert a day listing what is past due/due today/tomorrow), Ctrl+K. No reward points for homework yet (points come from `ChoreScoreService`; wire it in there if wanted). Existing installs need `php artisan migrate` and `php artisan db:seed --class=RoleAndPermissionSeeder`.
### Gifts (parents only)

`gift_ideas` (owner `user_id`; recipient = `family_member_id` **or** typed `recipient_name`; `occasion` + `occasion_on`, `price_cents`, http/https-only `url`, `status` idea|bought|wrapped|given) behind `GiftController` → `gifts/Index` (Family hub tab). `gifts.*` is in `Permission` but the **child role holds none** (it's the surprise list), so kids get a 403 and never see it in search. A "Birthday" idea for a member with a birth date defaults `occasion_on` to their next birthday; Heads up (`gift-soon`) flags ideas still at `idea` within 14 days. Status moves through `PATCH gifts/{id}/status` (`gifts.edit`). Existing installs need `php artisan migrate` and `php artisan db:seed --class=RoleAndPermissionSeeder`.

### Vehicles (parents only)

`vehicles` (owner `user_id`, name/make/model/year/plate/vin, latest `odometer`, `is_active`) + `vehicle_records` (`title`, `occurred_on`, `odometer`, `cost_cents`, `next_due_on`, `next_due_odometer`) behind `VehicleController` → `vehicles/Index` (sidebar, Home & money; no hub tab). `vehicles.*` is in `Permission` but the child role holds none. Like pet records, **a due date is retired once a newer record with the same title exists** on that vehicle (the page's `due` list, Heads up `vehicle-late`/`vehicle-soon`, and `vehicles:remind` all apply it). `vehicles:remind` (hourly, 9 am local) warns at 14/7/0 days, deduped by due date so logging the job again re-arms it. Saving a record with a higher odometer bumps the vehicle's. No budget/expense link yet. **NHTSA look-ups** (free, no key, fixed hosts `vpic.nhtsa.dot.gov` / `api.nhtsa.gov`, generic `FamilyApp/1.0` agent, only a VIN or make/model/year leaves the server): `VehicleLookup::decodeVin` (cached 30 days) fills year/make/model in the vehicle dialog (`GET vehicles/vin/{vin}`, 404 unreadable, **503 when NHTSA is down — never cached**) and `::recalls` (cached 1 day; NHTSA lists every campaign ever filed for the model year, so the UI shows a count + the newest three and says recalls are per model, not per car). `vehicles:recalls` (hourly, **Mondays 9 am local, once per family** at the owner's timezone, alerts every parent with `vehicles.view`) records announced campaign ids in `vehicles.recalls_seen`; a vehicle's first check only alerts on recalls from the past year and records the rest silently. A failing lookup skips the vehicle until next week. Existing installs need `php artisan migrate` and `php artisan db:seed --class=RoleAndPermissionSeeder`.
### Health records

`health_records` (owner `user_id`, `family_member_id`, `kind` vaccine|checkup|dental|vision|specialist|illness|other, `title`, `occurred_on`, `provider`, `next_due_on`, notes) behind `HealthRecordController` → `health-records/Index` (Family hub tab "Records"; per-person tabs, print view for school forms). Permissions **reuse `growth.*`** (kids view; parents add/delete — same model as Medications and Growth), so no new seeder step. `HealthRecord::openDue()` is the one rule for "which due dates still matter": a newer record with the same title **for the same person** retires the old one (page, Heads up `health-late`/`health-soon` and `health:remind` all use it). `health:remind` (hourly, 9 am local, parents = `growth.edit`) warns at 30/7/0 days, deduped by due date. Existing installs need `php artisan migrate`.
### Gatherings (guest list, RSVPs, potluck)

`gatherings` (owner `user_id`, `starts_at` UTC — the form posts `starts_local` in the host's timezone —, `host_name`, `potluck`, `rsvp_open`, optional `event_id`), `gathering_guests` (status pending|yes|no|maybe, `party_size`, `source` host|link) and `gathering_dishes` (claimed by a `guest_id` or a host-typed `brought_by`). Host pages (`GatheringController` → `gatherings/Index|Show`, sidebar "Plan") reuse `events.*`. Guests and dishes are addressed by plain id under their gathering and looked up **through** the gathering (`$gathering->guests()->findOrFail`), so another family's ids 404. The **public RSVP page** (`RsvpController`, `GET/POST /rsvp/{token}`, no login, `throttle` 60/20 per min) is the only unauthenticated write path for family data: the token is 40 random chars, looked up by sha256 (`rsvp_token_hash`) and also kept encrypted (`rsvp_token_enc`) so the host can copy the link again; "Make a new link" rotates it. It exposes only title/time/place/host name/description and the potluck list (dish names + taken flag) — never guest names. An answer is keyed by case-insensitive name (answering again updates it); a dish can be claimed once; saying "no" frees the guest's dishes; caps: 200 guests, 100 dishes. It reuses nothing from the user session, so keep it free of `auth()`. Realtime maps guests/dishes to the gathering's owner. Existing installs need `php artisan migrate`.

### Family menu (hide unused features)

`users.hidden_nav` (JSON list of hrefs, stored on the **family owner**) → shared Inertia prop `hiddenNav` (`App\Support\FamilyMenu::hidden`, so every member gets the owner's list). People with `family.edit` tick/untick pages under Settings → Appearance (`FamilyMenuPrefs.vue` → `PUT /family-menu`). `AppSidebar`, `MobileTabBar` and `SectionTabs` filter with `useHiddenNav().isHidden(href)`. **Presentation only**, like kid mode and `NavPrefs`: permissions are untouched and a hidden page still opens from a link or Ctrl+K. The sidebar list lives in `lib/navItems.ts` (`buildNavItems`) and hub tabs in `lib/sections.ts`; `FamilyMenu::HIDEABLE` must list every href in both except the anchors that can't be hidden (`/dashboard`, `/calendar`, `/family`, `/chores`, `/games`, `/admin/health`) — `FamilyMenuTest` parses the two TS files and fails on drift, so **adding a menu page or hub tab means adding its href to `HIDEABLE`**. Existing installs need `php artisan migrate`.

### What's new (changelog)

`config/changelog.php` is the single source for the in-app **What's new** page (`ChangelogController` → `WhatsNew.vue`, in the sidebar's Family group with a per-device "new" dot via the shared `latestRelease` prop + `useWhatsNew`) **and** `CHANGELOG.md` for GitHub (`php artisan changelog:export`). When you ship something, add (or extend the newest) release there: write for the family — what a person can now do — as `['new'|'better'|'fixed', text]` items, put developer-only work (refactors, tests, CI, dependency bumps) under `behind`, list the PR numbers in `prs`, then re-run `changelog:export`. `ChangelogTest` fails if the file drifts from the config, ids repeat, dates aren't newest-first, or a PR is listed twice.

### Family goals (shared chore-point target)

`family_goals` (owner `user_id`, `title`, `target_points`, optional `reward`, `starts_on` = the owner's local day it was set, `completed_at`). `FamilyGoalService`: progress = **approved** chore points (the `approved` global scope hides pending) by every family member on/after `starts_on` — nothing is spent, unlike rewards. `check()` marks a goal met with a conditional update (so it announces once) and sends a `PushAlert` to the whole family; it runs after an approved tick (`ChoreCompletionController::toggle`/`resolve`) and from `goals:check` (every 10 min). The oldest unfinished goal is the current one; a met one stays visible for a week. Parents (`chores.edit`) create/remove (`POST family-goals`, `DELETE family-goals/{id}`); everyone with `chores.view` sees the bar on Rewards (`FamilyGoalCard`) and the wall display. Existing installs need `php artisan migrate`.

### Money: allowance & goals

`allowances` (weekly amount + per-chore-point rate, pay day, `last_paid_on`) → `allowance:pay` writes a `SavingsEntry`; a new allowance is never retroactive. `savings_goals` are measured against the savings balance; `SavingsService::checkGoals` celebrates once and re-arms after a payout (call it after any savings write).

### Growth tracking

`growth_measurements` (owner `user_id`, `family_member_id`, always **metric**: cm/kg) + `family_members.birthdate/sex`. `GrowthReference` reads the public-domain CDC 2000 LMS tables in `resources/growth-data/` (infant tables <24 mo, 2–20 y tables after; head circumference to 36 mo; BMI from age 2) and returns percentile + median per measurement and monthly curves for the chart; nothing exists past age 20 (adults get a trend line). Percentiles are computed server-side in `GrowthController::present`; units (ft/lb vs cm/kg) are converted in the browser (`lib/growth.ts`). Permissions `growth.*` (kids: view only). Birth date/sex are edited from the Growth page (`growth/members/{member}`).

### Chores: approval & limits

- `ChoreCompletion` has a global scope `approved` — **pending completions are invisible to every points/streak/digest query by default**. Use `withoutGlobalScope('approved')` only where pending ones must be seen (the approval queue, My Day, the toggle itself).
- A chore with `requires_approval` makes kids' completions `pending`; users with `chores.edit` approve/reject via `PATCH chore-completions/{id}` and are auto-approved themselves.
- Completions are bounded: no dates beyond today+1 and nothing older than 7 days; users without `chores.edit` can only complete their own assignments. Points are spendable (rewards), so keep these guards.

### Family invites

`FamilyInvite` tokens are stored **hashed** (`token_hash`); the plain token is only returned once at creation. Guests landing on `/invite/{token}` get `url.intended` set so Fortify returns them there after login/register. Keep `accepted_at`/`accepted_by` in `$fillable` — omitting them silently breaks single-use.

`REGISTRATION_OPEN=false` makes sign-ups invite-only (`CreateNewUser::ensureRegistrationAllowed`); the first account is always allowed.

### Family board

`BoardPost`/`BoardController`: viewing and posting reuse `lists.view`/`lists.create`; **pinning and deleting others' posts needs `family.edit`** — kids hold `lists.edit`/`lists.delete`, so don't use those for moderation.

### Budget insights & CSV import

`BudgetInsightsService` builds the six-month trend and category breakdown from `BudgetService::getMonthlyOverview` (so numbers match the page) and is sent as a **deferred** Inertia prop (`<Deferred data="insights">`). The insights also carry a `recurring` block (active bills scaled to a year; bills *are* the subscription tracker, there is no separate model). `ExpenseCsvImporter` detects delimiter/headers; if the file has any negative amounts, negatives are spending and positives are skipped. Expenses must be created via `$owner->expenses()->create()` — `user_id` isn't fillable.

**CSV auto-categorising**: `merchant_rules` (owner `user_id`, `merchant_key` from `MerchantRule::keyFor` — letters only, bank noise dropped, first two words —, `budget_category_id`, unique per owner+key). The importer files each row by the file's own category column, else a saved rule, else (only when the person ticked "Let Claude suggest", `DocumentScanner::categorizeMerchants`, **merchant names only — never amounts or dates**) Claude's pick restricted to the family's own category names, else the default. Rows decided by Claude or the default come back in `review`; the modal lets the person fix them and `POST expenses/import/review` moves those expenses (owner-scoped) and upserts the rules, so the next import files them itself. Existing installs need `php artisan migrate`.

### Pantry

`PantryItem` staples are skipped by `MealPlanController::generateGroceryList`. Matching is **exact on `PantryItem::normalize()`** (case, plurals, parentheticals) and deliberately not fuzzy — a wrong skip means a missing ingredient at the store. Skipped names are flashed to the list page via `session('status')`.

### Dashboard performance

The dashboard defers its two heaviest cards (`scoreboardSummary`, `onThisDay` via `Inertia::defer`; props are optional in `Dashboard.vue`) and shows **Heads up before the setup checklist** (which is collapsed to the next step). Use `$user->myFamilyMember()` (cached per instance, includes an owner's own entry) instead of re-querying `family_members` for "me". The UI font (Instrument Sans) is self-hosted via `@fontsource-variable/instrument-sans`; the CSP no longer allows an external font CDN.

### Timezones

The app timezone is UTC. For "today"/"this week" use `$user->localNow()`, never `Carbon::now()`/`today()` (the user's timezone is auto-detected from the browser on first load). Don't change the PHP default timezone per request — it would corrupt stored timestamps.

### Validation

New endpoints with more than a couple of rules get a Form Request (`app/Http/Requests/{Pets,Gallery,…}`; scope `exists` rules with `$this->user()->familyOwnerId()`); ownership of route-bound models stays in the controller (plus the `owns.models` net). Pet care, the gallery photo actions, savings/rewards, cookbooks, recipes, contacts, chores, bills, income, memories and places already use them. Single-field checks (Yahtzee moves, redeem/resolve) stay inline on purpose; PetController's 35-rule profile and a few others are still inline — convert them when you next touch them.

### Cross-family safety

The `owns.models` middleware (`EnsureOwnsRouteModels`, on the whole authenticated group) 403s any route-bound model whose `user_id` isn't the viewer's family owner — a safety net, not a replacement for the checks below. Models with `const NOT_FOUND_ACROSS_FAMILIES` (gallery) answer 404 instead. `CrossFamilyIsolationTest` fails if a route binding a family-owned model isn't behind it (new public routes need an explicit allowlist entry there).

Any `exists:` validation rule on a family-owned table must be scoped: `Rule::exists('table', 'id')->where('user_id', $ownerId)` (shared rows with `user_id IS NULL`, e.g. cuisines/tags/event types, use `whereNull('user_id')->orWhere(...)`). Admin members can only be modified by users with `roles.manage`. Owners can't delete their account while other members are linked.

### Security headers & rate limiting

`SecurityHeaders` middleware adds baseline headers plus a **nonce-based Content-Security-Policy** (`config/security.php`, `CSP_MODE=report-only|enforce|off`, default report-only; violations POST to `/csp-report` and are logged as `CSP violation`). Inline `<script>`/`<style>` in blade views must carry `nonce="{{ Vite::cspNonce() }}"`; scripts load only from self. Images allow any https host (recipe imports), `connect-src` allows Backblaze + Reverb. New external origins (CDN, analytics) must be added to the policy or via `CSP_EXTRA_SCRIPT`/`CSP_EXTRA_CONNECT`. Run `npm run audit:ui` with `CSP_MODE=enforce` after UI changes — violations show up as console errors. The authenticated route group uses the `family` rate limiter (300/min per user).

### Gallery (photos & videos on Backblaze B2)

`GalleryController` + `GalleryStorage` (`config/gallery.php`, disk `gallery` = B2 via the S3 driver; `GALLERY_DISK=local` for dev/tests). Uploads are **three steps**: `POST /gallery/uploads` registers a `pending` `MediaItem` and returns presigned PUT targets → the browser PUTs the file (+ a thumbnail it generates itself, see `useGalleryUpload.ts`) → `POST .../complete` verifies the object exists and flips it to `ready`. Pending items are invisible and pruned daily (`gallery:prune-pending`). On a non-S3 disk the same protocol is served by signed local routes. Files are private; the app hands out signed URLs (stable per hour so thumbnails cache). Permissions `gallery.view/create/edit/delete` (kids: view+create). Organise = albums (drag items onto an album chip, drag to reorder when sorted "My order"), free-form tags, "who's in it" (family members), favourites, bulk actions via `POST /gallery/bulk`. `user_id` isn't fillable on gallery models — create through the owner relations. B2 needs `request_checksum_calculation=when_required` (already in the disk config) and a CORS rule (README).

**Pets in photos**: `media_item_pet` pivot ("Who's in it" also lists pets; `?pet=` filter, bulk add/remove via `people_add`/`people_remove` with `pet_ids`, "Photos of X" link on the pet page). Pets are only serialised/synced for users with `pets.view`; `pet_ids` validates against the family's own pets.

**Cast to a TV**: the lightbox shows a cast icon on videos when the browser reports a target (`video.remote.watchAvailability` — Chrome/Android → Chromecast, Google TV, Cast TVs; Safari's `webkitShowPlaybackTargetPicker` → AirPlay). The TV fetches the signed video URL itself (≈1 h link; HEVC `.mov` may not play). Deliberately no Google Cast SDK (it would need an external script + CSP change); Roku/LG without Cast can't be reached from a web page.

Gallery extras: multi-tag filters (`tags=1,2&tag_mode=any|all`), tag rename/merge/delete (`GalleryTagController`), **public share links** (`GalleryShareController`, `/s/{token}`, token stored hashed, optional expiry, never exposes GPS; local-disk fallback uses `gallery.shared.file` signed routes), streamed **zip downloads** (`GalleryZip`, STORE method, reads straight from the disk), duplicate detection (browser-computed `fingerprint` = SHA-256 of size + first/last MB → 409 on re-upload), comments/emoji reactions (`GalleryEngagementController`, anyone with `gallery.view`; comment/reaction tables use `author_id`/`reactor_id`, NOT `user_id`), monthly **auto-albums**, event/recipe links (`media_items.event_id/recipe_id`, set null on delete; recipes page shows a photo count), GPS captured from EXIF (filter "Has location", link opens OpenStreetMap on click — no map tiles are loaded), a Storage page, and an "On this day" dashboard card. Tests run against `Storage::fake` for the gallery disk (set globally in `tests/Pest.php`) — never remove that: account deletion purges the disk.

### Realtime (Reverb websockets)

Optional and off by default (`BROADCAST_CONNECTION=log`). When set to `reverb`, `App\Support\FamilyRealtime` pings `FamilyDataChanged` on the private `family.{ownerId}` channel whenever a family model in `FamilyRealtime::MODELS` is saved/deleted (add new models there). The ping carries **no data**: `useRealtime()` (mounted in `AppSidebarLayout`) answers it with an Inertia `router.reload()` of the current page, mapping resource → page prefixes in `useRealtime.ts`, so permissions/visibility are still enforced by the controllers. Pages that used polling (`lists/Show`, Yahtzee, duels) only poll when `page.props.realtime` is null. Needs `reverb:start`, a queue worker (events are queued) and the `REVERB_*`/`VITE_REVERB_*` env vars (see `.env.example`). Lazy loading is prevented outside production, so use eager loads / direct queries in observers.

### Wall display & photo frame

`/display` (read-only, full screen, polled each minute) shows today; its photo button (or `/display?frame=1`) switches to **photo frame** mode: full-brightness slideshow of the family's gallery photos ("on this day" first), a small clock, the caption and "N years ago today". Pure presentation — same data and permissions as the normal display; the page carries an `sr-only` h1 for the audit.

### Navigation & page layout

- **Sidebar hubs**: entries with `hub` (Chores, Game night, Family in `lib/navItems.ts`) fold open in `NavMain` to show their `SECTIONS` pages (same permission/hidden filtering, Family clustered by `group`); the hub unfolds itself when active and scrolls into view. `AppSidebar` reports which hubs it is folding out (`useHubsInSidebar`), and `SectionTabs` hides its in-page switcher on `md+` only while the sidebar is expanded and lists that hub, so kid mode / simple menu / a collapsed sidebar still get the in-page one. Keep group labels at `text-sidebar-foreground/80` (the `/60` failed contrast) and plain `<li>` inside the `<ul>` (axe `list` rule).
- **Command menu & launcher**: `lib/pageCatalog.ts` (`allPages()`) is the one list of every destination (sidebar entries, hub tabs, plus extras with synonym `keywords`: settings, cookbooks, holidays…). `usePageSearch` filters it by permission and scores title/keywords; Ctrl+K (`SearchDialog`) shows the full grouped list when empty (plus recents in localStorage) and "Go to" matches above the server results, and the phone "More" opens `MoreLauncher` (grid + filter; respects hidden pages while browsing; kid mode and the simple menu keep the sidebar drawer). **A new page needs an entry in the sidebar or `sections.ts` (picked up automatically) or in `extras` of the catalog.** Settings → Household (`settings/household`, `family.edit`) is a link hub for family-wide settings that live elsewhere; add a row there when a family-wide setting is added.
- **Section switcher**: `SectionTabs` shows small hubs (Chores, Game night) as one row of rounded pills; a hub whose tabs carry a `group` (Family: Family life / Health & school / Plans & paperwork) shows labelled pill rows on `md+` and, on phones, one card (current page) that opens a bottom `Sheet` grid of every page with its icon + `blurb`. A new tab needs `icon`, `blurb` and (in Family) a `group` with ≤4 pages so a row never wraps. The Family menu's hidden pages and permissions filter every entry.
- **Hub sections** (`resources/js/lib/sections.ts`): Chores (Chores/Scoreboard/Rewards/Savings), Game night (Scorekeeper/Yahtzee/Duels/Memory) and Family (Members/Info/Growth/Medications) each have ONE sidebar entry and a shared tab bar (`SectionTabs`). To add a page to a hub, add a tab there (regex `match` + optional `permission`) and render the page inside `<PageShell section="…">`; the sidebar entry's active state comes from the same regexes. Breadcrumbs for hub pages are `Hub › Page`.
- **`PageShell`** is the one page container (`p-4 sm:p-6`, width presets `sm|md|lg|xl|2xl|full`); page titles are `text-2xl font-semibold tracking-tight`. Don't hand-roll container classes on new pages.
- Sidebar items are active on their own path and anything beneath it (`/recipes/12` keeps Recipes lit). On phones `MobileTabBar` gives Home / Calendar / My Day / Lists / More (opens the sidebar drawer); the dashboard's **Heads up** card (`App\Services\HeadsUp`) surfaces overdue maintenance, waiting doses, driverless rides, your due tasks and birthdays — add new "needs a person" signals there. It also covers expired/expiring documents, broken calendar subscriptions, a failing Google sync and a stale scheduler heartbeat.

### UI conventions (feedback, titles, accessibility)

- **Never use `window.confirm`/`alert`.** `const { confirm } = useConfirm(); if (!(await confirm('Delete this?'))) return;` shows the styled dialog (wording with "delete/remove" gets the red button). `ConfirmHost` and `Toaster` are mounted once in `AppSidebarLayout`.
- **Feedback:** `api()` toasts failures the user can't otherwise see (network, 403, 419, 429, 5xx; 422 stays inline) and accepts `{ toast: 'Deleted' }` as a 4th argument for success messages; use `toast.success()/error()` from `composables/useToast` elsewhere.
- **Search:** Ctrl+K / `SearchController` returns one section per feature the viewer may see (recipes, lists, events, chores, contacts, pets, places, memories, family, photos). Give a new feature a section there (permission-gated, owner-scoped, LIKE wildcards escaped) and a test in `SearchTest`.
- **Shortcuts:** `useShortcuts` (mounted in `AppSidebarLayout`) handles `g`+letter navigation and `?` (cheat sheet); add new ones to `NAV_SHORTCUTS` in `composables/useShortcuts.ts`. The first-run checklist is `App\Services\GetStarted` (shown to `family.edit` users until all steps are done) — add a step there when a feature needs setup.
- Every page needs a `<Head title>` and exactly one `<h1>` (visible, or `sr-only` when the layout already shows the title). The layout provides a skip-to-content link (`#main-content`).

### Mobile conventions (audited at 390px and 360px)

- Phones are the primary device. Verify new pages at 360×640: no horizontal overflow, content not hidden behind `MobileTabBar` (AppContent has `pb-16 md:pb-0`), tap targets ≥ 40px.
- `app.css` has an unlayered `@media (pointer: coarse)` block: form fields are forced to 16px (iOS zooms the page on focus below that), 32px icon buttons get a 40px hit area, checkboxes/breadcrumbs get enlarged hit zones. Don't fight it with `text-xs` on inputs.
- **Dialogs and sheets scroll** (`max-h-[calc(100dvh-1.5rem)] overflow-y-auto` in the shared components) so tall forms stay reachable with the keyboard open — keep new modals inside `Dialog`/`Sheet`, not hand-rolled overlays.
- Don't put more than ~3 controls in a row at phone width; use a full-width row (see the calendar view switcher) instead of shrinking text below 12px.

### UI building blocks (use these, don't re-invent)

- **`MemberAvatar`** wherever a person is identified (initials in their colour, or their photo from `FamilyMember::avatar_url`; photos live privately on the gallery disk, `FamilyAvatarController`). Controllers that serialise members with a column list must include `avatar_path,updated_at` for the photo to show.
- **`EmptyState`** (icon, title, one-line explanation, action button) instead of a bare "No X yet".
- **`lib/celebrate.ts`** (`floatText`, `confetti`) for rewarding moments — decorative only, auto-disabled by OS reduce-motion or the in-app Animations setting (`data-motion="reduced"`).
- **Touch gestures:** `v-swipe-row` (`lib/swipeRow.ts`) for row actions, `useSwipe` for page swipes (it ignores diagonal scrolls), pull-to-refresh is global (`PullIndicator`).
- **Per-device display prefs** (text size, animations) are cookies rendered into `<html>` like the accent; text size scales the whole rem-based UI, so verify new layouts at 125%.
- Accent colour is saved on the account (`users.accent`) and wins over the device cookie.
- **`npm run test:e2e`** (`tests/e2e/smoke.test.mjs`, node:test + playwright-core) drives the few must-not-break flows through the real UI at 390px: sign in, dashboard order, labelled Add chore, add a pet + log a meal, add/delete a memory, save a place + log a visit, calendar. Same prerequisites as the audit (CI: `.github/workflows/e2e.yml` seeds a throwaway SQLite DB and runs it on PRs); it **creates data** (and deletes its own test pet), so aim it at a dev/throwaway DB. Add a flow here when a feature's happy path is UI-only.
- **`npm run crash-check`** (`scripts/crash-check.mjs`) opens **every** parameter-free page the Laravel route list exposes behind `auth` (so a new page is covered the day it exists, no list to maintain) and fails on a script exception, a console error (CSP violations count when `CSP_MODE=enforce`) or a 5xx. It runs in the e2e workflow after the smoke tests. It is the wide net under the fussier `audit:ui`; it was added after a `watch` read a ref declared further down and took the Medications page down for a day. Pages that need an id in the URL aren't reached.
- **`npm run audit:ui`** crawls the app at phone / phone-dark / phone-xl (360px, largest text size) / desktop and fails on overflow, axe violations, missing title/`<h1>`, sub-16px fields on phones and console errors (needs a running app, a login, and `npx playwright-core install chromium` or `CHROMIUM_PATH`). Run it before shipping UI changes.

### Accent themes

Per-device accent colour (Settings → Appearance): cookie `accent` (unencrypted, see `bootstrap/app.php`) → `data-accent` on `<html>` (rendered by `app.blade.php`, no flash) → `html[data-accent='…']` / `html.dark[data-accent='…']` blocks at the end of `resources/css/app.css` override the shadcn tokens (primary, ring, accent, sidebar, tinted neutrals). The blocks are **generated** — light primaries are solved to ≥5.8:1 on white so `text-primary` on a `bg-primary/10` tint stays AA; dark ≥6:1. To add or change a colour, regenerate with the same rules and re-run an axe `color-contrast` sweep over every accent × light/dark; also update `ACCENTS` in `composables/useAccent.ts` and `HandleAppearance::ACCENTS`. Use semantic tokens (`bg-primary`, `text-primary`, `border-primary`, and the status tokens `text-success` / `text-warning` / `text-destructive`, which carry their own light+dark AA values), never hard-coded greys/blues or `text-red-700 dark:text-red-400` pairs.

### Frontend Structure

- Pages: `resources/js/pages/{Feature}/` — Inertia page components
- UI components: `resources/js/components/ui/` — shadcn-vue primitives
- Feature components: `resources/js/components/{feature}/` — feature-specific
- Types: `resources/js/types/` — TypeScript interfaces
- Composables: `resources/js/composables/`
- Route helpers: `resources/js/wayfinder/` — generated by `@laravel/vite-plugin-wayfinder`

### Service Layer

Business logic for complex features lives in `app/Services/` (e.g., `ChoreScoreService` for gamification scoring, `BudgetService`, `RecurringEventService`).

## Key Gotchas

**reka-ui Checkbox**: Uses `modelValue`, NOT `checked`. Using `:checked` silently fails — the prop falls through as an HTML attribute. Correct: `v-model="val"` or `:model-value="val"` + `@update:model-value="handler"`.

**Type check**: `npm run types` (`vue-tsc --noEmit`) is clean and runs in the lint workflow — keep it that way.

## Code Style

- PHP: Laravel Pint (laravel preset), enforced in CI
- JS/TS/Vue: ESLint (Vue 3 essential + TypeScript) + Prettier (single quotes, 4-space indent, 80-char width). CI runs `npm run format:check`, so run `npm run format` before pushing (format only the files you touched while a branch is open, so diffs stay small).
- Import sorting enforced (`eslint-plugin-import-x`, rule `import-x/order`): builtin → external → internal → parent → sibling → index
- Type-only imports must use `import type` syntax
