<?php

namespace App\Support;

/**
 * Real, publicly available FWD Takaful Malaysia product/claims information
 * (researched 2026-08 via web search — sources recorded in docs/progress.md's
 * Phase 9 Slice 7 section). Shared between `performance:seed` (Phase 9 Slice
 * 7's EXPLAIN ANALYZE dataset — random embeddings, thrown away after) and
 * `fwd:seed-knowledge` (permanent, real-embedding demo content added to
 * "Demo Insurance Agency") so the same real facts aren't hand-copied twice.
 */
class FwdTakafulKnowledgeContent
{
    /**
     * @return list<array{title: string, approved_content: string, question_variations: string, customer_response_example: string}>
     */
    public static function items(): array
    {
        $items = [
            ['FWD Medical Care+ overview', 'FWD Medical Care+ is an online Shariah-compliant takaful medical card that covers hospitalisation, surgical expenses, and other medical-related costs. Customers can save up to 45% on contributions by choosing a deductible option.', "What does FWD Medical Care+ cover?\nTell me about the FWD medical card.", 'FWD Medical Care+ is our online medical takaful card — it covers hospitalisation, surgery, and related medical costs, and you can lower your monthly contribution by up to 45% if you choose the deductible option.'],
            ['FWD Medical Care+ panel hospital admission', 'Policyholders can enjoy hassle-free hospital admission at panel hospitals with no need to pay upfront and claim later. FWD Takaful has a wide network of panel hospitals across Malaysia.', "Do I need to pay first at the hospital?\nHow does cashless admission work?", "No — at any of our panel hospitals, you don't pay upfront. Just show your medical card and FWD settles directly with the hospital."],
            ['FWD Medical Care+ no lifetime limit', 'There is no lifetime limit on comprehensive medical coverage for inpatient and outpatient treatments under FWD Medical Care+.', "Is there a lifetime limit on the medical card?\nWhat's the maximum I can claim over my lifetime?", "There's no lifetime limit on your comprehensive coverage — inpatient and outpatient treatments are covered without a lifetime cap."],
            ['FWD Medical Care+ pre and post hospitalisation', 'FWD Medical Care+ covers pre- and post-hospitalisation expenses for a specific period around the admission, in addition to the hospital stay itself.', 'Are doctor visits before and after my hospital stay covered?', 'Yes, pre- and post-hospitalisation expenses within the covered period are included, not just the admission itself.'],
            ['FWD Medical Care+ outpatient critical illness', 'FWD Medical Care+ includes outpatient benefits for critical illnesses such as cancer and kidney dialysis treatment.', 'Does the medical card cover chemotherapy or dialysis as an outpatient?', 'Yes — outpatient treatment for critical illnesses like cancer (chemotherapy) and kidney dialysis is covered.'],
            ['FWD Medical Care+ emergency treatment coverage', 'Emergency medical treatment is covered within Malaysia and at selected international locations under FWD Medical Care+.', "What if I need emergency treatment while overseas?\nIs emergency care covered outside Malaysia?", 'Emergency treatment is covered both within Malaysia and at selected international locations, so overseas emergencies are protected too.'],
            ['FWD Protect Direct overview', 'FWD Protect Direct is an online term family takaful plan providing a death benefit of up to RM500,000, covering up to 4 family members under one plan, from RM11.17 per month.', "What is Protect Direct?\nTell me about the family term takaful plan.", 'Protect Direct is our online term family takaful plan — up to RM500,000 death benefit, covers up to 4 family members, starting from RM11.17 a month.'],
            ['FWD Protect Direct pricing', 'FWD Protect Direct starts from RM11.17 per month and is a pure protection regular-contribution family takaful term plan.', 'How much does Protect Direct cost?', 'Protect Direct starts from as low as RM11.17 a month, and it is a pure protection plan with no investment component.'],
            ['FWD claims process — three steps', 'FWD Takaful uses a three-step claim process: collect the required supporting documents, fill out the claim form, and submit the documents by mail, email, or fax.', "How do I make a claim?\nWhat's the claims process?", 'Filing a claim is a 3-step process: gather your supporting documents, complete the claim form, then send everything in by mail, email, or fax.'],
            ['FWD claims processing time', 'Claims take up to 7 working days to process from the date FWD receives the complete set of documents.', 'How long does a claim take to process?', 'Once we receive your complete documents, processing takes up to 7 working days.'],
            ['FWD claims exclusions', 'FWD Takaful policies have three exclusions: suicide or self-inflicted acts, unlawful acts, and war.', "What's not covered by my takaful plan?\nAre there any claim exclusions?", 'There are just three exclusions across our plans: suicide or self-inflicted acts, unlawful acts, and war.'],
            ['FWD claims contact channels', "For claims support, customers can reach FWD Takaful by email at contact.my@fwd.com, the Malaysia hotline 1300 13 7988, or internationally at +603 2771 7771 (Mon-Fri, 9am-6pm). FWD's chatbot Fi is available 24/7.", 'How do I contact FWD about my claim?', 'You can reach us by email at contact.my@fwd.com, call 1300 13 7988 (Mon-Fri 9am-6pm), or chat with our bot Fi anytime, 24/7.'],
            ['FWD Critical Illness Rider', 'FWD Critical Illness Rider pays 100% of the sum covered if the person covered is first diagnosed with a critical illness (or first undergoes the relevant medical procedure) while the rider is in force.', 'What does the Critical Illness Rider pay out?', 'On first diagnosis of a covered critical illness, the rider pays out 100% of the sum covered as a lump sum.'],
            ['FWD i-Critical Illness Rider', 'FWD i-Critical Illness Rider covers over 36 health conditions and illnesses.', 'How many conditions does the i-Critical Illness Rider cover?', 'The i-Critical Illness Rider covers over 36 different health conditions and illnesses.'],
            ['FWD Critical Illness Lite Rider', 'FWD Critical Illness Lite Rider also covers over 36 health conditions and illnesses, and can be added on top of the FWD Future First and FWD Invest First plans.', 'Can I add a critical illness rider to my investment-linked plan?', 'Yes — the Critical Illness Lite Rider covers 36+ conditions and can be attached to your Future First or Invest First plan.'],
            ['FWD Critical Illness Waiver of Contribution Rider', 'FWD Critical Illness Waiver of Contribution Rider takes care of all future contributions once the person covered is diagnosed with a critical illness.', 'What happens to my premiums if I get diagnosed with a critical illness?', 'With the CI Waiver of Contribution Rider, all your future contributions are waived once a covered critical illness is diagnosed — your plan stays active at no further cost.'],
            ['FWD CI First plan', 'FWD CI First is a standalone regular-contribution takaful plan offering protection up to age 85, paying a lump sum cash payment in the event of a critical illness.', 'Is there a standalone critical illness plan, not just a rider?', 'Yes, CI First is a standalone critical illness plan — it protects you up to age 85 and pays a lump sum on diagnosis.'],
            ['Takaful vs conventional insurance', 'Takaful is Shariah-compliant protection based on mutual assistance among participants, as opposed to conventional insurance. FWD Takaful Berhad is a registered takaful operator under the Islamic Financial Services Act 2013, regulated by Bank Negara Malaysia.', "What's the difference between takaful and insurance?\nIs FWD Takaful Shariah-compliant?", "Takaful is based on mutual assistance and is Shariah-compliant, unlike conventional insurance. We're a registered takaful operator under the Islamic Financial Services Act 2013 and regulated by Bank Negara Malaysia."],
            ['FWD Takaful regulatory status', 'FWD Takaful Berhad is regulated by Bank Negara Malaysia under the Islamic Financial Services Act 2013.', 'Who regulates FWD Takaful?', "We're regulated by Bank Negara Malaysia under the Islamic Financial Services Act 2013."],
            ['FWD medical card reimbursement vs cashless', 'At panel hospitals, FWD Medical Care+ is cashless — the hospital bills FWD directly. At non-panel hospitals, the customer pays first and submits a reimbursement claim afterward.', 'What if the hospital is not in the FWD panel?', "At a non-panel hospital you'll need to pay first, then submit the bill to us for reimbursement — panel hospitals are cashless."],
            ['FWD Medical Care+ international coverage', 'Emergency medical treatment under FWD Medical Care+ extends to selected international locations, not just hospitals within Malaysia.', 'Is my medical card valid outside Malaysia?', 'For emergencies, yes — coverage extends to selected international locations in addition to Malaysia.'],
        ];

        return array_map(fn ($i) => [
            'title' => $i[0],
            'approved_content' => $i[1],
            'question_variations' => $i[2],
            'customer_response_example' => $i[3],
        ], $items);
    }
}
