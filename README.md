# bluenostrum/plugin-phpunit

The `composer phpunit` and `composer coverage` commands: PHPUnit on a strict shared
configuration, with the suites, bootstrap and PHP settings a repository needs, and
nothing that weakens it.

## Before you adopt it

The package is published under the MIT licence. It is opinionated by design:

- It owns the whole configuration. A project declares its suites, bootstrap, PHP settings and
  named configurations under `extra.bluenostrum.phpunit` in `composer.json`, but no setting
  weakens the shared ones: every deprecation, notice and warning fails the run, tests run in random
  order, every test needs coverage metadata (`#[CoversClass]`), and `composer coverage` fails
  below 100% line coverage.
- It owns PHPUnit: PHPUnit 13 comes with it.
- It works on its own: require it and run `composer phpunit`. With
  `bluenostrum/plugin-captainhook`, it also runs in the shared `composer verify` and `composer ci`
  pipelines and git hooks.
- It needs PHP 8.6.1 and Composer 2.6 or later.

## Installation

```bash
composer require --dev bluenostrum/plugin-phpunit
```

The package is a Composer plugin; allow it in `config.allow-plugins`, through the `bluenostrum/plugin-*` pattern that covers every bluenostrum plugin, and delete the repository's
`phpunit.xml.dist` and its `phpunit` and `coverage` scripts, which the commands replace. Nothing
else changes: the commands write their files under `var/`, which the project keeps out of git.

The package owns PHPUnit: it requires `phpunit/phpunit` at `^13.4.6`, so a repository drops its
own requirement.

```json
"config": {
    "allow-plugins": {
        "bluenostrum/plugin-*": true
    }
}
```

## Usage

```bash
composer phpunit                          # the suite the settings name, or every suite
composer phpunit --testsuite=integration  # another declared suite
composer phpunit --fail-on-skipped        # fail a run that skips a test
composer phpunit --configuration=e2e      # a named configuration
composer phpunit --write-configuration    # write the files and run nothing
composer coverage                         # fail unless the tests cover every line; reports under var/coverage
```

`composer phpunit` writes `var/phpunit.xml` from the shared settings and the project's settings
in `composer.json`, and a `var/phpunit-<name>.xml` for each named configuration, then runs PHPUnit
on the main one without coverage, with `XDEBUG_MODE=off`. `--testsuite` and `--configuration`
only pick among what the settings declare, so no option changes what a configuration holds.
`--write-configuration` serves a script that runs PHPUnit elsewhere, such as in a Docker
container (`vendor/bin/phpunit --configuration var/phpunit.xml --testsuite=integration`), and
`bluenostrum/plugin-infection`, which runs Infection on `var/phpunit.xml`.

`composer coverage` writes the same files and runs PHPUnit on `var/phpunit.xml`, on the suite
the settings name, with Xdebug in coverage mode, HTML and Clover reports under `var/coverage/`, and
the code's `@codeCoverageIgnore` annotations disregarded (`--disable-coverage-ignore`). It then
fails unless the tests execute every statement of the coverage source, listing each file with the
lines they leave uncovered:

```
The tests leave lines of the coverage source uncovered (report under var/coverage):
- src/Composer/Plugin.php: 31, 40-42
```

A test only covers what its `#[CoversClass]` and `#[CoversFunction]` attributes name, since
coverage metadata is required, so a line counts as covered only when a test written for its class
executes it. Named configurations never run under coverage.

