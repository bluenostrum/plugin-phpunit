<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Composer\Project;
use Bluenostrum\PhpUnit\Reader;
use Bluenostrum\PhpUnit\Run;
use Bluenostrum\PhpUnit\Settings;
use Bluenostrum\PhpUnit\Suite;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

use function implode;
use function json_encode;
use function mkdir;
use function sprintf;

#[CoversClass(Settings::class)]
#[CoversClass(Reader::class)]
#[CoversClass(Run::class)]
#[CoversClass(Suite::class)]
final class SettingsTest extends TestCase
{
    private const string AT = 'extra.bluenostrum.phpunit';

    private const string KEYS = 'testsuite, testsuites, bootstrap, ini, const, env, source and configurations';

    private const string CONFIGURATION_KEYS = 'bootstrap, testsuites, ini, const, env, ordered, coverageMetadata'
        . ' and excludeGroups';

    private const string OUTSIDE = '", which is no path inside the project: name one relative to the root,'
        . ' without "..".';

    private const string HIDE = 'it would hide the notices and warnings the shared configuration fails on.';

    private const string EXCLUDE = 'extra.bluenostrum.exclude';

    private const string REASON = '.reason must say why the paths hold no code to check: no exclusion goes without'
        . ' one.';

    private const string WHOLE = ', which is the whole project: name the files or directories in it that hold no'
        . ' code to check.';

    private const string COVERS = ', which covers all of %s/: name the files or directories inside it that hold no'
        . ' code to check.';

    /**
     * A project with src/, unit, integration and end-to-end tests with their bootstraps, fixture
     * directories and siblings sharing their prefix, bin/console, public/ with a dotfile and a
     * resources/ directory, whose composer.json holds the settings and the paths every tool leaves
     * out.
     */
    private function project(TemporaryProject $directory, mixed $settings, mixed $exclude = null): Project
    {
        $directory->settings($settings, $exclude);

        $files = [
            'src/A.php',
            'tests/Unit/ATest.php',
            'tests/Unit/Fixture/B.php',
            'tests/Integration/CTest.php',
            'tests/Integration/Fixture/G.php',
            'tests/E2E/DTest.php',
            'tests/E2E/bootstrap.php',
            'tests/bootstrap.php',
            'bin/console',
            'resources/E.php',
            'testsx/F.php',
            'public/index.php',
            'public/.htaccess',
            'tests/Unit/FixtureTest.php',
            'tests/Unit/Fixtures/H.php',
        ];

        foreach ($files as $file) {
            $directory->write($file);
        }

        return Project::at($directory->root);
    }

