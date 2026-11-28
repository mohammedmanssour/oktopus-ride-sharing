# Oktopus

A ride-hailing service for one city: riders request trips, drivers accept them, and admins run the service.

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
A user whose driver application was approved, and who accepts trips.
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
