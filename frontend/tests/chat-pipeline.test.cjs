const {test}=require('node:test');const assert=require('node:assert/strict');const {harness,fact}=require('./chat-harness.cjs');
global.fetch=async()=>{throw new Error('Network disabled');};
test('prestream processing failure clears write-ahead state without generation',async()=>{const h=await harness({prestreamFails:true});assert.equal(h.response.status,502);assert.equal(h.model.doStreamCalls.length,0);assert.equal(h.writes.at(-1)?.response_status,'sync_failed');assert.equal(h.requests.includes('/api/unanswered-questions'),false);});
test('provider error after text never saves answered',async()=>{const h=await harness({variant:'error'});assert.equal(h.writes.some(w=>w.response_status==='answered'),false);assert.match(h.body,/generation_failed/);});
test('old browser protocol is refused before writes or provider work',async()=>{const h=await harness({protocol:'0'});assert.equal(h.response.status,409);assert.equal(h.requests.length,0);assert.equal(h.model.doStreamCalls.length,0);});
test('old backend capability stops provider generation',async()=>{const h=await harness({capability:0});assert.equal(h.model.doStreamCalls.length,0);assert.notEqual(h.response.status,200);});
for(const variant of ['empty_error','partial','length'])test(variant+' cannot save answered or emit complete',async()=>{const h=await harness({variant});assert.equal(h.writes.some(w=>w.response_status==='answered'),false);assert.match(h.body,/generation_failed/);assert.doesNotMatch(h.body,/"type":"complete"/);});
test('normal completion atomically submits sources before terminal success',async()=>{const h=await harness();assert.match(h.body,/"type":"complete"/);const saves=h.writes.filter(w=>w.response_status==='answered');assert.equal(saves.length,1);assert.equal(saves[0].completion_version,1);assert.equal(saves[0].sources.length,1);assert.equal(h.requests.some(p=>p.endsWith('/sources')),false);});
test('save failure is distinct and never regenerates answer',async()=>{const h=await harness({saveFails:true});assert.match(h.body,/persistence_failed/);assert.doesNotMatch(h.body,/"type":"complete"/);assert.equal(h.model.doStreamCalls.length,1);assert.equal(h.writes.at(-1).response_status,'sync_failed');assert.equal(h.writes.at(-1).content,null);});


const wording={...fact,id:2,chunk_source_field:'question_variations',content:'A recognized wording, not proof'};

for (const [name, example] of [['missing', null], ['whitespace-only', '  \t\u00a0\u2003'], ['invisible-only', '\u200B\u2060']]) {
  test(`a legacy FAQ shortcut with a ${name} example returns insufficient, not a successful empty answer`, async()=>{
    const h=await harness({retrieval:{gatekeeper_match:true,knowledge_version_id:11,customer_response_example:example,chunks:[]}});
    assert.equal(h.response.status,200);
    assert.equal(JSON.parse(h.body).message.response_status,'insufficient');
    assert.equal(h.writes.at(-1)?.content,'No approved evidence');
    assert.deepEqual(h.instantSources,[]);
    assert.equal(h.model.doStreamCalls.length,0);
    assert.equal(h.requests.includes('/api/unanswered-questions'),true);
  });
}

test('an approved FAQ example remains an attributed instant answer without generation',async()=>{
  const h=await harness({retrieval:{gatekeeper_match:true,knowledge_version_id:11,customer_response_example:'Approved exact response',chunks:[]}});
  assert.equal(h.response.status,200);
  assert.equal(JSON.parse(h.body).message.response_status,'gatekeeper_match');
  assert.equal(h.writes.at(-1)?.content,'Approved exact response');
  assert.equal(h.writes.at(-1).completion_version,1);
  assert.equal(h.writes.at(-1).sources[0].knowledge_version_id,11);
  assert.deepEqual(h.instantSources,[]);
  assert.deepEqual(h.rerankInputs,[]);
  assert.equal(h.model.doStreamCalls.length,0);
});

test('blank shortcut with approved evidence follows normal generation without sending wording hints',async()=>{
  const h=await harness({retrieval:{gatekeeper_match:true,knowledge_version_id:11,customer_response_example:' ',chunks:[wording,fact]}});
  assert.match(h.body,/"type":"complete"/);
  assert.equal(h.rerankInputs[0].length,1);
  assert.equal(h.rerankInputs[0][0].content,fact.content);
  const saved=h.writes.find(w=>w.response_status==='answered');
  assert.equal(saved.sources.length,1);
  assert.equal(saved.sources[0].chunk_source_field,'approved_content');
  assert.equal(h.model.doStreamCalls.length,1);
});

