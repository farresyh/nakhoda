const test = require('node:test');
const assert = require('node:assert/strict');
const { load } = require('./recording-loader.cjs');

const { calculateBscQuote, scoreCFF, scorePR1, scorePR2 } = load('src/lib/tools/bsc.ts');
const { calculateCashValue } = load('src/lib/tools/cashValue.ts');
const { calculateGaji } = load('src/lib/tools/gaji.ts');
const { calculateHibah } = load('src/lib/tools/hibah.ts');
const { calculateFamilySurvival } = load('src/lib/tools/familySurvival.ts');
const { calculateARBScale, calculateEstateCost } = load('src/lib/tools/estateCost.ts');
const { calculateTaxRelief, getRateFromIncome } = load('src/lib/tools/taxRelief.ts');
const { calculateDameMetrics, freshDameState, updateDameTapStrategy } = load('src/lib/tools/dame.ts');

test('BSC Calculator scores KPI tiers and adjusted commission accurately', () => {
  assert.equal(scoreCFF(0).score, 0);
  assert.equal(scoreCFF(1).score, 1);
  assert.equal(scoreCFF(2).score, 1);
  assert.equal(scoreCFF(3).score, 1.25);
  assert.equal(scoreCFF(4).score, 1.5);

  assert.equal(scorePR1(95).score, 1.5);
  assert.equal(scorePR1(92.5).score, 1.25);
  assert.equal(scorePR1(90).score, 1);
  assert.equal(scorePR1(85).score, 0.75);
  assert.equal(scorePR1(84.9).score, 0);

  assert.equal(scorePR2(90).score, 1.5);
  assert.equal(scorePR2(85).score, 1.25);
  assert.equal(scorePR2(80).score, 1);
  assert.equal(scorePR2(75).score, 0.75);
  assert.equal(scorePR2(74.9).score, 0);

  const q = calculateBscQuote({
    ace: 10000,
    cases: 4,
    pr1: 95,
    pr2: 90,
    hasComplaints: false,
    cpdDone: true,
  });
  // 1.5*0.2 + 1.5*0.25 + 1.5*0.3 + 1*0.1 + 1*0.15 = 0.3 + 0.375 + 0.45 + 0.1 + 0.15 = 1.375
  assert.equal(q.bscScore, 1.375);
  assert.equal(q.baseComm, 3200);
  assert.equal(q.adjComm, 4400);
  assert.equal(q.diff, 1200);
  assert.equal(q.isSurplus, true);
  assert.equal(q.currentTierIdx, 3);
});

test('Cash Value Calculator applies 40% BNM rule and detects invalid year ranges', () => {
  const valid = calculateCashValue({ monthly: 200, startYear: 2020, endYear: 2024 });
  assert.equal(valid.isInvalidRange, false);
  assert.equal(valid.years, 5);
  assert.equal(valid.totalPaid, 12000);
  assert.equal(valid.cashValue, 4800);

  const invalid = calculateCashValue({ monthly: 200, startYear: 2026, endYear: 2024 });
  assert.equal(invalid.isInvalidRange, true);
  assert.equal(invalid.years, 0);
  assert.equal(invalid.cashValue, 0);
});

test('Gaji Calculator computes net income percentage and 40% threshold status', () => {
  assert.deepEqual(calculateGaji({ pendapatan: 0, potongan: 0, tambahan: 0 }), {
    bersih: 0,
    pct: 0,
    status: { label: 'Menunggu Input', color: 'light' },
  });

  const pass = calculateGaji({ pendapatan: 5000, potongan: 2000, tambahan: 1000 });
  assert.equal(pass.bersih, 2000);
  assert.equal(pass.pct, 40);
  assert.equal(pass.status.label, 'Layak');

  const fail = calculateGaji({ pendapatan: 5000, potongan: 2500, tambahan: 600 });
  assert.equal(fail.bersih, 1900);
  assert.equal(fail.status.label, 'Tak Layak');
});

test('Hibah Calculator enforces retirement cap at age 60 and clamps negative net hibah to zero', () => {
  const capped = calculateHibah({
    age: 57,
    status: 'married',
    monthlyIncome: 5000,
    homeLoan: 0,
    carLoan: 0,
    otherDebts: 0,
    savings: 0,
    existingCoverage: 0,
  });
  assert.equal(capped.years, 3);
  assert.equal(capped.capped, true);
  assert.equal(capped.hibah, 180000);

  const retired = calculateHibah({
    age: 62,
    status: 'married_5',
    monthlyIncome: 5000,
    homeLoan: 100000,
    carLoan: 0,
    otherDebts: 0,
    savings: 150000,
    existingCoverage: 0,
  });
  assert.equal(retired.isRetired, true);
  assert.equal(retired.years, 0);
  assert.equal(retired.hibah, 0);
});

