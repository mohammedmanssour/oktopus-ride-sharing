# Tariffs are immutable rows; a city points to its current one

A city's prices (four fares, the platform fee and the currency) live in a `tariffs` row that is never updated. A price change inserts a new tariff and moves `cities.current_tariff_id` in one transaction, so a reader sees the old tariff or the new one, never half of a change. A trip stores the `tariff_id` it was priced with, so its estimate, final fare and payout split keep the prices from request time, and the history of old prices comes for free.

The currency lives on the tariff, not the city, because a country can change its currency (Syria's new pound): the new currency is a new tariff, and old trips keep the currency they were priced in.

## Considered Options

- **Prices as columns on `cities`, copied onto each trip at request time.** Simpler tables, but every trip duplicates the prices and there is no record of what a city charged before.
- **Prices as columns on `cities`, read live at completion.** Rejected: an admin change during a trip would change that trip's fare.