    /** @return iterable<string, array{0: mixed, 1: string, 2?: mixed}> */
    public static function provideRefusals(): iterable
    {
        yield 'settings that are no object' => [
            ['tests'],
            self::AT . ' must be an object of ' . self::KEYS . '.',
        ];

        yield 'unknown settings' => [
            ['level' => 1, 'beStrict' => false],
            self::AT . '.level is no setting: the settings are ' . self::KEYS . ".\n- "
            . self::AT . '.beStrict is no setting: the settings are ' . self::KEYS . '.',
        ];

        yield 'a test suite the suites do not declare' => [
            ['testsuite' => 'integration'],
            self::AT . '.testsuite holds "integration", which is no test suite: the suites are default.',
        ];

        yield 'a test suite that is no name' => [
            ['testsuite' => ' '],
            self::AT . '.testsuite must be the name of a test suite.',
        ];

        yield 'suites that are no object, or none' => [
            ['testsuites' => ['tests']],
            self::AT . '.testsuites must be an object of test suites.' . "\n- "
            . self::AT . '.testsuites must declare at least one test suite.',
        ];

        yield 'an empty suites object' => [
            ['testsuites' => []],
            self::AT . '.testsuites must declare at least one test suite.',
        ];

        yield 'suites with a bad name, no directories, or paths outside them' => [
            [
                'testsuites' => [
                    'e2e' => 'tests/E2E',
                    'skipped' => null,
                    '1unit' => ['directories' => ['tests/Unit']],
                    '5' => ['directories' => ['tests/Unit']],
                    'unit' => ['directories' => 'tests/Unit', 'filter' => 'x'],
                    'bare' => ['suffix' => 'Test.php'],
                    'integration' => [
                        'directories' => ['tests/bootstrap.php', 'tests/Integration', '../tests', 'tests/Missing'],
                        'suffix' => '',
                        'exclude' => ['tests/Unit/Fixture', 'tests/Integration', '.', 'tests/Integration/Fixture'],
                    ],
                ],
            ],
            self::AT . '.testsuites.e2e must be an object of directories, suffix and exclude.' . "\n- "
            . self::AT . '.testsuites.skipped must be an object of directories, suffix and exclude.' . "\n- "
            . self::AT . '.testsuites holds "1unit", which is no test suite name: start with a letter, then letters,'
            . " digits, dashes and underscores.\n- "
            . self::AT . '.testsuites holds "5", which is no test suite name: start with a letter, then letters,'
            . " digits, dashes and underscores.\n- "
            . self::AT . '.testsuites.unit.filter is no setting: the settings are directories, suffix and exclude.'
            . "\n- " . self::AT . ".testsuites.unit.directories must list at least one path.\n- "
            . self::AT . ".testsuites.bare.directories must list at least one path.\n- "
            . self::AT . '.testsuites.integration.directories holds "../tests' . self::OUTSIDE . "\n- "
            . self::AT . '.testsuites.integration.directories holds "tests/Missing", which does not exist.' . "\n- "
            . self::AT . '.testsuites.integration.directories holds "tests/bootstrap.php", which is no directory.'
            . "\n- " . self::AT . '.testsuites.integration.suffix must be a file suffix, such as Test.php.' . "\n- "
            . self::AT . '.testsuites.integration.exclude holds ".' . self::OUTSIDE . "\n- "
            . self::AT . '.testsuites.integration.exclude holds "tests/Unit/Fixture", which lies in none of the'
            . " suite's directories: name a path inside them.\n- "
            . self::AT . '.testsuites.integration.exclude holds "tests/Integration", which lies in none of the'
            . " suite's directories: name a path inside them.",
        ];

        yield 'a bootstrap that is no file' => [
            ['bootstrap' => 'tests'],
            self::AT . '.bootstrap holds "tests", which is no file.',
        ];

        yield 'a bootstrap that is no path' => [
            ['bootstrap' => ['tests/bootstrap.php']],
            self::AT . '.bootstrap must be the path of the bootstrap file.',
        ];

        yield 'a bootstrap outside the project, or missing' => [
            [
                'bootstrap' => '/etc/bootstrap.php',
                'configurations' => [
                    'e2e' => [
                        'bootstrap' => 'tests/missing.php',
                        'testsuites' => ['e2e' => ['directories' => ['tests/E2E']]],
                    ],
                ],
            ],
            self::AT . '.bootstrap holds "/etc/bootstrap.php' . self::OUTSIDE . "\n- "
            . self::AT . '.configurations.e2e.bootstrap holds "tests/missing.php", which does not exist.',
        ];

        yield 'ini settings the shared configuration owns, or no strings' => [
            [
                'ini' => [
                    'zend.assertions' => 1,
                    'memory_limit' => '-1',
                    'error_reporting' => '0',
                    'display_errors' => '0',
                    '7' => '1',
                    'a b' => '1',
                ],
            ],
            self::AT . ".ini.zend.assertions must be a string.\n- "
            . self::AT . ".ini holds memory_limit, which no project sets: the shared configuration sets it to 512M.\n- "
            . self::AT . '.ini holds error_reporting, which no project sets: ' . self::HIDE . "\n- "
            . self::AT . '.ini holds display_errors, which no project sets: ' . self::HIDE . "\n- "
            . self::AT . ".ini holds \"7\", which is no ini setting name.\n- "
            . self::AT . '.ini holds "a b", which is no ini setting name.',
        ];

        yield 'ini settings that are no object' => [
            ['ini' => ['memory_limit']],
            self::AT . '.ini must be an object of ini settings and their values.',
        ];

        yield 'constants and variables with bad names or values' => [
            [
                'const' => ['B' => ['x'], 'C' => null, '1A' => 'x', '6' => 'x'],
                'env' => ['C' => 1, 'A-B' => 'x', '5' => 'x'],
            ],
            self::AT . ".const.B must be a string, a number or a boolean.\n- "
            . self::AT . ".const.C must be a string, a number or a boolean.\n- "
            . self::AT . ".const holds \"1A\", which is no constant name.\n- "
            . self::AT . ".const holds \"6\", which is no constant name.\n- "
            . self::AT . ".env.C must be a string.\n- "
            . self::AT . ".env holds \"A-B\", which is no environment variable name.\n- "
            . self::AT . '.env holds "5", which is no environment variable name.',
        ];

        yield 'constants and variables that are no object' => [
            ['const' => ['A'], 'env' => 'A=1'],
            self::AT . ".const must be an object of constants and their values.\n- "
            . self::AT . '.env must be an object of environment variables and their values.',
        ];

        yield 'a source the coverage measures already, outside the project, or missing' => [
            ['source' => ['src', 'src/A.php', 'bin', 'bin', '/opt', 'lib']],
            self::AT . ".source holds \"src\", which the coverage measures already: remove it.\n- "
            . self::AT . ".source holds \"src/A.php\", which the coverage measures already: remove it.\n- "
            . self::AT . ".source holds \"bin\", which the coverage measures already: remove it.\n- "
            . self::AT . '.source holds "/opt' . self::OUTSIDE . "\n- "
            . self::AT . '.source holds "lib", which does not exist.',
        ];

        yield 'a source with a blank path' => [
            ['source' => ['bin', ' ']],
            self::AT . '.source must hold paths only.',
        ];

        yield 'a source that is no list' => [
            ['source' => 'bin'],
            self::AT . '.source must list at least one path.',
        ];

        yield 'configurations with bad names or shapes' => [
            [
                'configurations' => [
                    'E2E' => ['testsuites' => ['e2e' => ['directories' => ['tests/E2E']]]],
                    '8' => ['testsuites' => ['e2e' => ['directories' => ['tests/E2E']]]],
                    'smoke' => 'tests/E2E',
                    'slow' => ['executionOrder' => 'default'],
                ],
            ],
            self::AT . '.configurations holds "E2E", which is no configuration name: use lower-case letters,'
            . " digits and dashes.\n- "
            . self::AT . '.configurations holds "8", which is no configuration name: use lower-case letters,'
            . " digits and dashes.\n- "
            . self::AT . '.configurations.smoke must be an object of ' . self::CONFIGURATION_KEYS . ".\n- "
            . self::AT . '.configurations.slow.executionOrder is no setting: the settings are '
            . self::CONFIGURATION_KEYS . ".\n- "
            . self::AT . '.configurations.slow.testsuites must declare at least one test suite.',
        ];

        yield 'configurations that are no object' => [
            ['configurations' => ['e2e']],
            self::AT . '.configurations must be an object of named configurations.',
        ];

        yield 'relaxations without a reason, or of the wrong shape' => [
            [
                'configurations' => [
                    'e2e' => [
                        'testsuites' => ['e2e' => ['directories' => ['tests/E2E']]],
                        'ini' => ['memory_limit' => '1G'],
                        'const' => ['1A' => 'x'],
                        'env' => ['A-B' => 'x'],
                        'ordered' => ['reason' => ' '],
                        'coverageMetadata' => ['required' => true],
                        'excludeGroups' => [
                            'slow',
                            ['groups' => ['known-bug']],
                            ['groups' => [], 'reason' => 'R.'],
                            ['reason' => 'R.'],
                        ],
                    ],
                    'smoke' => [
                        'testsuites' => ['smoke' => ['directories' => ['tests/E2E']]],
                        'coverageMetadata' => ['reason' => 'R.'],
                    ],
                ],
            ],
            self::AT . '.configurations.e2e.ini holds memory_limit, which no project sets: the shared'
            . " configuration sets it to 512M.\n- "
            . self::AT . ".configurations.e2e.const holds \"1A\", which is no constant name.\n- "
            . self::AT . ".configurations.e2e.env holds \"A-B\", which is no environment variable name.\n- "
            . self::AT . '.configurations.e2e.ordered.reason must say why the tests must run in their declared order:'
            . " no fixed order goes without one.\n- "
            . self::AT . '.configurations.e2e.coverageMetadata.required must be false: a configuration requires'
            . " coverage metadata unless it says it does not.\n- "
            . self::AT . '.configurations.e2e.coverageMetadata.reason must say why its tests declare no covered'
            . " code: no relaxation goes without one.\n- "
            . self::AT . ".configurations.e2e.excludeGroups[0] must be an object of groups and reason.\n- "
            . self::AT . '.configurations.e2e.excludeGroups[1].reason must say why the groups must not run:'
            . " no excluded group goes without one.\n- "
            . self::AT . ".configurations.e2e.excludeGroups[2].groups must list at least one group.\n- "
            . self::AT . ".configurations.e2e.excludeGroups[3].groups must list at least one group.\n- "
            . self::AT . '.configurations.smoke.coverageMetadata.required must be false: a configuration requires'
            . ' coverage metadata unless it says it does not.',
        ];

        yield 'exclusions that are no list' => [
            [
                'configurations' => [
                    'e2e' => [
                        'testsuites' => ['e2e' => ['directories' => ['tests/E2E']]],
                        'excludeGroups' => [],
                        'ordered' => 'yes',
                    ],
                    'smoke' => [
                        'testsuites' => ['smoke' => ['directories' => ['tests/E2E']]],
                        'excludeGroups' => 'slow',
                    ],
                    'nightly' => [
                        'testsuites' => ['nightly' => ['directories' => ['tests/E2E']]],
                        'excludeGroups' => ['slow' => ['groups' => ['slow'], 'reason' => 'R.']],
                    ],
                ],
            ],
            self::AT . ".configurations.e2e.ordered must be an object of reason.\n- "
            . self::AT . ".configurations.e2e.excludeGroups must list at least one exclusion.\n- "
            . self::AT . ".configurations.smoke.excludeGroups must list at least one exclusion.\n- "
            . self::AT . '.configurations.nightly.excludeGroups must list at least one exclusion.',
        ];

        yield 'the main configuration taking a relaxation' => [
            ['ordered' => ['reason' => 'R.'], 'coverageMetadata' => ['required' => false, 'reason' => 'R.']],
            self::AT . '.ordered is no setting: the settings are ' . self::KEYS . ".\n- "
            . self::AT . '.coverageMetadata is no setting: the settings are ' . self::KEYS . '.',
        ];

        yield 'shared exclusions that are an object' => [
            null,
            self::EXCLUDE . ' must be a list of exclusions, each an object of paths and reason.',
            ['fixtures' => ['paths' => ['tests/Unit/Fixture'], 'reason' => 'R.']],
        ];

        yield 'shared exclusions that are a string' => [
            null,
            self::EXCLUDE . ' must be a list of exclusions, each an object of paths and reason.',
            'tests/Unit/Fixture',
        ];

        yield 'shared exclusions that are no object, without paths or a reason, or with unknown fields' => [
            null,
            self::EXCLUDE . "[0] must be an object of paths and reason.\n- "
            . self::EXCLUDE . "[1] must be an object of paths and reason.\n- "
            . self::EXCLUDE . "[2].paths must list at least one path.\n- "
            . self::EXCLUDE . "[3].paths must list at least one path.\n- "
            . self::EXCLUDE . "[4].paths must list at least one path.\n- "
            . self::EXCLUDE . "[5].paths must hold paths only.\n- "
            . self::EXCLUDE . '[6]' . self::REASON . "\n- "
            . self::EXCLUDE . '[7]' . self::REASON . "\n- "
            . self::EXCLUDE . '[8].tools is no setting: an exclusion holds paths and reason.',
            [
                'tests/Unit/Fixture',
                ['tests/Unit/Fixture'],
                ['reason' => 'R.'],
                ['paths' => [], 'reason' => 'R.'],
                ['paths' => 'tests/Unit/Fixture', 'reason' => 'R.'],
                ['paths' => ['tests/Unit/Fixture', ' '], 'reason' => 'R.'],
                ['paths' => ['tests/Unit/Fixture']],
                ['paths' => ['tests/Unit/Fixture'], 'reason' => ' '],
                ['paths' => ['tests/Unit/Fixture'], 'reason' => 'R.', 'tools' => ['phpcs']],
            ],
        ];

        yield 'a shared exclusion that is an empty object' => [
            null,
            self::EXCLUDE . "[0].paths must list at least one path.\n- "
            . self::EXCLUDE . '[0]' . self::REASON,
            [[]],
        ];

        yield 'shared exclusions outside the project, the whole project, or matching nothing' => [
            null,
            self::EXCLUDE . '[0].paths holds "/etc/fixtures' . self::OUTSIDE . "\n- "
            . self::EXCLUDE . '[0].paths holds "tests/../..' . self::OUTSIDE . "\n- "
            . self::EXCLUDE . '[0].paths holds "."' . self::WHOLE . "\n- "
            . self::EXCLUDE . '[0].paths holds "./"' . self::WHOLE . "\n- "
            . self::EXCLUDE . "[0].paths holds \"tests/Missing\", which matches nothing.\n- "
            . self::EXCLUDE . "[0].paths holds \"tests/*/Missing\", which matches nothing.\n- "
            . self::EXCLUDE . '[1].paths holds "tests/Unit/*.txt", which matches nothing.',
            [
                [
                    'paths' => ['/etc/fixtures', 'tests/../..', '.', './', 'tests/Missing', 'tests/*/Missing'],
                    'reason' => 'R.',
                ],
                ['paths' => ['tests/Unit/Fixture', 'tests/Unit/*.txt'], 'reason' => 'R.'],
            ],
        ];

        yield "shared exclusions covering a whole layout directory, after the settings' problems" => [
            ['level' => 1, 'source' => 'bin'],
            self::AT . '.level is no setting: the settings are ' . self::KEYS . ".\n- "
            . self::AT . ".source must list at least one path.\n- "
            . self::EXCLUDE . '[0].paths holds "src"' . sprintf(self::COVERS, 'src') . "\n- "
            . self::EXCLUDE . '[0].paths holds "./tests/"' . sprintf(self::COVERS, 'tests') . "\n- "
            . self::EXCLUDE . '[0].paths holds "bin"' . sprintf(self::COVERS, 'bin') . "\n- "
            . self::EXCLUDE . '[0].paths holds "public"' . sprintf(self::COVERS, 'public') . "\n- "
            . self::EXCLUDE . '[1].paths holds "*"' . sprintf(self::COVERS, 'bin') . "\n- "
            . self::EXCLUDE . '[1].paths holds "*"' . sprintf(self::COVERS, 'public') . "\n- "
            . self::EXCLUDE . '[1].paths holds "*"' . sprintf(self::COVERS, 'src') . "\n- "
            . self::EXCLUDE . '[1].paths holds "*"' . sprintf(self::COVERS, 'tests') . "\n- "
            . self::EXCLUDE . '[2].paths holds "src/*"' . sprintf(self::COVERS, 'src') . "\n- "
            . self::EXCLUDE . '[2].paths holds "src/*.php"' . sprintf(self::COVERS, 'src') . "\n- "
            . self::EXCLUDE . '[2].paths holds "tests/*"' . sprintf(self::COVERS, 'tests') . "\n- "
            . self::EXCLUDE . '[2].paths holds "bin/console"' . sprintf(self::COVERS, 'bin'),
            [
                ['paths' => ['src', './tests/', 'bin', 'public'], 'reason' => 'R.'],
                ['paths' => ['*'], 'reason' => 'R.'],
                [
                    'paths' => ['src/*', 'src/*.php', 'tests/*', 'public/*', 'tests/U*', 'bin/console'],
                    'reason' => 'R.',
                ],
            ],
        ];
    }

