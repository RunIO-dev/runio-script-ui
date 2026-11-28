<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use PHPUnit\Framework\TestCase;

/**
 * An assistant only reads docs/on-one-page.md when something tells it that the page is there.
 * The package says so in three places: in a few lines that Laravel Boost loads, in the same
 * lines for Symfony AI Mate, and in the README, which gives a developer the line for the file
 * that their assistant reads in every session. Each of them names files by their path, so
 * these tests hold the paths against what the package ships.
 */
final class AssistantPointersTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    /** Where an application that installed the package finds it. */
    private const INSTALLED = 'vendor/runio/script-ui/';

    private const PAGE = 'docs/on-one-page.md';

    /** Laravel Boost looks for the guidelines of a package in this folder, by this name. */
    private const FOR_BOOST = 'resources/boost/guidelines/core.blade.php';

    /** Symfony AI Mate reads the file that composer.json names under extra.ai-mate. */
    private const FOR_MATE = 'resources/mate/instructions.md';

    public function testLaravelBoostAndSymfonyAiMateGetTheSameLines(): void
    {
        self::assertSame(self::read(self::FOR_MATE), self::read(self::FOR_BOOST), 'one text, in two places: ' . self::FOR_BOOST . ' and ' . self::FOR_MATE);

        $composer = json_decode(self::read('composer.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(self::FOR_MATE, $composer['extra']['ai-mate']['instructions'] ?? null, 'composer.json sends Symfony AI Mate to the lines');
    }

    public function testTheLinesAreFewAndPlainMarkdown(): void
    {
        $lines = self::read(self::FOR_BOOST);

        // They stand in every session of an application, whatever the task is.
        self::assertLessThan(1500, strlen($lines), 'the lines for every session stay few');

        // Laravel Boost renders its file with Blade. Plain markdown passes through as it is.
        // These would not: Blade would run them, or print what they stand for.
        foreach (['{{', '{!!', '<?', '@php', '@if', '@foreach', '@include', '@verbatim', '@boostsnippet', '@scoped'] as $sign) {
            self::assertStringNotContainsString($sign, $lines, self::FOR_BOOST . ' holds "' . $sign . '", which Blade acts on');
        }
    }

    public function testTheReadmeGivesTheLineForTheFileThatAnAssistantReads(): void
    {
        $readme = self::read('README.md');

        self::assertMatchesRegularExpression(
            '/^```markdown\n(?:(?!^```).)*`' . preg_quote(self::INSTALLED . self::PAGE, '/') . '`.*?^```$/ms',
            $readme,
            'the README has a block to copy, and it names the page as an application sees it',
        );
    }

    /** @return array<string,array{string}> */
    public static function places(): array
    {
        return ['for Laravel Boost' => [self::FOR_BOOST], 'for Symfony AI Mate' => [self::FOR_MATE], 'the README' => ['README.md']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('places')]
    public function testEveryFileThatIsNamedShipsWithThePackage(string $place): void
    {
        $text = self::read($place);
        preg_match_all('~`' . preg_quote(self::INSTALLED, '~') . '([\w./-]+)`~', $text, $named);

        self::assertContains(self::PAGE, $named[1], $place . ' names the page');

        $left = [];
        foreach (file(self::ROOT . '/.gitattributes', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('~^(/\S+)\s+export-ignore~', $line, $found) === 1) {
                $left[] = $found[1];
            }
        }

        foreach (array_unique($named[1]) as $path) {
            self::assertFileExists(self::ROOT . '/' . $path, $place . ' names ' . self::INSTALLED . $path);
            foreach ($left as $out) {
                // "composer require" installs what no line of .gitattributes leaves out.
                self::assertFalse('/' . $path === $out || str_starts_with('/' . $path, $out . '/'), $place . ' names ' . $path . ', and .gitattributes leaves it out of the package');
            }
        }
    }

    public function testThePartOfTheReadmeThatTheLinesNameIsThere(): void
    {
        preg_match_all('/README\.md` says how, under "([^"]+)"/', self::read(self::FOR_BOOST), $named);
        self::assertNotSame([], $named[1], 'the lines say where the README tells how the tools are served');

        foreach ($named[1] as $heading) {
            self::assertMatchesRegularExpression('/^#{2,3} ' . preg_quote($heading, '/') . '$/m', self::read('README.md'), 'the README has the part "' . $heading . '"');
        }
    }

    private static function read(string $path): string
    {
        $text = @file_get_contents(self::ROOT . '/' . $path);
        self::assertIsString($text, $path . ' is missing');

        return $text;
    }
}
