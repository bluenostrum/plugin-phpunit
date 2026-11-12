<?php

declare(strict_types=1);

namespace Bluenostrum\PhpUnit;

use DOMDocument;
use DOMElement;
use RuntimeException;

use function implode;
use function is_file;
use function ksort;
use function libxml_get_last_error;
use function sprintf;
use function str_starts_with;
use function strlen;
use function substr;
use function trim;

use const LIBXML_NOERROR;
use const LIBXML_NOWARNING;

/**
 * The statements a Clover report leaves uncovered, one entry per file, relative to the project
 * root, with its lines as ranges: "src/A.php: 9, 12-14".
 *
 * @internal Not part of the package's API; the coverage command is.
 */
final readonly class Uncovered
{
    public const string REPORT = 'var/coverage/clover.xml';

    /** @throws RuntimeException */
    private static function document(string $report): DOMDocument
    {
        if (! is_file($report)) {
            throw new RuntimeException(sprintf('%s is missing: PHPUnit wrote no Clover report.', $report));
        }

        $document = new DOMDocument();

        if ($document->load($report, LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return $document;
        }

        $error = libxml_get_last_error();

        throw new RuntimeException(sprintf(
            '%s is no Clover report: %s.',
            $report,
            $error === false ? 'it holds no XML' : trim($error->message),
        ));
    }

    /**
     * @return list<string>
     *
     * @throws RuntimeException When the report is missing or no Clover XML.
     */
    public static function in(string $root): array
    {
        $lines = [];

        foreach (self::document($root . '/' . self::REPORT)->getElementsByTagName('file') as $file) {
            $uncovered = self::lines($file);

            if ($uncovered === []) {
                continue;
            }

            $lines[self::relative($file->getAttribute('name'), $root)] = $uncovered;
        }

        ksort($lines);

        $entries = [];

        foreach ($lines as $path => $numbers) {
            $entries[] = $path . ': ' . self::ranges($numbers);
        }

        return $entries;
    }

    /** @return list<int> The statement lines no test executed, ascending as Clover lists them. */
    private static function lines(DOMElement $file): array
    {
        $numbers = [];

        foreach ($file->getElementsByTagName('line') as $line) {
            if ($line->getAttribute('type') !== 'stmt' || $line->getAttribute('count') !== '0') {
                continue;
            }

            $numbers[] = (int) $line->getAttribute('num');
        }

        return $numbers;
    }

    /** @param non-empty-list<int> $numbers ascending */
    private static function ranges(array $numbers): string
    {
        $ends = [];

        $start = null;

        foreach ($numbers as $number) {
            if ($start !== null && $ends[$start] === $number - 1) {
                $ends[$start] = $number;

                continue;
            }

            $start = $number;

            $ends[$start] = $number;
        }

        $ranges = [];

        foreach ($ends as $first => $last) {
            $ranges[] = $first === $last ? $first : $first . '-' . $last;
        }

        return implode(', ', $ranges);
    }

    private static function relative(string $path, string $root): string
    {
        return str_starts_with($path, $root . '/') ? substr($path, strlen($root) + 1) : $path;
    }
}
