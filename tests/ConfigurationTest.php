<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit\Tests;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Composer\Project;
use Bluenostrum\PhpUnit\Configuration;
use Bluenostrum\PhpUnit\Run;
use Bluenostrum\PhpUnit\Suite;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_keys;
use function file_get_contents;
use function mkdir;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_WARNING;

#[CoversClass(Configuration::class)]
final class ConfigurationTest extends TestCase
{
    private const string DECLARATION = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
        . '<!-- Written by composer phpunit from extra.bluenostrum.phpunit in composer.json; do not edit. Paths are'
        . " relative to this file, one level below the root. -->\n";

    private const string SCHEMA = '<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
        . ' xsi:noNamespaceSchemaLocation="../vendor/phpunit/phpunit/phpunit.xsd" backupGlobals="false"'
        . ' beStrictAboutChangesToGlobalState="true" beStrictAboutOutputDuringTests="true"';

    private const string DETAILS = ' recordTestRunHistory="false" colors="true" executionOrder="%s"'
        . ' displayDetailsOnTestsThatTriggerDeprecations="true" displayDetailsOnTestsThatTriggerErrors="true"'
        . ' displayDetailsOnTestsThatTriggerNotices="true" displayDetailsOnTestsThatTriggerWarnings="true"'
        . ' processIsolation="false" requireCoverageMetadata="%s" stopOnFailure="false" failOnDeprecation="true"'
        . ' failOnNotice="true" failOnPhpunitNotice="true" failOnPhpunitWarning="true"'
        . ' failOnPhpunitDeprecation="true" failOnRisky="true" failOnWarning="true">' . "\n";

    /** The root element up to its content, with the bootstrap, cache, order and coverage metadata. */
    private function head(string $bootstrap, string $cache, string $order = 'random', string $metadata = 'true'): string
    {
        return self::DECLARATION . self::SCHEMA
            . sprintf(' bootstrap="../%s" cacheDirectory="%s"', $bootstrap, $cache)
            . sprintf(self::DETAILS, $order, $metadata);
    }

    /** A project with src/, tests/, the files named, and the settings in its composer.json. */
    private function project(mixed $settings, string ...$files): TemporaryProject
    {
        $project = new TemporaryProject();

        $project->settings($settings);

        foreach (['src/A.php', 'tests/ATest.php', ...$files] as $file) {
            $project->write($file);
        }

        return $project;
    }

    #[TestDox('Every setting lands in its element, every path one level up, a named run with its relaxations')]
    public function testEncodesEverySetting(): void
    {
        $project = $this->project(null, 'tests/Unit/Fixture/B.php', 'tests/bootstrap.php', 'bin/console', 'lib.php');

        $run = new Run(
            'tests/bootstrap.php',
            [
                'unit' => new Suite(['tests/Unit'], 'Test.php', ['tests/Unit/Fixture']),
                'tools' => new Suite(['tests', 'bin'], null, []),
            ],
            ['zend.assertions' => '1'],
            ['A' => 'x', 'B' => 2, 'C' => 1.5, 'D' => true, 'E' => false],
            ['APP_ENV' => 'test'],
            ['bin', 'lib.php'],
            true,
            false,
            ['known-bug', 'slow'],
        );

        Assert::assertSame(
            $this->head('tests/bootstrap.php', 'phpunit-e2e', 'default', 'false')
            . "  <php>\n    <ini name=\"memory_limit\" value=\"512M\"/>\n"
            . "    <ini name=\"zend.assertions\" value=\"1\"/>\n"
            . "    <const name=\"A\" value=\"x\"/>\n    <const name=\"B\" value=\"2\"/>\n"
            . "    <const name=\"C\" value=\"1.5\"/>\n    <const name=\"D\" value=\"true\"/>\n"
            . "    <const name=\"E\" value=\"false\"/>\n    <env name=\"APP_ENV\" value=\"test\"/>\n  </php>\n"
            . "  <testsuites>\n    <testsuite name=\"unit\">\n"
            . "      <directory suffix=\"Test.php\">../tests/Unit</directory>\n"
            . "      <exclude>../tests/Unit/Fixture</exclude>\n    </testsuite>\n"
            . "    <testsuite name=\"tools\">\n      <directory>../tests</directory>\n"
            . "      <directory>../bin</directory>\n    </testsuite>\n  </testsuites>\n"
            . "  <source>\n    <include>\n      <directory>../src</directory>\n      <directory>../bin</directory>\n"
            . "      <file>../lib.php</file>\n    </include>\n  </source>\n"
            . "  <groups>\n    <exclude>\n      <group>known-bug</group>\n      <group>slow</group>\n"
            . "    </exclude>\n  </groups>\n</phpunit>\n",
            Configuration::for(Project::at($project->root), $run, 'phpunit-e2e'),
        );
    }

