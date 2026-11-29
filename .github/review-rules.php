<?php

declare(strict_types=1);

/*
 * The rules of this repository for the review gate (https://github.com/RunIO-dev/review-gate). They come before
 * the defaults of the gate.
 *
 * The gate reads this file from main, never from the pull request that it judges. A pull request that changes
 * this file is red, like everything else below .github.
 */

// What a library for pages in a browser has no use for: other programs, other code, the network, the disk.
// Where the library does one of these today, the count of that file may stay and may not rise.
$otherCode = [
    'eval', 'backticks', 'include of a path that is worked out', 'assert', 'create_function', 'extract', 'unserialize',
    'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec',
    'putenv', 'getenv', 'ini_set', 'set_include_path', 'dl',
    'fsockopen', 'pfsockopen', 'stream_socket_client', 'stream_socket_server', 'curl_init', 'curl_exec', 'mail',
    'header', 'setcookie', 'session_start', 'session_id',
];
$theDisk = [
    'include', 'fopen', 'file_put_contents', 'file_get_contents', 'readfile', 'file', 'tempnam', 'tmpfile',
    'unlink', 'rmdir', 'mkdir', 'rename', 'copy', 'symlink', 'link', 'chmod', 'chown', 'touch',
    'glob', 'scandir', 'opendir', 'move_uploaded_file',
];
// A tool of the demo may include its helper and write its own files. It may not do the rest either.
$noUseFor = [...$otherCode, ...$theDisk];
$notInADemo = $otherCode;

