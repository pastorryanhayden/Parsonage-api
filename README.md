# Parsonage API

The Laravel API behind Parsonage, the Hayden family's app for the week's dinners,
store-split grocery runs and the family calendar. The SwiftUI app for iPhone
and Mac talks to it, and so can Claude (as a connector) and a private Alexa skill. A React
web app in `web/` is served at `/app`.

## Running it

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan test
```

On Forge, set `APPLE_CLIENT_IDS` to the app's bundle ID (comma-separate more than one), and
turn on the Scheduler (it runs `php artisan schedule:run` every minute) so outside calendars
refresh hourly. No queue worker is needed.

To try the API before the app exists, mint a token on the server and use it as a Bearer token:

```sh
php artisan parsonage:token ryan@example.com --name=Ryan
```

## The web app

`web/` is a React app (Vite, TypeScript, Tailwind with shadcn/ui, TanStack Query). It builds
into `public/app`, and Laravel serves it at `/app` (`/` redirects there), on the same origin as
`/api`, so there's no CORS to set up.

```sh
npm --prefix web ci
npm --prefix web run build   # typecheck, then build into public/app
npm --prefix web test        # vitest
npm --prefix web run dev     # http://localhost:5173/app/, proxying /api to localhost:8000
```

On Forge, add `npm --prefix web ci && npm --prefix web run build` to the deploy script.

Sign in with Apple on the web needs an Apple **Services ID** (Apple Developer > Identifiers >
Services IDs) with Sign in with Apple turned on, the site's domain, and the return URL
`https://<your domain>/app/`. Then in `.env`:

```sh
APPLE_CLIENT_IDS=com.example.parsonage,com.example.parsonage.web   # app bundle ID, Services ID
VITE_APPLE_SERVICES_ID=com.example.parsonage.web
# VITE_APPLE_REDIRECT_URI=https://<your domain>/app/   # only if it differs from that default
```

`VITE_` settings are read at build time, so rebuild after changing them. Until they're set, the
sign-in page offers email and password, and still takes a token from `php artisan parsonage:token`.

### Email (password resets and email confirmation)

Password reset links and "confirm your email" links go out by email, so production needs a
mailer in `.env`. Any SMTP service works (Postmark, Mailgun, Amazon SES, Resend, or a Gmail or
Fastmail app password):

```sh
APP_URL=https://parsonage.haydenindustries.com   # links in emails are built from this
MAIL_MAILER=smtp
MAIL_SCHEME=smtps            # or leave null for STARTTLS on port 587
MAIL_HOST=smtp.example.com
MAIL_PORT=465
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=parsonage@haydenindustries.com
MAIL_FROM_NAME=Parsonage
```

With `MAIL_MAILER=log`, emails land in `storage/logs/laravel.log` instead, which is fine for
testing. Signing up still works if mail isn't set up; the confirmation email just doesn't go.

### Journal photos

Journal photos are re-saved as JPEGs (2048 px on the long side, plus a 480 px thumbnail), which
also drops location and other camera data. They live on the `local` disk, in
`storage/app/private/journal`, so include that folder in backups. Set `JOURNAL_DISK` to another
disk from `config/filesystems.php` (an S3 bucket, say) to keep them elsewhere. Apps load them
through signed links that last a few hours, so no token is needed to show one.

PHP needs the `gd` and `exif` extensions. A web upload can carry several phone photos at once,
so allow big requests: `client_max_body_size 100M;` in the site's nginx config, and
`upload_max_filesize = 25M`, `post_max_size = 100M` and `max_file_uploads = 20` in PHP's
settings (Forge has fields for the first two).

## How it's organized

- **Sign-in:** `POST /api/auth/apple` takes Apple's identity token from the app, checks it
  against Apple's keys and returns a Sanctum token. `POST /api/auth/login` takes an email and
  password instead. Either way the app gets the same kind of token.
