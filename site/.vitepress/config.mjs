import { existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { defineConfig } from 'vitepress';
import llmstxt from 'vitepress-plugin-llms';

const repository = 'https://github.com/RunIO-dev/runio-script-ui';
/** Where the site is published. The texts for AI assistants name their pages in full. */
export const address = 'https://script-ui.runio.dev';

// The README, the changelog, the roadmap and docs/on-one-page.md are read into pages. A link in
// them names a file of the repository ("examples/tools/coupon.php"). From this site it leads to
// GitHub, unless the file is a page here: then it stays on the site.
const pages = { 'CHANGELOG.md': '/changelog', 'ROADMAP.md': '/roadmap', 'docs/on-one-page.md': '/reference/on-one-page' };
const files = /^(?:examples|e2e|src|resources|tests|bin|site|docs)\/|^(?:README|LICENSE)(?:\.md)?(?:#|$)/;
function fromRepository(href) {
    // docs/on-one-page.md lies one folder down, so its links start with "../". A link may name
    // a heading of the file: that part goes along to wherever the file is.
    const [path, anchor = ''] = href.replace(/^\.\.\//, '').split(/(?=#)/);
    if (pages[path] !== undefined) {
        return { page: pages[path], anchor };
    }

    return files.test(path) ? { file: repository + '/blob/main/' + path + anchor } : null;
}

// Every file that the plugin for AI assistants wrote into the build: the pages as markdown, and the two lists.
function forAssistants(folder) {
    return readdirSync(folder, { withFileTypes: true }).flatMap((entry) => {
        const path = join(folder, entry.name);
        if (entry.isDirectory()) {
            return forAssistants(path);
        }

        return entry.name.endsWith('.md') || ['llms.txt', 'llms-full.txt'].includes(entry.name) ? [path] : [];
    });
}

// The version the site speaks about is the newest one the changelog names.
const version = /^## \[(\d+\.\d+\.\d+)\]/m.exec(readFileSync(new URL('../../CHANGELOG.md', import.meta.url), 'utf8'))?.[1];
if (!version) {
    throw new Error('CHANGELOG.md names no released version.');
}

export default defineConfig({
    lang: 'en-US',
    title: 'Script UI',
    description: 'Turn one PHP script into an internal tool with a web page. No HTML, no JavaScript, no controller.',
    // Not pages: the tools that the pages show, the diagrams and texts that the pages read in, and the notes for whoever works on the site.
    srcExclude: ['samples/**', 'diagrams/**', 'tools/**', 'README.md'],
    // The tutorials name the address of the server on the reader's own computer.
    ignoreDeadLinks: [/^https?:\/\/localhost/],
    vite: {
        plugins: [
            // For AI assistants that read the site: llms.txt lists the pages, llms-full.txt holds all of
            // them, and every page is there as markdown next to its HTML ("/guide/safety.md").
            llmstxt({
                domain: address,
                // Nothing on a page is hidden from the people who read it, a hint for machines included.
                injectLLMHint: false,
                // The page of all diagrams is pictures. As markdown it holds their captions and nothing else.
                ignoreFiles: ['diagrams.md'],
                customTemplateVariables: {
                    title: 'Script UI',
                    description: 'runio/script-ui turns one PHP script into an internal tool with a web page. The script calls functions such as text(), table() and button() from top to bottom, and it runs again on every interaction.',
                    details: `To write a tool, read [Script UI on one page](${address}/reference/on-one-page.md) first. It has the rules, every function with its arguments and one whole tool, and the tests of the library hold it against the code. A function that is not on that page does not exist.`,
                },
            }),
        ],
    },
    head: [
        ['link', { rel: 'icon', href: '/favicon.svg', type: 'image/svg+xml' }],
        ['meta', { name: 'theme-color', content: '#1b64be' }],
    ],
    markdown: {
        config(md) {
            md.core.ruler.push('repository-links', (state) => {
                for (const token of state.tokens) {
                    for (const child of token.children ?? []) {
                        const target = child.type === 'link_open' ? fromRepository(child.attrGet('href') ?? '') : null;
                        if (target) {
                            child.attrSet('href', target.page ? target.page + target.anchor : target.file);
                        }
                    }
                }
            });
        },
    },
    // The markdown of the pages is made from their sources, where a link still stands as it was
    // written. "/guide/safety" has no ending, and the web server answers 404 to that. A link of the
    // README still names a file of the repository. Here both get the full address they lead to.
    buildEnd({ outDir }) {
        const full = (target) => {
            const [path, anchor = ''] = target.split(/(?=#)/);
            const known = fromRepository(target);
            if (known) {
                return known.file ?? address + known.page + '.md' + known.anchor;
            }
            if (!path.startsWith('/')) {
                return target;
            }
            // A page: "/guide/safety" and "/examples/" are "/guide/safety.md" and "/examples.md" here.
            const page = path.replace(/\/$/, '') + '.md';

            return address + (/\.[a-z0-9]+$/i.test(path) || !existsSync(join(outDir, page)) ? path : page) + anchor;
        };

        for (const file of forAssistants(outDir)) {
            const text = readFileSync(file, 'utf8');
            // Code stays as it is: what stands between two fences is every second part. A link is
            // written as markdown, or as HTML where a page needs an attribute that markdown has not.
            const turned = text.split(/^(```[\s\S]*?^```)$/m).map((part, i) => (i % 2 === 1
                ? part
                : part.replace(/(\]\(|href=")([^)"\s]+)/g, (all, open, target) => open + full(target)))).join('');
            if (turned !== text) {
                writeFileSync(file, turned);
            }
        }
    },
    themeConfig: {
        logo: '/favicon.svg',
        nav: [
            { text: 'What it is for', link: '/guide/what-it-is-for' },
            { text: 'Tutorials', link: '/tutorials/first-tool' },
            { text: 'Examples', link: '/examples/' },
            { text: 'Diagrams', link: '/diagrams' },
            { text: version, items: [
                { text: 'What changed', link: '/changelog' },
                { text: 'What comes next', link: '/roadmap' },
                { text: 'Packagist', link: 'https://packagist.org/packages/runio/script-ui' },
            ] },
        ],
        sidebar: [
            { text: 'Understand it', items: [
                { text: 'What it is for', link: '/guide/what-it-is-for' },
                { text: 'How it works', link: '/guide/how-it-works' },
                { text: 'Safety and limits', link: '/guide/safety' },
                { text: 'With an AI assistant', link: '/guide/ai-assistant' },
            ] },
            { text: 'Tutorials', items: [
                { text: '1. Your first tool', link: '/tutorials/first-tool' },
                { text: '2. A tool that changes data', link: '/tutorials/change-data' },
                { text: '3. Inside your application', link: '/tutorials/your-application' },
                { text: '4. A table of 100,000 rows', link: '/tutorials/big-table' },
                { text: '5. A task that takes long', link: '/tutorials/long-task' },
            ] },
            { text: 'Look things up', items: [
                { text: 'Examples', link: '/examples/' },
                { text: 'On one page', link: '/reference/on-one-page' },
                { text: 'All functions', link: '/reference/functions' },
                { text: 'All diagrams', link: '/diagrams' },
                { text: 'What changed', link: '/changelog' },
                { text: 'What comes next', link: '/roadmap' },
            ] },
        ],
        socialLinks: [{ icon: 'github', link: repository }],
        search: { provider: 'local' },
        outline: [2, 3],
        editLink: {
            // VitePress hands this function to the browser as text, so it can use nothing from outside itself.
            // Pages whose text lives somewhere else in the repository lead there.
            pattern: ({ filePath }) => {
                const sources = { 'reference/functions.md': 'src/functions.php', 'reference/on-one-page.md': 'docs/on-one-page.md', 'roadmap.md': 'ROADMAP.md', 'changelog.md': 'CHANGELOG.md' };

                return 'https://github.com/RunIO-dev/runio-script-ui/edit/main/' + (sources[filePath] ?? 'site/' + filePath);
            },
            text: 'Edit this page on GitHub',
        },
        footer: { message: 'Released under the MIT License.', copyright: 'runio/script-ui ' + version },
    },
});
