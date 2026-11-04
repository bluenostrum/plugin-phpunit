<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests\Composer;

use Bluenostrum\PhpUnit\Composer\CoverageCommand;
use Bluenostrum\PhpUnit\Composer\Phpunit;
use Bluenostrum\PhpUnit\Composer\PhpunitCommand;
use Bluenostrum\PhpUnit\Tests\TemporaryProject;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

use function dirname;
use function sprintf;
use function symlink;

use const PHP_BINARY;

/**
 * Each test lays a project out the way a consumer installs the package, borrowing this
 * repository's vendor/bin and autoloader, and runs the commands from its root through
 * tests/Composer/run.php, as "composer phpunit" and "composer coverage" run them, PHPUnit with them.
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

    /** @param list<string> $arguments */
    private function command(TemporaryProject $project, string $command, array $arguments = []): Process
    {
        $process = new Process(
            [PHP_BINARY, __DIR__ . '/run.php', $command, '--no-ansi', ...$arguments],
            $project->root,
            ['COMPOSER' => false, 'COMPOSER_ROOT_VERSION' => '1.0.0', 'XDEBUG_MODE' => 'off'],
            timeout: null,
        );

        $process->run();

        return $process;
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

    #[TestDox('coverage refuses weakened settings, and fails naming the missing executable')]
    public function testCoverageRefusesWhatPhpunitRefuses(): void
    {
        $refused = $this->command($this->project(['ini' => ['memory_limit' => '-1']]), 'coverage');

        Assert::assertSame(2, $refused->getExitCode());

        $missing = $this->command($this->project(phpunitInstalled: false), 'coverage');

        Assert::assertSame(1, $missing->getExitCode());

        Assert::assertStringContainsString(
            'vendor/bin/phpunit is missing: run composer install.',
            $missing->getErrorOutput(),
        );
    }

    #[TestDox('coverage runs the configured suite with an HTML report under var/coverage')]
    public function testCoverageWritesTheReport(): void
    {
        $project = $this->project();

        $process = $this->command($project, 'coverage');

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString('OK (1 test, 1 assertion)', $process->getOutput());

        Assert::assertFileExists($project->root . '/var/coverage/index.html');
    }

    #[TestDox('--fail-on-skipped fails a run that skips a test')]
    public function testFailsOnSkippedTests(): void
    {
        $project = $this->project();

        $skipping = $this->command($project, 'phpunit', ['--testsuite=skipped']);

        Assert::assertSame(0, $skipping->getExitCode(), $skipping->getOutput() . $skipping->getErrorOutput());

        $failing = $this->command($project, 'phpunit', ['--testsuite=skipped', '--fail-on-skipped']);

        Assert::assertSame(1, $failing->getExitCode(), $failing->getOutput());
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

        $process = $this->command($project, 'phpunit');

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString('OK (3 tests, 3 assertions)', $process->getOutput());
    }

    #[TestDox('--configuration and --testsuite must name what the settings declare')]
    public function testRefusesUndeclaredNames(): void
    {
        $project = $this->project();

        $suite = $this->command($project, 'phpunit', ['--testsuite=missing']);

        Assert::assertSame(2, $suite->getExitCode());

        Assert::assertSame(
            "--testsuite names \"missing\", which is no test suite: the suites are unit, integration, skipped.\n",
            $suite->getErrorOutput(),
        );

        $configuration = $this->command($project, 'phpunit', ['--configuration=smoke']);

        Assert::assertSame(2, $configuration->getExitCode());

        Assert::assertSame(
            "--configuration names \"smoke\", which is no configuration: the configurations are e2e.\n",
            $configuration->getErrorOutput(),
        );

        $inNamed = $this->command($project, 'phpunit', ['--configuration=e2e', '--testsuite=unit']);

        Assert::assertSame(2, $inNamed->getExitCode());

        Assert::assertSame(
            "--testsuite names \"unit\", which is no test suite: the suites are e2e.\n",
            $inNamed->getErrorOutput(),
        );

        $bare = $this->project(['testsuites' => self::SETTINGS['testsuites']]);

        $none = $this->command($bare, 'phpunit', ['--configuration=e2e']);

        Assert::assertSame(2, $none->getExitCode());

        Assert::assertSame(
            "--configuration names \"e2e\", but extra.bluenostrum.phpunit.configurations declares none.\n",
            $none->getErrorOutput(),
        );
    }

    #[TestDox('fails without running PHPUnit, writing nothing, when the settings would weaken the configuration')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project(['ini' => ['memory_limit' => '-1']]);

        $process = $this->command($project, 'phpunit');

        Assert::assertSame(2, $process->getExitCode());

        Assert::assertSame(
            $project->root . "/composer.json weakens the PHPUnit configuration:\n"
            . '- extra.bluenostrum.phpunit.ini holds memory_limit, which no project sets: the shared configuration'
            . " sets it to 512M.\n",
            $process->getErrorOutput(),
        );

        Assert::assertFileDoesNotExist($project->root . '/var/phpunit.xml');
    }

    #[TestDox('fails naming the missing executable when PHPUnit is not installed, after writing the files')]
    public function testRequiresPhpunitInstalled(): void
    {
        $project = $this->project(phpunitInstalled: false);

        $process = $this->command($project, 'phpunit');

        Assert::assertSame(1, $process->getExitCode());

        Assert::assertStringContainsString(
            'vendor/bin/phpunit is missing: run composer install.',
            $process->getErrorOutput(),
        );

        Assert::assertFileExists($project->root . '/var/phpunit.xml');
    }

    #[TestDox('runs a named configuration, where the default suite does not apply')]
    public function testRunsANamedConfiguration(): void
    {
        $process = $this->command($this->project(), 'phpunit', ['--configuration=e2e']);

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString('phpunit-e2e.xml', $process->getOutput());

        Assert::assertStringContainsString('OK (1 test, 1 assertion)', $process->getOutput());
    }

    #[TestDox('runs every suite when the settings name none')]
    public function testRunsEverySuiteByDefault(): void
    {
        $project = $this->project(['testsuites' => ['unit' => ['directories' => ['tests/Unit', 'tests/Skipped']]]]);

        $process = $this->command($project, 'phpunit');

        Assert::assertSame(0, $process->getExitCode(), $process->getOutput() . $process->getErrorOutput());

        Assert::assertStringContainsString('Tests: 2', $process->getOutput());
    }

    #[TestDox('runs the suite the settings name, or the one --testsuite picks')]
    public function testRunsTheConfiguredSuite(): void
    {
        $project = $this->project();

        $unit = $this->command($project, 'phpunit');

        Assert::assertSame(0, $unit->getExitCode(), $unit->getOutput() . $unit->getErrorOutput());

        Assert::assertStringContainsString('OK (1 test, 1 assertion)', $unit->getOutput());

        Assert::assertFileExists($project->root . '/var/phpunit.xml');

        Assert::assertFileExists($project->root . '/var/phpunit-e2e.xml');

        $integration = $this->command($project, 'phpunit', ['--testsuite=integration']);

        Assert::assertSame(1, $integration->getExitCode(), $integration->getOutput());

        Assert::assertStringContainsString('FAILURES!', $integration->getOutput());
    }

    #[TestDox('--write-configuration writes the files and runs nothing')]
    public function testWritesTheConfigurationsOnly(): void
    {
        $project = $this->project();

        $process = $this->command($project, 'phpunit', ['--write-configuration']);

        Assert::assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        Assert::assertSame('', $process->getOutput());

        Assert::assertFileExists($project->root . '/var/phpunit.xml');

        Assert::assertFileExists($project->root . '/var/phpunit-e2e.xml');
    }
}
