# Nearby drivers get a database notification; a trip no driver accepts is cancelled

When a rider requests a trip, a queued job finds the nearby drivers with one SQL query and sends each one a database notification. While the trip is requested, the job searches again every `trips.matching.search_retry_seconds` (30), until `trips.matching.search_seconds` (300) after the request. A nearby driver is online, has a licence valid today and a position that is not stale, is within `trips.matching.radius_metres` (2,000) of the pickup point in straight-line distance, is not the rider, and has no open trip as a rider. A listener delayed by `trips.matching.search_seconds` checks the trip; when it is still requested, the app cancels it with the reason `no_driver_accepted` and notifies the rider. We chose this over a list of requested trips that drivers poll, because a driver should hear only about trips close to them, and a rider should not wait on a trip no driver takes.

## Considered Options

- **Online drivers poll a list of requested trips**, each row with the distance to the pickup (issue #33, option B). Rejected: every online driver sees every trip, far or near, and a trip with no driver near it waits with no end.
- **Real-time push** (broadcasting, WebSockets). Not now: section 6 of the roadmap keeps it out of scope. The database notification is the record a push channel can be added to later.
- **PostGIS with `ST_DWithin` and a spatial index.** Not now: it changes the Docker image, the CI database and the `driver_positions` schema. The query is plain haversine in Postgres with a latitude and longitude box first. Move to PostGIS when the query gets slow.

## Consequences

- There is no route to read the notifications yet. They are stored so that nothing is left open; a read route or a push channel comes later.
- The notification is information, not a right to the trip: any online driver can accept a requested trip by id, also one who got no notification. The first accept wins (step 16).
- Each search notifies every nearby driver, so a driver can get several notifications for one trip, and a driver who comes near during the search hears about it.
- Every requested trip ends: matched within the search time, or cancelled after it. The cancel does not depend on the search job, so a failed job still leaves no trip waiting.
- The cancel is a conditional update on the status "requested", so a trip matched within the search time stays matched.
