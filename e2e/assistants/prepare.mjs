import { cpSync, existsSync, mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { APPLICATION, OWN_PROJECT, PROJECT, REPOSITORY, SOLUTIONS, TEMP } from './folders.mjs';

// Gets the project ready that the checks look at. playwright.config.mjs runs this before it
// starts the server.
//
// Without ASSISTANTS_PROJECT that project is built here: the small application, the hand-written
// tools, and the library as it lies in this repository. With it, the project is the one that
// an assistant worked in, and nothing of it is touched but the data.

if (PROJECT === OWN_PROJECT) {
    if (!existsSync(join(REPOSITORY, 'vendor/autoload.php'))) {
        throw new Error('Run "composer install" in the repository first.');
    }

    rmSync(OWN_PROJECT, { recursive: true, force: true });
    cpSync(APPLICATION, OWN_PROJECT, { recursive: true });

    for (const file of readdirSync(SOLUTIONS)) {
        cpSync(join(SOLUTIONS, file), join(OWN_PROJECT, 'tools', file));
    }

    // The library is not copied: the project loads it from the repository.
    mkdirSync(join(OWN_PROJECT, 'vendor'), { recursive: true });
    writeFileSync(
        join(OWN_PROJECT, 'vendor/autoload.php'),
        `<?php\n\nrequire ${JSON.stringify(join(REPOSITORY, 'vendor/autoload.php'))};\n`,
    );
} else if (!existsSync(join(PROJECT, 'public/index.php'))) {
    throw new Error(`ASSISTANTS_PROJECT names a folder without public/index.php: ${PROJECT}`);
}

// Every run starts with the data that the application ships with, and with no session and no
// uploaded file of an earlier run.
rmSync(join(PROJECT, 'var'), { recursive: true, force: true });
rmSync(TEMP, { recursive: true, force: true });
mkdirSync(TEMP, { recursive: true });
