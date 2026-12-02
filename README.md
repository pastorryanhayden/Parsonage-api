# Parsonage API

The Laravel API behind Parsonage, the Hayden family's app for the week's dinners,
store-split grocery runs and (soon) the family calendar. The SwiftUI app for iPhone
and Mac talks to it, and later so will Claude (MCP) and Alexa.

## Running it

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan test
```

On Forge, set `APPLE_CLIENT_IDS` to the app's bundle ID (comma-separate more than one).

To try the API before the app exists, mint a token on the server and use it as a Bearer token:

```sh
php artisan parsonage:token ryan@example.com --name=Ryan
```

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