    #[TestDox('A project without src/ and without a source to measure gets no <source>')]
    public function testLeavesTheSourceOutWithoutOne(): void
    {
        $project = new TemporaryProject();

        $project->settings(null);

        $project->write('tests/ATest.php');

        $run = new Run('vendor/autoload.php', ['default' => new Suite(['tests'], null, [])], [], [], [], []);

        Assert::assertSame(
            $this->head('vendor/autoload.php', 'phpunit')
            . "  <php>\n    <ini name=\"memory_limit\" value=\"512M\"/>\n  </php>\n"
            . "  <testsuites>\n    <testsuite name=\"default\">\n      <directory>../tests</directory>\n"
            . "    </testsuite>\n  </testsuites>\n</phpunit>\n",
            Configuration::for(Project::at($project->root), $run, 'phpunit'),
        );
    }

    #[TestDox('write() fails naming the file it cannot write')]
    public function testRefusesAnUnwritableFile(): void
    {
        $project = $this->project(null);

        mkdir($project->root . '/var/phpunit.xml', recursive: true);

        set_error_handler(static fn (): bool => true, E_WARNING);

        try {
            Configuration::write(Project::at($project->root));

            Assert::fail('No exception was thrown.');
        } catch (RuntimeException $runtimeException) {
            Assert::assertSame(
                sprintf('Could not write %s/var/phpunit.xml.', $project->root),
                $runtimeException->getMessage(),
            );
        } finally {
            restore_error_handler();
        }
    }

    #[TestDox('Weakened settings are refused before anything is written')]
    public function testRefusesWeakenedSettings(): void
    {
        $project = $this->project(['ini' => ['memory_limit' => '-1']]);

        $this->expectException(InvalidSettings::class);

        try {
            Configuration::write(Project::at($project->root));
        } finally {
            Assert::assertFileDoesNotExist($project->root . '/var/phpunit.xml');
        }
    }

    #[TestDox('write() writes into an existing var/, keeping what is there')]
    public function testWritesIntoAnExistingVar(): void
    {
        $project = $this->project(null, 'var/kept.txt');

        Configuration::write(Project::at($project->root));

        Assert::assertFileExists($project->root . '/var/kept.txt');

        Assert::assertFileExists($project->root . '/var/phpunit.xml');
    }

    #[TestDox('write() leaves the shared exclusions out of the suites that hold them, not out of the source')]
    public function testWritesTheSharedExclusions(): void
    {
        $project = $this->project(null, 'tests/Fixture/B.php', 'src/Generated.php');

        $project->settings(null, [['paths' => ['tests/Fixture', 'src/Generated.php'], 'reason' => 'Fixtures.']]);

        Configuration::write(Project::at($project->root));

        Assert::assertSame(
            $this->head('vendor/autoload.php', 'phpunit')
            . "  <php>\n    <ini name=\"memory_limit\" value=\"512M\"/>\n  </php>\n"
            . "  <testsuites>\n    <testsuite name=\"default\">\n      <directory>../tests</directory>\n"
            . "      <exclude>../tests/Fixture</exclude>\n    </testsuite>\n  </testsuites>\n"
            . "  <source>\n    <include>\n      <directory>../src</directory>\n    </include>\n  </source>\n"
            . "</phpunit>\n",
            file_get_contents($project->root . '/var/phpunit.xml'),
        );
    }

    #[TestDox('write() puts the main configuration and every named one under var/, and returns the settings')]
    public function testWritesUnderVar(): void
    {
        $project = $this->project([
            'testsuite' => 'default',
            'testsuites' => ['default' => ['directories' => ['tests']]],
            'configurations' => [
                'e2e' => ['testsuites' => ['e2e' => ['directories' => ['tests']]]],
                'smoke' => ['testsuites' => ['smoke' => ['directories' => ['tests']]]],
            ],
        ]);

        $settings = Configuration::write(Project::at($project->root));

        Assert::assertSame('default', $settings->testsuite);

        Assert::assertSame('var/phpunit-e2e.xml', Configuration::file('e2e'));

        Assert::assertSame(
            Configuration::for(Project::at($project->root), $settings->main, 'phpunit'),
            file_get_contents($project->root . '/var/phpunit.xml'),
        );

        Assert::assertSame(['e2e', 'smoke'], array_keys($settings->configurations));

        foreach ($settings->configurations as $name => $run) {
            Assert::assertSame(
                Configuration::for(Project::at($project->root), $run, 'phpunit-' . $name),
                file_get_contents($project->root . '/' . Configuration::file($name)),
            );
        }
    }
}
