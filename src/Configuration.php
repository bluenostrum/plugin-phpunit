<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Composer\Project;
use DOMDocument;
use DOMElement;
use RuntimeException;

use function dirname;
use function file_put_contents;
use function is_bool;
use function is_dir;
use function is_file;
use function mkdir;
use function sprintf;

/**
 * The PHPUnit configurations a project runs its tests with, written from its composer.json under
 * var/ on every run, so the root stays clean: var/phpunit.xml, the main one, and
 * var/phpunit-<name>.xml for each named configuration. Each holds the shared settings (strict
 * about output and global state, failing on every deprecation, notice, warning and risky test,
 * random order, coverage metadata required, 512M of memory, the cache under var/) and what the
 * settings add: the bootstrap, the suites, PHP settings and the coverage source. PHPUnit resolves
 * a configuration's paths against its own directory, so every project path is written one level
 * up.
 *
 * @internal Not part of the package's API; the phpunit and coverage commands are.
 */
final readonly class Configuration
{
    public const string FILE = 'var/phpunit.xml';

    private const string XSI = 'http://www.w3.org/2001/XMLSchema-instance';

    private const string SCHEMA = 'vendor/phpunit/phpunit/phpunit.xsd';

    /** From var/, where the files sit, to the root the settings' paths are relative to. */
    private const string UP = '../';

    private const string HEADER = ' Written by composer phpunit from extra.bluenostrum.phpunit in composer.json;'
        . ' do not edit. Paths are relative to this file, one level below the root. ';

    /** The shared settings that every configuration sets as they are, after the bootstrap and cache. */
    private const array STRICT = [
        'recordTestRunHistory' => 'false',
        'colors' => 'true',
    ];

    private const array FAILING = [
        'displayDetailsOnTestsThatTriggerDeprecations' => 'true',
        'displayDetailsOnTestsThatTriggerErrors' => 'true',
        'displayDetailsOnTestsThatTriggerNotices' => 'true',
        'displayDetailsOnTestsThatTriggerWarnings' => 'true',
        'processIsolation' => 'false',
    ];

    private const array STOPPING = [
        'stopOnFailure' => 'false',
        'failOnDeprecation' => 'true',
        'failOnNotice' => 'true',
        'failOnPhpunitNotice' => 'true',
        'failOnPhpunitWarning' => 'true',
        'failOnPhpunitDeprecation' => 'true',
        'failOnRisky' => 'true',
        'failOnWarning' => 'true',
    ];

    /** @param array<string, string> $attributes */
    private static function element(
        DOMDocument $document,
        string $name,
        array $attributes = [],
        string|null $text = null,
    ): DOMElement {
        $element = $document->createElement($name);

        if ($element === false) {
            throw new RuntimeException(sprintf('Could not create the <%s> element.', $name));
        }

        foreach ($attributes as $attribute => $value) {
            $element->setAttribute($attribute, $value);
        }

        if ($text !== null) {
            $element->appendChild($document->createTextNode($text));
        }

        return $element;
    }

    /** The path of the named configuration's file, relative to the root. */
    public static function file(string $name): string
    {
        return sprintf('var/phpunit-%s.xml', $name);
    }

    /**
     * One configuration as XML; $cache is the cache directory's name under var/.
     */
    public static function for(Project $project, Run $run, string $cache): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');

        $document->formatOutput = true;

        $document->appendChild($document->createComment(self::HEADER));

        $phpunit = self::root($document, $run, $cache);

        $document->appendChild($phpunit);

        $phpunit->appendChild(self::php($document, $run));

        $phpunit->appendChild(self::suites($document, $run));

        $source = self::source($document, $project, $run);

        if ($source instanceof DOMElement) {
            $phpunit->appendChild($source);
        }

        if ($run->excludeGroups !== []) {
            $exclude = self::element($document, 'exclude');

            foreach ($run->excludeGroups as $group) {
                $exclude->appendChild(self::element($document, 'group', [], $group));
            }

            $groups = self::element($document, 'groups');

            $groups->appendChild($exclude);

            $phpunit->appendChild($groups);
        }

        return (string) $document->saveXML();
    }

    /** <php>: the shared memory limit, then the settings' ini settings, constants and variables. */
    private static function php(DOMDocument $document, Run $run): DOMElement
    {
        $php = self::element($document, 'php');

        $php->appendChild(self::element($document, 'ini', ['name' => 'memory_limit', 'value' => '512M']));

        foreach ($run->ini as $name => $value) {
            $php->appendChild(self::element($document, 'ini', ['name' => $name, 'value' => $value]));
        }

        foreach ($run->const as $name => $value) {
            $text = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;

            $php->appendChild(self::element($document, 'const', ['name' => $name, 'value' => $text]));
        }

        foreach ($run->env as $name => $value) {
            $php->appendChild(self::element($document, 'env', ['name' => $name, 'value' => $value]));
        }

        return $php;
    }

    /** <phpunit> with the shared settings, the bootstrap and the cache, in the order PHPUnit lists them. */
    private static function root(DOMDocument $document, Run $run, string $cache): DOMElement
    {
        $phpunit = self::element($document, 'phpunit');

        $phpunit->setAttributeNS(self::XSI, 'xsi:noNamespaceSchemaLocation', self::UP . self::SCHEMA);

        $attributes = [
            'backupGlobals' => 'false',
            'beStrictAboutChangesToGlobalState' => 'true',
            'beStrictAboutOutputDuringTests' => 'true',
            'bootstrap' => self::UP . $run->bootstrap,
            'cacheDirectory' => $cache,
            ...self::STRICT,
            'executionOrder' => $run->ordered ? 'default' : 'random',
            ...self::FAILING,
            'requireCoverageMetadata' => $run->coverageMetadata ? 'true' : 'false',
            ...self::STOPPING,
        ];

        foreach ($attributes as $attribute => $value) {
            $phpunit->setAttribute($attribute, $value);
        }

        return $phpunit;
    }

    /** <source>: src/ where it exists and the settings' paths; null when there is nothing to measure. */
    private static function source(DOMDocument $document, Project $project, Run $run): DOMElement|null
    {
        $paths = is_dir($project->root . '/src') ? ['src', ...$run->source] : $run->source;

        if ($paths === []) {
            return null;
        }

        $include = self::element($document, 'include');

        foreach ($paths as $path) {
            $name = is_file($project->root . '/' . $path) ? 'file' : 'directory';

            $include->appendChild(self::element($document, $name, [], self::UP . $path));
        }

        $source = self::element($document, 'source');

        $source->appendChild($include);

        return $source;
    }

    /** <testsuites>: each suite's directories, with their suffix, and the paths it leaves out. */
    private static function suites(DOMDocument $document, Run $run): DOMElement
    {
        $testsuites = self::element($document, 'testsuites');

        foreach ($run->suites as $name => $suite) {
            $testsuite = self::element($document, 'testsuite', ['name' => $name]);

            foreach ($suite->directories as $directory) {
                $attributes = $suite->suffix === null ? [] : ['suffix' => $suite->suffix];

                $testsuite->appendChild(self::element($document, 'directory', $attributes, self::UP . $directory));
            }

            foreach ($suite->exclude as $path) {
                $testsuite->appendChild(self::element($document, 'exclude', [], self::UP . $path));
            }

            $testsuites->appendChild($testsuite);
        }

        return $testsuites;
    }

    /**
     * Writes the main configuration and every named one under the project's var/ directory,
     * creating it when it is missing, and returns the settings they were written from.
     *
     * @throws InvalidSettings
     */
    public static function write(Project $project): Settings
    {
        $settings = Settings::of($project);

        $files = [self::FILE => self::for($project, $settings->main, 'phpunit')];

        foreach ($settings->configurations as $name => $run) {
            $files[self::file($name)] = self::for($project, $run, 'phpunit-' . $name);
        }

        $directory = dirname($project->root . '/' . self::FILE);

        if (! is_dir($directory)) {
            mkdir($directory, recursive: true);
        }

        foreach ($files as $file => $xml) {
            if (file_put_contents($project->root . '/' . $file, $xml) === false) {
                throw new RuntimeException(sprintf('Could not write %s.', $project->root . '/' . $file));
            }
        }

        return $settings;
    }
}
