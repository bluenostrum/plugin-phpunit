# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.1`, and the repository develops against the other bluenostrum plugins' latest releases.

## [2.0.1] - 2026-12-27

### Changed

- Requires `bluenostrum/plugin-composer` `^2.0.0`, and the repository develops against the other bluenostrum plugins' public releases. `main` is aliased as `2.x-dev`, so the repository's own `bluenostrum/plugin-infection`, which requires plugin-phpunit `^2.0`, resolves.

### Security

- Requires PHP 8.6.1 (`^8.6.1`), up from `^8.6`, so the package no longer installs on PHP 8.6.0, whose security vulnerabilities 8.6.1 fixes.

## [2.0.0] - 2026-12-17

### Added

- The package metadata names its homepage, issue tracker, source and security policy, and keywords for Packagist search.

### Changed

- Released publicly on Packagist under the MIT licence; it was proprietary.
- Every dependency installs from Packagist: the bluenostrum.com Composer repository is gone, and CI needs no private access token.
- Requires `bluenostrum/plugin-composer` `^1.2.1 || ^2.0`: 2.0.0 is the same code as 1.2.1, released under the MIT licence.

## [1.3.1] - 2026-12-11

### Changed

- Requires `bluenostrum/plugin-composer` at `^1.2.0`, up from `^1.1.0`. The `phpunit/phpunit` constraint stays `^13.4.6`; the package is tested against 13.5.2. Nothing the commands write or run changes.
- The development requirements move to the bluenostrum plugins' PHP 8.6 releases (`bluenostrum/plugin-captainhook` `^2.4.0`, `plugin-dependency-analyser` `^2.3.0`, `plugin-infection` `^2.1.0`, `plugin-phpcs` `^2.2.0`, `plugin-phpstan` `^2.6.0`, `plugin-rector` `^2.3.1`) and `symfony/console` `^8.2.1`.
- CI runs on `actions/checkout` v7 and `actions/cache` v6.

### Security

- The development requirement `composer/composer` is raised to `^2.11.4`, which fixes GHSA-9hpw-685q-356f and GHSA-374h-4mh9-7rpm.

## [1.3.0] - 2026-11-20

### Changed

- Requires PHP 8.6 (`^8.6`), up from 8.5.12; CI runs on 8.6.

## [1.2.0] - 2026-11-12

### Added

- `composer coverage` fails unless the tests execute every statement of the coverage source: after PHPUnit passes, it reads the Clover report it now writes to `var/coverage/clover.xml`, beside the HTML report, and lists each file with the lines left uncovered, as ranges (`- src/A.php: 9, 12-14`). It runs PHPUnit with `--disable-coverage-ignore`, so `@codeCoverageIgnore` annotations exclude nothing.
- The package declares `coverage` under `ci` to `bluenostrum/plugin-captainhook`, so `composer ci` runs it in every repository that requires the package. A repository below 100% line coverage fails its CI until its tests cover every line.

### Changed

- `composer phpunit` and `composer coverage` take an optional `ProcessExecutor`, so a test runs them in process and reads PHPUnit's output; Composer's own runs PHPUnit otherwise. The package's command tests run in process, since coverage follows no child process, and the package itself is covered to the line.
- The configurations are built with PHP's `Dom\XMLDocument` in place of `DOMDocument`; the written files do not change.
- The package requires `ext-libxml`, which reads the Clover report.

## [1.1.1] - 2026-11-05

### Changed

- The package requires `bluenostrum/plugin-composer` and reads the project through it: `composer.json`, the refusal of the settings and the checks every setting shares (lists, lists of strings, reasons, paths outside the project) come from the one copy every tool plugin shares, in place of this package's own `Project`, `InvalidSettings` and the matching checks of `Reader`. Every message stays as it was. The expansion of `extra.bluenostrum.exclude` stays this package's own.
- `Reader` and `composer phpunit` read a string through `bluenostrum/plugin-composer`'s `Values`, which needs `^1.1`, in place of the package's own copies; nothing read changes.

## [1.1.0] - 2026-11-04

### Added

- `extra.bluenostrum.exclude`, the paths no bluenostrum tool checks, listed once for every tool plugin: a list of entries, each its `paths` (relative to the root, `*` matching within one path segment) and the `reason`. Each matched path a suite's directories hold joins that suite's `<exclude>`, in the main configuration, the default suite over `tests/` and every named configuration, written once when the suite excludes it already; the coverage source does not change. Exclusions of the wrong shape, without a reason, outside the project, matching nothing, being the whole project, or covering all of `bin`, `public`, `src` or `tests` (the directory itself, or every entry directly inside it, dotfiles included) are refused, listed after the problems of `extra.bluenostrum.phpunit`. Excluding `tests/Fixture` leaves `tests/FixtureTest.php` and `tests/Fixtures/` alone.

## [1.0.0] - 2026-11-04

### Added

- `composer phpunit` and `composer coverage`, from a Composer plugin, replacing the commands of `bluenostrum/plugin-captainhook`: they write the repository's `var/phpunit.xml`, and a `var/phpunit-<name>.xml` per named configuration, from the shared settings (strict about output and global state, failing on every deprecation, notice, warning and risky test, random order, coverage metadata required, 512M of memory, the cache under `var/phpunit/`, `src/` as the coverage source) and the settings under `extra.bluenostrum.phpunit` in `composer.json`, then run PHPUnit on them with `XDEBUG_MODE=off`, or for coverage with Xdebug in coverage mode and an HTML report under `var/coverage/`. Every project path is written one level up, since PHPUnit resolves a configuration's paths against its own directory. The root holds no tool file, and `.gitignore` needs no entry, since `var/` is ignored already. A repository deletes its `phpunit.xml.dist` and allows the plugin in `config.allow-plugins`.
- `composer phpunit` runs the suite the settings name, or every suite; `--testsuite` picks another declared suite, `--configuration` a named configuration, `--fail-on-skipped` fails a run that skips a test, and `--write-configuration` writes the files and runs nothing, for scripts running PHPUnit in Docker and for `bluenostrum/plugin-infection`. No option changes what a configuration holds.
- The settings: `testsuite`, `testsuites` (directories, a suffix, exclusions), `bootstrap`, `ini`, `const`, `env`, `source`, and `configurations`, named configurations for suites outside the verify pipeline, which alone may keep the declared order, skip coverage metadata or exclude groups, each with a reason. The commands refuse, with every problem at once, settings that would weaken the shared configuration, and write nothing.
- The package owns PHPUnit: it requires `phpunit/phpunit` at `^13.4.6`, so a repository drops its own requirement.
- `extra.bluenostrum.plugin` declares the `phpunit` command and the settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs `composer phpunit`.

[Unreleased]: https://github.com/bluenostrum/plugin-phpunit/compare/2.0.1...HEAD
[2.0.1]: https://github.com/bluenostrum/plugin-phpunit/compare/2.0.0...2.0.1
[2.0.0]: https://github.com/bluenostrum/plugin-phpunit/compare/1.3.1...2.0.0
[1.3.1]: https://github.com/bluenostrum/plugin-phpunit/compare/1.3.0...1.3.1
[1.3.0]: https://github.com/bluenostrum/plugin-phpunit/compare/1.2.0...1.3.0
[1.2.0]: https://github.com/bluenostrum/plugin-phpunit/compare/1.1.1...1.2.0
[1.1.1]: https://github.com/bluenostrum/plugin-phpunit/compare/1.1.0...1.1.1
[1.1.0]: https://github.com/bluenostrum/plugin-phpunit/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/bluenostrum/plugin-phpunit/releases/tag/1.0.0