test('Family Survival Calculator handles infinite stability and critical threshold', () => {
  const infinite = calculateFamilySurvival({
    spouseIncome: 4000,
    living: 2500,
    school: 300,
    otherExp: 200,
    homeLoan: 1000,
    carLoan: 0,
    ptptn: 0,
    creditCard: 0,
    personalLoan: 0,
    otherDebt: 0,
    savings: 10000,
    epf: 10000,
  });
  assert.equal(infinite.shortfall, 0);
  assert.equal(infinite.months, 9999);
  assert.equal(infinite.level, 'stable');

  const critical = calculateFamilySurvival({
    spouseIncome: 0,
    living: 3000,
    school: 0,
    otherExp: 0,
    homeLoan: 5000,
    carLoan: 0,
    ptptn: 0,
    creditCard: 0,
    personalLoan: 0,
    otherDebt: 0,
    savings: 10000,
    epf: 5000,
  });
  assert.equal(critical.netSavings, 10000);
  assert.equal(critical.months, 3);
  assert.equal(critical.level, 'critical');
});

test('Estate Cost Calculator computes ARB statutory slabs and channel recommendation', () => {
  // 25k*5% + 225k*4% + 250k*3% + 500k*2% = 1250 + 9000 + 7500 + 10000 = 27750
  assert.equal(calculateARBScale(1000000), 27750);

  const jkptg = calculateEstateCost({ estateValue: 1500000, hasImmovable: true, hasDispute: false });
  assert.equal(jkptg.recommendedChannel, 'JKPTG (Pusaka Kecil)');

  const arb = calculateEstateCost({ estateValue: 500000, hasImmovable: false, hasDispute: false });
  assert.equal(arb.recommendedChannel, 'Amanah Raya Berhad (ARB)');

  const highCourt = calculateEstateCost({ estateValue: 6000000, hasImmovable: true, hasDispute: false });
  assert.equal(highCourt.recommendedChannel, 'Mahkamah Tinggi Sivil');
});

test('Tax Relief Calculator caps life/medical reliefs by scheme and computes net cost', () => {
  assert.equal(getRateFromIncome(5000), 0);
  assert.equal(getRateFromIncome(85000), 19);
  assert.equal(getRateFromIncome(2500000), 30);

  const pension = calculateTaxRelief({
    employmentStatus: 'gov_pension',
    includeIndividualRelief: true,
    frequency: 'monthly',
    lifeContribution: 800, // 9600/yr -> capped 7000
    medicalContribution: 500, // 6000/yr -> capped 4000
    taxMode: 'bracket',
    taxBracketRate: 19,
    taxableIncome: 0,
  });
  assert.equal(pension.eligibleLifeRelief, 7000);
  assert.equal(pension.eligibleMedRelief, 4000);
  assert.equal(pension.totalEligibleRelief, 20000);
  assert.equal(pension.annualTaxSavings, 3800);

  const privateScheme = calculateTaxRelief({
    employmentStatus: 'gov_kwsp_private',
    includeIndividualRelief: false,
    frequency: 'annual',
    lifeContribution: 5000,
    medicalContribution: 4000,
    taxMode: 'income',
    taxBracketRate: 0,
    taxableIncome: 85000,
  });
  assert.equal(privateScheme.maxLifeLimit, 3000);
  assert.equal(privateScheme.totalEligibleRelief, 7000);
  assert.equal(privateScheme.effectiveTaxRate, 19);
});

test('DAME Strategy calculates 12-month + education gap and clamps myPusaka asset tap', () => {
  const s = freshDameState();
  s.protection = { monthly: 5000, asset: 20000 };
  s.assets = [{ type: 'ASB', value: 40000 }];
  s.education = [{ name: 'Anak 1', age: 5, uniAge: 18, target: 100000 }];

  const metrics = calculateDameMetrics(s);
  assert.equal(metrics.annual, 60000);
  assert.equal(metrics.totalEducation, 100000);
  assert.equal(metrics.totalAssets, 40000);
  assert.equal(metrics.totalNeed, 160000);
  assert.equal(metrics.gap, 120000);

  const tapped = updateDameTapStrategy([], 'ASB', 99999, 40000);
  assert.equal(tapped.allocate, 40000);
  assert.equal(tapped.takaful, 500000);

  const cleared = updateDameTapStrategy(tapped.taps, 'ASB', 0, 40000);
  assert.equal(cleared.allocate, 0);
  assert.equal(cleared.takaful, 0);
});
