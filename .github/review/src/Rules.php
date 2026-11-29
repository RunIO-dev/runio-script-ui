<?php

declare(strict_types=1);

namespace Runio\Review;

/**
 * The rules of one repository: which paths are green, amber or red, and what the risk script watches.
 *
 * They are read from the copy that the script runs from, never from the pull request that it judges.
 * rules.php next to this folder says what each key means.
 */
final class Rules
{
    public const UNKNOWN = 'no rule names this path';

    /** @param array<string, mixed> $data */
    public function __construct(private readonly array $data)
    {
        // A pattern that PHP cannot read would find nothing, and the script would call that "nothing found".
        $patterns = array_column($data['addedLines'] ?? [], 1);
        foreach ($data['text'] ?? [] as $rule) {
            array_push($patterns, ...array_values($rule['mayNotRise'] ?? []), ...array_values($rule['mayNotFall'] ?? []));
        }
        foreach ($patterns as $pattern) {
            if (!self::isPattern($pattern)) {
                throw new Unreadable('a pattern of the rules is no regular expression: ' . (is_string($pattern) ? $pattern : get_debug_type($pattern)));
            }
        }
    }

    public static function fromFile(string $file): self
    {
        $data = is_file($file) ? require $file : null;
        if (!is_array($data)) {
            throw new Unreadable('the rules cannot be read: ' . $file);
        }

        return new self($data);
    }

    /**
     * Whether a path fits a pattern. "*" is any text inside one folder and "**" any text across folders;
     * a pattern that starts with "**" and a slash fits the top folder too.
     */
    public static function matches(string $pattern, string $path): bool
    {
        $expression = '';
        $length = strlen($pattern);
        for ($at = 0; $at < $length; $at++) {
            if (substr($pattern, $at, 3) === '**/') {
                $expression .= '(?:[^/]+/)*';
                $at += 2;
            } elseif (substr($pattern, $at, 2) === '**') {
                $expression .= '.*';
                $at++;
            } elseif ($pattern[$at] === '*') {
                $expression .= '[^/]*';
            } else {
                $expression .= preg_quote($pattern[$at], '#');
            }
        }

        return preg_match('#^' . $expression . '$#s', $path) === 1;
    }

    /**
     * Whether a path fits one of several patterns. A pattern that starts with "!" leaves paths out:
     * ["**", "!tests/**"] is every path that is not below tests.
     *
     * @param string|list<string> $patterns
     */
    public static function fits(string|array $patterns, string $path): bool
    {
        $fits = false;
        foreach ((array) $patterns as $pattern) {
            if (str_starts_with($pattern, '!')) {
                if (self::matches(substr($pattern, 1), $path)) {
                    return false;
                }
            } elseif (self::matches($pattern, $path)) {
                $fits = true;
            }
        }

        return $fits;
    }

    /** @param list<string> $patterns */
    public static function anyMatches(array $patterns, string $path): bool
    {
        foreach ($patterns as $pattern) {
            if (self::matches($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{string, string} the class of a path and why. The first rule that names the path decides. */
    public function classOf(string $path): array
    {
        foreach ($this->data['paths'] ?? [] as [$class, $pattern, $why]) {
            if (self::matches($pattern, $path)) {
                return [$class, $why];
            }
        }

        return ['red', self::UNKNOWN];
    }

    public function namespace(): string
    {
        return (string) ($this->data['namespace'] ?? '');
    }

    /** @return list<string> patterns of the PHP files that hold the public names */
    public function surface(): array
    {
        return $this->data['surface'] ?? [];
    }

    public function roadmap(): ?string
    {
        return $this->data['roadmap'] ?? null;
    }

    /** @return list<string> patterns of the test files of one kind: "php" or "script" */
    public function tests(string $kind): array
    {
        return $this->data['tests'][$kind] ?? [];
    }

    /**
     * @return list<array{0: string, mayNotRise?: list<string>, mayNotFall?: list<string>}> for files of PHP:
     *                                                                                     a pattern and the counters to watch
     */
    public function php(): array
    {
        return $this->data['php'] ?? [];
    }

    /** @return list<array{0: string, mayNotRise?: array<string, string>, mayNotFall?: array<string, string>}> */
    public function text(): array
    {
        return $this->data['text'] ?? [];
    }

    /** @return list<array{string|list<string>, string, string}> patterns of paths, a regular expression and what a hit is called */
    public function addedLines(): array
    {
        return $this->data['addedLines'] ?? [];
    }

    /** @return list<string> the paths in which a link to a site that the repository did not know is red */
    public function newHosts(): array
    {
        return $this->data['newHosts'] ?? [];
    }

    /** @return array{paths: list<string>, lines: int}|null */
    public function largest(): ?array
    {
        return $this->data['largest'] ?? null;
    }

    /**
     * The reviewers, each with the text it works by: the text for every review and then its own task.
     *
     * @param string $folder the folder of the review tools, where the texts lie
     *
     * @return list<array{name: string, brief: string, model: string, effort?: string, budget?: float, seconds?: int}>
     */
    public function reviewers(string $folder): array
    {
        $reviewers = [];
        foreach ($this->data['reviewers'] ?? [] as $reviewer) {
            $texts = [];
            foreach (array_filter([$this->data['everyReview'] ?? null, $reviewer['brief']]) as $file) {
                $text = is_file($folder . '/' . $file) ? file_get_contents($folder . '/' . $file) : false;
                if ($text === false || trim($text) === '') {
                    throw new Unreadable('the text for a reviewer cannot be read: ' . $file);
                }
                $texts[] = trim($text);
            }
            $reviewers[] = ['brief' => implode("\n\n", $texts)] + $reviewer;
        }

        return $reviewers;
    }

    /**
     * The same rules with private words: the words of a person or a machine that must not get into a public
     * repository. They come from a file outside of it, with one regular expression in each line. An empty
     * line and a line that starts with "#" say nothing.
     *
     * @param list<string> $lines the lines of that file
     */
    public function withPrivateWords(array $lines): self
    {
        $data = $this->data;
        foreach (array_values($lines) as $number => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (!self::isPattern($line)) {
                // The word is private: the message names its line and not its text.
                throw new Unreadable('line ' . ($number + 1) . ' of the private words is no regular expression');
            }
            $data['privateWords'][] = $line;
        }

        return new self($data);
    }

    /** @return list<string> regular expressions for words that may stand nowhere in a pull request */
    public function privateWords(): array
    {
        return $this->data['privateWords'] ?? [];
    }

    private static function isPattern(mixed $pattern): bool
    {
        return is_string($pattern) && @preg_match($pattern, '') !== false;
    }
}