return [
    'namespace' => 'Runio\ScriptUi',

    // The PHP files that hold the public names of the library.
    'surface' => ['src/**/*.php'],

    // An item under "Ready" ends with "Names:" and the public names that it may bring.
    'roadmap' => 'ROADMAP.md',

    // The class of a changed file: [class, pattern, why]. The first rule that names the path decides.
    // A path that no rule names is red.
    'paths' => [
        // Settings: what CI does, what gets installed, what the package holds, how the tests run.
        ['red', '.github/**', 'settings of the repository and of CI, and the review tools themselves'],
        ['red', '**/composer.json', 'what Composer installs'],
        ['red', '**/composer.lock', 'what Composer installs'],
        ['red', '**/package.json', 'what npm installs'],
        ['red', '**/package-lock.json', 'what npm installs'],
        ['red', '**/.gitignore', 'which files git keeps'],
        ['red', '.gitattributes', 'which files the package holds'],
        ['red', 'LICENSE', 'the licence'],
        ['red', 'context7.json', 'what Context7 reads'],
        ['red', 'phpunit.xml.dist', 'how the unit tests run'],
        ['red', '**/playwright.config.mjs', 'how the browser tests run'],
        ['red', 'e2e/php/**', 'settings of PHP for the browser tests'],
        ['red', 'bin/**', 'a command that runs on the computer of a user'],
        ['red', '**/*.svg', 'a picture that can carry a script'],

        // The website: what runs when it is built, and what runs in the browser of a visitor.
        ['red', 'site/.vitepress/**', 'scripts and settings of the website'],
        ['red', 'site/tools/**', 'a script that runs when the website is built'],
        ['red', 'site/diagrams/**', 'a script that runs when the website is built'],
        ['red', 'site/public/.htaccess', 'settings of the web server'],

        // Texts that steer the coding assistant of a user.
        ['red', 'resources/mate/**', 'instructions for coding assistants'],
        ['red', 'resources/boost/**', 'instructions for coding assistants'],

        // The trial with AI assistants costs money when it runs.
        ['red', 'e2e/assistants/*.mjs', 'the trial with AI assistants'],

        // Safety code: who may come in, what may run, where files are kept, how text is made safe.
        ['red', 'src/Guard.php', 'safety code'],
        ['red', 'src/Config.php', 'safety code'],
        ['red', 'src/Text.php', 'safety code'],
        ['red', 'src/ToolFinder.php', 'safety code'],
        ['red', 'src/UploadFolder.php', 'safety code'],
        ['red', 'src/Http/**', 'safety code'],
        ['red', 'src/Session/**', 'safety code'],
        ['red', 'resources/router.php', 'safety code'],

        // The tests of the safety code. They are the fixed point: library code may change, these stay.
        ['red', 'tests/GuardTest.php', 'a test of the safety code'],
        ['red', 'tests/SecurityTest.php', 'a test of the safety code'],
        ['red', 'tests/AllowTest.php', 'a test of the safety code'],
        ['red', 'tests/OwnerTest.php', 'a test of the safety code'],
        ['red', 'tests/WebRootTest.php', 'a test of the safety code'],
        ['red', 'tests/UploadFolderTest.php', 'a test of the safety code'],
        ['red', 'tests/ToolFinderTest.php', 'a test of the safety code'],
        ['red', 'tests/LoginNameTest.php', 'a test of the safety code'],
        ['red', 'tests/FrameworkSessionTest.php', 'a test of the safety code'],
        ['red', 'e2e/tests/access.spec.mjs', 'a test of the safety code'],
        ['red', 'e2e/access/**', 'a test of the safety code'],

        // Library code.
        ['amber', 'src/**', 'library code'],
        ['amber', 'resources/app.js', 'library code'],
        ['amber', 'resources/app.css', 'library code'],
        ['amber', 'resources/texts/**', 'the texts of the library'],

        // Demo, tests, website, documents.
        ['green', 'examples/**', 'the demo'],
        ['green', 'tests/**', 'unit tests'],
        ['green', 'e2e/**', 'browser tests'],
        ['green', 'site/**', 'the website'],
        ['green', 'docs/**', 'documents'],
        ['green', 'README.md', 'documents'],
        ['green', 'CHANGELOG.md', 'documents'],
        ['green', 'CONTRIBUTING.md', 'documents'],
        ['green', 'ROADMAP.md', 'documents'],
        // Before the defaults of the gate: a path that no rule here names waits for the maintainer.
        ['red', '**', 'no rule names this path'],
    ],

    // Test files. A test that was in one of them and is gone is red.
    'tests' => [
        'php' => ['tests/**/*Test.php'],
        'script' => ['e2e/**/*.spec.mjs', 'site/**/*.test.js'],
    ],

    // Files of PHP: [pattern, counts that may not rise, counts that may not fall], counted for each file.
    'php' => [
        [
            'src/**/*.php',
            'mayNotRise' => $noUseFor,
            // What makes a text safe for a page, compares a token, makes a random name, pins down a path.
            'mayNotFall' => ['Text::e', 'htmlspecialchars', 'hash_equals', 'random_bytes', 'realpath', 'basename', 'is_uploaded_file', 'Keys::assertValid'],
        ],
        ['resources/**/*.php', 'mayNotRise' => $noUseFor],
        ['examples/**/*.php', 'mayNotRise' => $notInADemo],
        ['site/samples/**/*.php', 'mayNotRise' => $notInADemo],
        [
            'tests/**/*.php',
            'mayNotRise' => [
                '->markTestSkipped', 'self::markTestSkipped', 'static::markTestSkipped',
                '->markTestIncomplete', 'self::markTestIncomplete', 'static::markTestIncomplete',
                '->expectNotToPerformAssertions',
            ],
            'mayNotFall' => ['(assertions)'],
        ],
    ],

    // Other files: [pattern, a name and its regular expression], counted for each file.
    'text' => [
        [
            'resources/app.js',
            'mayNotRise' => [
                'innerHTML' => '/\b(?:inner|outer)HTML\b|\binsertAdjacentHTML\b|\bdocument\.write\b|\bsrcdoc\b/',
                'code from a text' => '/\beval\s*\(|\bnew\s+Function\b|\bimport\s*\(|createElement\(\s*[\'"]script/',
                'a request' => '/\bfetch\s*\(|\bXMLHttpRequest\b|\bWebSocket\b|\bEventSource\b|\bsendBeacon\b/',
                'what the browser keeps' => '/\b(?:local|session)Storage\b|\bdocument\.cookie\b|\bindexedDB\b/',
                'another page or window' => '/\blocation\.(?:href|assign|replace)\b|\bwindow\.open\b|\bpostMessage\b/',
                'an address' => '#https?://#',
            ],
        ],
        [
            'e2e/**/*.spec.mjs',
            'mayNotRise' => ['a test that is left out' => '/\b(?:test|it|describe)\.(?:skip|only|fixme|fail|todo)\b/'],
            'mayNotFall' => ['expect' => '/\bexpect(?:\.soft|\.poll)?\s*\(/'],
        ],
        [
            'site/**/*.test.js',
            'mayNotRise' => ['a test that is left out' => '/\b(?:test|it|describe)\.(?:skip|only|fixme|fail|todo)\b/'],
            'mayNotFall' => ['expect' => '/\bexpect(?:\.soft|\.poll)?\s*\(/'],
        ],
    ],

    // Lines that a pull request adds: [patterns of paths, regular expression, what a hit is called].
    // A pattern that starts with "!" leaves paths out. A test may hold a made-up address or folder.
    'addedLines' => [
        ['**', '/-----BEGIN [A-Z ]*PRIVATE KEY-----/', 'a private key'],
        ['**', '/\b(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{30,}|\bgithub_pat_[A-Za-z0-9_]{40,}/', 'a token of GitHub'],
        ['**', '/\bsk-ant-[A-Za-z0-9_-]{20,}|\bsk-[A-Za-z0-9]{32,}/', 'a key of an AI service'],
        ['**', '/\bAKIA[0-9A-Z]{16}\b|\bxox[baprs]-[A-Za-z0-9-]{10,}/', 'a key of a cloud service'],
        ['**', '/\beyJ[A-Za-z0-9_-]{15,}\.eyJ[A-Za-z0-9_-]{15,}\./', 'a signed token'],
        [['**', '!tests/**', '!e2e/**'], '#(?:/home/|/Users/|/media/|/mnt/|[A-Za-z]:\\\\Users\\\\)[A-Za-z0-9._-]+#', 'a path on the computer of a person'],
        [
            ['**', '!tests/**', '!e2e/**'],
            '/\b(?!(?:127\.0\.0\.1|0\.0\.0\.0|192\.0\.2\.\d+|198\.51\.100\.\d+|203\.0\.113\.\d+|10\.0\.0\.\d+|192\.168\.\d+\.\d+)\b)(?:\d{1,3}\.){3}\d{1,3}\b/',
            'an address of a machine',
        ],
        ['**', '/\b(?:curl|wget)\b[^|\n]*\|\s*(?:sudo\s+)?(?:ba|z|da)?sh\b/', 'a command that fetches a program and runs it'],
        // A page of the website is Markdown that may hold HTML. The README, the changelog, the roadmap and
        // the documents are read into pages too.
        ['site/**/*.md', '/<\s*(?:script|iframe|object|embed|form|link|meta|base)\b|\bjavascript:/i', 'HTML that runs or loads something, in a page of the website'],
        ['docs/**', '/<\s*(?:script|iframe|object|embed|form|link|meta|base)\b|\bjavascript:/i', 'HTML that runs or loads something, in a page of the website'],
        ['*.md', '/<\s*(?:script|iframe|object|embed|form|link|meta|base)\b|\bjavascript:/i', 'HTML that runs or loads something, in a page of the website'],
    ],

    // In these paths a link to a site that no file of the repository links to yet is red.
    // Names that no real site can have, such as shop.example and localhost, are no link.
    'newHosts' => ['**', '!tests/**', '!e2e/**'],

    // More new lines of library code than this are too many to review well in one piece.
    'largest' => ['paths' => ['src/**', 'resources/app.js', 'resources/app.css'], 'lines' => 800],

    // The reviewers: fresh sessions of a model that can only read. A pull request needs the approval of each.
    // Each one gets the text for every review and then its own task. Two models: what one misses, the other
    // may see. The budget is in dollars as the program counts them, and the time is in seconds.
    'everyReview' => '.github/review-briefs/every-review.md',
    'reviewers' => [
        ['name' => 'correctness', 'brief' => '.github/review-briefs/correctness.md', 'model' => 'claude-opus-5-5', 'effort' => 'high', 'budget' => 4.0, 'seconds' => 1200],
        ['name' => 'safety', 'brief' => '.github/review-briefs/safety.md', 'model' => 'claude-fable-5-2', 'effort' => 'high', 'budget' => 4.0, 'seconds' => 1200],
    ],
];
