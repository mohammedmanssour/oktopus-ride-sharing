---
paths:
  - '**/Events/**'
---

# Events

## A value every subclass must give is an abstract method
When a base event needs a value from each subclass (a name, a kind), declare an abstract method on the base and implement it in each subclass. A subclass that forgets it then fails at once, where a placeholder constant would quietly pass an empty value.

```php
abstract public function action(): string;

public function action(): string
{
    return 'city.created';
}
```
