---
paths:
  - '**/*.php'
---

# Types

## Use the narrowest type the value always has
Type a parameter, property or return with the most specific class the value always is: `User $admin`, not `Model $admin`, when only a user can act. Widen only when callers really pass several types, and then prefer an interface over a base class.
