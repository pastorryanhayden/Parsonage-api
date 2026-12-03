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
sign-in page takes a token from `php artisan parsonage:token`.

## How it's organized

- **Sign-in:** `POST /api/auth/apple` takes Apple's identity token from the app, checks it
  against Apple's keys and returns a Sanctum token. No passwords.
- **Families:** `POST /api/households` starts a family (Walmart walked back to front, Aldi
  front to back, sections from the family's Cozi headings, a Groceries list).
  `POST /api/invitations` makes an invite code; `POST /api/invitations/{code}/accept` joins.
  `POST /api/members` adds a kid with no login. Everything else is scoped to the current
  family (`X-Household-Id` header, or your first family), so one family never sees another's data.
- **Grocery items** remember their store, section and staple flag. A new item waits in
  "Either" until someone picks a store once.
- **Lists:** Groceries plus person and event lists. `GET /api/stores/{store}/run` is the
  Walmart tab or the Aldi tab: every open list, grouped by section in walking order.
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
  grocery list, find recipes, plan dinners, build the list and add events. Alexa uses
  `/api/alexa/{token}` as a private skill's endpoint; every request must carry Amazon's
  signature. Items added this way are marked as coming from Claude or Alexa.

## Endpoints

| Method | Path | What it does |
| --- | --- | --- |
| POST | /api/auth/apple | Sign in with Apple, get a token |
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
