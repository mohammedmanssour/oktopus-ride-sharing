---
paths:
  - '**/Transformers/**'
---

# Transformers

## Relationships go through defaultIncludes and availableIncludes
A transformer does not output a relationship inline in `transform()`. List the relationship in `$defaultIncludes` when every answer shows it, or in `$availableIncludes` when the client asks for it with `?include=`. Return it from an `include{Relation}()` method: `$this->item()` with the related transformer, or `$this->primitive()` for a smaller view of the related model (see `TripTransformer::includeCity()`, `AdminDriverApplicationTransformer::includeApplicant()`).
