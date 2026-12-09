import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const output = resolve(process.argv[2] ?? '');
if (!output.startsWith('C:\\SVS-Private\\clubunio-bexio-dev-20261130')) throw new Error('Reviewed private package required');
const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
const normalize = (s) => s.replace(/\r\n/g, '\n').replaceAll('clubora.', 'clubunio.');
const sha = (s) => createHash('sha256').update(s).digest('hex');
const source = 'e03ca58962d9f3da2f3b8e44187373ae406c4f35';
const paths = git('diff', '--name-only', '2e3cfa7e', source, '--', 'app', 'config', 'database', 'lang', 'resources', 'routes').trim().split('\n');
if (paths.length !== 41) throw new Error('Unexpected scope');
const overrides = new Map([
  ['app/ClubUnio/Resources/MemberResource/Pages/ViewMember.php', 'fc778410da890caec40118167b912dd3a647a5b3ea0f26d6015d80ec55056f9a'],
  ['routes/console.php', '2ff52e4d9b44808e7048fc89761775e29a22b7a64c7f6d6be53941ba1a90f180'],
]);
const files = paths.map((path) => {
  if (path.includes('..') || !/^(app\/ClubUnio\/|config\/clubunio-bexio-|database\/clubunio\/2026_11_28_|lang\/(de|en)\/bexio_|resources\/views\/clubunio\/|routes\/console\.php$)/.test(path)) throw new Error('Unexpected file');
  let before = null;
  try { before = sha(normalize(git('show', `2e3cfa7e:${path}`))); } catch {}
  let content = normalize(git('show', `${source}:${path}`));
  if (overrides.has(path)) {
    const current = normalize(readFileSync(join(output, 'variants', path), 'utf8'));
    if (sha(current) !== overrides.get(path)) throw new Error('Unreviewed variant');
    before = sha(current);
    if (path.endsWith('ViewMember.php')) {
      if (current.split('BexioBillingRecipientAction').length !== 3) throw new Error('Unexpected member actions');
      content = current.replaceAll('BexioBillingRecipientAction', 'BexioMemberContactAction');
    } else {
      const start = content.indexOf("Artisan::command('clubunio:bexio-contacts");
      const end = content.indexOf("Artisan::command('clubunio:campaign-work", start);
      if (start < 0 || end < 0 || current.includes("Artisan::command('clubunio:bexio-contacts")) throw new Error('Unexpected schedule');
      const commands = content.slice(start, end);
      content = current.replace('use App\\ClubUnio\\Services\\BexioReconciliationService;',
        'use App\\ClubUnio\\Services\\BexioReconciliationService;\nuse App\\ClubUnio\\Services\\BexioContactSyncService;\nuse App\\ClubUnio\\Services\\BexioInvoiceImportWorkService;')
        .replace("Artisan::command('clubunio:campaign-work", commands + "Artisan::command('clubunio:campaign-work");
    }
  }
  const to = join(output, 'vps-payload', path);
  mkdirSync(dirname(to), { recursive: true });
  writeFileSync(to, content);
  return { path, before, after: sha(content) };
});
writeFileSync(join(output, 'vps-manifest.json'), JSON.stringify({ source, files }, null, 2) + '\n');
// PROD received this independent, completed office-permission correction during rollout.
const mobilePath = 'app/ClubUnio/Mobile/MobileInvoiceController.php';
const prodBefore = normalize(readFileSync(join(output, 'variants', 'prod-MobileInvoiceController.php'), 'utf8'));
if (sha(prodBefore) !== 'a9408d3c49d0067415ed7fbdc14152c540ce95931695dd22ac603c23386c811a') throw new Error('Unexpected PROD mobile variant');
const prodMobile = normalize(git('show', `cff591af:${mobilePath}`));
const mobileDestination = join(output, 'prod-mobile', mobilePath);
mkdirSync(dirname(mobileDestination), { recursive: true });
writeFileSync(mobileDestination, prodMobile);
const prodFiles = files.map((file) => file.path === mobilePath
  ? { ...file, before: sha(prodBefore), after: sha(prodMobile), payload: 'prod-mobile/' + mobilePath }
  : file);
writeFileSync(join(output, 'prod-manifest.json'), JSON.stringify({ source, retained_commit: 'cff591af', files: prodFiles }, null, 2) + '\n');
console.log(JSON.stringify({ files: files.length, preserved_variants: [...overrides.keys()], source }));
