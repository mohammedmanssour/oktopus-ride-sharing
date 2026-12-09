# Oktopus (Laravel): Roadmap

## 1. The product

Oktopus is a ride-hailing API for one city, built with Laravel.

- One city. One account. Three roles: rider, driver, admin.
- The app starts from a template that already has user registration and user login.
- A rider uses the user login. A driver logs in to the driver app. An admin logs in to the admin panel.
- Amounts are integers in the minor unit of the tariff's currency. The launch city, Dubai, uses AED.
- A rider requests a trip between two points and pays by card through a payment provider.
- A driver applies, an admin approves, and the driver accepts trips.
- The first online driver who accepts a trip wins it. There is no dispatch logic.
- A driver receives a payout once a week.

Feature numbers in this document, such as (F28), refer to the list in section 4.

## 2. Modules

The app is one deployment with six modules.

| Module | Owns |
|---|---|
| Users | accounts, login, roles, the first admin |
| Cities | a city, its fares, its platform fee |
| Drivers | driver applications, admin review, driver status, positions, public profile |
| Trips | trip request, journey and estimate, matching, lifecycle, cancellation, lists, receipts |
| Billing | payment methods, payments, authorizations, webhooks, unpaid trips, refunds, driver balances, payouts |
| Audit | the audit log of admin actions |

## 3. The steps

Each step lists the module, the features, what to build, and when it is done. "Depends on" lists direct dependencies only.

---

### Phase A: Roles and admin login

The template supplies user registration and user login. This phase adds what the template does not have.

#### Step 01: Roles and the first admin

- Module: Users. Features: F1, F11, F13.
- Depends on: none.
- Build:
  - A set of roles on the user: rider, driver, admin. Every new user is a rider.
  - A guard that admits a route only for a given role.
  - An admin grants the admin role to another user.
  - A server command grants the first admin role. It needs no logged-in user.
- Rules:
  - Decided: the app loads roles from the database on each protected request. Roles are not in the token. Reason: a role change takes effect on the next request.
  - A role write is one atomic statement. Two parallel role changes on one user both survive.
  - Granting a role twice is not an error.
- Done when: a rider gets a "forbidden" answer on an admin route; a fresh database gets its first admin from the command.

#### Step 02: Admin login

- Module: Users. Feature: F2.
- Depends on: 01.
- Build:
  - A login for the admin panel, separate from the user login.
- Rules:
  - Only a user with the admin role can log in to the admin panel.
- Done when: an admin logs in to the admin panel; a rider is refused there.

---

### Phase B: Cities and the audit log

#### Step 03: Cities, tariffs, and the platform fee

- Module: Cities, shared layer. Features: F4, F5, F6, F27.
- Depends on: 01.
- Build:
  - A money type and a percentage type, in the shared layer.
  - An admin creates a city with its first tariff: a currency, a base fare, a per-kilometre fare, a per-minute fare, a minimum fare, and a platform fee percentage.
  - An admin updates a city: its name and its tariff. A tariff change makes a new tariff; a tariff never changes.
  - An admin lists cities with their current tariffs.
  - A rider lists cities and views the current tariff of a city.
- Rules:
  - A fare is zero or more. The platform fee is from 0 to 100 percent.
  - A change of several values is one write. A reader never sees a city with half of the change.
  - A trip keeps the tariff it was priced with (ADR 0003).
- Done when: a fee of 120 percent is refused; rounding tests cover the half-minor-unit cases.

#### Step 04: Audit: record after the change

- Module: Audit. Feature: F12.
- Depends on: 03.
- Build:
  - The audit entry: who, what, which record, the values before, the values after, when.
  - Each admin action so far publishes an event after its commit: grant admin, create a city, change a city. A listener in Audit writes the entry.
- Rules:
  - The before and after values never hold a secret, a password hash, or a token.
  - Audit entries are append-only. No route changes or deletes one.
  - Only admin-panel actions leave an entry. The operator's grant command leaves none.
  - An action that changes nothing leaves no entry: the listener skips an entry whose before and after are equal.
  - "What" is free text in the form {record}.{past-tense verb}, such as city.created.
  - An entry outlives the user and the record it points to.
  - Decided: when the audit write fails after the commit, the error is reported and the admin change stays. Step 05 closes this gap.
- Done when: each of the three admin actions leaves one audit entry.

#### Step 05: Audit: record inside the transaction

- Module: Audit. Feature: F12.
- Depends on: 04.
- Build:
  - A wrapper in Audit runs each admin action in one transaction: it locks the record, reads the values before, runs the action, reads the values after, and publishes the admin action event (ADR 0005).
  - Admin action events are published inside the transaction. The Audit listener writes the entry there, in a savepoint.
  - The three admin actions so far use the wrapper: grant admin, create a city, change a city.
- Rules:
  - When the entry insert fails, the error is reported and the admin change stays.
  - When the before or after values cannot be read, the admin change rolls back.
  - When the admin change rolls back, its entry rolls back too.
  - Two admins who change one record at the same time leave one entry for each real change.
  - A listener on an admin action event that sends email, calls an outside service or queues a job runs after the commit.
  - Every later step that adds an admin action uses the wrapper: steps 07, 24.
- Done when: a failed entry insert leaves the change and no entry; a failed change leaves no entry; two parallel grants of the admin role to one user leave one entry.

---

### Phase C: Drivers

#### Step 06: Driver applications

- Module: Drivers. Features: F14, F15, F16, F17.
- Depends on: 03.
- Build:
  - A user applies with a vehicle plate, a licence number, a licence expiry date, and a licence image.
  - A user views the status of their application: pending, approved, or rejected with the reason.
  - A user applies again after a rejection.
- Rules:
  - At most one pending application for each user. A unique index enforces it. Two parallel applications give one pending application and one clear error.
  - An expired licence is refused.
  - A user with an approved application cannot apply again.
  - A licence number is unique among pending and approved applications. A rejected application frees it. Two users who apply with the same licence at once give one application and one clear error.
  - Vehicle plates may repeat: several drivers can share a car.
  - The licence number is stored trimmed, upper case, without spaces; the plate trimmed and upper case.
  - The licence image is JPEG, PNG or PDF, at most 5 MB, on a private disk. A refused application leaves no stored image.
  - Applying again makes a new application; the rejected one stays.
- Done when: the parallel test leaves exactly one pending row for one user, and the parallel test with one licence for two users leaves exactly one row.

#### Step 07: Admin review of applications

- Module: Drivers, with Users and Audit. Features: F7, F8, F9, F10, F18, F19.
- Depends on: 05, 06.
- Build:
  - An admin lists pending applications, in pages.
  - An admin views one application. The licence image comes as a signed read link, never as bytes in the JSON.
  - An admin approves an application. Approval grants the driver role. The approved application is the driver profile (ADR 0006).
  - An admin rejects an application with a reason.
  - The user gets an email on approval and on rejection.
