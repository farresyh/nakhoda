const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { load } = require('./recording-loader.cjs');

const {
  buildLifeFirstPresets,
  calculateLifeFirstQuote,
  formatDisplayBirthDate,
  formatLifeFirstWhatsApp,
  normalizeCustomSumCovered,
  resolveLifeFirstAge,
  resolveLifeFirstBirthDate,
} = load('src/lib/tools/lifeFirst/engine.ts');

const { getAddRiderMonthly, LIFE_FIRST_RATES } = load('src/lib/tools/lifeFirst/rates.ts');

const sheetRows = JSON.parse(
  fs.readFileSync(path.resolve(__dirname, 'fixtures/life-first-sheet.json'), 'utf8')
);

test('rate table covers all 44 ages (17..60) for both female and male', () => {
  for (const gender of ['female', 'male']) {
    for (let age = 17; age <= 60; age++) {
      assert.ok(LIFE_FIRST_RATES[gender][age], `missing rate for ${gender} age ${age}`);
    }
  }
  assert.equal(sheetRows.length, 264);
});

test('all 264 official sheet rows match engine calculations within 1-sen rounding tolerance', () => {
  for (const expected of sheetRows) {
    const presets = buildLifeFirstPresets(expected.gender, expected.age);
    assert.equal(presets.length, 3);
    const quote = presets[expected.optionIndex].quote;

    assert.equal(quote.hibahTotal, expected.hibah, `hibah mismatch ${expected.gender} ${expected.age} #${expected.optionIndex}`);
    assert.equal(quote.bonusCashBenefit, expected.bonus, `bonus mismatch ${expected.gender} ${expected.age} #${expected.optionIndex}`);
    assert.equal(quote.ciRiderMonthly, expected.ciRider, `ciRider mismatch ${expected.gender} ${expected.age} #${expected.optionIndex}`);
    assert.equal(quote.addRiderMonthly, expected.addRider, `addRider mismatch ${expected.gender} ${expected.age} #${expected.optionIndex}`);

    assert.ok(
      Math.abs(quote.basePlanMonthly - expected.basePlan) <= 0.001,
      `basePlan ${expected.gender} ${expected.age} #${expected.optionIndex}: got ${quote.basePlanMonthly} vs ${expected.basePlan}`
    );
    assert.ok(
      Math.abs(quote.hajjRiderMonthly - expected.hajjRider) <= 0.015,
      `hajjRider ${expected.gender} ${expected.age} #${expected.optionIndex}: got ${quote.hajjRiderMonthly} vs ${expected.hajjRider}`
    );
    assert.ok(
      Math.abs(quote.ciWaiverMonthly - expected.ciWaiver) <= 0.001,
      `ciWaiver ${expected.gender} ${expected.age} #${expected.optionIndex}: got ${quote.ciWaiverMonthly} vs ${expected.ciWaiver}`
    );
    assert.ok(
      Math.abs(quote.totalMonthly - expected.total) <= 0.015,
      `total ${expected.gender} ${expected.age} #${expected.optionIndex}: got ${quote.totalMonthly} vs ${expected.total}`
    );
  }
});

test('ADD rider follows the 6 age bands identically across genders', () => {
  assert.equal(getAddRiderMonthly(17), 10.73);
  assert.equal(getAddRiderMonthly(18), 7.77);
  assert.equal(getAddRiderMonthly(25), 7.77);
  assert.equal(getAddRiderMonthly(26), 8.55);
  assert.equal(getAddRiderMonthly(35), 8.55);
  assert.equal(getAddRiderMonthly(36), 9.22);
  assert.equal(getAddRiderMonthly(45), 9.22);
  assert.equal(getAddRiderMonthly(46), 10.58);
  assert.equal(getAddRiderMonthly(55), 10.58);
  assert.equal(getAddRiderMonthly(56), 23.68);
  assert.equal(getAddRiderMonthly(60), 23.68);
});