    /** @return iterable<string, array{0: mixed, 1: Run, 2: string|null, 3: array<string, Run>, 4?: mixed}> */
    public static function provideValidSettings(): iterable
    {
        $default = ['default' => new Suite(['tests'], null, [])];

        yield 'none' => [null, new Run('vendor/autoload.php', $default, [], [], [], []), null, []];

        yield 'empty' => [[], new Run('vendor/autoload.php', $default, [], [], [], []), null, []];

        $unit = new Suite(['tests/Unit'], 'Test.php', ['tests/Unit/Fixture']);

        yield 'every setting' => [
            [
                'testsuite' => 'unit',
                'testsuites' => [
                    'unit' => [
                        'directories' => ['tests/Unit'],
                        'suffix' => 'Test.php',
                        'exclude' => ['tests/Unit/Fixture'],
                    ],
                    'integration' => ['directories' => ['tests/Integration', './bin/']],
                ],
                'bootstrap' => './tests/bootstrap.php',
                'ini' => ['zend.assertions' => '1', 'date.timezone' => 'UTC'],
                'const' => ['A' => 'x', 'B' => 2, 'C' => 1.5, 'D' => false],
                'env' => ['APP_ENV' => 'test', 'operator_token' => 'secret'],
                'source' => ['bin', 'resources/E.php'],
                'configurations' => [
                    'e2e' => [
                        'bootstrap' => 'tests/E2E/bootstrap.php',
                        'testsuites' => ['e2e' => ['directories' => ['tests/E2E']]],
                        'ini' => ['zend.assertions' => '1'],
                        'const' => ['E' => true],
                        'env' => ['E2E_BASE_URL' => 'http://localhost:8080'],
                        'ordered' => ['reason' => 'The scenarios build on each other.'],
                        'coverageMetadata' => ['required' => false, 'reason' => 'They drive the running stack.'],
                        'excludeGroups' => [
                            ['groups' => ['known-bug', 'slow'], 'reason' => 'Tracked separately.'],
                            ['groups' => ['flaky'], 'reason' => 'R.'],
                        ],
                    ],
                    'smoke' => ['testsuites' => ['smoke' => ['directories' => ['tests/E2E']]]],
                ],
            ],
            new Run(
                'tests/bootstrap.php',
                ['unit' => $unit, 'integration' => new Suite(['tests/Integration', 'bin'], null, [])],
                ['zend.assertions' => '1', 'date.timezone' => 'UTC'],
                ['A' => 'x', 'B' => 2, 'C' => 1.5, 'D' => false],
                ['APP_ENV' => 'test', 'operator_token' => 'secret'],
                ['bin', 'resources/E.php'],
            ),
            'unit',
            [
                'e2e' => new Run(
                    'tests/E2E/bootstrap.php',
                    ['e2e' => new Suite(['tests/E2E'], null, [])],
                    ['zend.assertions' => '1'],
                    ['E' => true],
                    ['E2E_BASE_URL' => 'http://localhost:8080'],
                    ['bin', 'resources/E.php'],
                    true,
                    false,
                    ['known-bug', 'slow', 'flaky'],
                ),
                'smoke' => new Run(
                    'vendor/autoload.php',
                    ['smoke' => new Suite(['tests/E2E'], null, [])],
                    [],
                    [],
                    [],
                    ['bin', 'resources/E.php'],
                ),
            ],
        ];

        yield 'no shared exclusions' => [null, new Run('vendor/autoload.php', $default, [], [], [], []), null, [], []];

        yield 'shared exclusions over the default suite' => [
            null,
            new Run(
                'vendor/autoload.php',
                ['default' => new Suite(['tests'], null, ['tests/Unit/Fixture'])],
                [],
                [],
                [],
                [],
            ),
            null,
            [],
            [['paths' => ['resources', 'tests/Unit/Fixture'], 'reason' => 'Fixtures, not tests.']],
        ];

        yield 'shared exclusions joining the suites whose directories hold them, each once' => [
            [
                'testsuites' => [
                    'unit' => ['directories' => ['tests/Unit'], 'exclude' => ['tests/Unit/Fixture']],
                    'integration' => ['directories' => ['tests/Integration']],
                    'all' => ['directories' => ['tests']],
                    'fixtures' => ['directories' => ['tests/Unit/Fixtures']],
                ],
                'configurations' => [
                    'e2e' => ['testsuites' => ['e2e' => ['directories' => ['tests/E2E']]]],
                ],
            ],
            new Run(
                'vendor/autoload.php',
                [
                    'unit' => new Suite(['tests/Unit'], null, ['tests/Unit/Fixture']),
                    'integration' => new Suite(
                        ['tests/Integration'],
                        null,
                        ['tests/Integration/Fixture', 'tests/Integration/CTest.php'],
                    ),
                    'all' => new Suite(
                        ['tests'],
                        null,
                        [
                            'tests/Integration/Fixture',
                            'tests/Unit/Fixture',
                            'tests/E2E/DTest.php',
                            'tests/Integration/CTest.php',
                        ],
                    ),
                    'fixtures' => new Suite(['tests/Unit/Fixtures'], null, []),
                ],
                [],
                [],
                [],
                [],
            ),
            null,
            [
                'e2e' => new Run(
                    'vendor/autoload.php',
                    ['e2e' => new Suite(['tests/E2E'], null, ['tests/E2E/DTest.php'])],
                    [],
                    [],
                    [],
                    [],
                ),
            ],
            [
                ['paths' => ['tests/*/Fixture', 'resources/E.php', 'tests/E2E/DTest.php'], 'reason' => 'Fixtures.'],
                ['paths' => ['tests/Unit/Fixture', './tests/Integration/CTest.php'], 'reason' => 'Generated.'],
                ['paths' => ['public/*'], 'reason' => 'Served assets; public/.htaccess stays.'],
            ],
        ];
    }