- Rules:
  - The list holds pending applications only, oldest first, 20 for each page. Each row shows the applicant's name and email and no image link.
  - The admin views an application of any status. The signed image link is valid for 5 minutes.
  - The status change, the role grant, and the audit entry are in one transaction. This is a cross-module transaction: the Drivers Action calls the Users Action that grants the role, inside the admin action wrapper (ADR 0005).
  - Only an admin action grants the driver role.
  - Only a pending application can be approved or rejected. Two parallel decisions give one decision; the other gets a clear conflict error.
  - An application whose licence has expired cannot be approved. The admin rejects it.
  - An admin cannot approve or reject their own application.
  - A user has at most one approved application. A unique index enforces it.
  - The rejection reason is required, trimmed, from 1 to 1000 characters.
  - Each decision leaves one audit entry on the application: driver_application.approved or driver_application.rejected. The audit log holds who decided and when; the application has no column for them.
  - The email comes from a background listener on the two admin action events `DriverApplicationApproved` and `DriverApplicationRejected`. It runs after the commit. A repeated decision gets the conflict error and sends no email; the email job retries only when the send fails.
- Done when: a failure of the role grant leaves the application pending and no audit entry; a failure of the status change leaves no role and no audit entry.

#### Step 08: Driver login

- Module: Users. Feature: F3.
- Depends on: 07.
- Build:
  - A login for the driver app, separate from the user login.
  - The `driver-app` route guard: a driver-app credential and the driver role (ADR 0001).
- Rules:
  - Only a user with the driver role can log in to the driver app. The login checks the role, not the application.
  - A user without the driver role gets the same answer as a wrong password. The attempt counts toward the shared login lockout, and the user is never logged in.
  - The login does not check the licence expiry (open point 13, step 09).
- Done when: an approved driver logs in to the driver app; a rider is refused there; a user-app credential is refused on a driver-app route.

#### Step 09: Driver status and positions

- Module: Drivers. Features: F20, F21, F22, F23, F25.
- Depends on: 08.
- Build:
  - A driver goes online and offline. The states are offline, online, busy.
  - A driver sends their current position.
  - A driver views their own position.
  - An `active-driver` middleware on every Drivers route of the driver app.
- Rules:
  - A busy driver cannot go offline.
  - Each status change adds one row to the status history. No row changes. A request that changes nothing adds no row. A driver with no row is offline.
  - Each new row names the row it replaces. A unique index lets one row replace a given row. A parallel change gets a clear conflict error (ADR 0007).
  - Each position the driver sends adds one row to the position history. No row changes. The driver's position is their newest row.
  - Only an online or busy driver sends a position. The position time is the server time when the request arrives.
  - A position is stale when it is older than 30 seconds. The app computes this at read time, with a clock that tests can set.
  - `active-driver` refuses a user with no driver profile, or with a licence that expired before today. A refused online driver stays online.
- Done when: 1,000 position updates from one driver leave 1,000 rows, and the position read is the newest; two parallel status changes for one driver leave one new history row.

---

### Phase D: Trip request and the estimate

#### Step 10: Trip request with the straight-line distance

- Module: Trips. Features: F28, F33, F35.
- Depends on: 03, 09.
- Build:
  - A rider requests a trip with a city, a pickup point, and a drop-off point. The trip starts in the state "requested".
  - The app computes the great-circle distance in metres with the haversine formula.
  - A first estimate from distance only: `estimate = max(base + perKm × metres ÷ 1000, minimum)`.
  - The rider views the estimate before the trip starts.
  - The trip stores its tariff, its straight-line distance in metres, and its estimate.
  - The rider views their trip. A driver views a requested trip on the driver app.
- Rules:
  - A rider requests and views a trip on the user app only: the trip routes check `channel:user-app` (ADR 0001). A driver-app or admin-panel credential is refused. Every user is a rider.
  - The app refuses a trip shorter than 100 metres or longer than 200 kilometres. The distance is rounded half-up to whole metres; 100 metres and 200,000 metres are accepted.
  - Trips reads the city's current tariff. The city chooses the tariff only: the app does not check that the points are inside the city.
  - A rider has one open trip at most. A partial unique index enforces it. Two parallel requests give one trip and one clear conflict error.
  - Each product in the estimate is rounded half-up to whole minor units, as in step 11.
  - The estimate never changes after the request.
  - Coordinates are validated: latitude from -90 to 90, longitude from -180 to 180.
  - Haversine uses the mean Earth radius, 6,371,000 metres. Haversine tests use pairs of points with a known distance, within 1 metre.
  - The rider of a trip views it on the user app at any status; another user's trip gets "not found". Any driver who passes `active-driver` views a trip on the driver app while it is requested, whatever their driver status, without the rider's identity; a trip at any other status gets "not found". A credential refused by `driver-app` or `active-driver` gets 403.
  - A requested trip has no expiry. Step 15 decides open point 5.
  - Nothing yet tells a driver that a trip is requested (open point 15).
- Done when: a rider requests a trip and views its estimate; a trip of 50 metres is refused; two parallel requests from one rider leave one trip.

#### Step 11: The journey from a maps provider

- Module: Trips. Features: F29, F32, F34.
- Depends on: 10.
- Build:
  - A maps provider interface in Trips. It returns the journey: the road distance in metres and the predicted duration in seconds.
  - Two adapters, OSRM and Google Maps, and a fake. Configuration chooses one (`trips.maps.provider`); the fake is the default in tests and in `.env.example`, OSRM when nothing is set.
  - The full estimate: `estimate = max(base + perKm × metres ÷ 1000 + perMinute × predictedSeconds ÷ 60, minimum)`, each product rounded half-up to whole minor units.
  - The trip's distance is now the road distance. The trip also stores the predicted seconds. The straight-line distance is not stored.
- Rules:
  - The maps provider interface and its adapters live in Trips, not in the shared layer.
  - The haversine code stays. Step 12 uses it.
  - Decided (open point 4): the 100 metre and 200 kilometre limits use the road distance.
  - The provider's metres and seconds are rounded half-up to whole numbers.
  - `perMinute × predictedSeconds` is calculated first, then divided by 60 and rounded half-up once.
  - A provider error or timeout refuses the request with "journey unavailable" (503). Step 12 replaces this with the fallback.
  - When the provider answers that no road joins the points, the app refuses the trip (422). This is not a provider error, and step 12 does not fall back.
  - Google uses the Routes API without traffic, the same as OSRM.
  - Adapter tests use recorded responses, never the real APIs.
- Done when: the estimate uses the road distance and the predicted duration from the provider; a provider failure gives a 503; a journey with no road gives a 422.

#### Step 12: Timeout and fallback for the maps provider

