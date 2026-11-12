<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests\Composer;

use Bluenostrum\PhpUnit\Composer\CoverageCommand;
use Bluenostrum\PhpUnit\Composer\Phpunit;
use Bluenostrum\PhpUnit\Composer\PhpunitCommand;
use Bluenostrum\PhpUnit\Tests\TemporaryProject;
use Composer\Console\Application;
use Composer\Factory;
use Composer\IO\BufferIO;
use Composer\Util\Platform;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

use function chdir;
use function dirname;
use function getcwd;
use function sprintf;
use function symlink;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the commands in this process from its root, as
 * "composer phpunit" and "composer coverage" run them, and PHPUnit with them in a child process.
 */
#[CoversClass(PhpunitCommand::class)]
#[CoversClass(CoverageCommand::class)]
#[CoversClass(Phpunit::class)]
final class PhpunitCommandTest extends TestCase
{
    /** A test class, under $namespace, whose one test runs $body, covering Acme\A. */
    private const string TEST = "<?php\n\ndeclare(strict_types=1);\n\nnamespace Acme\\Tests\\%s;\n\n"
        . "use PHPUnit\\Framework\\Attributes\\CoversClass;\nuse PHPUnit\\Framework\\TestCase;\n\n"
        . "#[CoversClass(\\Acme\\A::class)]\nfinal class %sTest extends TestCase\n{\n"
        . "    public function testIt(): void\n    {\n        %s\n    }\n}\n";

    /** The settings every project here starts from. */
    private const array SETTINGS = [
        'testsuite' => 'unit',
        'testsuites' => [
            'unit' => ['directories' => ['tests/Unit']],
            'integration' => ['directories' => ['tests/Integration']],
            'skipped' => ['directories' => ['tests/Skipped']],
        ],
        'bootstrap' => 'tests/bootstrap.php',
        'configurations' => [
            'e2e' => [
                'testsuites' => ['e2e' => ['directories' => ['tests/E2E']]],
                'coverageMetadata' => ['required' => false, 'reason' => 'It drives the running stack.'],
            ],
        ],
    ];

    /**
     * Runs the command from the project's root in this process, as Composer would with the plugin
     * installed, PHPUnit's output captured, and XDEBUG_MODE restored after it.
     *
     * @param array<string, string|true> $options
     */
    private function command(
        TemporaryProject $project,
        string $name,
        array $options = [],
        bool $runsPhpunit = true,
    ): Ran {
        $executor = new CapturingExecutor($runsPhpunit);

        $command = $name === 'coverage' ? new CoverageCommand($executor) : new PhpunitCommand($executor);

        $io = new BufferIO();

        $command->setApplication(new Application());

        $command->setIO($io);

        $command->setComposer(Factory::create($io, $project->root . '/composer.json', true, true));

        $directory = getcwd();

        $mode = Platform::getEnv('XDEBUG_MODE');

        chdir($project->root);

        try {
            $status = new CommandTester($command)->execute($options);
        } finally {
            chdir($directory === false ? '/' : $directory);

            $mode === false ? Platform::clearEnv('XDEBUG_MODE') : Platform::putEnv('XDEBUG_MODE', $mode);
        }

        return new Ran($status, $executor->output, $io->getOutput());
    }

    /**
     * A project with a class, a passing unit test, a failing integration test, a skipped test and
     * an end-to-end test without coverage metadata, PHPUnit installed as a consumer has it.
     *
     * @param array<string, mixed> $settings extra.bluenostrum.phpunit
     */
    private function project(array $settings = self::SETTINGS, bool $phpunitInstalled = true): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->composer(['extra' => ['bluenostrum' => ['phpunit' => $settings]]]);

        $project->write('src/A.php', "<?php\n\nnamespace Acme;\n\nfinal class A\n{\n}\n");

        $project->write('tests/Unit/PassingTest.php', $this->test('Unit', 'Passing', 'self::assertTrue(true);'));

        $project->write('tests/Integration/FailingTest.php', $this->test('Integration', 'Failing', 'self::fail();'));

        $project->write(
            'tests/Skipped/SkippedTest.php',
            $this->test('Skipped', 'Skipped', "self::markTestSkipped('No database.');"),
        );

        $project->write(
            'tests/E2E/StackTest.php',
            "<?php\n\nnamespace Acme\\Tests\\E2E;\n\nuse PHPUnit\\Framework\\TestCase;\n\n"
            . "final class StackTest extends TestCase\n{\n    public function testIt(): void\n    {\n"
            . "        self::assertTrue(true);\n    }\n}\n",
        );

        $project->write(
            'tests/bootstrap.php',
            "<?php\n\nrequire __DIR__ . '/../vendor/autoload.php';\nrequire __DIR__ . '/../src/A.php';\n",
        );

        $project->write('vendor/composer/installed.json', '{"packages": []}');

        $repository = dirname(__DIR__, 2);

        $project->write(
            'vendor/autoload.php',
            sprintf("<?php\n\nreturn require '%s/vendor/autoload.php';\n", $repository),
        );

