<?php

declare(strict_types=1);

namespace Runio\ScriptUi\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Context7 serves the documentation of a library to AI assistants. The file context7.json in the
 * root of the repository tells it who owns the library, what it should leave unread, and which
 * rules it hands to an assistant with every answer. Context7 skips a field that it does not know
 * and says so only in a log on its own site, and a path that is no longer there leaves nothing
 * out. So these tests hold the file against the repository.
 */
final class Context7FileTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    private const FILE = 'context7.json';

    /** The fields of https://context7.com/schema/context7.json. The schema allows no other. */
    private const FIELDS = [
        '$schema', 'url', 'public_key', 'projectTitle', 'description', 'branch', 'folders', 'excludeFolders',
        'excludeFiles', 'includeExtensions', 'rules', 'previousVersions', 'disallow', 'redirect',
    ];

    /**
     * What Context7 leaves out by itself, from "Default Exclusions" in https://context7.com/docs/library-owners.md.
     * A list in context7.json replaces the list of the same kind here. It does not add to it.
     */
    private const THEIR_FILES = [
        'CHANGELOG.md', 'changelog.md', 'CHANGELOG.mdx', 'changelog.mdx', 'LICENSE.md', 'license.md',
        'CODE_OF_CONDUCT.md', 'code_of_conduct.md', 'NEWS.md',
    ];

    private const THEIR_FOLDERS = [
        'archive', 'archived', 'old', 'deprecated', 'legacy', 'previous', 'outdated', 'superseded', '_snaps',
        'benchmark', 'benchmarks', 'benches', 'zh-cn', 'zh-tw', 'zh-hk', 'zh-mo', 'zh-sg',
    ];

    public function testTheFileClaimsTheLibraryForItsOwner(): void
    {
        $file = self::file();

        self::assertSame('https://context7.com/runio-dev/runio-script-ui', $file['url'] ?? null, 'the page of the library on Context7');
        self::assertMatchesRegularExpression('~^pk_\w+$~', $file['public_key'] ?? '', 'the public key that the dashboard of Context7 shows');
    }

    public function testEveryFieldIsOneThatContext7Knows(): void
    {
        self::assertSame([], array_values(array_diff(array_keys(self::file()), self::FIELDS)), 'Context7 skips a field that it does not know');
    }

    public function testTheNameAndTheDescriptionFitWhatContext7Takes(): void
    {
        $file = self::file();

        self::assertSame('Script UI', $file['projectTitle'] ?? null);
        self::assertNotSame('', trim($file['description'] ?? ''), 'a description of what the library is and does');
        self::assertLessThanOrEqual(500, mb_strlen($file['description']), 'Context7 takes at most 500 characters');
    }

    public function testWhatIsLeftUnreadIsStillThere(): void
    {
        $left = self::file()['excludeFolders'] ?? [];

        // The browser tests and the notes on building the website are not about using the library.
        self::assertContains('e2e', $left);
        self::assertContains('site/README.md', $left);

        foreach ($left as $path) {
            self::assertFileExists(self::ROOT . '/' . $path, self::FILE . ' leaves out ' . $path . ', and no such path is there');
        }
    }

    public function testWhatIsLeftUnreadByNameIsADocumentOfTheRepository(): void
    {
        $left = self::file()['excludeFiles'] ?? [];

        // Context7 keeps prose too, not only code. The notes for those who work on the library say how to
        // build a website that the package does not have, and the roadmap describes what is not built yet.
        // An assistant that writes a tool must get neither as an answer.
        self::assertContains('CONTRIBUTING.md', $left);
        self::assertContains('ROADMAP.md', $left);
        self::assertContains('roadmap.md', $left, 'the page of the website that shows the roadmap');

        $names = array_map('basename', self::documents());
        foreach ($left as $name) {
            self::assertDoesNotMatchRegularExpression('~[/\\\\]~', $name, 'Context7 takes the name of a file here, not a path');
            self::assertContains($name, $names, self::FILE . ' leaves out ' . $name . ', and the repository has no document of that name');
        }
    }

    public function testAListOfOurOwnKeepsWhatContext7LeavesOutByItself(): void
    {
        $file = self::file();
        $documents = self::documents();

        self::assertContains('README.md', $documents, 'the documents of the repository are found');
        self::assertContains('site/changelog.md', $documents, 'also those of the website');

        if (array_key_exists('excludeFiles', $file)) {
            foreach (array_intersect(self::THEIR_FILES, array_map('basename', $documents)) as $name) {
                self::assertContains($name, $file['excludeFiles'], 'Context7 left ' . $name . ' out by itself, until ' . self::FILE . ' got a list of its own');
            }
        }

        if (array_key_exists('excludeFolders', $file)) {
            $folders = [];
            foreach ($documents as $path) {
                array_push($folders, ...array_slice(explode('/', $path), 0, -1));
            }

            foreach (array_intersect(self::THEIR_FOLDERS, $folders) as $folder) {
                self::assertContains($folder, $file['excludeFolders'], 'Context7 left the folder ' . $folder . ' out by itself, until ' . self::FILE . ' got a list of its own');
            }
        }
    }

    public function testTheRulesAreFewAndNameWhatThePackageHas(): void
    {
        $rules = self::file()['rules'] ?? [];

        self::assertNotSame([], $rules, 'the rules that Context7 hands to an assistant');
        self::assertLessThanOrEqual(6, count($rules), 'a few rules are read, many are not');

        $all = implode("\n", $rules);
        self::assertStringContainsString('docs/on-one-page.md', $all, 'the rules send an assistant to the page that has every function');
        self::assertFileExists(self::ROOT . '/docs/on-one-page.md');
        self::assertStringContainsString('use function Runio\ScriptUi\\', $all, 'a tool that does not import a function ends in "Call to undefined function"');

        // A rule names functions as the page does, so each of them is a function of the library.
        preg_match_all('~\b([a-z][A-Za-z]*)\(~', $all, $named);
        foreach (array_unique($named[1]) as $name) {
            if ($name === 'if') {
                continue;
            }
            self::assertTrue(function_exists('Runio\ScriptUi\\' . $name), 'a rule names ' . $name . '(), and the library has no such function');
        }
    }

    public function testTheFileStaysOutOfThePackage(): void
    {
        self::assertMatchesRegularExpression('~^/context7\.json\s+export-ignore$~m', (string) file_get_contents(self::ROOT . '/.gitattributes'), 'the file is about the repository, not about the package');
    }

    /**
     * The Markdown files of the repository, as paths from its root. What is not part of the repository
     * is passed by: packages, what a build writes, and the data of the demo.
     *
     * @return list<string>
     */
    private static function documents(): array
    {
        $root = (string) realpath(self::ROOT);
        $pass = ['vendor', 'node_modules', 'var', 'test-results', 'playwright-report'];

        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static function (\SplFileInfo $entry) use ($pass): bool {
                $name = $entry->getFilename();

                return !$entry->isDir() || (!in_array($name, $pass, true) && ($name[0] !== '.' || $name === '.github'));
            },
        ));

        $found = [];
        foreach ($files as $file) {
            if (preg_match('~\.mdx?$~i', $file->getFilename()) === 1) {
                $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
        sort($found);

        return $found;
    }

    /** @return array<string, mixed> */
    private static function file(): array
    {
        return json_decode((string) file_get_contents(self::ROOT . '/' . self::FILE), true, flags: JSON_THROW_ON_ERROR);
    }
}