Coverage follows no child process: a test running a command through `proc_open` or Symfony
Process covers nothing the child executes. Test a Composer command in process instead, with
Symfony's `CommandTester`, the command's IO and Composer set (`setIO()`, `setComposer()` with
`Factory::create()` on the project's `composer.json`) and Composer's `Application` attached; where
it runs a tool through `ProcessExecutor::executeTty()`, inject an executor that captures the output.

The root holds no tool file: the written files live under `var/` and are rewritten on every
run, so do not edit them; point an editor's PHPUnit integration at `var/phpunit.xml`, after one
run of the command.

The shared settings: strict about output and changes to global state, failing on every
deprecation, notice and warning, PHPUnit's own included, and on risky tests; random order;
coverage metadata required on every test; 512M of memory; the cache under `var/phpunit/`; and
`src/` as the coverage source where it exists. PHPUnit resolves a configuration's paths against
its own directory, so every project path is written one level up (`../tests`).

## Settings

What a project adds goes under `extra.bluenostrum.phpunit` in `composer.json`:

```json
"extra": {
    "bluenostrum": {
        "phpunit": {
            "testsuite": "unit",
            "testsuites": {
                "unit": {"directories": ["tests/Unit"]},
                "integration": {"directories": ["tests/Integration"], "suffix": "Test.php"}
            },
            "bootstrap": "tests/bootstrap.php",
            "ini": {"zend.assertions": "1"},
            "const": {"PHP_CODESNIFFER_CBF": false},
            "env": {"APP_ENV": "test", "OPERATOR_TOKEN": "test-token"},
            "source": ["bin"],
            "configurations": {
                "e2e": {
                    "bootstrap": "tests/E2E/bootstrap.php",
                    "testsuites": {"e2e": {"directories": ["tests/E2E"]}},
                    "ordered": {"reason": "The scenarios build on each other."},
                    "coverageMetadata": {"required": false, "reason": "They drive the running stack."},
                    "excludeGroups": [{"groups": ["known-bug"], "reason": "Tracked in the issues."}]
                }
            }
        }
    }
}
```

| Setting | Holds |
|---|---|
| `testsuite` | The declared suite `composer phpunit`, `composer coverage` and `composer infection` run by default; every suite when left out |
| `testsuites` | The suites, each its `directories`, an optional file `suffix` and the paths inside them to `exclude`; one `default` suite over `tests/` when left out |
| `bootstrap` | The bootstrap file; `vendor/autoload.php` when left out |
| `ini` | PHP ini settings and their values, written as `<ini>`; `memory_limit`, `error_reporting` and `display_errors` belong to the shared configuration |
| `const` | PHP constants and their values (strings, numbers or booleans), written as `<const>` |
| `env` | Environment variables and their values, written as `<env>`, such as the test credentials an application's tests read |
| `source` | Paths measured for coverage besides `src` |
| `configurations` | Named configurations, each written to `var/phpunit-<name>.xml`, for suites outside the verify pipeline: its own `bootstrap`, `testsuites`, `ini`, `const` and `env`, and, each with a reason, `ordered` (the declared order instead of random), `coverageMetadata` (`required: false`) and `excludeGroups` |

The commands refuse, with every problem at once, settings that would weaken the shared
configuration, and write nothing:

- A suite name that is no name, a suite without directories, a directory that is no directory,
  or an exclusion outside the suite's directories; a default suite (`testsuite`) the suites do
  not declare.
- A path that is absolute, climbs out with `..`, or does not exist; a bootstrap that is no file;
  a source the coverage measures already.
- An ini setting the shared configuration owns; a constant or variable name that is no name, or
  a value of the wrong type.
- A named configuration whose name is no lower-case name, without suites, or with a relaxation
  that gives no reason; `ordered`, `coverageMetadata` or `excludeGroups` in the main
  configuration, which accepts none of them.
- A field or setting it does not know, so nothing switches a shared strictness setting off.

### Paths no tool checks

A path that holds no code to check, such as fixtures, generated files or a test project, goes
once under `extra.bluenostrum.exclude`, which every bluenostrum tool plugin reads, instead of once
per tool:

```json
"extra": {
    "bluenostrum": {
        "exclude": [
            {
                "paths": ["tests/Fixture", "resources/generated/*.php"],
                "reason": "Fixtures and generated code hold nothing to check."
            }
        ]
    }
}
```

Each exclusion holds `paths`, relative to the root, and the `reason` they hold no code to check.
Only `*` is a wildcard, matching any characters within one path segment, never across `/`; a `?`
or `[` stands for itself. A directory excludes what lies below it, never a sibling sharing its
name: `tests/Fixture` leaves `tests/FixtureTest.php` and `tests/Fixtures/` alone.

Each path a suite's directories hold joins that suite's `exclude`, in the main configuration and
every named one, and once only when the suite excludes it already; a path no suite's directories
hold is left to the other tools. The coverage source does not change.

The commands refuse, after the problems of the other settings:

- An `exclude` that is no list, an exclusion that is no object of `paths` and `reason`, one
  without either or with a field it does not know, and a path or reason that is blank.
- A path that is absolute or climbs out with `..`, is the whole project (`.`), or matches nothing.
- A path that covers a layout directory, `bin`, `public`, `src` or `tests`, one problem each:
  one that is the directory, or matches every file and directory directly inside it, dotfiles
  included (`src/*`, or `src/*.php` when `src` holds PHP files only).

## With plugin-captainhook

`extra.bluenostrum.plugin` in this package's `composer.json` declares the `phpunit` command and
the settings key to `bluenostrum/plugin-captainhook`, whose `verify` runs `composer phpunit`.
The package declares `coverage` to `bluenostrum/plugin-captainhook`, so `composer ci` runs it in
every repository that requires the package; `composer verify` does not, since coverage needs
Xdebug and is slow.
