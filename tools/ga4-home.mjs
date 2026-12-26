/** One private snapshot for the launch verification. Never print report contents. */
import { readFileSync, writeFileSync } from 'node:fs';
import { articleData, articleSection, articleWindow } from './ga4/home-articles.mjs';
import { getToken, loadAccount } from './ga4/google.mjs';

async function verify() {
  const range = articleWindow(new Date(), true);
  if (!range || range.days !== 1 || !process.argv[2]) throw Error();
  const { sites } = JSON.parse(readFileSync(new URL('./ga4-sites.json', import.meta.url)));
  const data = await articleData(await getToken(loadAccount()), sites.find(s=>s.hub), range, true);
  writeFileSync(process.argv[2], articleSection(data, true), { mode: 0o600 });
}
verify().catch(() => {
  console.error('Could not prepare the private homepage check.');
  process.exitCode = 1;
});
