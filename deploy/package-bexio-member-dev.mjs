import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const output = resolve(process.argv[2] ?? '');
if (!output.startsWith('C:\\SVS-Private\\clubunio-bexio-dev-')) throw new Error('Private DEV package path required');
const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
const baseline = '2e3cfa7e';
const requested = process.argv[3] ?? '69a4670a';
if (!/^[a-f0-9]{7,40}$/.test(requested)) throw new Error('Reviewed commit required');
const target = git('rev-parse', '--verify', requested + '^{commit}').trim();
const normalized = (s) => s.replace(/\r\n/g, '\n').replaceAll('clubora.', 'clubunio.');
const digest = (s) => createHash('sha256').update(s).digest('hex');
const paths = git('diff', '--name-only', baseline, target, '--', 'app', 'config', 'database', 'lang', 'resources', 'routes').trim().split('\n');
const files = paths.map((path) => {
  if (!/^(app\/ClubUnio\/|config\/clubunio-bexio-|database\/clubunio\/2026_11_28_|lang\/(de|en)\/bexio_|resources\/views\/clubunio\/|routes\/console\.php$)/.test(path)
      || path.includes('..') || !path.endsWith('.php')) throw new Error('Unexpected release file');
  let previous = null;
  try { previous = normalized(git('show', `${baseline}:${path}`)); } catch {}
  const content = normalized(git('show', `${target}:${path}`));
  const destination = join(output, 'payload', ...path.split('/'));
  if (!destination.startsWith(output + sep)) throw new Error('Invalid destination');
  mkdirSync(dirname(destination), { recursive: true });
  writeFileSync(destination, content);
  return { path, before: previous === null ? null : digest(previous), after: digest(content) };
});
writeFileSync(join(output, 'manifest.json'), JSON.stringify({ baseline, target, files }, null, 2) + '\n');
writeFileSync(join(output, 'paths.txt'), files.map((f) => f.path).join('\n') + '\n');
console.log(JSON.stringify({ files: files.length, baseline, target }));