test('rider toggles zero out disabled riders and dynamically recompute CI Waiver and Hibah', () => {
  const full = calculateLifeFirstQuote({
    gender: 'male',
    age: 60,
    baseSumCoveredK: 100,
    hajjSumCoveredK: 100,
  });
  const noHajjNoAdd = calculateLifeFirstQuote({
    gender: 'male',
    age: 60,
    baseSumCoveredK: 100,
    hajjSumCoveredK: 100,
    riders: { hajj: false, add: false },
  });

  assert.equal(noHajjNoAdd.hajjRiderMonthly, 0);
  assert.equal(noHajjNoAdd.addRiderMonthly, 0);
  assert.equal(noHajjNoAdd.bonusCashBenefit, 0);
  assert.equal(noHajjNoAdd.hibahTotal, 100_000);
  assert.ok(noHajjNoAdd.ciWaiverMonthly < full.ciWaiverMonthly);
  assert.equal(
    noHajjNoAdd.ciWaiverMonthly,
    Math.round((LIFE_FIRST_RATES.male[60].waiverRate * noHajjNoAdd.basePlanMonthly + Number.EPSILON) * 100) / 100
  );

  const noWaiver = calculateLifeFirstQuote({
    gender: 'female',
    age: 34,
    baseSumCoveredK: 110,
    hajjSumCoveredK: 50,
    riders: { ciWaiver: false, ci: false },
  });
  assert.equal(noWaiver.ciRiderMonthly, 0);
  assert.equal(noWaiver.ciWaiverMonthly, 0);
});

test('age resolution supports ANB from birthDate, currentAge + birthday toggle, direct age, and birthYear', () => {
  assert.deepEqual(resolveLifeFirstAge({ mode: 'age', age: 17 }), { age: 17, error: null });
  assert.deepEqual(resolveLifeFirstAge({ mode: 'age', age: 60 }), { age: 60, error: null });
  assert.equal(resolveLifeFirstAge({ mode: 'age', age: 16 }).age, null);
  assert.equal(resolveLifeFirstAge({ mode: 'age', age: 61 }).age, null);
  assert.equal(resolveLifeFirstAge({ mode: 'age', age: 30.5 }).age, null);

  // ANB from birthDate: born 1980 vs ref 2026-12-02
  assert.deepEqual(
    resolveLifeFirstBirthDate('1980-05-15', '2026-12-02'),
    { anb: 47, currentAge: 46, birthdayPassedThisYear: true, error: null }
  );
  assert.deepEqual(
    resolveLifeFirstBirthDate('1980-12-02', '2026-12-02'),
    { anb: 47, currentAge: 46, birthdayPassedThisYear: true, error: null }
  );
  assert.deepEqual(
    resolveLifeFirstBirthDate('1980-12-15', '2026-12-02'),
    { anb: 46, currentAge: 45, birthdayPassedThisYear: false, error: null }
  );
  assert.deepEqual(
    resolveLifeFirstAge({ mode: 'birthDate', birthDate: '1980-05-15', referenceDate: '2026-12-02' }),
    { age: 47, error: null }
  );
  assert.equal(resolveLifeFirstBirthDate('2000-02-30', '2026-12-02').anb, null);
  assert.equal(resolveLifeFirstBirthDate('2027-01-01', '2026-12-02').anb, null);
  assert.equal(resolveLifeFirstBirthDate('2012-01-01', '2026-12-02').anb, null);

  // ANB from currentAge + birthdayPassedThisYear toggle
  assert.deepEqual(
    resolveLifeFirstAge({ mode: 'currentAge', age: 46, birthdayPassedThisYear: true }),
    { age: 47, error: null }
  );
  assert.deepEqual(
    resolveLifeFirstAge({ mode: 'currentAge', age: 46, birthdayPassedThisYear: false }),
    { age: 46, error: null }
  );

  // Legacy birthYear compatibility
  assert.deepEqual(
    resolveLifeFirstAge({ mode: 'birthYear', birthYear: 1992, referenceYear: 2026 }),
    { age: 34, error: null }
  );
  const tooYoung = resolveLifeFirstAge({ mode: 'birthYear', birthYear: 2012, referenceYear: 2026 });
  assert.equal(tooYoung.age, null);
  assert.match(tooYoung.error, /1966–2009/);
});

test('custom sum covered normalization clamps safely and WhatsApp summary formats accurately', () => {
  assert.deepEqual(normalizeCustomSumCovered(10, 500), { baseK: 50, hajjK: 250 });
  assert.deepEqual(normalizeCustomSumCovered(300.6, 70), { baseK: 301, hajjK: 70 });
  assert.equal(formatDisplayBirthDate('1980-05-15'), '15/05/1980');

  const quote = calculateLifeFirstQuote({
    gender: 'female',
    age: 47,
    baseSumCoveredK: 90,
    hajjSumCoveredK: 50,
    riders: { add: false },
  });
  const text = formatLifeFirstWhatsApp(quote, { birthDateDisplay: '15/05/1980' });
  assert.match(text, /Wanita \(Female\)/);
  assert.match(text, /Umur: 47 tahun ANB \(Tarikh Lahir 15\/05\/1980\)/);
  assert.match(text, /Jumlah Hibah: RM 140,000/);
  assert.match(text, /Cash Benefit \(Bonus Hajj\): RM 1,500/);
  assert.match(text, /Jumlah Sumbangan: RM 296\.09 sebulan/);
});
