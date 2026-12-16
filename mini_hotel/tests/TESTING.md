# Testing the mini hotel app

Drop these files into your project root (next to `api.php`, `app.js`, `login.php`, `register.php`, `db.php`):

```
package.json  composer.json  phpunit.xml  TESTING.md
tests/js/...        JavaScript tests for app.js   (Node's built-in runner, no packages)
tests/php/...       PHPUnit tests for login.php, register.php, api.php
```

## 1. JavaScript tests (app.js)

Needs Node 18+. No `npm install` required.

```
npm test
```

app.js is loaded unmodified into a sandbox with a fake DOM, fake localStorage and a mocked `fetch`, so
nothing touches a browser or server. ~130 tests: date/price maths, conflict detection, room search
filters, booking tables per role, login form, cancel/edit flows, admin page, occupancy report.

## 2. PHP tests (login.php, register.php, api.php)

Needs PHP 8.1+ (with mysqli, mbstring), Composer, and a running MySQL/MariaDB (XAMPP is fine).

```
composer install
vendor/bin/phpunit
```

* The tests create and use a separate database called **`mini_hotel_test`** (they never touch `mini_hotel`;
  they refuse to run if the DB name doesn't contain "test", because every test truncates the tables).
* Defaults: host `localhost`, user `root`, empty password. Override with environment variables
  `TEST_DB_HOST`, `TEST_DB_USER`, `TEST_DB_PASS`, `TEST_DB_NAME`.
* Each test starts a real PHP process that runs your real script, so you are testing the actual code,
  including sessions and HTTP status codes. `tests/php/support/db.php` replaces `db.php` for those
  processes only (via `include_path`), so **you don't have to change any of your files.**
* The test tables are defined in `tests/php/schema.php`, inferred from your queries. If your real tables
  have extra columns or ENUMs, copy them there.

Run one file or one test:

```
vendor/bin/phpunit tests/php/LoginTest.php
vendor/bin/phpunit --filter testOverlappingBookingsAreRejected
```

## Known bugs the tests expose

These tests are written to the behaviour the app *should* have, so they fail (PHP) or show as `todo` (JS)
until the code is fixed. Everything else is expected to pass.

| Where | Problem | Test |
|---|---|---|
| login.php | **Security:** the legacy-plaintext fallback (`hash_equals($stored, $password)`) also accepts the stored *hash* as a password, so anyone who can read the users table can log in as any user. Only use the fallback when the stored value isn't a hash. | `LoginTest::testSubmittingTheStoredHashAsThePasswordIsRejected` |
| login.php | File starts with blank lines before `<?php`; that output goes out before `session_start()`/`header()`. Works only while `output_buffering` is on in php.ini. | `LoginTest::testLoginScriptDoesNotOutputAnythingBeforeThePhpTag` |
| api.php | `updateBooking` lets a guest move a booking's dates into the past (`createBooking` forbids it). Business rule, so decide whether it's intended. | `ApiBookingsTest::testRegularUserCannotMoveABookingIntoThePast` |
| app.js | `showRooms()` puts `type_name` / `room_number` into `innerHTML` without `escapeHtml` (other tables do escape). Stored XSS if an admin account is abused. | `ui.test.js` "escapes the room type name (XSS)" (reported as TODO) |

To run the PHP suite without the known bugs: `vendor/bin/phpunit --exclude-group known-bug`.

Also worth a look (no test written because it's a configuration choice): `$DEBUG = true;` in api.php sends raw
database error text to the browser on a 500; turn it off in production.

## What's covered

* **login.php**: success, admin role, wrong/unknown user (same message), empty input, SQL injection,
  GET ignored, plaintext -> hash upgrade, no hash leaked in the response.
* **register.php**: success + auto-login, hashing, every required field, mismatch, 6-char minimum,
  duplicates, username trimming, cannot self-assign admin, SQL injection.
* **api.php access control**: 401 for guests, 403 for non-admins, 405 for GET on write actions, bad actions.
* **Bookings**: price calculation, date validation, past dates, overlap/back-to-back rules, canceled
  bookings freeing a room, ownership checks, admin status changes, room status syncing, busy-room and
  room-calendar queries.
* **Rooms / room types**: validation, duplicates, the "this will cancel N bookings" confirmation flow,
  delete protection, automatic room statuses.
* **Occupancy report**: counts, check-in/check-out day boundaries, maintenance handling, sorting.