- Module: Trips. Feature: F30.
- Depends on: 11.
- Build:
  - A timeout on each provider call, from configuration (`trips.maps.timeout`, 2 seconds).
  - One retry after a timeout, a connection error or a server error (5xx), after 100 ms (`trips.maps.retries`, 1).
  - When the provider still gives no journey, the app uses the straight-line distance and marks the estimate as approximate.
- Rules:
  - Decided (open point 3): 2 seconds for each attempt; with one retry the rider waits about 4 seconds at most.
  - Every provider failure falls back: a timeout, a connection error, any error status, an unexpected answer. Other 4xx answers and unexpected answers are not retried. After this step no trip request gets "journey unavailable" (503).
  - "No road joins the points" still refuses the trip (422) and does not fall back (step 11).
  - The fallback uses the raw straight-line distance, with no road factor.
  - Decided (open point 4): during the fallback, the 100 metre and 200 kilometre limits use the straight-line distance.
  - The fallback has no predicted duration: the trip stores none, and the estimate uses the distance only (`max(base + perKm × metres ÷ 1000, minimum)`).
  - The rider can still request the trip with an approximate estimate.
  - The trip record and every trip response, for the rider and for drivers, carry `estimate_is_approximate`.
  - The app logs each fallback as a warning with the provider, the reason, and the number of attempts. The log holds no coordinates. A retry that succeeds is not logged.
- Done when: with a slow provider and with a failed provider, the trip request succeeds with an approximate estimate; a provider that fails once and then answers gives an exact estimate; a journey with no road still gives a 422.

#### Step 13: The journey cache

- Module: Trips. Feature: F31.
- Depends on: 12.
- Build:
  - A cache for a journey, keyed by the maps provider, the pickup and the drop-off, for 5 minutes (`trips.maps.cache_seconds`, 300; 0 turns the cache off).
- Rules:
  - Decided: the key rounds each coordinate half-up to 4 decimals, about 11 metres. `-0.0000` is written as `0.0000`.
  - The key is ordered: pickup to drop-off and drop-off to pickup are two journeys.
  - The key holds the provider name, so a change of provider never serves the old provider's journey.
  - On a miss, the app calls the provider with the rider's exact points.
  - The app caches only a journey from the provider. It does not cache a fallback or a "no road" answer.
  - The cache uses the app's default store.
  - A cache failure does not fail the request. The app calls the provider and logs a warning with the operation and the error class, with no coordinates.
  - Requests made at the same moment with an empty cache can each call the provider. There is no lock.
  - The trip does not record whether its journey came from the cache.
- Done when: 30 trip requests with the same pickup and drop-off, made one after the other, make 1 provider call; a fallback is not cached; a cache failure still gives a trip.

---

### Phase E: Payment methods, matching, and the trip lifecycle

#### Step 14: The Billing module and payment methods

- Module: Billing, with Trips. Features: F50, F51, F63, F36 (first half).
- Depends on: 10.
- Build:
  - A payment provider interface in Billing (`Contracts/PaymentProvider`), reached through the `Billing` facade (ADR 0008). Two adapters: Stripe through Laravel Cashier, and a fake for development and tests. Configuration chooses one (`billing.payments.provider`); the fake is the default in tests and in `.env.example`, Stripe when nothing is set.
  - A billing profile for each rider (`billing_profiles`): Cashier's billable model, with Cashier's `stripe_id` (null with the fake), `pm_type` and `pm_last_four`, and the default payment method.
  - A rider adds a payment method through a SetupIntent: `POST /payment-methods` creates the billing profile and the provider's customer when needed, and returns the `client_secret`. The user app finishes the SetupIntent with the provider's SDK.
  - The `payment_method.attached` webhook, through Cashier's webhook route, saves the payment method. `payment_method.detached` removes it.
  - A rider lists their payment methods (`GET /payment-methods`, newest first, each with `is_default`), makes one the default (`PUT /payment-methods/{payment-method}`, no body), and removes one that is not the default (`DELETE /payment-methods/{payment-method}`).
  - A Billing Action answers one question for Trips: may this rider request a trip? For now: the rider has a default payment method. Trips calls it directly.
  - Trips refuses a trip request when the answer is no.
