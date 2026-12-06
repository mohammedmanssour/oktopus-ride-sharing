# Credentials are bound to a channel; roles are read from the database

The user app, admin panel and driver app each have their own login. To make that separation real, every credential records which channel it was issued for, and the admin-panel and driver-app routes check both the channel and the user's role. Token logins put the channel in the Sanctum token ability (`user-app`, `admin-panel`, `driver-app`); session logins write a `channel` key into the session right after it is regenerated. Roles themselves are never in the credential: they are loaded from the database on each protected request, so a role change takes effect on the next request.

## Considered Options

- **Separate login is only a gate at login time.** Any credential from a user who is an admin could call admin routes. Rejected: it makes the separate admin login cosmetic.
- **Roles as token abilities.** Rejected: a role change would not reach tokens already issued.

## Consequences

- A token with the `*` ability passes every `tokenCan()` check, so no login may issue one. User-app tokens use the `user-app` ability, and existing `*` tokens are migrated to it.
- Sanctum gives session requests a `TransientToken` whose `can()` is always true, so the channel check must read the session key for session requests, not `tokenCan()`.
- One browser session holds one channel. When the user app and admin panel share a cookie domain, logging in to one replaces the other's session.
- User-app routes are not channel-guarded, except the trip routes (step 10): they add `channel:user-app`, so a driver-app or admin-panel credential cannot request or view a trip as a rider. Admin-panel and driver-app routes are always guarded.
