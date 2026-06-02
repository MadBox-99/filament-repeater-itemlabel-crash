# Reproduction: Repeater `itemLabel()` crashes with "getStateSnapshot() on null"

Minimal Laravel + Filament (**v5.6.6**) reproduction for
[filamentphp/filament#19997](https://github.com/filamentphp/filament/issues/19997).

## The bug

A `Repeater` configured with `->itemLabel()` can fatally crash during a render with:

```
Call to a member function getStateSnapshot() on null
vendor/filament/forms/src/Components/Repeater.php:1239
```

`Repeater::getItemLabel()` calls `getChildSchema($key)`, which returns `null` for any key not
present in the lazily-cached `cachedDefaultChildSchemas` (built from `getItems()`, keyed by the
current raw-state item keys). When the raw state changes during a request **after** that cache was
warmed — e.g. a sibling field's `afterStateUpdated()` calling `$set()` on the repeater path, a
partial render, or overlapping Livewire requests — and the cache is not cleared, `getChildSchema()`
returns `null` and `getItemLabel()` dereferences it:

```php
'state' => $container->getStateSnapshot(), // $container is null
```

Only repeaters that use `->itemLabel()` are affected, since that is the only caller dereferencing
the child schema without a null check.

## Where the relevant code lives

- Repeater with `itemLabel()`: [`app/Filament/Resources/Orders/Schemas/OrderForm.php`](app/Filament/Resources/Orders/Schemas/OrderForm.php)
- `Order` model (array-cast `items` JSON column): [`app/Models/Order.php`](app/Models/Order.php)
- Reproduction test: [`tests/Feature/RepeaterItemLabelCrashTest.php`](tests/Feature/RepeaterItemLabelCrashTest.php)

## Reproduce

```bash
composer setup
php artisan test --filter=RepeaterItemLabelCrashTest
```

The test mounts the Edit page, warms the repeater's child-schema cache, then changes the raw state
so it contains a key that is not in the warmed cache (simulating a cross-component `$set` / partial
render), and shows that `getItemLabel()` fatally throws
`Call to a member function getStateSnapshot() on null`.

## Suggested fix

Null-guard the snapshot (or re-resolve the child schema when the cache is stale):

```php
'state' => $container?->getStateSnapshot(),
```

---

Generated from Filament's [issue reproduction template](https://github.com/filamentphp/issue-reproduction-template) (`5.x` branch).
Log in at <http://127.0.0.1:8000/admin> with `test@example.com` / `password`.
