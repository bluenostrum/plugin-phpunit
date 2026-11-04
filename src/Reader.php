<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

use function addcslashes;
use function array_all;
use function array_diff;
use function array_is_list;
use function array_keys;
use function array_map;
use function array_pop;
use function file_exists;
use function glob;
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_dir;
use function is_float;
use function is_int;
use function is_string;
use function preg_match;
use function scandir;
use function sprintf;
use function strlen;
use function substr;
use function trim;

/**
 * Reads the shapes the settings are made of, collecting a problem, one line with its fix, for
 * each value that has the wrong shape: objects with known fields, maps, lists of strings, paths
 * inside the project and reasons.
 *
 * @internal Not part of the package's API; the phpunit and coverage commands are.
 */
final class Reader
{
    /** A PHP constant or environment variable name. */
    private const string NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/D';

    /** The layout directories no path the tools leave out may cover whole. */
    private const array LAYOUT = ['bin', 'public', 'src', 'tests'];

    /** @var list<string> */
    public array $problems = [];

    public function __construct(
        private readonly string $root,
    ) {
    }

    /**
     * The value when it is a JSON object, an array that is no non-empty list; else null.
     *
     * @return array<mixed>|null
     */
    private function asObject(mixed $value): array|null
    {
        if (! is_array($value)) {
            return null;
        }

        return $value !== [] && array_is_list($value) ? null : $value;
    }

    /**
     * Whether the matches cover a directory: hold it, or every entry directly inside it, dotfiles
     * included, when it has any.
     *
     * @param list<string> $matches
     */
    private function covers(string $directory, array $matches): bool
    {
        if (in_array($directory, $matches, true)) {
            return true;
        }

        $path = $this->root . '/' . $directory;

        $entries = is_dir($path) ? scandir($path) : false;

        if ($entries === false) {
            return false;
        }

        $entries = array_diff($entries, ['.', '..']);

        return $entries !== [] && array_all(
            $entries,
            static fn (string $entry): bool => in_array($directory . '/' . $entry, $matches, true),
        );
    }

    /**
     * The entries of a map keyed by name; none, with a problem, when it is no object.
     *
     * @return array<mixed>
     */
    public function map(string $at, mixed $value, string $what): array
    {
        if ($value === null) {
            return [];
        }

        $object = $this->asObject($value);

        if ($object === null) {
            $this->problems[] = sprintf('%s must be an object of %s.', $at, $what);

            return [];
        }

        return $object;
    }

    /**
     * The existing paths, relative to the root, a path or a pattern names, where "*" matches any
     * characters within one path segment; with a problem when it is outside the project, the whole
     * project or matches nothing, and for each layout directory its matches cover.
     *
     * @return list<string>
     */
    public function matches(string $at, string $path): array
    {
        $relative = Project::relative($path);

        if ($relative === null || $relative === '') {
            $this->problems[] = $relative === null
                ? $this->outside($at, $path)
                : sprintf(
                    '%s holds "%s", which is the whole project: name the files or directories in it that hold no'
                    . ' code to check.',
                    $at,
                    $path,
                );

            return [];
        }

        // Only "*" is a wildcard: the root and the path's other glob characters are taken literally.
        $found = glob(addcslashes($this->root, '\\*?[') . '/' . addcslashes($relative, '?['));

        $found = $found === false ? [] : $found;

        if ($found === []) {
            $this->problems[] = sprintf('%s holds "%s", which matches nothing.', $at, $path);
        }

        $matches = array_map(fn (string $match): string => substr($match, strlen($this->root) + 1), $found);

        foreach (self::LAYOUT as $directory) {
            if (! $this->covers($directory, $matches)) {
                continue;
            }

            $this->problems[] = sprintf(
                '%s holds "%s", which covers all of %s/: name the files or directories inside it that hold no code'
                . ' to check.',
                $at,
                $path,
                $directory,
            );
        }

        return $matches;
    }

    /** @param list<string> $fields */
    private function named(array $fields): string
    {
        $last = array_pop($fields);

        if ($last === null) {
            return '';
        }

        return $fields === [] ? $last : implode(', ', $fields) . ' and ' . $last;
    }

    /**
     * A name => string map whose names are PHP constant or environment variable names.
     *
     * @return array<string, string>
     */
    public function names(string $at, mixed $value, string $what): array
    {
        $names = [];

        $map = $this->map($at, $value, $what . 's and their values');

        foreach (array_keys($map) as $key) {
            $name = (string) $key;

            if (preg_match(self::NAME, $name) !== 1) {
                $this->problems[] = sprintf('%s holds "%s", which is no %s name.', $at, $name, $what);

                continue;
            }

            $string = $this->string($map[$key]);

            if ($string === null) {
                $this->problems[] = sprintf('%s.%s must be a string.', $at, $name);

                continue;
            }

            $names[$name] = $string;
        }

        return $names;
    }

