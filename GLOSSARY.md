# Oktopus

A ride-hailing service: riders request trips, drivers accept them, and admins run the service. It launches in one city.

## People and roles

**User**:
One person with one login. A user holds one or more roles.
_Avoid_: Account, member, customer

**Role**:
A capability a user holds: Rider, Driver or Admin. A user can hold several at once.
_Avoid_: Type, user type, permission

**Rider**:
A user who requests trips. Every new user is a rider.
_Avoid_: Passenger, customer

**Driver**:
A user whose driver application was approved, and who accepts trips while their licence is valid.
_Avoid_: Captain, chauffeur

**Admin**:
A user who runs the service: configures cities, reviews driver applications, grants the admin role.
_Avoid_: Staff, superuser, moderator

**Operator**:
A person with shell access to the server. Not a role and not a user; an operator can grant the first admin role.
_Avoid_: Sysadmin, root (as a domain term), admin (when meaning the operator)

## Channels

**User app**:
The client riders use. It has the general user login.

**Admin panel**:
The client admins use. It has its own login that only admits admins.
_Avoid_: Dashboard, back office

**Driver app**:
The client drivers use. It has its own login that only admits drivers.

## Cities and prices

**City**:
A place where the service runs. Each city has its own current tariff.
_Avoid_: Region, market, zone

**Tariff**:
One set of prices for a city: base fare, per-kilometre fare, per-minute fare, minimum fare, platform fee, and the currency they are in. A tariff never changes; a new price is a new tariff.
_Avoid_: Fares (for the set), rate card, price list

**Current tariff**:
The tariff a city uses for new trips. Older tariffs stay for the trips that used them.

**Fare**:
The price of one trip, calculated from a tariff. The estimate and the final fare are both fares.
_Avoid_: Price, cost (for a trip)

**Platform fee**:
The percentage of a fare that the service keeps. The driver gets the rest.
_Avoid_: Commission, cut

## Drivers

**Driver application**:
A user's request to become a driver, with a vehicle plate, a licence number, a licence expiry date and a licence image. It is pending, approved or rejected. A user who applies again after a rejection makes a new application; the rejected one stays as it was.
_Avoid_: Driver request, onboarding, signup

**Driver profile**:
A driver's approved driver application. It holds the vehicle plate and the licence. A user has one driver profile at most.
_Avoid_: Driver record, driver account

**Applicant**:
The user who submitted a driver application.
_Avoid_: Candidate

**Rejection reason**:
The text an admin gives when they reject a driver application. The applicant can see it.
_Avoid_: Note, comment

**Driver status**:
What a driver is doing now: offline, online or busy. A driver who has never gone online is offline.
_Avoid_: Availability, state, presence

**Online**:
A driver who can accept a trip.

**Offline**:
A driver who cannot accept a trip and does not send a position.

**Busy**:
A driver who has a trip. A busy driver cannot go offline; the trip ends the busy status.

**Status history**:
Every change of a driver's status, with the time it started. Entries are only ever added; none is changed or removed. The newest entry is the driver status.
_Avoid_: Status log, activity

**Position**:
A location a driver sent, as the server received it. A driver's position is their newest one; older ones stay in the position history.
_Avoid_: Location (for the stored value), GPS

**Position history**:
Every position a driver sent, with the time it arrived. Entries are only ever added; none is changed. The newest entry is the driver's position.

**Stale position**:
A position received more than 30 seconds ago.

**Nearby driver**:
An online driver with a valid licence and a position that is not stale, within a set distance of a trip's pickup point. The rider of a trip is never a nearby driver of it.
_Avoid_: Closest driver, available driver

## Trips

**Trip**:
One ride a rider requests, from a pickup point to a drop-off point in one city, priced with the city's current tariff at the time of the request.
_Avoid_: Ride, booking, order

**Pickup point**:
The coordinates the rider sends for the start of a trip.
_Avoid_: Origin, address

**Drop-off point**:
The coordinates the rider sends for the end of a trip.
_Avoid_: Destination, address

**Trip status**:
The step a trip is in: requested, matched, en route, in progress, completed or cancelled.
_Avoid_: Trip state, phase

**Departure**:
The driver starts to drive to the pickup point. The trip becomes en route.
_Avoid_: Start, dispatch

**En route**:
The trip status between the departure and the pickup: the driver is on the way to the pickup point, without the rider.
_Avoid_: On the way (for the drive with the rider)

**Pickup**:
The rider gets into the car at the pickup point. The trip becomes in progress. Not the same as the pickup point, which is a place.
_Avoid_: Boarding, start of ride

**Completion**:
The rider gets out at the end of the trip. The trip becomes completed and the driver is online again.
_Avoid_: Drop-off (for the move), finish, end