- Rules:
  - The card goes from the user app straight to the payment provider. No route of the app takes card data.
  - The app stores only the provider's reference and safe display data: the brand, the last four digits, and the expiry month and year.
  - The payment method routes are in the `user-app` group. Another rider's payment method gets "not found".
  - Decided (open point 7): the first payment method a rider adds becomes the default. The rider changes it with the `PUT` route. The app sets the default at the provider first, then in the billing profile; when the provider fails, nothing changes (503). When the two disagree, the billing profile wins.
  - Decided (open point 11): the default cannot be removed (409, "Choose another default payment method first."). A rider who has added a payment method always keeps one.
  - A removal detaches the card at the provider first, then soft-deletes the row. When the provider fails, nothing changes (503).
  - A detach the app did not start (from the provider's dashboard) soft-deletes the row. When it was the default, the newest payment method left becomes the default; when none is left, the rider has no default.
  - Each webhook handler is safe to run twice: `attached` creates or updates the row by its provider reference; `detached` changes only a row that is not removed yet. The handlers run in the request. Step 22 moves them to the queue.
  - A payment method shows only after its webhook arrives. The server does not wait for it.
  - The trip request checks the open trip, then the payment method, then calls the maps provider. A rider without a default payment method gets 422, "Add a payment method before you request a trip."
  - Any expired card counts as a payment method. A charge that fails is for step 20.
  - The fake saves a test card at once when it starts a setup, through the same Billing Action as the webhook handler.
  - The full test suite runs with the fake. It needs no provider account. Stripe adapter tests mock the Stripe client with recorded responses; webhook handler tests send signed recorded payloads. No test calls the real Stripe API.
- Done when: a rider without a payment method gets a clear error on a trip request; the default payment method cannot be removed; an `attached` webhook sent twice leaves one payment method.

#### Step 15: A driver accepts a trip

- Module: Trips, with Drivers. Feature: F37.
- Depends on: 14.
- Build:
  - When a rider requests a trip, the controller dispatches `TripRequested`. A listener queues a job that finds the nearby drivers with one SQL query and sends each one a trip notification (database channel). While the trip is requested, the job searches again every 30 seconds (`trips.matching.search_retry_seconds`), until 5 minutes after the request (`trips.matching.search_seconds`).
  - A second listener runs 5 minutes after the request. When the trip is still requested, it dispatches `NoDriverAcceptedTrip`, and a listener of that event cancels the trip with the reason `no_driver_accepted` and notifies the rider (database channel).
  - An online driver accepts a requested trip: `POST /api/driver/trips/{trip}/match` (`TripMatchesController@store`). The trip moves to "matched" and stores the driver and `matched_at`. The response is 201 with the trip and the rider (step 18: `PublicUserTransformer`).
  - The match and the busy mark are in one transaction.
  - `DriverStatus` holds the allowed moves: offline → online; online → offline or busy; busy → online. `ChangeDriverStatus` refuses every other move.
- Rules:
  - Decided (open point 15): the app tells nearby drivers through a database notification (ADR 0009). There is no route to read the notifications. Real-time push comes later.
  - A nearby driver is online, has a licence valid today, has a position that is not stale, is within 2,000 metres (`trips.matching.radius_metres`) of the pickup point in straight-line distance, is not the rider of the trip, and has no open trip as a rider.
  - The query is plain SQL in Postgres: haversine with a latitude and longitude box first. No PostGIS.
  - A notification holds the trip id, the pickup, the drop-off, the estimate, `estimate_is_approximate`, and the driver's distance to the pickup. It holds no rider identity.
  - A notification failure does not fail the trip request.
  - Each search notifies every nearby driver, so a driver can get several notifications for one trip. A driver who comes near during the search gets one at the next search.
  - The cancel is a conditional update on the status "requested", so a trip matched in the meantime stays matched. The trip stores `cancelled_at` and `cancellation_reason`. The rider's trip shows the reason code and the message "No driver accepted your trip. Try again later."
  - Any online driver can accept a requested trip, also a driver who got no notification.
  - The match checks, in this order:
    1. The trip exists and is requested. If not: 404, the same as the view (step 10).
    2. The driver is not the rider of the trip. If not: 409, "You cannot accept your own trip."
    3. The driver has no open trip as a rider. If not: 409, "You have an open trip as a rider."
    4. The driver is online. An offline driver or a busy driver gets 409.
  - The route uses `driver-app` and `active-driver`.
  - Mark busy is `ChangeDriverStatus` with the target busy. Trips calls it directly.
  - Busy → online happens only when the trip ends. Go online refuses a busy driver (409).
  - Decided (open point 5): a requested trip that no driver accepts within 5 minutes is cancelled. Before that, the rider can cancel it (step 18).
  - Decided (open point 6): a user with both roles cannot accept their own trip. The view by id stays as in step 10.
- Done when: an online driver accepts a requested trip; an offline driver is refused; a driver cannot accept their own trip; a trip that no driver accepts is cancelled after the search time; a driver outside the radius gets no notification.

#### Step 16: Exactly one winner

- Module: Trips, with Drivers. Features: F38, F39.
- Depends on: 15.
- Build:
  - The match becomes one conditional update: set the driver, the status "matched" and `matched_at` only where the trip is still requested. The number of changed rows decides the winner.
  - In the transaction, the busy mark comes first and the trip update comes last, right before the commit.
- Rules:
  - Decided: no explicit lock (no `SELECT … FOR UPDATE`). The only wait is Postgres's own wait on the trip row, and it lasts only until the winner commits. Reason: a short wait under load, and the test is simple.
  - The pre-check from step 15 stays: a trip that is not requested gives 404. Reason: trip ids are integers, so a 409 there would tell any driver which ids exist.
  - A loser, meaning the update changed no row, gets 409 "This trip is no longer available." The same answer covers a trip cancelled in the meantime. The loser's busy row rolls back, so the loser stays online.
  - A driver who accepts two trips at once gets the parallel status change 409 (ADR 0007). The second trip stays requested with no driver.
  - This is a cross-module transaction between Trips and Drivers.
  - The race test forks 50 real processes against committed data and runs in the normal suite.
- Done when: 50 parallel accepts from 50 online drivers for one trip give exactly one winner, exactly one busy driver, and 49 losers who are still online, on every run.

#### Step 17: The trip lifecycle and the final fare

- Module: Trips. Features: F40, F41, F42 (completion), F49.
- Depends on: 16.
- Build:
  - The driver marks the trip as departed, as picked up, and as completed: `POST /api/driver/trips/{trip}/departure` (`TripDeparturesController@store`), `POST /api/driver/trips/{trip}/pickup` (`TripPickupsController@store`) and `POST /api/driver/trips/{trip}/completion` (`TripCompletionsController@store`). No body. Each one answers 200 with the trip.
  - The trip stores `departed_at`, `picked_up_at`, `completed_at` and `final_fare`. The trip response shows them, and `cancelled_at`.
  - `EstimateTrip` becomes `CalculateFare`. The estimate and the final fare both use it.
  - The allowed path: requested → matched → en route → in progress → completed. Cancelled is possible from requested, matched, or en route.
  - The final fare at completion: `final = max(base + perKm × metres ÷ 1000 + perMinute × seconds ÷ 60, minimum)`, each product rounded half-up to whole minor units.
  - Completion releases the driver to online.
- Rules:
  - One table of allowed moves is the single source: `TripStatus::canMoveTo()`. The match and the no-driver cancel use it too. Every other move gives a business error. Each forbidden move has a test.
  - Each move is one conditional update on the status it moves from.
  - Only the driver of the trip can move it. Any other user gets 404, the same as a trip that does not exist.
  - A forbidden move gets 409, "This trip cannot move to {status} now." The match keeps its 404 and "This trip is no longer available." (step 16).
  - The three move routes use `driver-app` only, not `active-driver`. Reason: a licence that expires during a trip must not leave the trip open and the driver busy.
  - Decided (open point 8, the fare half): the final fare uses the trip's tariff from the request, not the city's current tariff.
  - Decided (open point 16): the metres are always the trip's distance from the request (`distance_metres`), also for an approximate estimate. No new measure at completion. The seconds count from pickup to completion, so the final fare of an approximate trip has a per-minute part.
  - The trip stores the time of each move, from the app clock. The seconds are whole seconds between `picked_up_at` and `completed_at`.
  - The completion and the driver release are in one transaction. The driver release comes first and the trip update comes last, as in step 16.
  - Two parallel "completed" calls complete the trip once. The loser gets 409.
  - No event and no notification in this step. Step 19 adds what the charge needs.
- Done when: a trip cannot go from requested to completed in one call; the final fare tests cover the minimum fare and the half-minor-unit cases.

#### Step 18: Cancellation and access

- Module: Trips, with Drivers and Users. Features: F43, F44, F45, F24, F26, F42 (cancellation).
- Depends on: 17.
- Build:
  - A rider cancels their trip before pickup: `POST /api/trips/{trip}/cancellation` (`TripCancellationsController@store`).
  - A driver cancels their accepted trip before pickup: `POST /api/driver/trips/{trip}/cancellation` (`Driver\TripCancellationsController@store`).
  - Both routes take no body and answer 200 with the trip.
  - A cancellation releases the driver to online, in the same transaction.
  - `TripCancelled` is dispatched after every cancellation, also the no-driver cancel.
  - `TripCancellationReason` gets `rider_cancelled` ("You cancelled the trip.") and `driver_cancelled` ("Your driver cancelled the trip. Request a new trip.").
  - The driver view (`GET /api/driver/trips/{trip}`) also shows the trips where the user is the driver, at any status.
  - The rider views the position of the driver of their open trip, with the stale mark: `GET /api/trips/{trip}/driver-position`, the driver's newest position through `DriverPositionTransformer`.
  - `PublicUserTransformer` (Users): `id`, `name` and `profile_picture`. `DriverTransformer` (Drivers) extends it and adds `vehicle_plate` from the driver profile.
  - `TripTransformer` uses `DriverTransformer` for its `driver` include and `PublicUserTransformer` for a new `rider` include. Both includes are empty while the trip has no driver.
  - A user who is the driver of an open trip cannot request a trip (open point 17).
- Rules:
  - A user who is not part of a trip gets the same "not found" answer as for a trip that does not exist, except that any active driver can view a trip while it is requested (step 10). Reason: the answer must not confirm that an id exists.
  - The rider cancels from requested, matched or en route. The driver cancels from matched or en route; a requested trip has no driver, so the driver gets 404. Any other status gets 409, "This trip cannot move to cancelled now."
  - A driver cancel makes the trip cancelled. The trip does not go back to requested, and the rider requests a new trip.
  - A cancelled trip keeps its driver. The driver who cancelled it can still view it.
  - The rider cancel route uses `user-app`. The driver cancel route uses `driver-app` only, not `active-driver`, for the reason in step 17.
  - The release comes first and the trip update comes last, as in step 17. The trip update is one conditional update on the status the cancel read. A rider cancel of a requested trip has no driver to release.
  - A parallel cancel and pickup give one result, not both. The same holds for a parallel cancel and departure, and for a parallel cancel and match. The loser gets 409, "This trip cannot move to cancelled now.", and the app does not try again.
  - The driver view keeps `active-driver`.
  - The rider sees the driver's position only while the trip is matched, en route, or in progress. The position route answers 404 when the trip is not the rider's, when the trip has another status, and when the driver never sent a position.
  - Only the controllers choose includes. The `include` query parameter does nothing (`fractal.auto_includes` is off).
    - Rider view and rider cancel: `driver`.
    - Trip request: no include.
    - Match, departure, pickup, completion and driver cancel: `rider`.
    - Driver view: `rider`, only when the user is the driver of the trip.
  - The plate shows at every status when the trip has a driver. It comes from the driver profile at read time.
  - Decided (open point 17): a user who is the driver of an open trip gets 409, "You have an open trip as a driver." The check reads the trips, not the driver status. It comes after the open trip check and before the payment method check.
  - Every cancellation dispatches `TripCancelled`: the two cancel controllers, and the no-driver cancel when it cancelled the trip. Step 20 releases the authorized payment from it.
  - No notification of a rider or driver cancel in this step. The other party sees the cancellation on the trip view.
- Done when: a cancel after pickup is refused; a cancellation releases the driver; a parallel cancel and pickup give one result; a third user cannot read the trip or the position; a driver with an open trip cannot request a trip.

---

### Phase F: Money

Two rules apply from the first step of this phase.

- **Idempotency key.** Every request to the payment provider carries an idempotency key. The key comes from the payment row and the request: `payment-{id}-authorize`, `payment-{id}-pay` or `payment-{id}-release`. The app writes the row before the call, so a retry sends the same key and the provider moves the money once.
- **Payments and refunds.** Every payment of a trip is one row in `payments`, and every refund of a payment is one row in `refunds` (ADR 0010). A payment has the trip, the billing profile, the payment method, the amount, a status and the provider's id. It has no type: the status is pending, authorized, succeeded, released, failed or cancelled, and the trip's sequence says the rest. A trip can have more than one payment. A trip is fully paid when its succeeded payments cover its final fare.

#### Step 19: Charge at completion

- Module: Billing, with Trips. Features: F55, F56, F60, F36 (second half).
- Depends on: 17, 14.
- Build:
  - The `payments` and `refunds` tables, and the idempotency key rule above.
  - `Billing::payments()` with three requests: authorize, pay and release. `pay` captures an authorized payment, and charges the card for any other payment.
  - When the driver completes a trip, the app charges the final fare to the rider's default payment method. The charge runs after the completion is saved (`ChargeTrip`, then `CollectPayment`). Step 21 moves it to the queue.
  - The rider views the payment status of a trip: `is_fully_paid` and `is_partially_paid` on every trip answer, and the list of payments on the rider's view of one trip.
  - The question "may this rider request a trip?" has four rules, in this order: no open trip, no open trip as a driver, a default payment method, and no completed trip that is not fully paid (`RiderMayRequestTripValidator`). Each rule has its own error.
- Rules:
  - A retry of the same charge moves money once. A test proves it.
  - A provider timeout is not a failure and not a success. The payment stays pending until the app knows the result.
  - A clear refusal makes the payment failed. The next charge of the trip is a new payment.
  - The completion never depends on the payment: a refused payment, or an error of the charge, leaves the trip completed and the driver online.
  - A charge takes only what the trip still owes: the final fare minus the succeeded payments.
  - The rider never sees the provider's id of a payment.
- Done when: a completed trip has one succeeded payment for its final fare, the rider sees its payment status, and a rider with a completed trip that is not fully paid cannot request a trip.

#### Step 20: Authorize at accept

- Module: Billing, with Trips. Features: F52, F53, F54.
- Depends on: 19, 18.
- Build:
  - When a driver accepts, the app authorizes the estimate on the rider's default payment method (`AuthorizeTrip`, then `AuthorizePayment`). This is a question: the match needs the answer now. The authorization runs after the checks of the match and before its transaction.
  - When the authorization fails, the trip stays requested, the driver stays online, and the driver gets a clear error: 422, "The rider's payment method was refused. You cannot accept this trip."
  - At completion, the app takes the final fare from the authorized payment (`ChargeTrip`). When the final fare is below the authorized amount, the amount of the payment goes down to the final fare. When the final fare is above it, the authorized payment pays its amount and a second payment pays the rest, from the rider's default payment method at completion.
  - At cancellation, the app releases the authorized payment (`ReleaseAuthorizedPaymentListener` on `TripCancelled`, then `ReleaseAuthorizedPayment`). Step 21 moves the release to the queue.
- Rules:
  - A trip never has two authorized payments that stay. A driver who loses the race for a trip gets their payment released.
  - A match never exists without an authorized payment.
  - An authorization with no answer makes the payment cancelled, not pending, and the driver gets an error. So a completed trip has at most one authorized payment. The app does not know if the provider reserved the money, and does not release it.
  - The amount of a payment changes only downwards, and only at completion.
  - A release that the provider refuses, or does not answer, leaves the payment authorized. The error is reported, and the cancellation or the lost match stays as it is.
  - `ChargeTrip` throws for a trip that owes nothing, and for a new payment when the rider has no default payment method. The completion still succeeds.
  - Authorize, pay and release each carry their own key.
- Done when: a rider with a declined card cannot get a match; the trip stays requested and the driver stays online.

#### Step 21: Charge and release in the background

- Module: Billing, with Trips. Features: F53, F54.
- Depends on: 20.
- Build:
  - Trips dispatches `TripCompleted` and `TripCancelled` from its controllers. Each event carries the trip.
  - Billing listens on the queue. `ChargeTripListener` charges the trip on `TripCompleted` (`ChargeTrip`). `ReleaseAuthorizedPaymentListener` releases the authorized payment on `TripCancelled`.
  - Billing dispatches `TripPaid` when a charge makes the trip fully paid.
  - The authorization at accept stays a question. It does not move to the background. The release after a match that failed also stays inside the accept request.
- Rules:
  - Trips completes and cancels a trip with no call to the provider.
  - Each listener is safe to run twice. A test runs each one twice and finds one payment or one release at the provider. A second run of the charge finds the trip fully paid, charges nothing, and dispatches no second `TripPaid`.
  - A worker that stops during a charge loses no payment and makes no second one: the job runs again, up to three times, and a payment that still waits goes to the provider again with the same key.
  - A worker that stops after the provider took the money and before `TripPaid` loses the event: the next run finds the trip fully paid and returns.
  - An error of `ChargeTrip` fails the job. An error of a release is reported, and the payment stays authorized; nothing tries the release again.
- Done when: with a slow provider and with a failed provider, the driver still completes and cancels a trip without a wait.

#### Step 22: Webhooks and unpaid trips

- Module: Billing, with Trips. Features: F57, F58, F59, F36 (second half).
- Depends on: 21.
- Build:
  - The webhook route from step 14 (Cashier's, which verifies the signature on the raw body) answers at once. The listener of the payment method events is on the queue.
  - `ChargeTripListener` dispatches `TripPaymentFailed` when the provider refuses a payment and the trip is not fully paid. The event carries the trip.
  - A queued listener emails the rider on `TripPaymentFailed`: the amount the trip still owes, and that the rider must pay before a new trip.
  - Step 19 already refuses a trip request from a rider with a completed trip that is not fully paid.
  - A rider pays an unpaid trip with one of their payment methods: `POST /api/trips/{trip}/payments` with `payment_method_id` (`TripPaymentsController@store`, `PayUnpaidTrip`). The answer is 201 with the trip and its payments. The controller dispatches `TripPaid`.
- Rules:
  - A request with a bad or missing signature is refused and changes nothing.
  - Decided: the app stores no event id. Each webhook handler is safe to run twice (step 14), so the same event sent three times leaves one result. A handler that is not safe to run twice needs a new decision.
  - A webhook job that fails runs again, up to three times. The provider got its answer, so it does not send the event again.
  - No webhook changes a payment. A payment gets its status only from the provider's direct answer.
  - The webhook secret is in no log.
  - A payment with no answer from the provider dispatches no `TripPaymentFailed`: the app does not know the result.
  - The rider's payment runs in the request, so the answer holds the result. `payment_method_id` is required, and it is a payment method of the rider that is not removed; if not: 422.
  - A user who is not the trip's rider gets 404, the same as a missing trip. A trip with no final fare, or a fully paid trip, gives 409, "This trip has nothing to pay."
  - A refused payment method gives 422, "Your payment method was refused. Try another payment method." The payment is failed. It sends no email and no `TripPaymentFailed`.
  - No answer from the provider gives 503, and the payment stays pending. The next try sends that payment again with the same key, on its own payment method, before any new payment.
  - The trip row is locked while the payment is written, so two parallel requests write one payment.
- Done when: a refused payment blocks the rider's next trip request until the rider pays.

#### Step 23: Trip lists and receipts

- Module: Trips. Features: F46, F47, F48.
- Depends on: 22.
- Build:
  - A rider lists their trips: `GET /api/trips` (`TripsController@index`). Newest first, 20 for each page, each trip with its city and its payments.
  - A driver lists the trips they accepted: `GET /api/driver/trips` (`Driver\TripsController@index`). Newest first, 20 for each page, each trip with its city and its rider, and no payments.
  - Both lists take `status`, one trip status, and then show only the trips at that status.
  - A receipt email to the rider when their trip becomes fully paid, with the distance, the estimate, the final fare, and the payment status. A queued listener in Trips sends it on `TripPaid`.
- Rules:
  - The status filter accepts only real states. Another value gives 422.
  - "Newest first" is by id.
  - Each list uses an index: `trips (rider_id, id)` and `trips (driver_id, id)`. The status filter has no index of its own.
  - Each list runs the same number of queries for one trip and for six.
  - The rider's list uses `user-app`. The driver's list uses `driver-app` with no `active-driver`: a driver whose licence expired still reads their past trips.
  - The driver's list shows only the trips the driver accepted. It shows no requested trip of another driver.
  - Decided: the receipt is a reaction to `TripPaid` only, not to `TripCompleted` and not to `TripPaymentFailed`. Reason: at completion the payment status is not known yet, and a trip can get `TripPaymentFailed` and later `TripPaid`, so a receipt on both would be sent twice. After a refused payment the rider gets the failed-payment email (step 22), and the receipt after they pay.
  - The receipt is sent once, also after a retry: Billing dispatches `TripPaid` once for a trip, and the job retries only when the send throws. The app stores no mark that it sent the receipt.
  - The payment status in the receipt is always "Paid".
  - Amounts in the email are formatted from minor units with no float. The distance is in kilometres with one decimal.
- Done when: the query plan shows no full table scan with 100,000 trips in the table. A test writes the 100,000 trips and reads the plan of each query of both lists.

#### Step 24: Refunds and the admin view of a trip

- Module: Billing, with Trips and Audit. Features: F61, F62.
- Depends on: 22, 05.
- Build:
  - `PaymentsService::refund()` asks the provider to give a part or all of a payment back. Stripe: one Refund of the payment's PaymentIntent.
  - An admin refunds a succeeded payment, fully or partly, with a reason: `POST /api/admin/payments/{payment}/refunds` with `amount` (minor units) and `reason` (`Admin\PaymentRefundsController@store`, `RefundPayment`). The answer is 201 with the refund.
  - An admin views a trip with its payments and the refunds of each payment: `GET /api/admin/trips/{trip}` (`Admin\TripsController@show`, in Trips).
- Rules:
  - Decided: a refund is of one payment, not of a trip. A trip with two succeeded payments needs two refunds.
  - Only a succeeded payment is refunded. If not: 409, "Only a succeeded payment can be refunded."
  - The total of all refunds of a payment is never above its amount. If not: 422, "The refund is more than the amount left of the payment." The payment row is locked while the refund is written, so two parallel refunds cannot break this rule.
  - Decided: a refund has no status column. The refund is written first, with no provider's id. The provider gets it after the commit, with the key `refund-{id}` (`ConfirmRefund`).
    - The provider accepts: the refund gets the provider's id. A Stripe refund that is `pending` counts as accepted.
    - The provider refuses: the refund is deleted, and the admin gets 422, "The payment provider refused the refund."
    - No answer: the refund stays with no provider's id and counts in the total. The admin gets 503.
  - An admin sends a refund with no answer again: `POST /api/admin/refunds/{refund}/confirmation`, with no body (`Admin\RefundConfirmationsController@store`, `RetryRefund`). The request carries the same key, so the money moves once. A refund the provider already accepted gives 409. The refund row is locked during the request. It leaves no audit entry.
  - A refund shows `is_confirmed`: whether the provider accepted it.
  - Decided: the reason is in the audit entry only. The refund row and the audit entry (`refund.created`) are in one transaction. The audit entry is written before the provider answers, so the entry of a refund the provider refused stays.
  - Decided: the app takes no idempotency key from the client. Two equal part refunds from a double submit are two refunds; only the rule on the total limits them.
  - No webhook changes a refund (step 22).
  - A refund the provider accepted dispatches `PaymentRefunded`, with the refund. Step 26 uses it.
  - The admin view shows no provider's id and no reason. It shows `is_confirmed` for each refund.
- Done when: a refund of 120 percent is refused, and leaves no refund and no audit entry.

---

### Phase G: Payouts

#### Step 25: Payout accounts

- Module: Billing, with Drivers. Features: F64, F65.
- Depends on: 24, 09.
- Build:
  - A driver connects a payout account through the provider's hosted onboarding flow. Decided: Stripe Connect Express.
  - The app stores only the account reference and its status. The status comes from the provider's webhook.
  - Drivers asks Billing one question before "go online": does this driver have a connected payout account? If not, the app refuses.
- Rules:
  - The app stores no bank data.
  - The rule applies to "go online" only. A driver who is online stays online.
- Done when: a driver without a connected payout account cannot go online.

#### Step 26: The driver balance

- Module: Billing. Features: F66, F67.
- Depends on: 25.
- Build:
  - On `trip paid`, Billing credits the driver with the final fare minus the platform fee. The credit is a ledger row.
  - On a refund, Billing deducts from the driver's balance in the same proportion. The deduction is a ledger row.
- Rules:
  - The fee is rounded half-up to whole minor units. The driver's credit is the fare minus that fee. Fee plus credit always equals the fare, to the minor unit.
  - A balance is the sum of the driver's ledger rows.
  - Each listener is safe to run twice: one credit for each paid trip, one deduction for each refund.
- Done when: a test over many random fares and fees finds no minor unit lost or made.

#### Step 27: Weekly payouts

- Module: Billing. Features: F68, F69.
- Depends on: 26.
- Build:
  - A scheduled job, once a week, pays each driver's positive balance as one transfer.
  - A driver views their balance and their payout history.
- Rules:
  - The job writes one payout row for each driver and each period, under a unique index, before the transfer. Reason: the job stays safe when two workers run it, and when a worker stops between the transfer and the record.
  - The transfer carries an idempotency key from that row.
  - A failed transfer leaves the balance as it was. The row says "failed", and the operator sees a log line with the driver and the reason.
  - A balance of zero or below gets no payout.
- Done when: two parallel runs of the job make one transfer for each driver.

## 4. The features

The table gives the step for each feature. User registration and user login come from the template and are not in the table.

### Accounts

| # | Feature | Step |
|---|---|---|
| F1 | Every new user is a rider. | 01 |
| F2 | Admin can log in to the admin panel. | 02 |
| F3 | Driver can log in to the driver app. | 08 |

### Admin

| # | Feature | Step |
|---|---|---|
| F4 | Admin can configure a new city with a currency, a base fare, a per-kilometre fare, a per-minute fare, a minimum fare and a platform fee percentage. | 03 |
| F5 | Admin can update a city: its name and its tariff. A tariff change makes a new tariff; a tariff never changes. | 03 |
| F6 | Admin can list cities with their fares. | 03 |
| F7 | Admin can list pending driver applications. | 07 |
| F8 | Admin can view one driver application, including the licence image. | 07 |
| F9 | Admin can approve a driver application. | 07 |
| F10 | Admin can reject a driver application with a reason. | 07 |
| F11 | Admin can grant the admin role to another user. | 01 |
| F12 | System records every admin action in an audit log: who, what, which record, the values before and after, when. | 04, 05 |
| F13 | Operator can grant the first admin role from the server command line. | 01 |

### Drivers

| # | Feature | Step |
|---|---|---|
| F14 | User can apply to become a driver with a vehicle plate, a licence number, a licence expiry date and a licence image. | 06 |
| F15 | User can view the status of their application: pending, approved or rejected with the reason. | 06 |
| F16 | User can apply again after a rejection. | 06 |
| F17 | System keeps at most one pending application per user. | 06 |
| F18 | System grants the driver role and creates the driver profile when an application is approved. | 07 |
| F19 | System emails the user when an application is approved or rejected. | 07 |
| F20 | Driver can go online and offline. | 09 |
| F21 | Driver cannot go offline while on a trip. | 09 |
| F22 | Driver can send their current position. | 09 |
| F23 | System keeps every position of each driver and marks the newest stale after 30 seconds without an update. | 09 |
| F24 | Rider can view the position of the driver of their current trip. | 18 |
| F25 | Driver can view their own position. | 09 |
| F26 | Rider can view the vehicle plate of the driver of their current trip. | 18 |

### Trips

| # | Feature | Step |
|---|---|---|
| F27 | Rider can view the fares of a city. | 03 |
| F28 | Rider can request a trip with a city, a pickup point and a drop-off point. | 10 |
| F29 | System asks a maps provider for the road distance in metres and the predicted duration in seconds between pickup and drop-off. | 11 |
| F30 | System falls back to the great-circle distance (haversine formula) and marks the estimate as approximate when the maps provider fails or does not answer within the timeout. | 12 |
| F31 | System caches a journey for the same pickup and drop-off for 5 minutes, so a repeated estimate costs no provider call. | 13 |
| F32 | Operator can choose the maps provider through configuration: OSRM or Google Maps. | 11 |
| F33 | System refuses a trip shorter than 100 metres or longer than 200 kilometres. | 10 |
| F34 | System calculates the trip estimate: `estimate = max(base + perKm × metres ÷ 1000 + perMinute × predictedSeconds ÷ 60, minimum)`, each product rounded half-up to whole minor units. | 11 (first version in 10) |
| F35 | Rider can view the estimate before the trip starts. | 10 |
| F36 | System refuses a trip request from a rider who has no payment method or who has an unpaid trip. | 14, 19 |
| F37 | Online driver can accept a requested trip. | 15 |
| F38 | System lets exactly one driver win a trip when several accept at once. | 16 |
| F39 | System marks the driver busy when they accept, in the same transaction as the trip change. | 16 |
| F40 | Driver can mark the trip as departed, as picked up, and as completed. | 17 |
| F41 | System calculates the final fare at completion: `final = max(base + perKm × metres ÷ 1000 + perMinute × seconds ÷ 60, minimum)`, metres from the trip's distance at the request, seconds counted from pickup to completion, each product rounded half-up to whole minor units. | 17 |
| F42 | System releases the driver to online when the trip completes or is cancelled. | 17, 18 |
| F43 | Rider can cancel a trip before pickup. | 18 |
| F44 | Driver can cancel an accepted trip before pickup. | 18 |
| F45 | Rider and driver can view a trip they are part of. Any driver can view a trip while it is requested. | 10, 18 |
| F46 | Rider can list their trips, newest first, filtered by status, 20 per page. | 23 |
| F47 | Driver can list their trips, newest first, filtered by status, 20 per page. | 23 |
| F48 | System sends the rider a receipt email when a completed trip is fully paid, with the distance, the estimate, the final fare and the payment status. | 23 |
| F49 | System moves a trip only along the allowed path: requested, matched, en route, in progress, completed; or cancelled from requested, matched or en route. | 17 |

### Billing

| # | Feature | Step |
|---|---|---|
| F50 | Rider can add a payment method through the payment provider's setup flow. The card goes straight to the provider; the app never receives or stores a card number. | 14 |
| F51 | Rider can list their payment methods, choose the default, and remove one that is not the default. | 14 |
| F52 | System authorizes the estimate on the rider's payment method when a driver accepts. When the authorization fails, the trip stays requested and the driver receives a clear error. | 20 |
| F53 | System takes the final fare from the authorized payment when a trip completes. When the final fare is above the authorized amount, the system takes the authorized amount and charges the difference as a second payment. | 20, 21 |
| F54 | System releases the authorized payment when a trip is cancelled. | 20, 21 |
| F55 | System sends every provider request with an idempotency key, so a retry never charges twice. | 19 |
| F56 | System records every payment of a trip and every refund of a payment as one row, each with its amount, its status and the provider's id. | 19 |
| F57 | System receives provider webhooks, verifies the signature, and processes each event in the background, safe to process more than once. | 22 |
| F58 | System emails the rider when a payment of a completed trip fails, and blocks new trip requests until the trip is fully paid. | 22 |
| F59 | Rider can pay an unpaid trip with one of their payment methods. | 22 |
| F60 | Rider can view the payment status of a trip. | 19 |
| F61 | Admin can refund a succeeded payment of a trip, fully or partly, with a reason. | 24 |
| F62 | Admin can view a trip with its payments and the refunds of each payment. | 24 |
| F63 | Operator can choose the payment provider through configuration: Stripe or a fake provider for development and tests. | 14 |

### Payouts

| # | Feature | Step |
|---|---|---|
| F64 | Driver can connect a payout account through the provider's onboarding flow. | 25 |
| F65 | System refuses to let a driver go online without a connected payout account. | 25 |
| F66 | System credits the driver's balance with the final fare minus the platform fee when a capture succeeds. | 26 |
| F67 | System deducts a refund from the driver's balance in the same proportion. | 26 |
| F68 | System pays out each driver's positive balance once a week as one transfer, recorded in the ledger. | 27 |
| F69 | Driver can view their balance and their payout history. | 27 |

## 5. Open points

The feature list does not decide these points. Each point is decided in the named step.

| # | Point | Step |
|---|---|---|
| 1 | The allowed types and the maximum size of the licence image. Decided in 06: JPEG, PNG or PDF, at most 5 MB. | 06 |
| 2 | A way to revoke the admin role. The feature list has only the grant. | 01 |
| 3 | The value of the maps provider timeout. Decided in 12: 2 seconds for each attempt, one retry. | 12 |
| 4 | The distance that the 100 metre and 200 kilometre limits use after step 11: road or straight line. Also when the fallback is active. Decided in 11: the road distance. The fallback is decided in 12: the straight-line distance. | 11, 12 |
| 5 | A requested trip that no driver accepts. The feature list gives it no expiry. Decided in 15: when no driver accepts within 5 minutes, the app cancels the trip. | 10, 15 |
| 6 | A user with both roles who accepts their own trip. Decided in 15: refused (409). | 15 |
| 7 | Which payment method the app uses when a rider has several. Decided in 14: the rider's default payment method. | 14 |
| 8 | Which fares and which platform fee apply when an admin changes them during a trip: the values at the request, or the values at completion. Decided in 17 for the fares: the trip's tariff from the request. The platform fee is decided in 26. | 17, 26 |
| 9 | The names of the payment statuses of a trip. | 19 |
| 10 | The day, the hour, and the time zone of the weekly payout. | 27 |
| 11 | A rider who removes their last payment method during a trip. Decided in 14: the default payment method cannot be removed, so a rider who has added one always keeps one, during a trip or not. | 14 |
| 12 | Where the driver status (offline, online, busy) lives. There is no drivers table: the driver profile is the approved application (ADR 0006). Decided in 09: an insert-only status history; the newest row is the status (ADR 0007). | 09 |
| 13 | A driver whose licence expires after approval. Nothing checks the licence again. Decided in 09: the `active-driver` middleware refuses every Drivers route of the driver app; the login does not check it. | 09 |
| 14 | Removing old rows from the position history. Each position adds a row (step 09), and nothing removes them. | later |
| 15 | How a driver finds a requested trip: a notification to online drivers, or a list they poll (issue #33). Decided in 15: a database notification to nearby drivers (ADR 0009). | 15 |
| 16 | The distance of the final fare for a trip with an approximate estimate: the straight-line distance from the request, or a new measure at completion. Decided in 17: the straight-line distance from the request. | 17 |
| 17 | A busy driver who requests a trip as a rider. Decided in 18: a user who is the driver of an open trip cannot request a trip (409). | 18 |

## 6. Out of scope

These are not part of the roadmap:

- A web or mobile user interface. The provider hosts the card form and the payout onboarding page.
- Deployment to a named platform.
- Service discovery, message brokers between services, sharding, more than one region.
- Address search. Riders send coordinates.
- Real-time push. Clients read positions by polling. The app sends database notifications.
- Dispatch logic: nearest driver, surge pricing. The trip notification goes to every nearby driver, with no ranking. The first driver who accepts wins.
- Taxes, invoices, settlement in more than one currency.
