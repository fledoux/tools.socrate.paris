import './vendor-assets.mjs';
import { build } from 'esbuild';

await build({
    entryPoints: ['resources/js/dashboard.js', 'resources/js/knowledge-editor.js', 'resources/js/knowledge-tree.js'],
    outdir: 'public/build',
    bundle: true,
    minify: true,
    format: 'esm',
    target: ['es2022'],
    legalComments: 'linked',
    define: { 'process.env.NODE_ENV': '"production"' },
});