    /**
     * An object with its fields checked against the known ones; null, with a problem, when it is no
     * object. Null when the value is left out and $required is false, without a problem. An unknown
     * field's problem ends with $holds, what the object holds, or else names the settings.
     *
     * @param list<string> $fields
     *
     * @return array<mixed>|null
     */
    public function object(
        string $at,
        mixed $value,
        array $fields,
        bool $required = true,
        string|null $holds = null,
    ): array|null {
        if ($value === null && ! $required) {
            return null;
        }

        $object = $this->asObject($value);

        if ($object === null) {
            $this->problems[] = sprintf('%s must be an object of %s.', $at, $this->named($fields));

            return null;
        }

        foreach (array_keys($object) as $field) {
            if (in_array($field, $fields, true)) {
                continue;
            }

            $this->problems[] = sprintf(
                '%s.%s is no setting: %s.',
                $at,
                $field,
                $holds ?? 'the settings are ' . $this->named($fields),
            );
        }

        return $object;
    }

    private function outside(string $at, string $path): string
    {
        return sprintf(
            '%s holds "%s", which is no path inside the project: name one relative to the root, without "..".',
            $at,
            $path,
        );
    }

    /**
     * A path relative to the root that exists; null, with a problem, when it is outside the
     * project, the root itself, or missing.
     */
    public function path(string $at, string $path): string|null
    {
        $relative = Project::relative($path);

        if ($relative === null || $relative === '') {
            $this->problems[] = $this->outside($at, $path);

            return null;
        }

        if (! file_exists($this->root . '/' . $relative)) {
            $this->problems[] = sprintf('%s holds "%s", which does not exist.', $at, $path);

            return null;
        }

        return $relative;
    }

    /**
     * The existing paths a list holds, relative to the root.
     *
     * @return list<string>
     */
    public function paths(string $at, mixed $value, bool $required = false): array
    {
        $paths = [];

        foreach ($this->strings($at, $value, 'path', $required) as $path) {
            $relative = $this->path($at, $path);

            if ($relative === null) {
                continue;
            }

            $paths[] = $relative;
        }

        return $paths;
    }

    public function reason(string $at, mixed $reason, string $why, string $what): void
    {
        if (is_string($reason) && trim($reason) !== '') {
            return;
        }

        $this->problems[] = sprintf('%s.reason must say why %s: no %s goes without one.', $at, $why, $what);
    }

    /** The value when it is a string, a number or a boolean; else null. */
    private function scalar(mixed $value): string|int|float|bool|null
    {
        return is_string($value) || is_int($value) || is_float($value) || is_bool($value) ? $value : null;
    }

    /**
     * A name => scalar map of PHP constants.
     *
     * @return array<string, string|int|float|bool>
     */
    public function scalars(string $at, mixed $value): array
    {
        $constants = [];

        $map = $this->map($at, $value, 'constants and their values');

        foreach (array_keys($map) as $key) {
            $name = (string) $key;

            if (preg_match(self::NAME, $name) !== 1) {
                $this->problems[] = sprintf('%s holds "%s", which is no constant name.', $at, $name);

                continue;
            }

            $scalar = $this->scalar($map[$key]);

            if ($scalar === null) {
                $this->problems[] = sprintf('%s.%s must be a string, a number or a boolean.', $at, $name);

                continue;
            }

            $constants[$name] = $scalar;
        }

        return $constants;
    }

    /** The value when it is a string; else null. */
    private function string(mixed $value): string|null
    {
        return is_string($value) ? $value : null;
    }

    /**
     * The non-blank strings a list holds; none when it is left out and not required, or with a
     * problem when it holds anything else.
     *
     * @return list<string>
     */
    public function strings(string $at, mixed $value, string $item, bool $required = false): array
    {
        if ($value === null && ! $required) {
            return [];
        }

        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            $this->problems[] = sprintf('%s must list at least one %s.', $at, $item);

            return [];
        }

        $strings = [];

        foreach ($value as $entry) {
            if (! is_string($entry) || trim($entry) === '') {
                $this->problems[] = sprintf('%s must hold %ss only.', $at, $item);

                return [];
            }

            $strings[] = $entry;
        }

        return $strings;
    }

    /** The value when it is a non-blank string; null, with a problem, when it is anything else. */
    public function text(string $at, mixed $value, string $what): string|null
    {
        if (is_string($value) && trim($value) !== '') {
            return $value;
        }

        $this->problems[] = sprintf('%s must be %s.', $at, $what);

        return null;
    }
}
