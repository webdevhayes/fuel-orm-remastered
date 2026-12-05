# Experimental PHP 8.4 package preparation

The [5 December 2026 ORM review](docs/UPSTREAM-REVIEW-2026-12-05.md) records the
disposition of all 18 open upstream issues and the single open pull request,
the security/bug/performance fixes, regression coverage, and remaining work.
Serialized object values now require an explicit trusted-class allowlist;
read the migration notes before updating an application that stores objects.

Baseline: 022ab581a509681be147aa7e983bb1737271e5b4. Upstream MIT licensing and authorship are retained.

This branch prepares the webdevhayes Composer identity for PHP 8.4 only.
It is experimental; loading a companion package does not establish its full feature coverage.
No stable compatibility claim or wildcard replacement is made. Legacy package installation names are retained; consumers must remove the old fuel/* requirement before requiring its renamed counterpart.

The core repository's tools/verify.ps1 installs all six sibling forks into an isolated consumer and verifies bootstrap, application overrides, companion loading, dispatch, missing routes, real Oil execution and HTTP 200/404. Clone the six sibling forks on codex/php84-packagist before running it, and pass -Composer with a Composer PHAR path if necessary.

Development packages may be indexed on Packagist for evaluation; stable tags must wait for release acceptance. Historical tags still contain upstream package identities and must not be represented as remastered releases. PHP 8.5/8.6, Linux filesystem behavior, full ORM/Auth/Email/Parser feature coverage and database TLS validation are not established by these smoke checks.

The Windows verification entry point requires PowerShell 7 (pwsh), PHP CLI 8.4, Composer 2, and network access to Composer's package sources.
