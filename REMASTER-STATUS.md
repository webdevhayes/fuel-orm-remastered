# Experimental PHP 8.4–8.6 package acceptance

The [5 December 2026 ORM review](docs/UPSTREAM-REVIEW-2026-12-05.md) records the
disposition of all 18 open upstream issues and the single open pull request,
the security/bug/performance fixes, regression coverage, and remaining work.
Serialized object values now require an explicit trusted-class allowlist;
read the migration notes before updating an application that stores objects.

Baseline: 022ab581a509681be147aa7e983bb1737271e5b4. Upstream MIT licensing and authorship are retained.

This development package accepts `~8.4.0 || ~8.5.0 || ~8.6.0` after the defined
feature checks passed on PHP 8.4.28, 8.5.13 and 8.6.0 on Linux.
See [modern PHP acceptance and migration notes](docs/modern-php.md) for exact
coverage, behavior changes and limitations. It remains experimental.
No stable compatibility claim or wildcard replacement is made. Legacy package installation names are retained; consumers must remove the old fuel/* requirement before requiring its renamed counterpart.

The core repository's tools/verify.ps1 installs all six sibling forks into an isolated consumer and verifies bootstrap, application overrides, companion loading, dispatch, missing routes, real Oil execution and HTTP 200/404. Use the remastered development branches and pass -Composer with a Composer PHAR path if necessary. The PHP CLI entry points tools/verify.php and tools/verify-companions.php provide the Linux consumer and feature checks.

Development packages may be indexed on Packagist for evaluation; stable tags must wait for release acceptance. Historical tags still contain upstream package identities and must not be represented as remastered releases. The additional feature matrix is documented above; complete optional-feature coverage, every historical application, database TLS deployment and stable release acceptance remain separate work.

The Windows verification entry point requires PowerShell 7 (pwsh), PHP CLI 8.4, Composer 2, and network access to Composer's package sources.