    /** @param array<string, Run> $configurations */
    #[DataProvider('provideValidSettings')]
    #[TestDox('Valid settings make the configurations they describe: $_dataName')]
    public function testAcceptsValidSettings(
        mixed $settings,
        Run $main,
        string|null $testsuite,
        array $configurations,
        mixed $exclude = null,
    ): void {
        $directory = new TemporaryProject();

        $parsed = Settings::of($this->project($directory, $settings, $exclude));

        Assert::assertEquals($main, $parsed->main);

        Assert::assertSame($testsuite, $parsed->testsuite);

        Assert::assertEquals($configurations, $parsed->configurations);
    }

    #[DataProvider('provideRefusals')]
    #[TestDox('Settings that would weaken the configuration are refused with every problem: $_dataName')]
    public function testRefusesWeakenedSettings(mixed $settings, string $problems, mixed $exclude = null): void
    {
        $directory = new TemporaryProject();

        $project = $this->project($directory, $settings, $exclude);

        try {
            Settings::of($project);

            Assert::fail('No exception was thrown.');
        } catch (InvalidSettings $invalidSettings) {
            Assert::assertSame(
                implode('', [$directory->root, "/composer.json weakens the PHPUnit configuration:\n- ", $problems]),
                $invalidSettings->getMessage(),
            );
        }
    }