**Cancellation**:
The end of an open trip before the pickup. The rider cancels a trip that is requested, matched or en route. The driver cancels a trip they accepted, before the pickup. The app cancels a requested trip that no driver accepts in time. A cancelled trip keeps its driver, and the driver is online again.
_Avoid_: Abort, void

**Cancellation reason**:
Why a trip was cancelled: the rider cancelled it, the driver cancelled it, or no driver accepted it. The rider sees it on the trip.
_Avoid_: Cancel note

**Open trip**:
A trip that is not completed or cancelled. A rider has one open trip at most. A user is never in two open trips at once, as a rider or as a driver.
_Avoid_: Active trip

**Trip notification**:
The message that tells a nearby driver about a requested trip. A driver can get several for one trip while the app searches for drivers. It gives the driver no right to the trip.
_Avoid_: Trip offer, dispatch, alert

**Match**:
A driver accepts a requested trip. The trip becomes matched and stores the driver. Any online driver can make the match, not only a nearby driver. When several drivers accept at once, exactly one wins; the others find the trip no longer available and stay online.
_Avoid_: Assignment, dispatch, booking

**Estimate**:
The fare given to the rider when they request a trip. It never changes after that.
_Avoid_: Quote, price

**Final fare**:
The fare calculated at completion, with the tariff of the trip, the trip's distance from the request, and the time from the pickup to the completion. The rider pays it.
_Avoid_: Actual fare, total, charge

**Approximate estimate**:
An estimate from the straight-line distance alone, because the maps provider gave no journey. The rider can still request the trip.
_Avoid_: Fallback estimate, rough estimate

**Straight-line distance**:
The great-circle distance between the pickup point and the drop-off point.
_Avoid_: Haversine (as a domain term), as-the-crow-flies

**Maps provider**:
An outside service that gives the road distance and the predicted duration between two points: OSRM or Google Maps.
_Avoid_: Routing engine, geo service

**Journey**:
The road distance and the predicted duration from the pickup point to the drop-off point, as the maps provider gives them. A journey is two numbers, not a path; a trip has one journey, measured when it is requested, unless its estimate is approximate.
_Avoid_: Route (a route has steps), leg, drive

**Road distance**:
The distance by road from the pickup point to the drop-off point, in metres, as the maps provider gives it. The estimate uses it.
_Avoid_: Driving distance, route length

**Predicted duration**:
The time the maps provider expects the drive from the pickup point to the drop-off point to take, in seconds.
_Avoid_: ETA, travel time

## Billing

**Payment provider**:
An outside service that keeps riders' cards and moves money: Stripe.
_Avoid_: Payment gateway, PSP

**Payment method**:
A card a rider saved to pay for trips. The payment provider keeps the card; the app keeps only its brand, last four digits and expiry.
_Avoid_: Card (for the saved one), wallet

**Default payment method**:
The payment method the app charges for a rider's trips. A rider with a payment method always has exactly one default, and it cannot be removed.
_Avoid_: Primary card, main card

**Payment**:
One attempt to take money from a rider for a trip, from one payment method. It is pending, authorized, succeeded, released, failed or cancelled. A trip can have more than one payment.
_Avoid_: Charge (for the row), transaction, ledger entry

**Authorization**:
Money the payment provider reserves on a rider's card for a payment. The rider has not paid it yet: the app takes it, or gives it back.
_Avoid_: Hold, pre-authorization

**Release**:
The app gives an authorization back to the rider: after a cancelled trip, or after a match that failed. The payment becomes released.
_Avoid_: Cancel (for an authorized payment), void

**Cancelled payment**:
A payment the app stopped with no answer from the payment provider. It is not a refusal, and the app sends nothing more for it.
_Avoid_: Failed payment (the provider refused that one), released payment

**Refund**:
Money of one succeeded payment that goes back to the rider. An admin makes it, for a part or all of the payment. The refunds of a payment are never more than its amount.
_Avoid_: Reversal, chargeback

**Paid amount**:
The sum of a trip's succeeded payments.
_Avoid_: Captured amount, total charged

**Fully paid trip**:
A completed trip whose paid amount covers its final fare.
_Avoid_: Paid trip, settled trip

**Partially paid trip**:
A completed trip whose paid amount is more than zero and less than its final fare.
_Avoid_: Half-paid trip

**Unpaid trip**:
A completed trip that is not fully paid. Its rider may not request a new trip.
_Avoid_: Outstanding trip, trip in debt

## Audit

**Admin action**:
A change an admin makes through the admin panel, such as granting the admin role or creating or changing a city. A grant by the operator is not an admin action.
_Avoid_: Admin activity, admin event

**Audit log**:
The record of every admin action. Entries are only ever added; none is changed or removed.
_Avoid_: Activity log, history

**Audit entry**:
One admin action in the audit log: who did it, what they did, which record it changed, the values before and after, and when. An action that changes nothing leaves no entry.
_Avoid_: Audit record, log line, activity
