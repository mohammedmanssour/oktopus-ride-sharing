# The driver profile is the approved application, not a drivers table

Approval does not create a separate driver row. The user's approved driver application is the driver profile: it already holds the vehicle plate, the licence number, the expiry date and the image, and an application never changes after its decision. `User::driverProfile()` is a `hasOne` on `driver_applications` constrained to `status = 'approved'`, and a partial unique index on `user_id` where the status is approved keeps it to one row. Approval is then one status change and one role grant, with nothing copied.

## Considered Options

- **A `drivers` table created on approval, with the plate copied from the application.** Rejected: it duplicates data the approved application already holds, and the copy is one more write that can fail inside the approval's transaction.
- **A one-of-many relation (`hasOne()->ofMany()`) with no index.** Rejected: the rules already allow one approved application per user, so an index states that rule in the database and a plain `hasOne` is enough.

## Consequences

State that belongs to a driver and changes over time, such as the online, offline and busy status (step 09), has no driver row to live on. Step 09 decides where it goes (ROADMAP open point 12); it must not turn the approved application into a mutable record.
