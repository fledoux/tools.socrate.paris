import { mkdir, readFile, writeFile } from 'node:fs/promises';

const outdir = 'public/build';
await mkdir(outdir, { recursive: true });

for (const [source, file] of [
    ['bootstrap/dist/css/bootstrap.min.css', 'bootstrap.min.css'],
    ['jquery/dist/jquery.min.js', 'jquery.min.js'],
]) {
    const content = await readFile('node_modules/' + source, 'utf8');
    await writeFile(outdir + '/' + file, content.replace(/\/\*# sourceMappingURL=.*?\*\//g, ''));
}