test('wording-only results never go into an answer or a clarification choice',async()=>{
  const h=await harness({retrieval:{gatekeeper_match:false,chunks:[wording]}});
  const {message}=JSON.parse(h.body);
  assert.equal(message.response_status,'insufficient');
  assert.equal(message.disambiguation_options,null);
  assert.equal(h.rerankInputs[0].length,0);
  assert.equal(h.model.doStreamCalls.length,0);
});

test('ordinary clarification offers only approved evidence when it is insufficient to answer',async()=>{
  const h=await harness({retrieval:{gatekeeper_match:false,chunks:[wording,fact]},forceInsufficient:true});
  const {message}=JSON.parse(h.body);
  assert.equal(message.response_status,'disambiguation');
  assert.equal(message.disambiguation_options.length,1);
  assert.equal(message.disambiguation_options[0].id,fact.id);
  assert.equal(h.model.doStreamCalls.length,0);
});

test('an earlier suggestion no longer available after publication change returns insufficient',async()=>{
  const h=await harness({selection:false});
  assert.equal(JSON.parse(h.body).message.response_status,'insufficient');
  assert.equal(h.model.doStreamCalls.length,0);
  assert.equal(h.requests.includes('/api/knowledge-chunks/1'),true);
});

test('a wording-only earlier suggestion from the older API does not generate',async()=>{
  const h=await harness({selection:wording});
  assert.equal(JSON.parse(h.body).message.response_status,'insufficient');
  assert.equal(h.model.doStreamCalls.length,0);
});

for (const language of ['ms','en']) {
  test(`a plan-specific question with no plan asks for its name without guessing (${language})`, async () => {
    const h=await harness({language,missingProduct:true});
    const result=JSON.parse(h.body).message;
    assert.equal(result.response_status,'insufficient');
    assert.equal(result.disambiguation_options,null);
    assert.match(result.content,language==='ms'?/^Pelan mana/:/^Which plan/);
    assert.deepEqual(h.instantSources,[]);
    assert.equal(h.model.doStreamCalls.length,0);
    assert.ok(h.requests.includes('/api/unanswered-questions'));
  });
}

const faqFixture = {gatekeeper_match:true, knowledge_version_id:11, customer_response_example:'Approved exact response',chunks:[]};

test('an interrupted FAQ completion leaves no finished answer or separate source write', async()=>{
  const h=await harness({retrieval:faqFixture,faqFailures:3});
  assert.equal(h.response.status,503);
  assert.doesNotMatch(h.body,/"type":"instant"/);
  const saves=h.writes.filter(w=>w.response_status==='gatekeeper_match');
  assert.equal(saves.length,3);
  assert.deepEqual(saves,[saves[0],saves[0],saves[0]]);
  assert.equal(h.writes.at(-1).response_status,'sync_failed');
  assert.equal(h.requests.some(p=>p.endsWith('/sources')),false);
  assert.equal(h.model.doStreamCalls.length,0);
});

test('a lost FAQ acknowledgement replays the same versioned write and returns an instant answer',async()=>{
  const h=await harness({retrieval:faqFixture,faqLostAck:true});
  assert.equal(h.response.status,200);
  assert.equal(JSON.parse(h.body).type,'instant');
  const saves=h.writes.filter(w=>w.response_status==='gatekeeper_match');
  assert.equal(saves.length,2);
  assert.deepEqual(saves[0],saves[1]);
  assert.equal(h.savedFaqWrites,1);
  assert.equal(h.requests.some(p=>p.endsWith('/sources')),false);
  assert.equal(h.model.doStreamCalls.length,0);
});

test('an atomic rejection is not downgraded to legacy source writes', async()=>{
  const h=await harness({retrieval:faqFixture,oldFaqBackend:true});
  assert.equal(h.response.status,422);
  assert.equal(h.writes.filter(w=>w.response_status==='gatekeeper_match').length,1);
  assert.equal(h.writes.at(-1).response_status,'sync_failed');
  assert.equal(h.requests.some(p=>p.endsWith('/sources')),false);
});

test('new frontend with old backend attaches its source before finishing a FAQ',async()=>{
  const h=await harness({retrieval:faqFixture,advertisesAtomicFaq:false});
  assert.equal(h.response.status,200);
  assert.equal(h.writes.at(-1).response_status,'gatekeeper_match');
  assert.equal(h.writes.at(-1).completion_version,undefined);
  assert.equal(h.instantSources.length,1);
  assert.ok(h.requests.indexOf('/api/messages/2/sources')<h.requests.indexOf('/api/messages/2'));
});

test('old backend source outage never completes the compatibility FAQ',async()=>{
  const h=await harness({retrieval:faqFixture,advertisesAtomicFaq:false,legacySourceFails:true});
  assert.equal(h.response.status,503);
  assert.equal(h.writes.some(w=>w.response_status==='gatekeeper_match'),false);
  assert.equal(h.writes.at(-1).response_status,'sync_failed');
});
