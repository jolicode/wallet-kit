# Contributing

Thanks for helping with wallet-kit! This page covers the development setup, the checks CI runs, and what a pull request needs.

## Requirements

- PHP 8.3+ and [Composer](https://getcomposer.org/).
- [Castor](https://github.com/jolicode/castor) ≥ 1.8 for the QA and spec tasks (CI and the docs are tested with **1.9.1**). The QA tasks pull [`castor-php/php-qa`](https://github.com/castor-php/php-qa) `^0.3.4`, pinned in `castor.composer.json`. After upgrading Castor, run `rm -rf .castor/vendor` so it reinstalls the plugin: a stale install fails with an `ArgumentCountError` in `Castor\Import\Remote\ComposerApplication::__construct`.

## Commands

```bash
composer install

vendor/bin/phpunit                          # the test suite (PHPUnit 12)
vendor/bin/phpunit --filter=Foo[::test]     # a single test class or method

castor qa:phpstan                           # PHPStan level 5, on src and tests
castor qa:cs:check                          # PHP-CS-Fixer, dry run
castor qa:cs:fix                            # PHP-CS-Fixer, apply
```

Tests run in random order. Key material is generated once per process by `tests/Support/TestKeys.php`: use it, and never call `openssl_pkey_new()` in `setUp()` (RSA generation used to dominate the suite's run time).

## API spec checks

The spec tasks check the models in this repo against what Google, Apple and Samsung publish. All `check`/`diff` commands hit the network; they exit `1` on actionable drift and `2` when the upstream source can't be fetched or parsed.

| Command | Purpose |
| --- | --- |
| `castor spec:check:google` | Fetches the live Wallet Objects discovery and compares its `revision` to [`tools/spec/google-wallet-baseline.json`](tools/spec/google-wallet-baseline.json). |
| `castor spec:diff:google [--properties]` | Diffs discovery enums (and, with `--properties`, schema properties) against `src/Pass/Android/Model`. `--properties` compares every `@phpstan-type <Name>Type array{…}` shape (top-level classes/objects and their sub-models) with the discovery schema `<Name>`. Fails on a discovery value/property the models miss (unless deprecated or listed in [`tools/spec/allowlist/google.php`](tools/spec/allowlist/google.php)), on a model key the schema doesn't have (unless listed in [`tools/spec/allowlist/google-extra.php`](tools/spec/allowlist/google-extra.php)), and on stale allowlist entries. |
| `castor spec:baseline:google` | After you update Android models for a new discovery revision, refreshes that JSON baseline. |
| `castor spec:check:apple` | Fetches Apple's `pass.json` reference (DocC JSON) and fails when a key is missing from the `src/Pass/Apple/Model` `@phpstan-type` shapes (deprecated and [allowlisted](tools/spec/allowlist/apple.php) keys aside), when the key's published metadata disagrees with the shape (required upstream but `key?` in the shape, an allowed value missing from the shape's literal union, a string/number/bool/array/object mismatch), or when upstream keys or metadata changed since [`tools/spec/apple-pass-keyset.json`](tools/spec/apple-pass-keyset.json). |
| `castor spec:baseline:apple` | Snapshots the live Apple keys and their metadata into `apple-pass-keyset.json` (run after reviewing upstream changes). |
| `castor spec:check:samsung` | Same as Apple, against Samsung's card specification pages (`(Required)` / `(Optional)` markers, `String(32)` / `Long(13)` types, "Acceptable values"), `src/Pass/Samsung/Model`, [`tools/spec/allowlist/samsung.php`](tools/spec/allowlist/samsung.php) and [`tools/spec/samsung-wallet-keyset.json`](tools/spec/samsung-wallet-keyset.json). Length limits are informational. |
| `castor spec:baseline:samsung` | Snapshots the live Samsung keys and their metadata into `samsung-wallet-keyset.json`. |

Keys whose metadata differs from upstream on purpose go under `'@meta' => [key => reason]` in the Apple/Samsung allowlists. Scripts live under [`tools/spec/`](tools/spec/) and are also invoked by CI (`spec-check` job); their parsing helpers are covered offline by `tests/Tools/`.

## CI

Every pull request runs these jobs:

- `cs-check`: `castor qa:cs:check`;
- `spec-check`: the spec commands above (network, non-blocking);
- `phpstan`: `castor qa:phpstan`;
- `tests`: `vendor/bin/phpunit` on PHP 8.3, 8.4, 8.5 and 8.6.

## Pull requests

- Write commit messages as [Conventional Commits](https://www.conventionalcommits.org/) (`feat(apple): …`, `fix: …`, `chore(tooling): …`).
- Add a CHANGELOG entry under a `## Unreleased` heading at the top of [`CHANGELOG.md`](CHANGELOG.md); create the heading if it is missing.
- Update the matching `docs/*.md` page when behaviour or public API changes.
