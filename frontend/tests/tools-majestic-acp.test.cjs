const test = require('node:test');
const assert = require('node:assert/strict');
const { load } = require('./recording-loader.cjs');
const { estimateMajesticAcp } = load('src/lib/tools/majesticAcp.ts');
const { canUseMajesticAcp, MAJESTIC_ACP_MODULE } = load('src/lib/tools/majesticAcpAccess.ts');

test('mirrors the authorized module and requires both opt-ins for active agency profiles', () => {
  assert.equal(MAJESTIC_ACP_MODULE.key, 'majestic_acp');
  const organization = { enabled_modules: ['jw_calculators', 'majestic_acp'] };
  const agent = { role: 'agent', status: 'active', must_change_password: false, organization_id: 1, organization };
  assert.equal(canUseMajesticAcp(agent), true);
  assert.equal(canUseMajesticAcp({ ...agent, role: 'leader' }), true);
  for (const blocked of [
    null,
    { ...agent, role: 'platform_admin' },
    { ...agent, role: 'operator' },
    { ...agent, status: 'inactive' },
    { ...agent, must_change_password: true },
    { ...agent, organization_id: null },
    { ...agent, organization: null },
    ...[undefined, null, [], ['jw_calculators'], ['majestic_acp'], 'jw_calculators,majestic_acp'].map(enabled_modules => ({ ...agent, organization: { enabled_modules } })),
  ]) assert.equal(canUseMajesticAcp(blocked), false);
});

test('official FWD 5Pay20 brochure fixture, annual base RM42,000, not total caruman RM60,000', () => {
  const { result } = estimateMajesticAcp('5pay20', '42000');
  assert.equal(result.annualBase, 42000);
  assert.deepEqual(result.bands.map(({from,to,percent,annualRounded})=>[from,to,percent,annualRounded]), [
    [1,1,0,0], [2,5,5,2100], [6,10,10,4200], [11,15,15,6300], [16,20,20,8400],
  ]);
  assert.equal(result.totalRounded, 102900);
});

for (const [id, last, exact, total] of [
  ['5pay20', 20, [[1,1,0,0],[2,5,5,61.73],[6,10,10,123.46],[11,15,15,185.18],[16,20,20,246.91]], 3024.67],
  ['10pay25',25, [[1,1,0,0],[2,5,10,123.46],[6,10,15,185.18],[11,15,25,308.64],[16,20,35,432.10],[21,25,45,555.55]], 7901.18],
  ['20pay30',30, [[1,1,0,0],[2,5,20,246.91],[6,10,25,308.64],[11,15,35,432.10],[16,20,45,555.55],[21,25,55,679.01],[26,30,65,802.46]], 14876.45],
]) test('standalone exact yearly bands and total: ' + id, () => {
  const { result } = estimateMajesticAcp(id, '1234.56');
  assert.equal(result.years,last);
  assert.deepEqual(result.bands.map(({from,to,percent,annualRounded})=>[from,to,percent,annualRounded]), exact);
  assert.equal(result.totalRounded, total);
  assert.ok(!Object.hasOwn(result,'endingFundRounded'));
});

test('reject missing, fabricated and ambiguous input. Round aggregate after summing the exact schedule', () => {
  for (const id of ['', 'other', '__proto__']) assert.equal(estimateMajesticAcp(id,'42000').error,'plan');
  for (const n of ['', '0', '-1', 'NaN', '1000000.01', '42,000', '1e3', '1.0002']) assert.equal(estimateMajesticAcp('5pay20',n).error,'annualBase');
  const {result} = estimateMajesticAcp('5pay20','100.10');
  assert.deepEqual(result.bands.map(row=>row.annualRounded),[0,5.01,10.01,15.02,20.02]);
  assert.equal(result.totalRounded,245.25);
  assert.equal(estimateMajesticAcp('20pay30','1000000').result.totalRounded,12050000);
});
