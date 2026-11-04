# AGENTS.md

This file provides guidance to AI coding agents when working with code in this repository.

## Overview

This is the shared PHPUnit package (`bluenostrum/plugin-phpunit`): a Composer plugin providing `composer phpunit` and `composer coverage`, which write a repository's `var/phpunit.xml`, and a `var/phpunit-<name>.xml` per named configuration, from the shared settings and the repository's settings in `composer.json`, and run PHPUnit on them. It owns PHPUnit (`phpunit/phpunit` `^13.4.6`), so its consumers do not require it themselves. It has no runtime dependency on any other bluenostrum package. `README.md` documents the consumer side and the settings.

## Commands

Every tool runs as a Composer command a sibling bluenostrum plugin provides, each owning its whole command line (no path or option narrows a run): `phpstan`, `psalm`, `phpcs` (`--fix` runs phpcbf), `rector` (`--fix` rewrites), `fix` (rector then phpcs, both fixing), `lint`, `deps`, `infection` (whole tree, CI, 100% MSI; `--diff` the files changed against `origin/main`). Also `composer audit`, `composer validate --strict`, `composer normalize --dry-run`. Composer never loads a root package as a plugin, so `phpunit` and `coverage` here are this repository's own scripts, running the package's commands on the repository itself through `tests/Composer/run.php` (Composer's application with the plugin's commands added): they write `var/phpunit.xml` as in a consumer, with the default suite over `tests/`. A scoped run by hand goes to the tool itself on the configuration the commands write under `var/`: `vendor/bin/phpunit --configuration var/phpunit.xml --filter Settings`, `vendor/bin/phpstan analyse -c var/phpstan.neon src`, `vendor/bin/psalm -c var/psalm.xml src`, `vendor/bin/phpcbf --standard=var/phpcs.xml.dist src`.

The tools read this repository's additions from `extra.bluenostrum` in `composer.json` (`dependency-analyser.ignore`, each entry scoped with a reason); the sibling plugins write their files under `var/` on every run, so the root holds no tool file. The pipelines and the git hooks come from `bluenostrum/plugin-captainhook`; `extra.bluenostrum.captainhook.verify` adds `composer phpunit`, the own script, to `verify`.

Until the sibling plugins are tagged, `composer.json` cannot resolve them and the repository has no `composer.lock`: install and validate through a manifest under the ignored `var/dev/` (`COMPOSER=var/dev/composer.json composer update`, then every command with that variable set), which takes the siblings from exports of their branches.

| Command | Runs | Use |
|---|---|---|
| `composer install` | The dependencies, then the git hooks | Fresh checkout or worktree, before any pipeline |
| `composer verify` | `doctor`, then every tool in parallel; prints only failed logs and a summary line (`VERIFY_VERBOSE=1` for all) | An answer without a stamp |
| `composer pre-commit` | `verify`, skipped when the tree is unchanged since its last pass | Once before committing; the commit hook trusts its stamp |
| `composer pre-push` | `verify`, same stamp rule under its own stamp | Push hook |
| `composer ci` | Every tool serially, then full Infection | CI, on PHP 8.5 (`.github/workflows/test.yml`) |

### Validation Loop

Iterate with scoped runs of the tools, then run `composer pre-commit` once. Every step passes with zero errors.

## Architecture

- `src/Composer/` — The Composer plugin (`Plugin`, `extra.class` in `composer.json`; the package's type is `composer-plugin`), its `Commands` capability, `PhpunitCommand`, `CoverageCommand` and `Phpunit`, what both share: writing the configurations through `Configuration` and finding `vendor/bin/phpunit` under Composer's bin directory. `composer phpunit` runs `--configuration var/phpunit.xml --no-coverage` with `XDEBUG_MODE=off`, on the `testsuite` setting's suite or the one `--testsuite` names; `--configuration=<name>` runs `var/phpunit-<name>.xml` instead, where the `testsuite` setting does not apply; `--fail-on-skipped` passes through; `--write-configuration` stops after writing. `composer coverage` adds `-d memory_limit=2G`, `XDEBUG_MODE=coverage` and `--coverage-html var/coverage`. Refused settings and names the settings do not declare exit with code 2 and the problem on stderr, a missing PHPUnit binary with 1. `Plugin` provides the commands and nothing else. `extra.bluenostrum.plugin` in `composer.json` declares `phpunit` and the settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs it. `composer/composer` is a dev requirement, for the analysis and the tests: Composer provides its own classes to a plugin at run time, along with `symfony/console`. `tests/Composer/PhpunitCommandTest.php` lays a project out as a consumer installs the package and runs both commands, and PHPUnit with them, through `tests/Composer/run.php`; `tests/Composer/PluginTest.php` covers the capability.
- `src/Configuration.php` — `Configuration::for()` is the XML of one configuration, built with `DOMDocument`: a header comment saying it is written, the shared attributes in PHPUnit's order (the bootstrap and the cache directory under `var/` among them, `executionOrder` and `requireCoverageMetadata` as the run says), `<php>` with the shared memory limit and the run's ini settings, constants and variables, `<testsuites>`, `<source>` with `src` where it exists and the settings' source, and `<groups><exclude>` for a named configuration that excludes groups. Every project path is written `../`-prefixed, since PHPUnit resolves them against `var/`. `write()` writes the main file and every named one, creating `var/`, and returns the settings.
- `src/Settings.php`, `src/Reader.php`, `src/InvalidSettings.php`, `src/Run.php`, `src/Suite.php` — `@internal`: `Settings` validates `extra.bluenostrum.phpunit` (`testsuite`, `testsuites`, `bootstrap`, `ini`, `const`, `env`, `source`, `configurations`) into a main `Run` and the named ones, or throws `InvalidSettings` with every problem at once, one line each with its fix; `Reader` reads the shapes (objects with known fields, maps keyed by name, lists of strings, paths inside the project, reasons) and collects the problems. A map's keys are cast to strings where their names are checked, since PHP keeps a numeric key as an integer. Only a named configuration may set `ordered`, `coverageMetadata` (`required: false`) and `excludeGroups`, each with a reason. `Settings` also reads `extra.bluenostrum.exclude`, the paths every bluenostrum tool plugin leaves out (a list of `paths` and `reason` entries, the contract the sibling plugins share): `Reader::matches()` expands each path, `*` its only wildcard, through `glob()` against the root, refusing one outside the project, the root, one matching nothing and a whole `bin`, `public`, `src` or `tests`; each match a suite's directories hold is added to that suite's own exclusions after their check, once, so it never meets the refusal of an exclusion outside the suite, and `<source>` is untouched. `tests/SettingsTest.php` asserts each refusal's whole message and what valid settings yield.
- `src/Project.php` — `@internal`: the project's `composer.json` at a root, the settings under `extra.bluenostrum.phpunit`, the shared exclusions under `extra.bluenostrum.exclude`, and `relative()`, which normalises a path or refuses one that is absolute or climbs with `..`. A missing, unreadable or invalid `composer.json` is refused with a `RuntimeException` naming the file. `tests/ProjectTest.php` covers it; `tests/TemporaryProject.php` lays a throwaway project out for the tests.

## Development Standards

- PHP 8.5, `declare(strict_types=1)` everywhere, final classes, Psalm level 1 and PHPStan level max with the shared bluenostrum rules, PHP_CodeSniffer on the Bluenostrum standard, 100% mutation score.
- A test asserts a refusal's whole message, not a fragment of it.
- Conventional Commits; no AI attribution lines.
