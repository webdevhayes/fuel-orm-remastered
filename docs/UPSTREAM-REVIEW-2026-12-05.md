# ORM upstream issue and pull-request review

Reviewed on 5 December 2026 for the FuelPHP Framework Remaster.

## Scope and baseline

- Upstream: [fuel/orm issues](https://github.com/fuel/orm/issues) and [open pull requests](https://github.com/fuel/orm/pulls).
- The complete open collection contained **18 issues and one pull request**. Issue bodies, relevant discussions, the pull-request patch, and the current implementation were checked. Searches for older security/injection reports did not identify another applicable security patch.
- Target: `webdevhayes/fuel-orm-remastered`, `1.9/develop`.
- Starting commit: `65edcb29107c2b8c591b56c7a8909835cc762e1b`.
- Test core: `webdevhayes/fuel-core-remastered` at `c23dc8d`.
- Composer identity remains `webdevhayes/fuel-orm-remastered`; supported PHP constraint remains `~8.4.0`.

This is a targeted review and regression-tested hardening change. It is not a claim that every ORM feature, supported database, application integration, or security boundary has been exhaustively audited.

## Included security and correctness changes

### Serialized values and encrypted columns

The typing observer and EAV decoder could instantiate arbitrary PHP objects from serialized stored values. A regression fixture demonstrated execution of `__wakeup()` during normal decoding and the legacy string-length repair path. Both now use `allowed_classes => false` by default. Encrypted columns use the same policy after decryption.

This reduces object-injection risk if untrusted serialized content reaches a stored value. It does not establish an unauthenticated remote exploit, and applications must still validate input and control access to database writes.

`type_decrypt()` also referenced an undefined settings variable and returned serialized plaintext instead of the original value. It now accepts property settings, uses the configured column key, rejects failed decryption, and restores the value through the restricted decoder. Tests exercise the real remastered core encryption implementation.

### Unicode text

The idea in upstream PR #409 is included using Fuel's `Str::truncate()` abstraction. Character limits no longer split a UTF-8 character when mbstring is enabled. The change preserves ASCII behavior and uses Fuel's configured encoding rather than the process's implicit multibyte encoding.

### Hydration and redundant queries

Empty eager-loaded plural relations are recorded as empty arrays; absent singular relations become loaded null results. Later access does not issue redundant lazy queries. Query-count tests cover has-many, many-to-many, has-one, belongs-to, nested outer joins, and mixed empty/populated result rows.

Hydrating an identity-cached object no longer resets unsaved relationship changes. Pending additions, removals, and belongs-to assignments remain intact. Newly requested nested relation paths can still be loaded on matching existing children. `from_cache(false)` remains available for an explicit fresh database snapshot.

### Validation

The validation observer consistently validates model properties, including required rules on changed null values. Controller-only form fields are not implicitly validated by an ORM save. Properties excluded from the generated Fieldset no longer get overwritten with `false` after validation.

### Deletion and transaction failures

The base model now honors explicit boolean cascade arguments: `null` uses configured behavior, `true` requests cascading, `false` disables cascading, and arrays select relation names. Database and model cleanup covers PHP `Throwable` failures as well as traditional exceptions. A false persistence result closes/rolls back an ORM-owned transaction rather than committing related writes or leaving the transaction open.

Regression coverage includes composite-key child deletion, explicit cascade overrides, failed saves/deletes, frozen-state cleanup, and typed-value/state recovery. Related object graphs and independent database connections are not a distributed transaction; see the limits below.

All four relation types now propagate explicit child persistence failures to the parent. Singular deletion explicitly reloads its target, and many-to-many deletion captures the complete related target list before deleting the parent or junction rows. This also works when database foreign keys remove the junction rows automatically. Frozen cycle guards remain no-ops rather than being misclassified as failed writes.

### Soft and temporal models

Soft restore handles absent singular relations and restores temporary filter/freeze settings even when a query or observer fails. Soft relation joins use the related model's configured deletion column. Soft and temporal query factories retain the configured read and write connections.

Temporal lookup, revision listing, restore, and purge use the actual entity primary keys instead of hardcoding `id`. Named composite keys are normalized independently of array order, and incomplete identities are rejected before querying. Zero is a valid historical timestamp. Historical joins use the related model's timestamp columns and the exclusive end boundary. Temporary key/filter modes are restored after failures.

Temporal archive creation and live-row persistence participate in one transaction when `save(..., true)` is requested. Failed archive/live updates must roll back together.

Temporal deletion persists its end marker without running relation save handlers, preventing already-deleted, prefetched ordinary children from being recreated. Transactional temporal failures restore the parent's earlier state and remove rolled-back archive objects from the identity cache.

## Open upstream pull request

| PR | Decision | Rationale |
| --- | --- | --- |
| [#409 — Fix substr on unicode string](https://github.com/fuel/orm/pull/409) | Adapted and included | The bug was reproduced. The original direct `mb_*` calls were adapted to Fuel's string API, as suggested in the [maintainer discussion](https://github.com/fuel/orm/pull/409#issuecomment-310351992). Unicode boundary, encoding, and unchanged ASCII/unlimited-length behavior have regression tests. |

No other open upstream PR was present in the reviewed collection. Changes are merged into the remaster fork; the upstream PR is not represented as merged in `fuel/orm`.

## Complete open-issue disposition

| Issue | Assessment and action |
| --- | --- |
| [#452 — Classes overloadable](https://github.com/fuel/orm/issues/452) | Extension feature; deferred. Simply changing `Query` to `\Orm\Query` inside the `Orm` namespace resolves to the same class and does not by itself define an override mechanism. Needs an explicit extension contract and autoloader tests. |
| [#451 — Empty eager relations not cached](https://github.com/fuel/orm/issues/451) | Fixed. Empty results are marked fetched and query-count tests prove later access adds no lazy query. |
| [#446 — Composite-key related deletion](https://github.com/fuel/orm/issues/446) | The reported parent/compound-child cascade works in the current baseline without prefetching. Added a regression guard. The separately confirmed boolean cascade-override defect was fixed. |
| [#424 — Views on related models](https://github.com/fuel/orm/issues/424) | Feature; deferred. Selecting a view for a joined related model needs a relation-level API and writeability/hydration rules. Root-model view support does not establish this behavior. |
| [#420 — Temporal keys other than id](https://github.com/fuel/orm/issues/420) | Fixed across lookup, revision listing, restore, and purge, with single custom and composite-key regression cases. |
| [#414 — First child keeps index 0](https://github.com/fuel/orm/issues/414) | Not reproduced on the supported PHP 8.4 baseline. Ordinary and compound-key cascade saves both re-key the first child correctly. Added tests; no unnecessary production change. |
| [#338 — Soft restore of singular relations](https://github.com/fuel/orm/issues/338) | The historical array/object case was partially addressed upstream, but an absent singular relation still caused a fatal call on null. Fixed that case and failure cleanup; added regression tests. |
| [#300 — Nested-set object tree with EAV](https://github.com/fuel/orm/issues/300) | Not reproduced. The current implementation uses custom data for tree children/paths. A four-node tree with EAV values passes without warnings or unintended attribute writes. Added a regression guard. |
| [#298 — Permanent purge cascades](https://github.com/fuel/orm/issues/298) | Deferred as a distinct destructive-operation feature. Soft and temporal related models need defined permanent-purge semantics across history, many-to-many links, mixed model types, cycles, observers, and transactions. This change does not promise recursive permanent purge. |
| [#293 — Repeated find loses relationship changes](https://github.com/fuel/orm/issues/293) | Simple non-eager repeated lookup already works. Remaining cached eager-loading cases were reproduced and fixed, including pending additions/removals and unrelated relation baselines. |
| [#283 — Belongs-to change after deleting child](https://github.com/fuel/orm/issues/283) | The exact reported child-deletion workflow passes on the original baseline and now has a guard. A related loss after a subsequent eager query is covered by the hydration fix. |
| [#278 — Soft-delete FK depends on relation access](https://github.com/fuel/orm/issues/278) | Not reproduced using the [original linked example](https://gist.github.com/n-kaito/15617119ec83e65a524b). Deleting a child with/without reading its belongs-to parent retains the same FK and soft-deletes the child. Added a regression guard. |
| [#272 — Partial related selects](https://github.com/fuel/orm/issues/272) | Feature; deferred. Partial model hydration needs explicit rules for omitted columns, dirty tracking, keys, and later saves. Use projection queries through the DB query builder where full model objects are unnecessary. |
| [#260 — Validation rules on non-new models](https://github.com/fuel/orm/issues/260) | Resolved consistently with the maintainer's property-only observer contract. Insert/update behavior is consistent, changed null values still validate, and skipped properties are preserved. Form-only validation remains the controller's responsibility. |
| [#249 — Traversable relation collection](https://github.com/fuel/orm/issues/249) | Feature; deferred. Changes the relation return contract and needs collection semantics/compatibility design. Existing arrays and `Arr::pluck()` cover the basic extraction use case. |
| [#242 — Assign related primary keys directly](https://github.com/fuel/orm/issues/242) | Feature; deferred. Skipping model construction would also skip related-model observers and invariants, as discussed upstream. A deliberate bulk-link API is needed before changing this behavior. |
| [#209 — Alias translation inside DB::expr](https://github.com/fuel/orm/issues/209) | Feature; deferred. Expressions are literal SQL. Automatic rewriting without a structured alias/expression API can change query meaning. |
| [#27 — Batch loading to avoid join multiplication](https://github.com/fuel/orm/issues/27) | Valid performance follow-up. Multiple plural joins can multiply result rows. A separate select-in/batch-loading strategy needs defined pagination, ordering, filtering, composite-key and nested-relation behavior. The empty-result/N+1 fix does not solve this architectural limitation. |

## Compatibility and application guidance

### Serialized object values

Arrays and scalars continue to round-trip. A blocked serialized object becomes PHP's inert `__PHP_Incomplete_Class`; code must not assume it is the original application class. Prefer arrays for stored data. If an existing model intentionally stores trusted value objects, explicitly enumerate the permitted classes in the property configuration:

```php
'payload' => array(
    'data_type' => 'serialize',
    'unserialize_allowed_classes' => array(TrustedValueObject::class),
),
```

The same option is accepted by encrypted typing fields and individual EAV container settings. The option must come from application configuration, never request data. `true` is rejected by the typing decoder; there is no unrestricted-class opt-in.

### Unicode

Enable `ext-mbstring` for character-safe multibyte text. Fuel's legacy fallback without mbstring remains byte-oriented; it is only suitable for ASCII truncation. The regression suite requires mbstring and verifies Fuel's configured encoding.

### Failed persistence and transactional scope

Request a transaction with `save($cascade, true)` or `delete($cascade, true)` where the model and its relations share one transactional database connection. A rollback can restore the current model's saved-state bookkeeping, but it is not a full in-memory rollback of every related object or observer side effect. Reload a related graph after a failed transactional cascade. Writes to another configured database connection are not included in the first connection's transaction.

Without a transaction, an observer can fail after a database write has already succeeded. Such a failure cannot undo that write. Do not assume an exception means that nothing was persisted; reload before retrying an uncertain operation.

### Remaining release limits

- PHP 8.4 remains the only declared supported runtime. PHP 8.5/8.6 are not certified by this work.
- SQLite regressions and MySQL/MariaDB driver smoke tests do not certify every PostgreSQL/SQLite portability scenario.
- Historical joins between models using different timestamp representations (Unix integers and MySQL datetime strings) have not been certified.
- Recursive permanent purge, batched relation loading and the other deferred features above remain open design work.
- Application-specific RCGP upgrade/acceptance and full companion-package coverage remain separate from this package-level review.

## Reproducing verification

Final combined validation on PHP **8.4.28**, PHPUnit **13.5.1**, and MariaDB **11.8.9** passed **105 tests and 515 assertions**, with no failures, errors, warnings, deprecations or skipped tests. The run included isolated SQLite regressions and the live PDO MySQL/MySQLi cases. All **34 PHP files** passed syntax checks, `composer validate --strict` passed, and `git diff --check` was clean. The optional MySQL tests are skipped only when running without a configured test service.

Install PHP 8.4, Composer dependencies, and the remastered core in a sibling directory (or set `FUEL_CORE_PATH`). Install development dependencies in both packages, then run:

```sh
FUEL_CORE_PATH=../fuel-core-remastered composer test
```

The default suite uses isolated SQLite databases. Optional MySQL/MariaDB tests create uniquely named tables in an explicitly configured disposable test database and drop only those tables:

```sh
FUEL_CORE_PATH=../fuel-core-remastered \
FUEL_TEST_MYSQL_DSN='mysql:host=127.0.0.1;port=3306;dbname=orm_test;charset=utf8mb4' \
FUEL_TEST_MYSQL_USER=orm_test \
FUEL_TEST_MYSQL_PASSWORD='local-test-password' \
composer test
```

The real-service test exercises both PDO MySQL and MySQLi, Unicode persistence, empty eager relation query suppression, cached model state, transactional save/delete and composite-key cascades. Verification is local; no GitHub Actions workflow is added.