        if ($phpunitInstalled) {
            symlink($repository . '/vendor/bin', $project->root . '/vendor/bin');
        }

        return $project;
    }

    private function test(string $namespace, string $class, string $body): string
    {
        return sprintf(self::TEST, $namespace, $class, $body);
    }

    #[TestDox('coverage fails listing the lines no test executes, coverage-ignore annotations disregarded')]
    public function testCoverageFailsOnUncoveredLines(): void
    {
        $project = $this->project();

        $project->write(
            'src/A.php',
            "<?php\n\nnamespace Acme;\n\nfinal class A\n{\n    public function one(): int\n    {\n"
            . "        return 1;\n    }\n\n    /** @codeCoverageIgnore */\n    public function two(): int\n    {\n"
            . "        return 2;\n    }\n}\n",
        );

        $ran = $this->command($project, 'coverage');

        Assert::assertSame(1, $ran->status, $ran->phpunit);

        Assert::assertStringContainsString('OK (1 test, 1 assertion)', $ran->phpunit);

        Assert::assertSame(
            "The tests leave lines of the coverage source uncovered (report under var/coverage):\n"
            . "- src/A.php: 9, 15\n",
            $ran->messages,
        );
    }

    #[TestDox('coverage refuses weakened settings, and fails naming the missing executable')]
    public function testCoverageRefusesWhatPhpunitRefuses(): void
    {
        $refused = $this->command($this->project(['ini' => ['memory_limit' => '-1']]), 'coverage');

        Assert::assertSame(2, $refused->status);

        $project = $this->project(phpunitInstalled: false);

        $missing = $this->command($project, 'coverage');

        Assert::assertSame(1, $missing->status);

        Assert::assertSame(
            $project->root . "/vendor/bin/phpunit is missing: run composer install.\n",
            $missing->messages,
        );
    }

    #[TestDox('coverage checks nothing when the tests fail')]
    public function testCoverageReportsFailingTests(): void
    {
        $ran = $this->command($this->project(['testsuite' => 'integration'] + self::SETTINGS), 'coverage');

        Assert::assertSame(1, $ran->status, $ran->phpunit);

        Assert::assertStringContainsString('FAILURES!', $ran->phpunit);

        Assert::assertSame('', $ran->messages);
    }

    #[TestDox('coverage fails naming the missing report when PHPUnit passes without writing it')]
    public function testCoverageRequiresTheReport(): void
    {
        $project = $this->project();

        $ran = $this->command($project, 'coverage', runsPhpunit: false);

        Assert::assertSame(1, $ran->status);

        Assert::assertSame(
            $project->root . "/var/coverage/clover.xml is missing: PHPUnit wrote no Clover report.\n",
            $ran->messages,
        );
    }

    #[TestDox('coverage runs the configured suite with HTML and Clover reports under var/coverage')]
    public function testCoverageWritesTheReport(): void
    {
        $project = $this->project();

        $ran = $this->command($project, 'coverage');

        Assert::assertSame(0, $ran->status, $ran->phpunit . $ran->messages);

        Assert::assertStringContainsString('OK (1 test, 1 assertion)', $ran->phpunit);

        Assert::assertSame("The tests cover every line of the coverage source.\n", $ran->messages);

        Assert::assertFileExists($project->root . '/var/coverage/index.html');

        Assert::assertFileExists($project->root . '/var/coverage/clover.xml');
    }

    #[TestDox('--fail-on-skipped fails a run that skips a test')]
    public function testFailsOnSkippedTests(): void
    {
        $project = $this->project();

        $skipping = $this->command($project, 'phpunit', ['--testsuite' => 'skipped']);

        Assert::assertSame(0, $skipping->status, $skipping->phpunit . $skipping->messages);

        $failing = $this->command($project, 'phpunit', ['--testsuite' => 'skipped', '--fail-on-skipped' => true]);

        Assert::assertSame(1, $failing->status, $failing->phpunit);
    }

    #[TestDox('leaves a shared exclusion out of the run, but not the siblings sharing its prefix')]
    public function testLeavesTheSharedExclusionsOut(): void
    {
        $project = $this->project();

        $project->composer([
            'extra' => [
                'bluenostrum' => [
                    'phpunit' => self::SETTINGS,
                    'exclude' => [['paths' => ['tests/Unit/Fixture'], 'reason' => 'Fixtures, not tests.']],
                ],
            ],
        ]);

        $project->write('tests/Unit/Fixture/BrokenTest.php', $this->test('Unit\\Fixture', 'Broken', 'self::fail();'));

        $project->write('tests/Unit/FixtureTest.php', $this->test('Unit', 'Fixture', 'self::assertTrue(true);'));

        $project->write(
            'tests/Unit/Fixtures/OtherTest.php',
            $this->test('Unit\\Fixtures', 'Other', 'self::assertTrue(true);'),
        );

        $ran = $this->command($project, 'phpunit');

        Assert::assertSame(0, $ran->status, $ran->phpunit . $ran->messages);

        Assert::assertStringContainsString('OK (3 tests, 3 assertions)', $ran->phpunit);
    }

    #[TestDox('--configuration and --testsuite must name what the settings declare')]
    public function testRefusesUndeclaredNames(): void
    {
        $project = $this->project();

        $suite = $this->command($project, 'phpunit', ['--testsuite' => 'missing']);

        Assert::assertSame(2, $suite->status);

        Assert::assertSame(
            "--testsuite names \"missing\", which is no test suite: the suites are unit, integration, skipped.\n",
            $suite->messages,
        );

        $configuration = $this->command($project, 'phpunit', ['--configuration' => 'smoke']);

        Assert::assertSame(2, $configuration->status);

        Assert::assertSame(
            "--configuration names \"smoke\", which is no configuration: the configurations are e2e.\n",
            $configuration->messages,
        );

        $inNamed = $this->command($project, 'phpunit', ['--configuration' => 'e2e', '--testsuite' => 'unit']);

        Assert::assertSame(2, $inNamed->status);

        Assert::assertSame(
            "--testsuite names \"unit\", which is no test suite: the suites are e2e.\n",
            $inNamed->messages,
        );

        $bare = $this->project(['testsuites' => self::SETTINGS['testsuites']]);

        $none = $this->command($bare, 'phpunit', ['--configuration' => 'e2e']);

        Assert::assertSame(2, $none->status);

        Assert::assertSame(
            "--configuration names \"e2e\", but extra.bluenostrum.phpunit.configurations declares none.\n",
            $none->messages,
        );
    }

    #[TestDox('fails without running PHPUnit, writing nothing, when the settings would weaken the configuration')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project(['ini' => ['memory_limit' => '-1']]);

        $ran = $this->command($project, 'phpunit');

        Assert::assertSame(2, $ran->status);

        Assert::assertSame(
            $project->root . "/composer.json weakens the PHPUnit configuration:\n"
            . '- extra.bluenostrum.phpunit.ini holds memory_limit, which no project sets: the shared configuration'
            . " sets it to 512M.\n",
            $ran->messages,
        );

        Assert::assertFileDoesNotExist($project->root . '/var/phpunit.xml');
    }

    #[TestDox('fails naming the missing executable when PHPUnit is not installed, after writing the files')]
    public function testRequiresPhpunitInstalled(): void
    {
        $project = $this->project(phpunitInstalled: false);

        $ran = $this->command($project, 'phpunit');

        Assert::assertSame(1, $ran->status);

        Assert::assertStringContainsString(
            'vendor/bin/phpunit is missing: run composer install.',
            $ran->messages,
        );

        Assert::assertFileExists($project->root . '/var/phpunit.xml');
    }

    #[TestDox('runs a named configuration, where the default suite does not apply')]
    public function testRunsANamedConfiguration(): void
    {
        $ran = $this->command($this->project(), 'phpunit', ['--configuration' => 'e2e']);

        Assert::assertSame(0, $ran->status, $ran->phpunit . $ran->messages);

        Assert::assertStringContainsString('phpunit-e2e.xml', $ran->phpunit);

        Assert::assertStringContainsString('OK (1 test, 1 assertion)', $ran->phpunit);
    }

    #[TestDox('runs every suite when the settings name none')]
    public function testRunsEverySuiteByDefault(): void
    {
        $project = $this->project(['testsuites' => ['unit' => ['directories' => ['tests/Unit', 'tests/Skipped']]]]);

        $ran = $this->command($project, 'phpunit');

        Assert::assertSame(0, $ran->status, $ran->phpunit . $ran->messages);

        Assert::assertStringContainsString('Tests: 2', $ran->phpunit);
    }

    #[TestDox('runs the suite the settings name, or the one --testsuite picks')]
    public function testRunsTheConfiguredSuite(): void
    {
        $project = $this->project();

        $unit = $this->command($project, 'phpunit');

        Assert::assertSame(0, $unit->status, $unit->phpunit . $unit->messages);

        Assert::assertStringContainsString('OK (1 test, 1 assertion)', $unit->phpunit);

        Assert::assertFileExists($project->root . '/var/phpunit.xml');

        Assert::assertFileExists($project->root . '/var/phpunit-e2e.xml');

        $integration = $this->command($project, 'phpunit', ['--testsuite' => 'integration']);

        Assert::assertSame(1, $integration->status, $integration->phpunit);

        Assert::assertStringContainsString('FAILURES!', $integration->phpunit);
    }

    #[TestDox('--write-configuration writes the files and runs nothing')]
    public function testWritesTheConfigurationsOnly(): void
    {
        $project = $this->project();

        $ran = $this->command($project, 'phpunit', ['--write-configuration' => true]);

        Assert::assertSame(0, $ran->status, $ran->messages);

        Assert::assertSame('', $ran->phpunit);

        Assert::assertFileExists($project->root . '/var/phpunit.xml');

        Assert::assertFileExists($project->root . '/var/phpunit-e2e.xml');
    }
}
