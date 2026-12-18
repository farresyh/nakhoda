const test = require('node:test');
const assert = require('node:assert/strict');
const { load } = require('./recording-loader.cjs');
const { estimateMajesticAcp } = load('src/lib/tools/majesticAcp.ts');
const { canUseMajesticAcp, MAJESTIC_ACP_MODULE, calculatorView } = load('src/lib/tools/majesticAcpAccess.ts');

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

test('new server decision grants ACP alone and overrides old organization fallback; missing profile still denies', () => {
  const leader = { role: 'leader', status: 'active', must_change_password: false, organization_id: 1, organization: { enabled_modules: [] }, capabilities: { majestic_acp: true } };
  assert.equal(canUseMajesticAcp(leader), true);
  assert.equal(canUseMajesticAcp({ ...leader, must_change_password: true }), false);
  assert.equal(canUseMajesticAcp({ ...leader, organization: null }), false);
  assert.equal(canUseMajesticAcp({ ...leader, role: 'platform_admin' }), false);
  assert.equal(canUseMajesticAcp({ ...leader, capabilities: { majestic_acp: false }, organization: { enabled_modules: ['jw_calculators', 'majestic_acp'] } }), false);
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

test('monthly base RM180 annualizes to RM2,160 with identical 20Pay30 bands and exact total', () => {
  const fromMonthly = estimateMajesticAcp('20pay30', '180', 'monthly').result;
  const fromAnnual = estimateMajesticAcp('20pay30', '2160', 'annual').result;
  assert.equal(fromMonthly.enteredBase, 180);
  assert.equal(fromMonthly.frequency, 'monthly');
  assert.equal(fromMonthly.annualBase, 2160);
  assert.equal(fromMonthly.payYears, 20);
  assert.equal(fromMonthly.years, 30);
  assert.deepEqual(fromMonthly.bands, fromAnnual.bands);
  assert.deepEqual(fromMonthly.bands.map(({ from, to, annualRounded }) => [from, to, annualRounded]), [
    [1, 1, 0], [2, 5, 432], [6, 10, 540], [11, 15, 756], [16, 20, 972], [21, 25, 1188], [26, 30, 1404],
  ]);
  assert.equal(fromMonthly.totalRounded, 26028);
  assert.equal(fromMonthly.totalRounded, fromAnnual.totalRounded);
  assert.deepEqual(estimateMajesticAcp('20pay30', '2160').result, fromAnnual);
});

test('annualization uses integer cents and keeps term cutoffs for the shorter plans', () => {
  const { majesticBaseInputLimit } = load('src/lib/tools/majesticAcp.ts');
  assert.equal(majesticBaseInputLimit('annual'), 1000000);
  assert.equal(majesticBaseInputLimit('monthly'), 83333.33);
  assert.equal(estimateMajesticAcp('20pay30', '83333.33', 'monthly').result.annualBase, 999999.96);
  assert.equal(estimateMajesticAcp('20pay30', '83333.34', 'monthly').error, 'annualBase');
  assert.equal(estimateMajesticAcp('20pay30', '0.01', 'monthly').result.totalRounded, 1.45);
  for (const [id, payYears, years] of [['5pay20', 5, 20], ['10pay25', 10, 25]]) {
    const monthly = estimateMajesticAcp(id, '102.88', 'monthly').result;
    const annual = estimateMajesticAcp(id, '1234.56', 'annual').result;
    assert.equal(monthly.payYears, payYears);
    assert.equal(monthly.years, years);
    assert.equal(monthly.annualBase, annual.annualBase);
    assert.deepEqual(monthly.bands, annual.bands);
    assert.equal(monthly.totalRounded, annual.totalRounded);
  }
});

test('reject invalid contribution frequency or malformed monthly amounts instead of reinterpreting', () => {
  for (const frequency of ['weekly', '', '__proto__']) {
    assert.equal(estimateMajesticAcp('20pay30', '180', frequency).error, 'frequency');
  }
  for (const invalid of ['', '0', '-1', '180,00', '180.005', '1.8e2']) {
    assert.equal(estimateMajesticAcp('20pay30', invalid, 'monthly').error, 'annualBase');
  }
});

test('explicit ACP link fails closed on revoked access without changing unrelated JW deep links', () => {
  const leader = { role: 'leader', status: 'active', must_change_password: false, organization_id: 1, organization: { enabled_modules: [] } };
  const target = { ...leader, capabilities: { majestic_acp: true } };
  assert.equal(calculatorView(null, 'majestic_acp'), 'checking');
  assert.equal(calculatorView(target, 'majestic_acp'), 'acp-only');
  assert.equal(calculatorView(target, 'cash_value'), 'acp-only');
  assert.equal(calculatorView({...target, organization:{enabled_modules:['jw_calculators']}}, null), 'suite-acp');
  for (const mods of [[], ['jw_calculators']]) {
    const denied = { ...leader, organization: { enabled_modules: mods }, capabilities: { majestic_acp: false } };
    assert.equal(calculatorView(denied, 'majestic_acp'), 'acp-unavailable');
    assert.equal(calculatorView(denied, 'life_first'), 'legacy');
    assert.equal(calculatorView(denied, null), 'legacy');
  }
});
