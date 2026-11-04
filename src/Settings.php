<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

use Bluenostrum\Composer\InvalidSettings;
use Bluenostrum\Composer\Problems;
use Bluenostrum\Composer\Project;

use function array_any;
use function array_is_list;
use function array_key_exists;
use function array_keys;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function preg_match;
use function sprintf;
use function str_starts_with;

/**
 * The project's settings under extra.bluenostrum.phpunit, refused with every problem at once when
 * one would weaken the shared configuration: the test suites, the one the commands run by default,
 * the bootstrap, PHP ini settings, constants and environment variables, the coverage source
 * besides src, and named configurations for suites outside the verify pipeline, which alone may
 * keep a fixed order, skip coverage metadata or exclude groups, each with a reason. Nothing a
 * setting can say switches a shared strictness setting off in the main configuration. The paths
 * every tool leaves out, under extra.bluenostrum.exclude, join the exclusions of each suite whose
 * directories hold them.
 *
 * @internal Not part of the package's API; the phpunit and coverage commands are.
 */
final readonly class Settings
{
    public const string KEY = 'phpunit';

    /** The bootstrap a configuration runs when the settings name none. */
    public const string BOOTSTRAP = 'vendor/autoload.php';

    private const string AT = 'extra.bluenostrum.' . self::KEY;

    /** Where every tool reads the paths it leaves out from. */
    private const string EXCLUDE = 'extra.bluenostrum.exclude';

    /** How the refusal of the settings reads after the file. */
    private const string FAULT = 'weakens the PHPUnit configuration';

    private const array KEYS = [
        'testsuite',
        'testsuites',
        'bootstrap',
        'ini',
        'const',
        'env',
        'source',
        'configurations',
    ];

    private const array CONFIGURATION_KEYS = [
        'bootstrap',
        'testsuites',
        'ini',
        'const',
        'env',
        'ordered',
        'coverageMetadata',
        'excludeGroups',
    ];

    /** The ini settings the shared configuration owns, with why a project may not set them. */
    private const array SHARED_INI = [
        'memory_limit' => 'the shared configuration sets it to 512M',
        'error_reporting' => 'it would hide the notices and warnings the shared configuration fails on',
        'display_errors' => 'it would hide the notices and warnings the shared configuration fails on',
    ];

    private const string SUITE = '/^[A-Za-z][A-Za-z0-9_-]*$/D';

    private const string CONFIGURATION = '/^[a-z][a-z0-9-]*$/D';

    /** An ini setting name, such as zend.assertions. */
    private const string INI = '/^[A-Za-z_][A-Za-z0-9_.]*$/D';

    private Problems $problems;

    private Reader $reader;

    /** The problems of extra.bluenostrum.exclude, which follow those of the settings. */
    private Problems $exclusionProblems;

    /** Reads extra.bluenostrum.exclude into its own problems. */
    private Reader $shared;

    /** @param array<string, Run> $configurations */
    public function __construct(
        public string|null $testsuite,
        public Run $main,
        public array $configurations,
        private Project $project,
    ) {
        $this->problems = new Problems();

        $this->reader = new Reader($project->root, $this->problems);

        $this->exclusionProblems = new Problems();

        $this->shared = new Reader($project->root, $this->exclusionProblems);
    }

    /** The bootstrap a configuration runs: the settings' file, or vendor/autoload.php. */
    private function bootstrap(string $at, mixed $value): string
    {
        if ($value === null) {
            return self::BOOTSTRAP;
        }

        $text = $this->reader->text($at . '.bootstrap', $value, 'the path of the bootstrap file');

        $path = $text === null ? null : $this->reader->path($at . '.bootstrap', $text);

        if ($path !== null && ! is_file($this->project->root . '/' . $path)) {
            $this->problems->add(sprintf('%s.bootstrap holds "%s", which is no file.', $at, $path));
        }

        return $path ?? self::BOOTSTRAP;
    }

    /**
     * A named configuration: its suites and PHP settings, and the relaxations it justifies.
     *
     * @param list<string> $source
     * @param list<string> $excluded
     */
    private function configuration(string $at, mixed $value, array $source, array $excluded): Run|null
    {
        $entry = $this->reader->object($at, $value, self::CONFIGURATION_KEYS);

        if ($entry === null) {
            return null;
        }

        return new Run(
            $this->bootstrap($at, $entry['bootstrap'] ?? null),
            $this->suites($at . '.testsuites', $entry['testsuites'] ?? null, false, $excluded),
            $this->ini($at . '.ini', $entry['ini'] ?? null),
            $this->reader->scalars($at . '.const', $entry['const'] ?? null),
            $this->reader->names($at . '.env', $entry['env'] ?? null, 'environment variable'),
            $source,
            $this->ordered($at . '.ordered', $entry['ordered'] ?? null),
            $this->coverageMetadata($at . '.coverageMetadata', $entry['coverageMetadata'] ?? null),
            $this->excludeGroups($at . '.excludeGroups', $entry['excludeGroups'] ?? null),
        );
    }

    /**
     * The named configurations, each written to var/phpunit-<name>.xml.
     *
     * @param list<string> $source
     * @param list<string> $excluded
     *
     * @return array<string, Run>
     */
    private function configurations(mixed $value, array $source, array $excluded): array
    {
        $configurations = [];

        $at = self::AT . '.configurations';

        $entries = $this->reader->map($at, $value, 'named configurations');

        foreach (array_keys($entries) as $key) {
            $name = (string) $key;

            if (preg_match(self::CONFIGURATION, $name) !== 1) {
                $this->problems->add(sprintf(
                    '%s holds "%s", which is no configuration name: use lower-case letters, digits and dashes.',
                    $at,
                    $name,
                ));

                continue;
            }

            $configuration = $this->configuration($at . '.' . $name, $entries[$key], $source, $excluded);

            if (! $configuration instanceof Run) {
                continue;
            }

            $configurations[$name] = $configuration;
        }

        return $configurations;
    }

    /** Whether a named configuration requires coverage metadata: false only when it says why not. */
    private function coverageMetadata(string $at, mixed $value): bool
    {
        $entry = $this->reader->object($at, $value, ['required', 'reason'], false);

        if ($entry === null) {
            return true;
        }

        if (($entry['required'] ?? null) !== false) {
            $this->problems->add(sprintf(
                '%s.required must be false: a configuration requires coverage metadata unless it says it does not.',
                $at,
            ));
        }

        $this->problems->reason($at, $entry['reason'] ?? null, 'its tests declare no covered code', 'relaxation');

        return false;
    }

    /**
     * A suite's own exclusions, then each path every tool leaves out that lies in one of the
     * suite's directories and is not among them already.
     *
     * @param list<string> $directories
     * @param list<string> $exclude
     * @param list<string> $excluded
     *
     * @return list<string>
     */
    private function exclude(array $directories, array $exclude, array $excluded): array
    {
        foreach ($excluded as $path) {
            if (! $this->inside($path, $directories) || in_array($path, $exclude, true)) {
                continue;
            }

            $exclude[] = $path;
        }

        return $exclude;
    }

    /**
     * The groups a named configuration leaves out, each list with its reason.
     *
     * @return list<string>
     */
    private function excludeGroups(string $at, mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $this->problems->add(sprintf('%s must list at least one exclusion.', $at));

            return [];
        }

        $groups = [];

        foreach (array_keys($value) as $index) {
            $entryAt = sprintf('%s[%d]', $at, $index);

            $entry = $this->reader->object($entryAt, $value[$index], ['groups', 'reason']);

            if ($entry === null) {
                continue;
            }

            $listed = $this->problems->strings($entryAt, 'groups', $entry['groups'] ?? null, 'group', required: true);

            $groups = [...$groups, ...$listed];

            $this->problems->reason($entryAt, $entry['reason'] ?? null, 'the groups must not run', 'excluded group');
        }

        return $groups;
    }

    /**
     * The paths every tool leaves out, from extra.bluenostrum.exclude: each entry's paths and
     * patterns, expanded against the root, every entry saying why the tools leave them out.
     *
     * @return list<string>
     */
    private function exclusions(mixed $value): array
    {
        $entries = $this->exclusionProblems->list(
            self::EXCLUDE,
            $value,
            'a list of exclusions, each an object of paths and reason',
        );

        $excluded = [];

        foreach (array_keys($entries) as $index) {
            $entryAt = sprintf('%s[%d]', self::EXCLUDE, $index);

            $entry = $this->shared->object(
                $entryAt,
                $entries[$index],
                ['paths', 'reason'],
                holds: 'an exclusion holds paths and reason',
            );

            if ($entry === null) {
                continue;
            }

            $problems = $this->exclusionProblems;

            foreach ($problems->strings($entryAt, 'paths', $entry['paths'] ?? null, 'path', required: true) as $path) {
                $excluded = [...$excluded, ...$this->shared->matches($entryAt . '.paths', $path)];
            }

            $this->exclusionProblems->reason(
                $entryAt,
                $entry['reason'] ?? null,
                'the paths hold no code to check',
                'exclusion',
            );
        }

        return $excluded;
    }

    /**
     * The ini settings a configuration adds, but those the shared configuration owns.
     *
     * @return array<string, string>
     */
    private function ini(string $at, mixed $value): array
    {
        $ini = [];

        $entries = $this->reader->map($at, $value, 'ini settings and their values');

        foreach (array_keys($entries) as $key) {
            $name = (string) $key;

            if (preg_match(self::INI, $name) !== 1) {
                $this->problems->add(sprintf('%s holds "%s", which is no ini setting name.', $at, $name));

                continue;
            }

            if (array_key_exists($name, self::SHARED_INI)) {
                $this->problems->add(sprintf(
                    '%s holds %s, which no project sets: %s.',
                    $at,
                    $name,
                    self::SHARED_INI[$name],
                ));

                continue;
            }

            $text = $this->reader->text(sprintf('%s.%s', $at, $name), $entries[$key], 'a string');

            if ($text === null) {
                continue;
            }

            $ini[$name] = $text;
        }

        return $ini;
    }

    /** @param list<string> $directories */
    private function inside(string $path, array $directories): bool
    {
        return array_any(
            $directories,
            static fn (string $directory): bool => str_starts_with($path, $directory . '/'),
        );
    }

    /** @throws InvalidSettings */
    public static function of(Project $project): self
    {
        $settings = new self(null, new Run(self::BOOTSTRAP, [], [], [], [], []), [], $project);

        $parsed = $settings->parse($project->settings(self::KEY));

        $problems = [...$settings->problems->all(), ...$settings->exclusionProblems->all()];

        if ($problems !== []) {
            throw InvalidSettings::of($project->file(), self::FAULT, $problems);
        }

        return $parsed;
    }

    /** Whether a named configuration keeps the declared order: true only when it says why. */
    private function ordered(string $at, mixed $value): bool
    {
        $entry = $this->reader->object($at, $value, ['reason'], false);

        if ($entry === null) {
            return false;
        }

        $this->problems->reason(
            $at,
            $entry['reason'] ?? null,
            'the tests must run in their declared order',
            'fixed order',
        );

        return true;
    }

    private function parse(mixed $settings): self
    {
        $settings = $this->reader->object(self::AT, $settings, self::KEYS, false) ?? [];

        $excluded = $this->exclusions($this->project->exclude());

        $source = $this->source($settings['source'] ?? null);

        $main = new Run(
            $this->bootstrap(self::AT, $settings['bootstrap'] ?? null),
            $this->suites(self::AT . '.testsuites', $settings['testsuites'] ?? null, true, $excluded),
            $this->ini(self::AT . '.ini', $settings['ini'] ?? null),
            $this->reader->scalars(self::AT . '.const', $settings['const'] ?? null),
            $this->reader->names(self::AT . '.env', $settings['env'] ?? null, 'environment variable'),
            $source,
        );

        return new self(
            $this->testsuite($settings['testsuite'] ?? null, $main),
            $main,
            $this->configurations($settings['configurations'] ?? null, $source, $excluded),
            $this->project,
        );
    }

    /**
     * The paths measured for coverage besides src: existing, and outside src.
     *
     * @return list<string>
     */
    private function source(mixed $value): array
    {
        $source = [];

        foreach ($this->problems->strings(self::AT, 'source', $value, 'path') as $entry) {
            $path = $this->reader->path(self::AT . '.source', $entry);

            if ($path === null) {
                continue;
            }

            if ($path === 'src' || str_starts_with($path, 'src/') || in_array($path, $source, true)) {
                $this->problems->add(sprintf(
                    '%s.source holds "%s", which the coverage measures already: remove it.',
                    self::AT,
                    $path,
                ));

                continue;
            }

            $source[] = $path;
        }

        return $source;
    }

    /**
     * One suite: its directories, the file suffix and the paths inside them it leaves out, its own
     * and those every tool leaves out.
     *
     * @param list<string> $excluded
     */
    private function suite(string $at, mixed $value, array $excluded): Suite|null
    {
        $entry = $this->reader->object($at, $value, ['directories', 'suffix', 'exclude']);

        if ($entry === null) {
            return null;
        }

        $directories = [];

        foreach ($this->reader->paths($at, 'directories', $entry['directories'] ?? null, true) as $directory) {
            if (! is_dir($this->project->root . '/' . $directory)) {
                $this->problems->add(sprintf(
                    '%s.directories holds "%s", which is no directory.',
                    $at,
                    $directory,
                ));

                continue;
            }

            $directories[] = $directory;
        }

        $suffix = ($entry['suffix'] ?? null) === null
            ? null
            : $this->reader->text($at . '.suffix', $entry['suffix'], 'a file suffix, such as Test.php');

        $exclude = [];

        foreach ($this->reader->paths($at, 'exclude', $entry['exclude'] ?? null) as $path) {
            if (! $this->inside($path, $directories)) {
                $this->problems->add(sprintf(
                    '%s.exclude holds "%s", which lies in none of the suite\'s directories: name a path inside them.',
                    $at,
                    $path,
                ));

                continue;
            }

            $exclude[] = $path;
        }

        return new Suite($directories, $suffix, $this->exclude($directories, $exclude, $excluded));
    }

    /**
     * The test suites a configuration declares; for the main configuration, one over tests/ when it
     * declares none. Each leaves out the paths every tool leaves out that lie in its directories.
     *
     * @param list<string> $excluded
     *
     * @return array<string, Suite>
     */
    private function suites(string $at, mixed $value, bool $main, array $excluded): array
    {
        if ($value === null && $main && is_dir($this->project->root . '/tests')) {
            return ['default' => new Suite(['tests'], null, $this->exclude(['tests'], [], $excluded))];
        }

        $entries = $this->reader->map($at, $value, 'test suites');

        if ($entries === []) {
            $this->problems->add($main && $value === null
                ? sprintf('%s must declare the test suites: there is no tests/ for the default one.', $at)
                : sprintf('%s must declare at least one test suite.', $at));
        }

        $suites = [];

        foreach (array_keys($entries) as $key) {
            $name = (string) $key;

            if (preg_match(self::SUITE, $name) !== 1) {
                $this->problems->add(sprintf(
                    '%s holds "%s", which is no test suite name: start with a letter, then letters, digits,'
                    . ' dashes and underscores.',
                    $at,
                    $name,
                ));

                continue;
            }

            $suite = $this->suite($at . '.' . $name, $entries[$key], $excluded);

            if (! $suite instanceof Suite) {
                continue;
            }

            $suites[$name] = $suite;
        }

        return $suites;
    }

    /** The suite the commands run by default, which the main configuration must declare. */
    private function testsuite(mixed $value, Run $main): string|null
    {
        if ($value === null) {
            return null;
        }

        $testsuite = $this->reader->text(self::AT . '.testsuite', $value, 'the name of a test suite');

        if ($testsuite === null || array_key_exists($testsuite, $main->suites)) {
            return $testsuite;
        }

        $this->problems->add(sprintf(
            '%s.testsuite holds "%s", which is no test suite: the suites are %s.',
            self::AT,
            $testsuite,
            implode(', ', array_keys($main->suites)),
        ));

        return null;
    }
}
