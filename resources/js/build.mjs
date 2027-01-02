import { build } from 'esbuild';
import { readFileSync, readdirSync, writeFileSync } from 'node:fs';

// The picker and the server validate against the same fully qualified emoji sequences.
const emojiData = JSON.parse(readFileSync('node_modules/emojibase-data/en/data.json'));
const aliases = JSON.parse(readFileSync('node_modules/emojibase-data/en/shortcodes/emojibase.json'));
const palette = {};
for (const base of emojiData.filter(item => item.group != null).sort((a, b) => a.order - b.order)) {
    const keywords = [...new Set([...(base.tags || []), ...[aliases[base.hexcode]].flat()])].join(' ');
    palette[base.emoji] = [base.label, base.group, keywords, base.skins?.length ? 0 : null];
    for (const skin of base.skins || []) {
        palette[skin.emoji] = [skin.label, base.group, keywords, Array.isArray(skin.tone) ? -1 : skin.tone];
    }
}
writeFileSync('resources/dist/emoji.json', JSON.stringify(palette));

const { metafile } = await build({
    entryPoints: ['resources/js/editor.js', 'resources/js/realtime.js'],
    outdir: 'resources/dist',
    bundle: true,
    minify: true,
    metafile: true,
    target: 'es2022',
    plugins: [{
        name: 'editor-theme',
        setup(builder) {
            // Keep modern Crepe and ProseMirror declarations and generic font fallbacks.
            builder.onLoad({ filter: /node_modules\/.*\.css$/ }, ({ path }) => ({
                loader: 'css',
                contents: readFileSync(path, 'utf8')
                    .replace(/white-space: pre-wrap;\s*white-space: break-spaces;/g, 'white-space: break-spaces;')
                    .replace(/cursor: ew-resize;\s*cursor: col-resize;/g, 'cursor: col-resize;')
                    .replace(/max-height: min\(420px, 50vh\);\s*max-height: min\(420px, 50dvh\)/g, 'max-height: min(420px, 50dvh)')
                    .replaceAll('font-family: var(--crepe-font-code);', 'font-family: var(--crepe-font-code), monospace;')
                    .replace(/font-family: var\(--crepe-font-(default|title)\);/g, 'font-family: var(--crepe-font-$1), sans-serif;')
                    .replaceAll('letter-spacing: 0.1px;', 'letter-spacing: 0.007em;'),
            }));
        },
    }],
    define: {
        __VUE_OPTIONS_API__: 'false',
        __VUE_PROD_DEVTOOLS__: 'false',
        __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: 'false',
    },
    logLevel: 'info',
});

// Ship the licences of the packages actually included in the browser build.
const packages = new Set(['node_modules/emojibase-data']);
for (const output of Object.values(metafile.outputs)) {
    for (const file of Object.keys(output.inputs)) {
        const dir = file.match(/^.*node_modules\/(?:@[^/]+\/)?[^/]+/)?.[0];
        if (dir) packages.add(dir);
    }
}
const notices = new Map();
for (const dir of [...packages].sort()) {
    const { name, version } = JSON.parse(readFileSync(dir + '/package.json'));
    const file = readdirSync(dir).find(path => /^licen[cs]e(\.(md|txt))?$/i.test(path));
    if (!file) throw new Error('Missing licence for ' + name);
    const licence = readFileSync(dir + '/' + file, 'utf8').trim();
    if (!notices.has(licence)) notices.set(licence, []);
    notices.get(licence).push(name + '@' + version);
}
writeFileSync('resources/dist/LICENCES.txt',
    [...notices].map(([text, names]) => names.join(', ') + '\n\n' + text + '\n').join('\n'));
