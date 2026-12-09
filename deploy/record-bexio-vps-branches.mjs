import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import { resolve, dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const folder = resolve(process.argv[2] ?? '');
if (folder !== 'C:\\SVS-Private\\clubunio-bexio-dev-20261130') throw new Error('Reviewed artifact folder required');
const git = (args, options = {}) => execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'], ...options });
const canonical = git(['rev-parse', 'HEAD']).trim();
git(['fetch', 'origin', 'stage', 'prod']);
const commits = {};
for (const env of ['stage', 'prod']) {
  const previous = git(['rev-parse', `origin/${env}`]).trim();
  const manifest = JSON.parse(readFileSync(join(folder, env === 'stage' ? 'vps-manifest.json' : 'prod-manifest.json'), 'utf8'));
  const index = join(folder, `git-${env}-v2.index`);
  if (existsSync(index)) throw new Error('Existing private index requires review');
  const environment = { ...process.env, GIT_INDEX_FILE: index };
  git(['read-tree', previous], { env: environment });
  const write = (path, content) => {
    if (path.includes('..') || path.startsWith('.env') || path.startsWith('storage/')) throw new Error('Forbidden Git path');
    const blob = git(['hash-object', '-w', '--stdin'], { input: content }).trim();
    git(['update-index', '--add', '--cacheinfo', `100644,${blob},${path}`], { env: environment });
  };
  const supplemental = git(['diff', '--name-only', '2e3cfa7e', canonical, '--', 'README.md', 'deploy', 'tests']).trim().split('\n').filter(Boolean);
  for (const path of supplemental) {
    const ref = env === 'stage' && path === 'tests/Feature/MobileCommunicationTest.php' ? 'e03ca589' : canonical;
    write(path, git(['show', `${ref}:${path}`]));
  }
  for (const item of manifest.files) {
    write(item.path, readFileSync(join(folder, item.payload ?? `vps-payload/${item.path}`)));
  }
  if (env === 'prod') {
    for (const path of ['app/ClubUnio/Mobile/MobileAccess.php', 'app/ClubUnio/Mobile/MobileMemberData.php']) {
      const actual = readFileSync(join(folder, 'prod-retained-api', path), 'utf8').replace(/\r\n/g, '\n');
      let expected = git(['show', `cff591af:${path}`]).replace(/\r\n/g, '\n').replaceAll('clubora.', 'clubunio.');
      if (path.endsWith('MobileMemberData.php')) {
        expected = git(['show', `${previous}:${path}`]).replace(/\r\n/g, '\n').replaceAll('clubora.', 'clubunio.');
        const needle = 'app(MobileAccess::class)->admin($actor, $tenant)';
        if (expected.split(needle).length !== 3) throw new Error('Unexpected previous dossier permissions');
        expected = expected.replaceAll(needle, 'app(MobileAccess::class)->canViewAllInvoices($actor, $tenant)');
      }
      if (actual !== expected) throw new Error('Unreviewed retained API source');
      write(path, actual);
    }
  }
  const tree = git(['write-tree'], { env: environment }).trim();
  const commit = git(['commit-tree', tree, '-p', previous, '-p', canonical], {
    input: `Promote verified Bexio code/schema to ${env.toUpperCase()} preserving runtime variants\n`,
  }).trim();
  git(['merge-base', '--is-ancestor', previous, commit]);
  git(['update-ref', `refs/heads/codex/bexio-${env}-20261130-v2`, commit, '0'.repeat(40)]);
  commits[env] = { previous, commit, canonical, runtime_files: manifest.files.length };
}
writeFileSync(join(folder, 'git-promotions.json'), JSON.stringify(commits, null, 2) + '\n');
console.log(JSON.stringify(commits));
