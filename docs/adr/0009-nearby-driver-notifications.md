# Nearby drivers get a database notification; a trip with none is cancelled

When a rider requests a trip, a queued listener finds the nearby drivers with one SQL query and sends each one a database notification. A nearby driver is online, has a licence valid today and a position that is not stale, is within `trips.matching.radius_metres` (2,000) of the pickup point in straight-line distance, is not the rider, and has no open trip as a rider. A delayed job runs the same query after `trips.matching.cancel_delay_seconds` (60); when it finds nobody and the trip is still requested, it cancels the trip with the reason `no_nearby_driver` and notifies the rider. We chose this over a list of requested trips that drivers poll, because a driver should hear only about trips close to them, and a rider should not wait on a trip no driver can reach.

## Considered Options

- **Online drivers poll a list of requested trips**, each row with the distance to the pickup (issue #33, option B). Rejected: every online driver sees every trip, far or near, and a trip with no driver near it waits with no end.
- **Real-time push** (broadcasting, WebSockets). Not now: section 6 of the roadmap keeps it out of scope. The database notification is the record a push channel can be added to later.
- **PostGIS with `ST_DWithin` and a spatial index.** Not now: it changes the Docker image, the CI database and the `driver_positions` schema. The query is plain haversine in Postgres with a latitude and longitude box first. Move to PostGIS when the query gets slow.

## Consequences

- There is no route to read the notifications yet. They are stored so that nothing is left open; a read route or a push channel comes later.
- The notification is information, not a right to the trip: any online driver can accept a requested trip by id, also one who got no notification. The first accept wins (step 16).
- Nobody gets a second notification: not a driver who comes online later, not one the delayed check finds. A trip that has a nearby driver at 60 seconds stays requested with no expiry until the rider cancels it.
- The cancel is a conditional update on the status "requested", so a trip matched within the delay stays matched.
