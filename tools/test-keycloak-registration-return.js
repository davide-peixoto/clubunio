import assert from 'node:assert/strict';
import vm from 'node:vm';
import fs from 'node:fs';
const code = fs.readFileSync('deploy/keycloak/themes/clubunio/login/resources/js/clubunio-registration-return-v1.js', 'utf8');
let checks = 0;
function run(href, {info = true, loading = false} = {}) {
  let result = null, ready;
  const context = {URL, Set, window: {location: {href: 'https://auth.clubunio.com/realms/clubunio/login-actions/action-token', replace: value => {result = value;}}},
    document: {readyState: loading ? 'loading' : 'complete', getElementById: id => info && id === 'kc-info-message' ? {querySelectorAll: () => [{href}]} : null,
      addEventListener: (event, callback) => {assert.equal(event, 'DOMContentLoaded');ready = callback;}}};
  vm.runInNewContext(code, context);
  if (loading) {assert.equal(result, null);ready();}
  checks++;
  return result;
}
for (const origin of ['https://dev.clubunio.ch','https://stage.clubunio.com','https://app.clubunio.com']) {
  const target = origin+'/vereinslogin/oidc/callback';
  assert.equal(run(target),target);assert.equal(run(target,{loading:true}),target);
}
for (const target of ['https://evil.invalid/vereinslogin/oidc/callback','http://stage.clubunio.com/vereinslogin/oidc/callback',
 'https://stage.clubunio.com/vereinslogin/oidc/callback?code=secret','https://stage.clubunio.com/vereinslogin/oidc/callback#token',
 'https://user@stage.clubunio.com/vereinslogin/oidc/callback','https://stage.clubunio.com/other',
 'https://auth.clubunio.com/realms/clubunio/login-actions/action-token?key=synthetic','javascript:alert(1)']) assert.equal(run(target),null);
assert.equal(run('https://stage.clubunio.com/vereinslogin/oidc/callback',{info:false}),null);
console.log(JSON.stringify({checks,passed:true,live_requests:0}));