    #[TestDox('A project without tests/ must declare its suites')]
    public function testRequiresSuitesWithoutTests(): void
    {
        $directory = new TemporaryProject();

        $directory->settings(null);

        $this->expectExceptionObject(InvalidSettings::of(
            $directory->root . '/composer.json',
            'weakens the PHPUnit configuration',
            [self::AT . '.testsuites must declare the test suites: there is no tests/ for the default one.'],
        ));

        Settings::of(Project::at($directory->root));
    }

    #[TestDox('A shared exclusion takes only "*" as a wildcard, in a root whose name holds glob characters')]
    public function testTakesOnlyTheStarAsAWildcard(): void
    {
        $directory = new TemporaryProject();

        $root = 'a[b]*\\c';

        foreach (['tests/ATest.php', 'tests/[x]?.php', 'tests/xy.php', 'tests/ab.php'] as $file) {
            $directory->write($root . '/' . $file);
        }

        // An empty public/ is covered by nothing; bin/ and src/ are missing.
        mkdir($directory->root . '/' . $root . '/public');

        $directory->write($root . '/composer.json', (string) json_encode([
            'extra' => [
                'bluenostrum' => [
                    'exclude' => [['paths' => ['tests/[x]?.php', 'tests/[x]*'], 'reason' => 'Fixtures.']],
                ],
            ],
        ]));

        $settings = Settings::of(Project::at($directory->root . '/' . $root));

        Assert::assertEquals(['default' => new Suite(['tests'], null, ['tests/[x]?.php'])], $settings->main->suites);
    }
}