- **Two-factor:** per person, for password sign-in. Turned on from Your account in the web app
  (`POST /api/account/two-factor`, then `/confirm` with a code from the authenticator app). With
  it on, `/api/auth/login` answers with a five-minute `challenge` instead of a token, and
  `POST /api/auth/two-factor` with the challenge and a 6-digit `code` (or a `recovery_code`)
  returns the token. A code can't be used twice, a challenge dies after five wrong codes, the
  secret is encrypted with `APP_KEY`, and the eight recovery codes are stored only as hashes.
  Sign in with Apple doesn't ask for our code, since Apple accounts have Apple's own two-factor.
- **Passwords:** at least 10 characters (and, in production, not in a known breach). An
  account that only used Apple can add a password from Your account. Sign-in is limited to
  five tries a minute per email. Changing or resetting a password signs out other devices.
  An Apple sign-in only joins an existing password account once that account's email is
  confirmed.
- **Families:** `POST /api/households` starts a family (Walmart walked back to front, Aldi
  front to back, sections from the family's Cozi headings, a Groceries list).
  `POST /api/invitations` makes an invite code; `POST /api/invitations/{code}/accept` joins.
  `POST /api/members` adds a kid with no login. Everything else is scoped to the current
  family (`X-Household-Id` header, or your first family), so one family never sees another's data.
- **Grocery items** remember their section and staple flag. They don't belong to a store:
  everything on the list can be bought at either one.
- **Lists:** Groceries plus person and event lists. `GET /api/stores/{store}/run` is "I'm at
  Walmart" or "I'm at Aldi": every needed item on every open list, grouped by section in that
  store's walking order. Checking an item off records the store (`store_id`), so each store's
  "In the cart" and `POST /api/stores/{store}/run/finish` cover only what was bought there.
  The run's `either` list is always empty; it stays for older iPhone builds.
- **Meals:** recipes (full, or quick like Chick-fil-a), `PUT /api/meal-plan/{date}` for a
  recipe or free text, and `POST /api/meal-plan/build-list` for "Build my list": scale to
  servings, merge, staples to `GET /api/pantry-check`, the rest onto the store runs.
- **Calendar:** events for the whole family or for chosen people (each person has a color),
  all-day or timed, with repeats as RFC 5545 rules (`FREQ=WEEKLY;BYDAY=TU`). Times without an
  offset are read in the family's time zone (`America/Chicago` by default), and repeats keep
  their local time across daylight saving. Birthdays and anniversaries repeat yearly on their
  own. `GET /api/week` is the home screen: each day's events and dinner together.
- **Calendar links out:** `POST /api/calendar-feeds` makes a private `.ics` link for the whole
  family or one person, to subscribe to in Apple, Google or Outlook Calendar. Dinners come
  along as all-day "free" entries. Links can be revoked.
- **Outside calendars in:** `POST /api/calendar-subscriptions` takes a school's or Cozi's
  iCal link (https or webcal), syncs it straight away and then hourly. Its events show
  read-only. Links that point at private network addresses are refused, including after
  redirects.
- **Claude and Alexa:** a parent makes a private link on the Family page (or
  `POST /api/assistant-links` with `kind` `claude` or `alexa`). The link is shown once, acts as
  the parent who made it, and can be turned off. Claude uses it as a custom connector: an MCP
  server at `/mcp/{token}` with tools to read the week, read, add to and remove from the
  grocery list, find recipes, plan dinners, build the list, and add or delete events. Alexa uses
  `/api/alexa/{token}` as a private skill's endpoint; every request must carry Amazon's
  signature. Items added this way are marked as coming from Claude or Alexa.

## Endpoints

| Method | Path | What it does |
| --- | --- | --- |
| POST | /api/auth/apple | Sign in with Apple, get a token |
| POST | /api/auth/register | Make an account with email and password (and `invite_code` to join a family) |
| POST | /api/auth/login | Email and password: a token, or a two-factor challenge |
| POST | /api/auth/two-factor | Challenge plus `code` or `recovery_code`: a token |
| POST | /api/auth/forgot-password | Email a reset link |
| POST | /api/auth/reset-password | Set a new password from the link |
| PATCH | /api/account | Your name and email |
| PUT | /api/account/password | Add or change your password |
| GET, POST, DELETE | /api/account/two-factor | Two-factor status, start setup, turn off |
| POST | /api/account/two-factor/confirm | Finish setup with a code; returns recovery codes |
| POST | /api/account/two-factor/recovery-codes | Replace the recovery codes |
| GET | /api/me | You and your families |
| POST | /api/auth/logout | Revoke this token |
| POST | /api/households | Start a family |
| GET, PATCH | /api/household | The current family with members, stores, sections |
| GET, POST, PATCH, DELETE | /api/members | Family members, kid profiles |
| POST | /api/invitations | Make an invite code |
| POST | /api/invitations/{code}/accept | Join a family |
| GET, POST, PATCH, DELETE | /api/stores | Stores and their walk direction |
| GET, POST, PATCH, DELETE | /api/sections | Sections; `POST /api/sections/reorder` |
| GET, POST, PATCH, DELETE | /api/grocery-items | Items; `?search=` for typeahead |
| GET, POST, GET {id}, PATCH, DELETE | /api/recipes | Recipe box; ingredients by name |
| GET | /api/meal-plan?start=&days= | The week view |
| PUT, DELETE | /api/meal-plan/{date} | Fill, swap or clear a night |
| POST | /api/meal-plan/build-list | Build my list |
| GET, POST, GET {id}, PATCH, DELETE | /api/lists | Lists (archive with `archived: true`) |
| POST | /api/lists/{list}/items | Quick add by name |
| PATCH, DELETE | /api/list-items/{id} | Check off (`status: in_cart`), change store, remove |
| GET | /api/stores/{store}/run | A store's run in walking order |
| POST | /api/stores/{store}/run/finish | Clear what was checked off |
| GET | /api/pantry-check | Staples to check before shopping |
| GET | /api/week?start=&days=&member_id= | Each day's events and dinner |
| GET | /api/events?start=&end=&member_id= | Events in a range, repeats expanded |
| POST, GET {id}, PATCH, DELETE | /api/events | One event; `DELETE ?date=` skips one day, `&following=1` ends the series |
| GET, POST | /api/journal?before=&limit= | Family journal, newest first; post `body`, `entry_date` and `photos[]` as a form |
| GET, PATCH, DELETE | /api/journal/{entry} | One entry (the writer or a parent can change it) |
| POST | /api/journal/{entry}/photos | Add `photos[]` (20 per entry) |
| DELETE | /api/journal-photos/{photo} | Remove a photo |
| GET | /api/journal-photos/{photo}/{full\|thumb} | The image itself (signed link, no sign-in) |
| GET, POST, DELETE | /api/calendar-feeds | Private .ics links |
| GET | /api/ical/{token}.ics | The feed itself (no sign-in) |
| GET, POST, PATCH, DELETE | /api/calendar-subscriptions | Outside calendars; `POST {id}/sync` refreshes now |
| GET, POST, DELETE | /api/assistant-links | Private links for Claude and Alexa (parents only) |
| POST | /mcp/{token} | Claude's connector (MCP over HTTP, no sign-in) |
| POST | /api/alexa/{token} | The Alexa skill's endpoint (Amazon-signed requests only) |

## Connecting Claude

On the Family page, choose **Make a Claude link** and copy it. In Claude, open Settings, then
Connectors, choose **Add custom connector**, give it a name like Parsonage and paste the link as
the URL. Then you can ask things like "what's for dinner this week?", "add milk and paper towels
to the Aldi list" or "put Molly's basketball on Fridays at 6".

## Connecting Alexa

See [alexa/README.md](alexa/README.md).
