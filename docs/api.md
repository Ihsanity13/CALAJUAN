# Calajuan mobile API (v1)

The API the Calajuan Flutter app uses. It follows the website's rules exactly: the same
validation, the same approval queue and the same permissions.

- **Base URL:** `https://<your-site>/api/v1`. During development use your computer's
  address on the Wi-Fi, for example `http://192.168.1.20:8000/api/v1`. Start the server
  with `php artisan serve --host=0.0.0.0 --port=8000` so the phone can reach it.
- **Format:** JSON in, JSON out. Send `Accept: application/json` on every request.
- **Login:** every protected request needs `Authorization: Bearer <token>`.

## Contents

1. [Logging in](#1-logging-in)
2. [Answers and errors](#2-answers-and-errors)
3. [Public endpoints](#3-public-endpoints)
4. [Any logged-in user](#4-any-logged-in-user)
5. [Visitors](#5-visitors-role-user)
6. [Business owners](#6-business-owners-role-owner)
7. [Admins](#7-admins-role-admin)
8. [Sending forms with photos and files](#8-sending-forms-with-photos-and-files)
9. [Shapes](#9-shapes)

---

## 1. Logging in

| Method | Path | Body | Answer |
|---|---|---|---|
| POST | `/auth/register` | `name`, `email`, `password`, `password_confirmation`, `device_name`?, `account_type`? (`visitor` default, or `owner`) | **201** `{ token, user }` |
| POST | `/auth/login` | `email`, `password`, `device_name`? | `{ token, user }` |
| POST | `/auth/logout` | none | Ends this device's token only |
| POST | `/auth/forgot-password` | `email` | `{ message }`, the same whether or not the email has an account. Emails a link to the website's "Choose a new password" page (works 60 minutes). 5 a minute. Setting the new password logs out every token. |
| POST | `/auth/verify-email` | none (logged in) | Sends the "Confirm your email" link again. 6 a minute. |
| GET | `/me` | none | `{ data: user }`. Call it on start-up to check the saved token. |

**Account settings** (every role). Each answers with a `message`; the first three also return the updated `{ data: user }`.

| Method | Path | Body | Notes |
|---|---|---|---|
| PUT | `/me` | `name`, `email` | The email must not belong to another account. A new email has to be confirmed again (`user.email_verified` turns false and a link is sent). |
| POST | `/me/photo` | multipart: `photo` | JPG, PNG or WebP, up to 2 MB, at least 96×96. Replaces the old photo. `user.avatar_url` is null when there is none: show the initials. |
| DELETE | `/me/photo` | none | Removes the photo. |
| PUT | `/me/password` | `current_password`, `password`, `password_confirmation` | At least 8 characters. This token keeps working; every other token and website login ends. |
| DELETE | `/me` | `password` | **Visitors only** (403 for owners and admins). Deletes the account with its reviews, saved places, notes and preferences, and ends every token. |

**Business owners signing up** also send `business_name`, `category_id` and `business_phone`.
Their `verification_status` starts as `draft`.

**Keeping the token:**
- Store it in secure storage (for example `flutter_secure_storage`).
- Tokens don't expire. A `401` means the token was revoked or is wrong: send the user to the login screen.
- `device_name` names the token, for example "Ana's Pixel".

**Which screens to show** follows `user.role`:

| `role` | Who | Screens |
|---|---|---|
| `user` | Visitor | Browse, saved places, recommendations, reviews, preferences |
| `owner` | Business owner | Verification, then their places |
| `admin` | Calajuan team | Dashboard, approvals, everything else |

Admin accounts can't be created through the API.

**Limits:**
- Sign-up and login: 10 requests a minute.
- Directions: 20 a minute.
- Everything else: 120 a minute.

Going over answers **429**.

## 2. Answers and errors

| Status | Meaning | What the app should do |
|---|---|---|
| 200, 201 | Done | Many actions also return a `message` you can show as a toast |
| 401 | Not logged in, or bad token | Go to login |
| 403 | Not allowed for this role | Hide the action. For owners this can also be "Your business needs to be verified..." |
| 404 | Doesn't exist or isn't live | |
| 409 | Conflict | Already reviewed; category still in use; already decided by an admin; the same thing sent twice at once; verification is locked while it's being checked |
| 422 | Form errors | `{ message, errors: { field: ["..."] } }`. Show each message under its field. |
| 429 | Too many requests | Wait and retry |
| 503 | Directions service unavailable | Offer Google Maps |

**Lists with pages** (places, reviews) come as:

```json
{
  "data": [],
  "links": { "first": "", "last": "", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 3, "per_page": 12, "total": 30 }
}
```

Ask for the next page with `?page=2`. The other query parameters stay the same.

## 3. Public endpoints

| Method | Path | Notes |
|---|---|---|
| GET | `/places` | The directory, 12 per page. See the filters below. |
| GET | `/places/featured` | Up to 6 places for the home screen |
| GET | `/categories` | Place types `[{ id, name }]` |
| GET | `/interests` | `[{ id, name, color }]`. `color` is a name such as `green`; map it to your palette. |
| GET | `/options` | Every fixed choice; see below |
| GET | `/weather` | Calauan now plus 5 days, or `{ data: null }` when the weather service is down (hide the card) |

**`/places` filters** (all optional; the same as the website's `/places`):

| Parameter | Meaning |
|---|---|
| `q` | Search words. Accents are ignored, so "cafe" finds "Café". |
| `type` | A category id |
| `interests[]` | Interest ids. A place matches if it has any of them. |
| `budget` | 0, 1 or 2: a price ceiling |
| `sort` | `name` (default) or `rating` |

**`/options`** returns:
- `price_levels`, `budgets`, `distances`, `sorts`, `days` (Monday first)
- `interest_colors`, `registration_types`, `applicant_roles`, `route_modes`
- `directions_enabled`: when `false`, hide in-app directions and keep only "Navigate in Google Maps".

**`/weather` shape:**
- Top level: `temperature`, `condition`, `icon`, `rain_chance`, `severe`, `updated`, `updated_iso`, `tips[]`, `forecast[]`.
- Each `forecast[]` day: `date`, `condition`, `icon`, `high`, `low`, `rain_chance`.
- Turn the dates into "Tomorrow", "Wed"… on the phone.

## 4. Any logged-in user

| Method | Path | Notes |
|---|---|---|
| GET | `/places/{id}` | One place in full, plus `meta` (below). Pending or rejected places answer 404, except to their owner and to admins. |
| GET | `/places/{id}/reviews` | Newest first, 20 per page |
| GET | `/places/{id}/route?lat=&lng=&mode=car\|walk` | Directions from the phone's location; see below |

**`meta` on a place:**

| Field | Meaning |
|---|---|
| `is_saved` | Has this visitor saved it (null for owners and admins) |
| `can_review` | Show the "Rate it" form |
| `my_review` | This visitor's review, or null |
| `directions_enabled` | Whether in-app directions work on this server |

**Directions answer:**

```json
{ "data": {
  "mode": "car", "distance_m": 6262, "duration_s": 420, "traffic_delay_s": 0,
  "arrival": "2026-12-05T21:39:00+00:00",
  "points": [[14.1448, 121.3152], "..."],
  "steps": [{ "text": "Turn right onto ...", "maneuver": "TURN_RIGHT", "distance_m": 4752 }],
  "credit": "Route © TomTom"
}}
```

How to use it:
- **The line:** draw `points` on the map.
- **Steps:** each step's `distance_m` is how far it is to the next step; null on the last one.
- **Traffic:** `traffic_delay_s` is only meaningful for `car`.
- **Credit:** show `credit` on the map.
- **Live voice navigation:** open the place's `google_maps_url` in the phone's Google Maps app.

If there's no route, the answer has `reason` and a `message` to show:
- `no_route` (200): no way there from this location.
- `unavailable` (503): the service is down or has no key.

## 5. Visitors (role `user`)

| Method | Path | Body | Notes |
|---|---|---|---|
| GET | `/profile` | | `{ data: { user, counts: { want, visited, reviews }, reviews[] } }`. Each review has its `place` and `place_is_live` (false when the place was taken offline: show it, but don't open the place). |
| GET | `/saved` | | Query: `list` (`want`, `visited` or `all`, the default), `q`, `category`, `sort` (`recent`, `name`, `rating`, `distance`), `lat`/`lng`. Answer: `data[]` (place cards, each with `saved: { saved_at, visited_at, note, distance_km, reviewed }`) and `meta: { counts: { want, visited }, categories[] }`. `sort=distance` without a location falls back to `recent`. |
| PATCH | `/saved/{id}` | `visited`? (true/false), `note`? (up to 500, empty or null removes it) | Moves it between Want to go and Been there (the first visit date is kept), and/or sets the private note. **404** if it isn't saved. Answers with the updated `data` and `meta.counts`. |
| PUT | `/places/{id}/save` | | Save. Safe to repeat. |
| DELETE | `/places/{id}/save` | | Un-save. Safe to repeat. |
| GET | `/preferences` | | `is_set`, `interests[]`, `categories[]`, `budget`, `budget_label`, `distance`, `distance_label` |
| PUT | `/preferences` | `interests[]` (at least 1), `categories[]`?, `budget`? (0–2 or null), `distance`? (2, 5, 10 or null) | null means any price or any distance |
| GET | `/recommendations?lat=&lng=` | | The location is optional; with it you get distances and the distance limit. Each item is `{ place, reasons: { matched_interests[], distance_km, matches_type, price_unknown } }`. Show the reasons, not a score. |
| POST | `/places/{id}/review` | `rating` (1–5), `comment`? (up to 1000) | **201**. **409** if they already reviewed it. |
| PUT | `/places/{id}/review` | same | Edits their own review |
| DELETE | `/places/{id}/review` | | Deletes their own review |

**Confirm your email first:** saving, editing a saved place and writing or editing a review answer
**403** `{ "message": "Your email address is not verified." }` while `user.email_verified` is false.
Show "We sent a link to your email" with a "Send it again" button (`POST /auth/verify-email`).
New sign-ups start unconfirmed; the link opens on the website.

**Been there without a review** (`saved.visited_at` set, `saved.reviewed` false): ask for a rating.

**After sign-up:** when `user.has_preferences` is false, offer the preferences setup with a "Skip for now" button.

## 6. Business owners (role `owner`)

**Step 1: verification.** Open to every owner.

| Method | Path | Notes |
|---|---|---|
| GET | `/business/verification` | The verification (shape in section 9), or `{ data: null }` |
| POST | `/business/verification` | multipart. Fields are listed below. **409** while the details are being checked, or after approval. |

`POST /business/verification` fields:
- `business_name`, `category_id`, `business_phone`, `business_address`
- `applicant_role`, `registration_type`, `registration_number`
- `permit_document`: a file (JPG, PNG, WebP or PDF, up to 5 MB). Required the first time.
- `confirm_legit=1`

Use `status` to decide what to show:

| `status` | Show |
|---|---|
| `draft` | The form |
| `pending` | "Being checked" |
| `rejected` | `rejection_reason` and the form again |
| `approved` | Their places |

**Step 2: places.** Verified owners only; everyone else gets 403.

| Method | Path | Notes |
|---|---|---|
| GET | `/business/places` | `[{ place, pending_change, latest_change }]`. `place.status` is `pending`, `approved` or `rejected`. |
| GET | `/business/places/{id}` | Same shape, in full. When `pending_change` exists, the edit form should start from `pending_change.proposed`. |
| POST | `/business/places` | A new place; it stays `pending` until an admin approves it. Form in section 8. |
| PUT | `/business/places/{id}` | `result` is one of the two below |
| DELETE | `/business/places/{id}` | Only places that aren't live yet (otherwise 403) |
| DELETE | `/business/places/{id}/pending-change` | Withdraw the change that's waiting |
| PATCH | `/business/places/{id}/images/{imageId}/cover` | Make this live photo the cover |
| DELETE | `/business/places/{id}/images/{imageId}` | Delete a live photo |

`result` of an edit:
- `change`: the place is live. The public keeps the current version until an admin approves the change.
- `resubmitted`: the place wasn't live. It was changed directly and sent for review again.

Owners can't set the Featured, Hot or New labels; the server ignores them.

## 7. Admins (role `admin`)

| Method | Path | Notes |
|---|---|---|
| GET | `/admin/dashboard` | `places: { live, pending, featured, hot, new }`, `categories`, `interests`, `waiting_for_approval` |
| GET, POST | `/admin/categories` | With `places_count`. Body: `name`. |
| PUT, DELETE | `/admin/categories/{id}` | Delete answers 409 while places use the category |
| GET, POST | `/admin/interests` | Body: `name`, `color` (from `/options` `interest_colors`) |
| PUT, DELETE | `/admin/interests/{id}` | Places using it simply lose it |
| GET | `/admin/places?show=` | Every place. `show` is one of `live`, `featured`, `hot`, `new`, `pending`, `rejected`. Each place has `has_pending_change`. |
| POST | `/admin/places` | Live right away. Labels allowed. |
| GET, PUT, DELETE | `/admin/places/{id}` | |
| PATCH | `/admin/places/{id}/images/{imageId}/cover` | |
| DELETE | `/admin/places/{id}/images/{imageId}` | |
| DELETE | `/admin/reviews/{id}` | Remove anyone's review |
| GET | `/admin/approvals` | `{ owners[], places[], changes[] }`, oldest first, with `meta.total`. Each change lists what it touches in `changed`. |
| GET | `/admin/approvals/places/{id}` | A new place in full |
| GET | `/admin/approvals/changes/{id}` | With `differences: [{ label, current, proposed }]` |
| GET | `/admin/approvals/owners/{id}` | With `document_url` |
| GET | `/admin/approvals/owners/{id}/document` | The permit file. Download it with the token. |
| POST | `/admin/approvals/{places\|changes\|owners}/{id}/approve` | 409 if it's no longer waiting |
| POST | `/admin/approvals/{places\|changes\|owners}/{id}/reject` | `reason` is required; the owner sees it |

## 8. Sending forms with photos and files

**Place form** (owners and admins):

| Field | Notes |
|---|---|
| `category_id`, `name`, `latitude`, `longitude` | Required |
| `description`, `address` | |
| `price_level` | 0–3 |
| `price_note` | |
| `spend_min`, `spend_max` | Usual spend per person in pesos, 0–100000. One alone counts as a fixed amount. `spend_max` can't be below `spend_min`. |
| `visit_minutes` | Usual visit length: 15, 30, 45, 60, 90, 120, 180, 240 or 480 |
| `phone`, `email`, `website`, `facebook` | |
| `interests[]` | Interest ids |
| `hours[<day>][open]`, `hours[<day>][opens_at]`, `hours[<day>][closes_at]` | `day`: 0 = Sunday … 6 = Saturday. Times as `HH:mm`. Leave a day out, or send `open=0`, when it's closed. Same opening and closing time = open 24 hours. |
| `photos[]` | JPG, PNG or WebP, up to 4 MB each, 10 per place in total |
| `is_featured`, `is_hot`, `is_new` | Admins only |

**How to send it:**
- **Without files:** send JSON.
- **With files:** use `multipart/form-data`.
- **Edits with files:** PHP can't read files sent with PUT, so send them as **POST with `_method=PUT`** in the form. Example: `POST /business/places/12` with `_method=PUT`, `name=...`, `photos[]=<file>`.

## 9. Shapes

**User:**

```json
{ "id": 1, "name": "Ana", "email": "ana@example.com", "role": "user",
  "avatar_url": null, "email_verified": true, "has_preferences": false, "created_at": "..." }
```

Owners have `verification_status` instead of `has_preferences`.

**Place in a list:**

```json
{ "id": 4, "name": "Calauan Night Market",
  "category": { "id": 2, "name": "Restaurant" },
  "address": "...", "latitude": 14.1481, "longitude": 121.3134,
  "cover_image": "http://.../storage/destinations/4/x.jpg",
  "interests": [{ "id": 2, "name": "Food", "color": "orange" }],
  "price": { "level": 1, "symbol": "₱", "label": "Budget-friendly" },
  "rating": { "average": 4.5, "count": 2 },
  "labels": { "featured": true, "hot": false, "new": false } }
```

- `cover_image` is null when there's no photo.
- `price` is null when the price isn't listed.
- `rating.average` is null when there are no reviews.

**Place in full** has everything above, plus:

| Field | Notes |
|---|---|
| `description`, `price_note` | |
| `spend_min`, `spend_max`, `visit_minutes` | What the place entered for the trip planner; null when not set |
| `visit_estimate` | `{ spend_min, spend_max, spend_guessed, minutes, minutes_guessed }`: the planner's figures, with gaps guessed from the type and price level. `spend_min` is null when nothing is known. |
| `contact` | `{ phone, email, website, facebook }` |
| `hours` | `[{ day, day_name, opens_at, closes_at, label }]`, Monday first. Missing days are closed. An empty list means the hours aren't listed. |
| `open_now` | true, false, or null when the hours aren't listed |
| `images` | `[{ id, url, is_primary }]` |
| `google_maps_url` | |
| `status`, `rejection_reason` | Owner and admins only |
| `owner` | Admins only |

**Review:**

```json
{ "id": 3, "rating": 5, "comment": "...", "author": { "id": 7, "name": "Ana", "avatar_url": null },
  "is_mine": true, "created_at": "...", "updated_at": "..." }
```

**Verification:**

| Field | Notes |
|---|---|
| `status` | `draft`, `pending`, `approved` or `rejected` |
| `rejection_reason`, `can_be_sent` | |
| `business_name`, `category`, `category_id` | |
| `business_address`, `business_phone` | |
| `applicant_role`, `applicant_role_label` | |
| `registration_type`, `registration_type_label`, `registration_number` | |
| `has_document`, `document_is_pdf` | |
| `document_url` | Admins only |

Dates are ISO 8601. Calauan's time zone is Asia/Manila; the server stores UTC.
