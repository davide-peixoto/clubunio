import { build } from 'esbuild';
await build({ entryPoints: ['resources/js/platform-owner.jsx'], bundle: true, minify: true,
    format: 'esm', target: 'es2020', outfile: 'public/js/clubunio-owner.js',
    define: { 'process.env.NODE_ENV': '"production"' }, legalComments: 'eof' });
