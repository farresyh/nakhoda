<?php

namespace App\Console\Commands;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Organization;
use App\Models\Product;
use App\Models\RoleplayMessage;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\RoleplayTrainingType;
use App\Models\UnansweredQuestion;
use App\Models\User;
use App\Services\KnowledgeChunkingService;
use App\Services\NotificationService;
use App\Services\OpenAiEmbeddingService;
use Illuminate\Console\Command;

/**
 * One-off, hand-authored data for the 2026-08-08 client presentation — NOT
 * a repeatable factory-style seeder, and deliberately not idempotent-safe
 * to run twice (guards against a second run instead; `php artisan demo:reset`
 * undoes it cleanly for a re-run). Builds 3 organisations ("Demo Insurance
 * Agency" + 2 new siblings) in one knowledge_sharing_group (docs/adr.md
 * ADR-030) so the client's own pain point — 10 leaders sharing one knowledge
 * library while billed separately — is directly demoable, plus realistic
 * content across every panel Phases 1-7 built. Real OpenAI embeddings are
 * generated for every published knowledge item and the unanswered-question
 * similarity pair (small real cost) — roleplay coaching reports and every
 * Knowledge Assistant conversation are hand-written directly, NOT real
 * DeepSeek calls.
 *
 * Founder decision 2026-08-07 (after a live-typed test question came back
 * "insufficient" mid-review): the Knowledge Assistant demo is **static
 * preview only** — every conversation is pre-built and reviewed, presented
 * by opening History, never by live-typing a new question the presenter
 * can't be certain has matching knowledge. Sales Role-play stays live-able —
 * the "Bantahan: Premium Terlalu Mahal" scenario is deliberately left with
 * zero sessions so a real GPT-4o round-trip can still be driven live on top
 * of this; the risk profile there is different (the simulated customer just
 * improvises in character even with no grounding, ADR-026 #3 — there's no
 * "insufficient" outcome to embarrass a live demo the way retrieval has).
 */
class SeedDemoPresentation extends Command
{
    protected $signature = 'demo:seed {--resume-conversations : Skip straight to seeding conversations, looking up already-seeded records (recovery path if a prior run died partway through)}';

    protected $description = 'Seed realistic cross-org demo data for the client presentation (ADR-030 showcase)';

    public function __construct(
        private readonly KnowledgeChunkingService $chunking,
        private readonly OpenAiEmbeddingService $embeddings,
        private readonly NotificationService $notifications,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if ($this->option('resume-conversations')) {
            return $this->resumeConversationsOnly();
        }

        if (KnowledgeSharingGroup::where('name', 'Warisan Insurance Group')->exists()) {
            $this->error('Demo data already seeded ("Warisan Insurance Group" exists) — aborting to avoid duplicates.');

            return self::FAILURE;
        }

        $this->info('Seeding sharing group + organizations...');
        $group = KnowledgeSharingGroup::create(['name' => 'Warisan Insurance Group']);

        $orgA = Organization::where('code', 'demo-insurance')->first();
        if (! $orgA) {
            $this->error('Expected the seeded "Demo Insurance Agency" org (code demo-insurance) to already exist — run php artisan migrate --seed first.');

            return self::FAILURE;
        }
        $orgA->update(['knowledge_sharing_group_id' => $group->id]);

        // docs/adr.md ADR-032 #6 — demo/pitch orgs this command creates must
        // never inherit the real Tier 1 migration-column defaults (5 agents,
        // 300 chat/10 roleplay a month); explicit tier=custom + high limits
        // here, same treatment slice 0's migration already gave the
        // existing demo-insurance org, so a live pitch can never accidentally
        // trip real enforcement caps mid-demo.
        $demoOrgLimits = [
            'tier' => 'custom', 'agent_limit' => 99999,
            'monthly_message_quota' => 99999, 'monthly_roleplay_quota' => 99999,
        ];

        $orgB = Organization::create([
            'name' => 'Agensi Warisan Utara', 'code' => 'warisan-utara', 'vertical' => 'insurance',
            'display_name' => 'Agensi Warisan Utara', 'status' => 'active', 'knowledge_sharing_group_id' => $group->id,
            ...$demoOrgLimits,
        ]);
        $orgC = Organization::create([
            'name' => 'Agensi Warisan Selatan', 'code' => 'warisan-selatan', 'vertical' => 'insurance',
            'display_name' => 'Agensi Warisan Selatan', 'status' => 'active', 'knowledge_sharing_group_id' => $group->id,
            ...$demoOrgLimits,
        ]);

        $leaderA = User::where('email', 'leader@nakhoda.test')->firstOrFail();
        $leaderB = $this->makeUser($orgB, 'Leader Utara', 'leader.utara@nakhoda.test', 'leader');
        $leaderC = $this->makeUser($orgC, 'Leader Selatan', 'leader.selatan@nakhoda.test', 'leader');

        $agentsA = User::where('organization_id', $orgA->id)->where('role', 'agent')->get()->keyBy('name');
        $ali = $agentsA['Agent Ali'];
        $beni = $agentsA['Agent Beni'];

        $farah = $this->makeUser($orgB, 'Agent Farah', 'agent.farah@nakhoda.test', 'agent');
        $hafiz = $this->makeUser($orgB, 'Agent Hafiz', 'agent.hafiz@nakhoda.test', 'agent');
        $this->makeUser($orgB, 'Agent Iman', 'agent.iman@nakhoda.test', 'agent');

        $danial = $this->makeUser($orgC, 'Agent Danial', 'agent.danial@nakhoda.test', 'agent');
        $elyana = $this->makeUser($orgC, 'Agent Elyana', 'agent.elyana@nakhoda.test', 'agent');
        $this->makeUser($orgC, 'Agent Faiz', 'agent.faiz@nakhoda.test', 'agent');

        $this->info('Seeding products + knowledge categories...');
        $motor = Product::create(['organization_id' => $orgA->id, 'name' => 'Motor Comprehensive Plus', 'product_code' => 'MTR-CP', 'status' => 'active']);
        $life = Product::create(['organization_id' => $orgA->id, 'name' => 'Life Protector 360', 'product_code' => 'LIFE-360', 'status' => 'active']);
        $travel = Product::create(['organization_id' => $orgB->id, 'name' => 'Travel Guard Elite', 'product_code' => 'TRV-ELITE', 'status' => 'active']);
        $health = Product::create(['organization_id' => $orgC->id, 'name' => 'MediShield Health Plan', 'product_code' => 'MED-SHIELD', 'status' => 'active']);

        $catClaimsA = KnowledgeCategory::create(['organization_id' => $orgA->id, 'name' => 'Proses Tuntutan', 'sort_order' => 0, 'status' => 'active']);
        $catTermsA = KnowledgeCategory::create(['organization_id' => $orgA->id, 'name' => 'Terma Polisi', 'sort_order' => 1, 'status' => 'active']);
        $catTravelB = KnowledgeCategory::create(['organization_id' => $orgB->id, 'name' => 'Perlindungan Perjalanan', 'sort_order' => 0, 'status' => 'active']);
        $catUnderwritingB = KnowledgeCategory::create(['organization_id' => $orgB->id, 'name' => 'Underwriting', 'sort_order' => 1, 'status' => 'active']);
        $catHealthC = KnowledgeCategory::create(['organization_id' => $orgC->id, 'name' => 'Kesihatan & Rawatan', 'sort_order' => 0, 'status' => 'active']);
        $catPremiumC = KnowledgeCategory::create(['organization_id' => $orgC->id, 'name' => 'Premium & Pembayaran', 'sort_order' => 1, 'status' => 'active']);

        $this->info('Seeding knowledge items (real embeddings for every published one — this calls OpenAI, takes a moment)...');

        $itemClaimDuration = $this->publishedItem($orgA, $leaderA, 'Tempoh Proses Tuntutan Kemalangan Kereta', $catClaimsA->id, $motor->id, 'product_fact',
            "Tuntutan kemalangan kereta di bawah Motor Comprehensive Plus biasanya diproses dalam masa 14 hari bekerja selepas semua dokumen lengkap diterima oleh pihak insurans. Tempoh ini boleh lebih lama sekiranya kes melibatkan siasatan pihak ketiga atau tuntutan yang dipertikaikan.",
            "Berapa lama proses tuntutan kemalangan kereta?\nHow long does a motor accident claim take?\nBerapa hari nak dapat bayaran tuntutan kereta?",
            "Tuntutan kemalangan kereta anda biasanya diproses dalam masa 14 hari bekerja selepas semua dokumen lengkap kami terima. Kami akan maklumkan status setiap langkah."
        );
        $itemClaimDocs = $this->publishedItem($orgA, $leaderA, 'Dokumen Diperlukan untuk Tuntutan Kereta', $catClaimsA->id, $motor->id, 'product_fact',
            "Dokumen yang diperlukan untuk memfailkan tuntutan kemalangan kereta: (1) Salinan laporan polis, (2) Salinan geran kenderaan, (3) Salinan lesen memandu yang sah, (4) Gambar kerosakan kenderaan, (5) Sebut harga bengkel panel. Semua dokumen mesti diserahkan dalam masa 24 jam selepas kejadian untuk mengelakkan kelewatan proses.",
            null, null
        );
        $itemLifeFreeLook = $this->publishedItem($orgA, $leaderA, 'Tempoh Free-Look Polisi Life Protector 360', $catTermsA->id, $life->id, 'product_fact',
            "Life Protector 360 mempunyai tempoh 'free-look' selama 15 hari dari tarikh penerimaan polisi. Dalam tempoh ini, pemegang polisi boleh membatalkan polisi dan mendapat bayaran balik penuh premium yang telah dibayar, tertakluk kepada potongan kos pemeriksaan perubatan jika berkenaan.",
            "What is the free-look period for Life Protector 360?\nBerapa lama tempoh free-look untuk polisi hayat?\nBoleh tak batalkan polisi lepas beli, dapat refund?",
            "Life Protector 360 ada tempoh free-look 15 hari dari tarikh polisi diterima — dalam tempoh ni encik boleh batalkan dan dapat balik penuh premium yang dibayar."
        );
        $itemLifeExclusions = $this->publishedItem($orgA, $leaderA, 'Pengecualian Polisi Life Protector 360', $catTermsA->id, $life->id, 'product_fact',
            "Life Protector 360 TIDAK melindungi kematian akibat: bunuh diri dalam tempoh 12 bulan pertama polisi, aktiviti sukan berbahaya yang tidak diisytiharkan (contoh: menyelam scuba, terjun payung, mendaki gunung berbahaya), kegiatan jenayah, dan perang/rusuhan. Kematian akibat kemalangan biasa (bukan sukan berbahaya) kekal dilindungi penuh dari hari pertama.",
            "Adakah polisi Life Protector 360 melindungi kematian akibat sukan berbahaya?\nWhat's excluded from Life Protector 360?\nApa yang tak dilindungi dalam Life Protector 360?",
            "Life Protector 360 tak melindungi kematian akibat bunuh diri dalam 12 bulan pertama, atau aktiviti sukan berbahaya yang tak diisytiharkan semasa permohonan — tapi kemalangan biasa tetap dilindungi penuh dari hari pertama."
        );
        $itemLifeObjectionScript = $this->publishedItem($orgA, $leaderA, "Skrip Jualan: Bantahan 'Masih Nak Fikir' untuk Life Protector 360", $catTermsA->id, $life->id, 'sales_guidance',
            "Apabila prospek kata dia 'masih perlu fikirkan' pelan Life Protector 360, jangan terus tekan untuk closing. Tanya dahulu apa sebenarnya yang buat dia teragak-agak — biasanya either (1) harga, (2) belum faham perlindungan sepenuhnya, atau (3) nak bandingkan dengan pelan lain. Untuk (1)/(2), tawarkan tempoh free-look 15 hari sebagai 'jaminan tanpa risiko' supaya dia rasa selesa mendaftar dulu sambil masih boleh batalkan penuh kalau berubah fikiran. Untuk (3), tanya apa pelan yang dibandingkan dan bantu bezakan nilai secara spesifik, bukan sekadar 'pelan kami lagi bagus'.",
            null, null
        );
        $itemMotorExclusions = $this->publishedItem($orgA, $leaderA, 'Pengecualian Polisi Motor Comprehensive', $catTermsA->id, $motor->id, 'product_fact',
            "Motor Comprehensive Plus TIDAK melindungi kerosakan akibat: memandu di bawah pengaruh alkohol/dadah, kegunaan komersial tanpa deklarasi, pemandu tanpa lesen sah, dan kerosakan mekanikal biasa (haus dan lusuh). Perlindungan banjir dan kecurian termasuk dalam pelan asas.",
            null, null
        );
        $this->draftItem($orgA, $leaderA, 'Cara Memperbaharui Polisi Insurans', null, null, 'general',
            "[Draf dalam penulisan] Panduan langkah demi langkah untuk pembaharuan polisi — perlu disemak semula sebelum diterbitkan."
        );

        $itemBaggage = $this->publishedItem($orgB, $leaderB, 'Perlindungan Kehilangan Bagasi - Travel Guard Elite', $catTravelB->id, $travel->id, 'product_fact',
            "Travel Guard Elite melindungi kehilangan bagasi sehingga RM5,000 setiap perjalanan. Tuntutan mesti disertakan dengan Property Irregularity Report (PIR) daripada pihak penerbangan dan resit pembelian item yang hilang, jika ada.",
            "Berapa perlindungan kehilangan bagasi?\nWhat's the baggage loss coverage limit?",
            "Travel Guard Elite melindungi kehilangan bagasi sehingga RM5,000 setiap perjalanan, tertakluk kepada PIR daripada syarikat penerbangan."
        );
        $itemTravelAge = $this->publishedItem($orgB, $leaderB, 'Had Umur Perlindungan Travel Guard Elite', $catUnderwritingB->id, $travel->id, 'product_fact',
            "Travel Guard Elite terbuka kepada pemohon berumur 6 bulan hingga 75 tahun. Pemohon berumur 66-75 tahun tertakluk kepada premium tambahan (loading) 50% dan pengisytiharan kesihatan tambahan.",
            null, null
        );
        $itemMedicalEmergency = $this->publishedItem($orgB, $leaderB, 'Proses Tuntutan Kecemasan Perubatan Luar Negara', $catTravelB->id, $travel->id, 'product_fact',
            "Untuk kecemasan perubatan luar negara, pelanggan perlu menghubungi talian kecemasan 24 jam Travel Guard sebelum mendapatkan rawatan jika keadaan membenarkan, supaya proses jaminan terus (guarantee of payment) dengan hospital boleh diatur terus tanpa pelanggan perlu membayar dahulu.",
            null, null
        );
        $itemHighRiskTravel = $this->publishedItem($orgB, $leaderB, 'Syarat Underwriting Pelancong Berisiko Tinggi', $catUnderwritingB->id, null, 'sales_guidance',
            "Untuk prospek yang merancang aktiviti berisiko tinggi (mendaki gunung >4,000m, menyelam scuba, sukan lasak), agent perlu maklumkan add-on 'Adventure Sports Cover' secara proaktif sebelum tempahan disahkan — ini mengelakkan isu tuntutan ditolak kemudian dan meningkatkan kepercayaan pelanggan terhadap ketelusan agent.",
            null, null
        );
        $this->draftItem($orgB, $leaderB, 'Draf: Perlindungan Sukan Ekstrem', $catUnderwritingB->id, $travel->id, 'general',
            "[Draf] Butiran add-on sukan ekstrem masih dalam perbincangan dengan underwriter — jangan sebarkan lagi."
        );

        $itemPreExisting = $this->publishedItem($orgC, $leaderC, 'Tempoh Menunggu Penyakit Sedia Ada - MediShield', $catHealthC->id, $health->id, 'product_fact',
            "MediShield Health Plan mengenakan tempoh menunggu 12 bulan untuk penyakit sedia ada (pre-existing conditions) yang diisytiharkan semasa permohonan. Penyakit kritikal yang didiagnosis selepas polisi berkuatkuasa tidak tertakluk kepada tempoh menunggu ini.",
            "Berapa lama tempoh menunggu untuk penyakit sedia ada?\nWhat's the waiting period for pre-existing conditions?",
            "MediShield mengenakan tempoh menunggu 12 bulan untuk penyakit sedia ada yang diisytiharkan semasa permohonan."
        );
        $itemPanelHospitals = $this->publishedItem($orgC, $leaderC, 'Senarai Hospital Panel MediShield', $catHealthC->id, $health->id, 'product_fact',
            "MediShield mempunyai rangkaian lebih 200 hospital panel di seluruh Malaysia termasuk semua hospital swasta utama di Klang Valley, Pulau Pinang, dan Johor Bahru. Rawatan di hospital panel tidak memerlukan pelanggan membayar dahulu (cashless admission) dengan kad MediShield.",
            null, null
        );
        $itemPremiumPayment = $this->publishedItem($orgC, $leaderC, 'Kaedah Pembayaran Premium Bulanan', $catPremiumC->id, null, 'general',
            "Premium boleh dibayar secara bulanan melalui potongan kad kredit/debit automatik, GIRO bank, atau FPX manual setiap bulan. Kegagalan pembayaran melebihi 31 hari akan menyebabkan polisi tergantung (lapse) dan perlindungan terhenti sehingga bayaran dijelaskan.",
            null, null
        );
        $itemObjectionScript = $this->publishedItem($orgC, $leaderC, 'Skrip Jualan: Mengatasi Bantahan Premium Mahal', $catPremiumC->id, $health->id, 'sales_guidance',
            "Apabila prospek kata premium terlalu mahal, jangan terus turunkan harga. Tanya dahulu apa yang mereka bandingkan dengan — selalunya pelan lain yang tidak sama perlindungan. Tekankan nilai (cashless admission, tanpa had tahunan pada pelan Elite) berbanding harga semata-mata, dan tawarkan tempoh pembayaran lebih kerap (bulanan berbanding tahunan) untuk kurangkan tekanan sekali bayar.",
            null, null
        );
        $this->draftItem($orgC, $leaderC, 'Draf: Pelan Family Add-on MediShield', $catHealthC->id, $health->id, 'general',
            "[Draf] Pelan family add-on masih menunggu kelulusan harga daripada pihak provider — jangan terbitkan lagi."
        );

        $this->info('Seeding unanswered questions + notifications...');
        $this->seedUnansweredQuestions($orgA, $orgB, $orgC, $leaderA, $leaderB, $leaderC, $ali, $beni, $farah, $danial, $elyana, $catHealthC, $health);

        $this->info('Seeding roleplay scenarios + sessions + coaching reports...');
        $this->seedRoleplay($orgA, $orgB, $orgC, $ali, $beni, $farah, $hafiz, $danial, $elyana, $motor, $life, $travel, $health);

        $this->info('Seeding Knowledge Assistant conversations + answer feedback...');
        $this->seedConversations($orgA, $orgB, $orgC, $leaderB, $ali, $beni, $farah, $danial, $itemClaimDuration, $itemMotorExclusions, $itemBaggage, $itemPreExisting, $itemClaimDocs, $itemTravelAge, $itemPanelHospitals);

        $this->info('Done. Login logins (all password: password):');
        $this->line('  leader@nakhoda.test / leader.utara@nakhoda.test / leader.selatan@nakhoda.test (leaders)');
        $this->line('  agent.ali@nakhoda.test / agent.farah@nakhoda.test / agent.danial@nakhoda.test (a few agents)');
        $this->line('Knowledge Assistant: static preview only — click into History, no live typing during the demo.');
        $this->line('Reserved untouched for a live roleplay demo: scenario "Bantahan: Premium Terlalu Mahal" (org A) — the simulated customer now opens the conversation itself.');

        return self::SUCCESS;
    }

    private function resumeConversationsOnly(): int
    {
        $orgA = Organization::where('code', 'demo-insurance')->firstOrFail();
        $orgB = Organization::where('code', 'warisan-utara')->firstOrFail();
        $orgC = Organization::where('code', 'warisan-selatan')->firstOrFail();

        $leaderB = User::where('email', 'leader.utara@nakhoda.test')->firstOrFail();
        $ali = User::where('email', 'agent.ali@nakhoda.test')->firstOrFail();
        $beni = User::where('email', 'agent.beni@nakhoda.test')->firstOrFail();
        $farah = User::where('email', 'agent.farah@nakhoda.test')->firstOrFail();
        $danial = User::where('email', 'agent.danial@nakhoda.test')->firstOrFail();

        $itemClaimDuration = KnowledgeItem::where('organization_id', $orgA->id)->where('title', 'Tempoh Proses Tuntutan Kemalangan Kereta')->firstOrFail();
        $itemMotorExclusions = KnowledgeItem::where('organization_id', $orgA->id)->where('title', 'Pengecualian Polisi Motor Comprehensive')->firstOrFail();
        $itemBaggage = KnowledgeItem::where('organization_id', $orgB->id)->where('title', 'Perlindungan Kehilangan Bagasi - Travel Guard Elite')->firstOrFail();
        $itemPreExisting = KnowledgeItem::where('organization_id', $orgC->id)->where('title', 'Tempoh Menunggu Penyakit Sedia Ada - MediShield')->firstOrFail();
        $itemClaimDocs = KnowledgeItem::where('organization_id', $orgA->id)->where('title', 'Dokumen Diperlukan untuk Tuntutan Kereta')->firstOrFail();
        $itemTravelAge = KnowledgeItem::where('organization_id', $orgB->id)->where('title', 'Had Umur Perlindungan Travel Guard Elite')->firstOrFail();
        $itemPanelHospitals = KnowledgeItem::where('organization_id', $orgC->id)->where('title', 'Senarai Hospital Panel MediShield')->firstOrFail();

        if (Conversation::where('organization_id', $orgA->id)->where('title', 'Tuntutan Kemalangan Kereta')->exists()) {
            $this->error('Conversations already seeded — nothing to resume.');

            return self::FAILURE;
        }

        $this->seedConversations($orgA, $orgB, $orgC, $leaderB, $ali, $beni, $farah, $danial, $itemClaimDuration, $itemMotorExclusions, $itemBaggage, $itemPreExisting, $itemClaimDocs, $itemTravelAge, $itemPanelHospitals);
        $this->info('Conversations seeded.');

        return self::SUCCESS;
    }

    private function makeUser(Organization $org, string $name, string $email, string $role): User
    {
        return User::create([
            'organization_id' => $org->id,
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'status' => 'active',
            'language_preference' => 'mixed',
        ]);
    }

    private function publishedItem(
        Organization $org, User $creator, string $title, ?int $categoryId, ?int $productId, string $contentType,
        string $approvedContent, ?string $questionVariations, ?string $customerResponseExample,
    ): KnowledgeItem {
        $item = KnowledgeItem::create([
            'organization_id' => $org->id, 'title' => $title, 'category_id' => $categoryId, 'product_id' => $productId,
            'status' => 'published', 'created_by' => $creator->id,
        ]);
        $version = KnowledgeVersion::create([
            'organization_id' => $org->id, 'knowledge_item_id' => $item->id, 'version_number' => 1,
            'approved_content' => $approvedContent, 'language' => 'mixed', 'tags' => [],
            'question_variations' => $questionVariations, 'customer_response_example' => $customerResponseExample,
            'content_type' => $contentType, 'creation_method' => 'manual',
            'created_by' => $creator->id, 'approved_by' => $creator->id, 'approved_at' => now(),
        ]);
        $item->update(['current_version_id' => $version->id]);
        $this->chunking->chunkAndEmbed($version);

        return $item->fresh();
    }

    private function draftItem(Organization $org, User $creator, string $title, ?int $categoryId, ?int $productId, string $contentType, string $approvedContent): KnowledgeItem
    {
        $item = KnowledgeItem::create([
            'organization_id' => $org->id, 'title' => $title, 'category_id' => $categoryId, 'product_id' => $productId,
            'status' => 'draft', 'created_by' => $creator->id,
        ]);
        KnowledgeVersion::create([
            'organization_id' => $org->id, 'knowledge_item_id' => $item->id, 'version_number' => 1,
            'approved_content' => $approvedContent, 'language' => 'mixed', 'tags' => [],
            'content_type' => $contentType, 'creation_method' => 'manual', 'created_by' => $creator->id,
        ]);

        return $item->fresh();
    }

    private function seedUnansweredQuestions(
        Organization $orgA, Organization $orgB, Organization $orgC,
        User $leaderA, User $leaderB, User $leaderC,
        User $ali, User $beni, User $farah, User $danial, User $elyana,
        KnowledgeCategory $catHealthC, Product $health,
    ): void {
        $uq1 = UnansweredQuestion::create([
            'organization_id' => $orgA->id, 'agent_id' => $ali->id,
            'question_text' => 'Adakah polisi Life Protector 360 melindungi kematian akibat sukan berbahaya?',
            'scope' => 'all', 'status' => 'pending_review',
        ]);
        $this->notifications->notifyLeaders($orgA, 'unanswered_question_created', 'New unanswered question', $uq1->question_text, "/leader/unanswered-questions/{$uq1->id}", $uq1);

        $uq2 = UnansweredQuestion::create([
            'organization_id' => $orgA->id, 'agent_id' => $beni->id,
            'question_text' => 'Bolehkah saya tukar nombor akaun bank untuk bayaran tuntutan?',
            'scope' => 'all', 'status' => 'in_review', 'assigned_to' => $leaderA->id,
        ]);
        $this->notifications->notifyLeaders($orgA, 'unanswered_question_created', 'New unanswered question', $uq2->question_text, "/leader/unanswered-questions/{$uq2->id}", $uq2);

        $uq3 = UnansweredQuestion::create([
            'organization_id' => $orgB->id, 'agent_id' => $farah->id,
            'question_text' => 'Apa perlindungan untuk penerbangan yang dibatalkan oleh syarikat penerbangan?',
            'scope' => 'all', 'status' => 'resolved_without_knowledge',
            'resolution_answer_text' => 'Untuk kes ini, Travel Guard Elite melindungi pembatalan penerbangan oleh syarikat penerbangan sehingga RM1,000, tapi ini kes spesifik pelanggan (penerbangan carter) jadi saya jawab terus tanpa jadikan ia entri Knowledge Library rasmi.',
            'resolved_by' => $leaderB->id, 'resolved_at' => now()->subDays(2),
        ]);
        $this->notifications->notifyLeaders($orgB, 'unanswered_question_created', 'New unanswered question', $uq3->question_text, "/leader/unanswered-questions/{$uq3->id}", $uq3);
        $this->notifications->notify($farah, 'unanswered_question_resolved', 'Your question was resolved', 'Leader Utara replied to your question.', "/chat/questions/{$uq3->id}", $uq3);

        $newItem = $this->publishedItem($orgB, $leaderB, 'Underwriting Pelanggan Dengan Sejarah Sakit Jantung', null, null, 'sales_guidance',
            "Pelanggan dengan sejarah sakit jantung boleh dipertimbangkan untuk Travel Guard Elite tertakluk kepada borang pengisytiharan kesihatan tambahan dan surat pengesahan doktor bahawa keadaan stabil dalam tempoh 6 bulan terakhir. Premium tambahan (loading) 30-80% mungkin dikenakan bergantung kepada keterukan kes.",
            null, null
        );
        $uq4 = UnansweredQuestion::create([
            'organization_id' => $orgB->id, 'agent_id' => $farah->id,
            'question_text' => 'Camne nak underwrite pelanggan yang ada history heart condition untuk travel insurance?',
            'scope' => 'all', 'status' => 'published_as_knowledge',
            'knowledge_item_id' => $newItem->id, 'resolved_by' => $leaderB->id, 'resolved_at' => now()->subDay(),
        ]);
        $this->notifications->notifyLeaders($orgB, 'unanswered_question_created', 'New unanswered question', $uq4->question_text, "/leader/unanswered-questions/{$uq4->id}", $uq4);
        $this->notifications->notify($farah, 'unanswered_question_resolved', 'Your question was resolved', 'Leader Utara published this as a new knowledge item.', "/chat/questions/{$uq4->id}", $uq4);

        $uq5 = UnansweredQuestion::create([
            'organization_id' => $orgC->id, 'agent_id' => $danial->id,
            'question_text' => 'Ada ke perlindungan rawatan gigi (dental) dalam MediShield asas?',
            'scope' => 'product', 'product_id' => $health->id, 'status' => 'rejected',
            'resolved_by' => $leaderC->id, 'resolved_at' => now()->subHours(6),
        ]);
        $this->notifications->notifyLeaders($orgC, 'unanswered_question_created', 'New unanswered question', $uq5->question_text, "/leader/unanswered-questions/{$uq5->id}", $uq5);

        $q6Text = 'Bolehkah pelan MediShield digunakan di klinik swasta luar bandar?';
        $q7Text = 'Adakah rawatan di klinik swasta luar bandar layak untuk tuntutan MediShield?';
        $q6Embedding = $this->embeddings->embed($q6Text, $orgC);
        $q7Embedding = $this->embeddings->embed($q7Text, $orgC);

        $uq6 = UnansweredQuestion::create([
            'organization_id' => $orgC->id, 'agent_id' => $elyana->id, 'question_text' => $q6Text,
            'scope' => 'product', 'product_id' => $health->id, 'category_id' => $catHealthC->id,
            'status' => 'pending_review', 'embedding' => $q6Embedding,
        ]);
        $similarity = $this->cosineSimilarity($q6Embedding, $q7Embedding);
        $uq7 = UnansweredQuestion::create([
            'organization_id' => $orgC->id, 'agent_id' => $elyana->id, 'question_text' => $q7Text,
            'scope' => 'product', 'product_id' => $health->id, 'category_id' => $catHealthC->id,
            'status' => 'pending_review', 'embedding' => $q7Embedding,
            'best_match_id' => $uq6->id, 'best_match_similarity' => $similarity,
        ]);
        $uq6->increment('similar_question_count');
        $this->notifications->notifyLeaders($orgC, 'unanswered_question_created', 'New unanswered question', $uq6->question_text, "/leader/unanswered-questions/{$uq6->id}", $uq6);
        $this->notifications->notifyLeaders($orgC, 'unanswered_question_created', 'New unanswered question', $uq7->question_text, "/leader/unanswered-questions/{$uq7->id}", $uq7);
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        foreach ($a as $i => $value) {
            $dot += $value * $b[$i];
            $normA += $value ** 2;
            $normB += $b[$i] ** 2;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }

    private function seedRoleplay(
        Organization $orgA, Organization $orgB, Organization $orgC,
        User $ali, User $beni, User $farah, User $hafiz, User $danial, User $elyana,
        Product $motor, Product $life, Product $travel, Product $health,
    ): void {
        $typesA = RoleplayTrainingType::where('organization_id', $orgA->id)->pluck('id', 'name');
        $typesB = RoleplayTrainingType::where('organization_id', $orgB->id)->pluck('id', 'name');
        $typesC = RoleplayTrainingType::where('organization_id', $orgC->id)->pluck('id', 'name');

        // Flagship scenario, deliberately left with zero sessions — reserved
        // for a real live GPT-4o round-trip during the actual presentation.
        RoleplayScenario::create([
            'organization_id' => $orgA->id, 'created_by' => null, 'training_type_id' => $typesA['Objection Handling'],
            'product_id' => $life->id, 'title' => 'Bantahan: Premium Terlalu Mahal', 'customer_personality' => 'Skeptical, budget-conscious',
            'difficulty' => 'medium', 'language' => 'mixed',
            'situation_brief' => 'Prospek baru sahaja terima quotation Life Protector 360 dan terkejut dengan harga premium bulanan berbanding pelan simpanan biasa yang dia biasa buat.',
            'status' => 'active',
        ]);

        $scenarioMotor = RoleplayScenario::create([
            'organization_id' => $orgA->id, 'created_by' => null, 'training_type_id' => $typesA['Product Explanation'],
            'product_id' => $motor->id, 'title' => 'Jualan Motor Comprehensive kepada Pemilik Kereta Baru', 'customer_personality' => 'Excited first-time buyer, banyak soalan',
            'difficulty' => 'easy', 'language' => 'mixed',
            'situation_brief' => 'Pelanggan baru beli kereta pertama dan perlu insurans motor, tak faham beza comprehensive dengan third-party.',
            'status' => 'active',
        ]);
        $this->endedSession($orgA, $ali, $scenarioMotor, [
            ['role' => 'agent', 'content' => 'Tahniah atas kereta baru! Untuk perlindungan penuh, saya cadangkan Motor Comprehensive Plus — ia lindungi kereta encik sendiri, bukan setakat pihak ketiga sahaja.'],
            ['role' => 'simulated_customer', 'content' => 'Oh camtu ke, apa beza dia dengan yang basic punya third-party tu?'],
            ['role' => 'agent', 'content' => 'Third-party hanya lindungi kerosakan kepada kereta orang lain. Comprehensive lindungi kereta encik sendiri juga — termasuk kemalangan, kecurian, dan banjir.'],
            ['role' => 'simulated_customer', 'content' => 'Ok faham. Berapa harga dia untuk kereta baru macam ni?'],
        ], strengths: ['Terangkan perbezaan produk dengan jelas dan ringkas', 'Responsif kepada soalan pelanggan'],
            improvements: ['Boleh tanya dahulu bajet pelanggan sebelum terus cadangkan pelan premium'],
            missed: ['Tidak sebut tentang diskaun No Claim Discount (NCD) yang mungkin relevan'],
            betterResponse: 'Sebelum bincang harga, boleh saya tanya — encik ada NCD dari insurans lama tak? Ini boleh jimatkan lagi premium encik.',
            nextStep: 'Follow up dengan sebut NCD dan tawarkan sebut harga bertulis dalam 24 jam.', score: 72);

        $scenarioComplaint = RoleplayScenario::create([
            'organization_id' => $orgA->id, 'created_by' => null, 'training_type_id' => $typesA['Difficult Customer'],
            'product_id' => null, 'title' => 'Pelanggan Sukar: Complain Tuntutan Lambat', 'customer_personality' => 'Frustrated, raised voice',
            'difficulty' => 'hard', 'language' => 'mixed',
            'situation_brief' => 'Pelanggan marah kerana tuntutan kemalangan dia dah 3 minggu belum settle, ugut nak tukar syarikat insurans.',
            'status' => 'active',
        ]);
        $this->endedSession($orgA, $beni, $scenarioComplaint, [
            ['role' => 'agent', 'content' => 'Saya faham kekecewaan encik, mari saya semak status tuntutan encik sekarang juga.'],
            ['role' => 'simulated_customer', 'content' => 'Dah 3 minggu tau! Saya nak jawapan sekarang, bukan "semak dulu"!'],
            ['role' => 'agent', 'content' => 'Betul, saya faham. Boleh saya dapatkan nombor tuntutan encik supaya saya boleh checkkan status terkini dengan jabatan tuntutan?'],
        ], strengths: ['Kekal tenang walaupun pelanggan marah'],
            improvements: ['Perlu beri anggaran masa yang lebih spesifik, bukan sekadar "semak"', 'Boleh tawarkan untuk follow up terus tanpa pelanggan perlu tunggu'],
            missed: ['Tidak minta maaf secara eksplisit atas kelewatan'],
            betterResponse: 'Saya mohon maaf atas kelewatan ini. Beri saya nombor tuntutan encik — saya akan checkkan sekarang dan call encik balik dalam 2 jam dengan status terkini, tak kira apa jawapannya.',
            nextStep: 'Latih semula pada teknik "acknowledge-apologize-act" untuk aduan pelanggan.', score: 48);

        $scenarioColdCall = RoleplayScenario::create([
            'organization_id' => $orgA->id, 'created_by' => $ali->id, 'training_type_id' => $typesA['Cold Approach'],
            'product_id' => null, 'title' => 'Cold Call Prospek Insurans Hayat', 'customer_personality' => 'Busy, dismissive at first',
            'difficulty' => 'easy', 'language' => 'mixed', 'situation_brief' => 'Latihan peribadi Ali untuk cold call prospek yang tak kenal dia.',
            'status' => 'active',
        ]);
        $this->abandonedSession($orgA, $ali, $scenarioColdCall);

        $scenarioFollowUp = RoleplayScenario::create([
            'organization_id' => $orgB->id, 'created_by' => null, 'training_type_id' => $typesB['Follow-up'],
            'product_id' => $travel->id, 'title' => 'Follow-up Selepas Quotation Travel Insurance', 'customer_personality' => 'Non-committal, "will think about it"',
            'difficulty' => 'medium', 'language' => 'mixed',
            'situation_brief' => 'Pelanggan minta quotation seminggu lepas untuk trip ke Jepun, belum reply lagi.',
            'status' => 'active',
        ]);
        $this->endedSession($orgB, $farah, $scenarioFollowUp, [
            ['role' => 'agent', 'content' => 'Hi, saya nak follow up pasal quotation Travel Guard Elite untuk trip Jepun encik minggu lepas — ada apa-apa soalan tak?'],
            ['role' => 'simulated_customer', 'content' => 'Oh ya, saya still consider lagi. Belum decide betul-betul.'],
            ['role' => 'agent', 'content' => 'Tak apa, boleh saya tahu apa yang buat encik masih pertimbangkan? Mungkin saya boleh bantu jelaskan lebih lanjut.'],
        ], strengths: ['Follow-up tepat pada masanya'],
            improvements: ['Perlu gali lebih dalam sebab keraguan pelanggan, bukan terus tanya soalan terbuka luas'],
            missed: ['Tidak sebut tarikh trip yang semakin hampir sebagai urgency'],
            betterResponse: 'Trip encik dalam 3 minggu je lagi kan? Saya risau kalau lambat, harga premium boleh naik sikit sebab dekat dengan tarikh. Apa kata kita finalize hari ni?',
            nextStep: 'Latih teknik create urgency tanpa nampak memaksa.', score: 65);

        $scenarioClosing = RoleplayScenario::create([
            'organization_id' => $orgB->id, 'created_by' => null, 'training_type_id' => $typesB['Closing'],
            'product_id' => $travel->id, 'title' => 'Closing: Pelanggan Ragu-ragu Nak Beli Travel Insurance', 'customer_personality' => 'Hesitant, price-sensitive',
            'difficulty' => 'hard', 'language' => 'mixed', 'situation_brief' => 'Pelanggan dah bandingkan 3 syarikat insurans travel, masih tak decide.',
            'status' => 'active',
        ]);
        $this->endedSession($orgB, $hafiz, $scenarioClosing, [
            ['role' => 'agent', 'content' => 'Berdasarkan apa yang kita bincang, Travel Guard Elite nampak sesuai dengan keperluan encik. Nak saya proceed dengan pendaftaran sekarang?'],
            ['role' => 'simulated_customer', 'content' => 'Hmm, harga dia lagi mahal RM20 dari yang lain punya. Kenapa saya kena pilih ni?'],
            ['role' => 'agent', 'content' => 'RM20 tu untuk perlindungan kecemasan perubatan tanpa had yang syarikat lain tak ada — ia boleh jimatkan ribuan ringgit kalau ada kecemasan luar negara.'],
        ], strengths: ['Cuba closing secara langsung', 'Justifikasi harga dengan nilai tambah'],
            improvements: ['Boleh tanya soalan closing yang lebih spesifik (contoh: nak bayar guna kad apa) berbanding "nak proceed?"'],
            missed: ['Tidak tawarkan sebarang insentif/diskaun untuk push closing'],
            betterResponse: 'RM20 je beza dia untuk perlindungan tanpa had — dan kalau encik daftar hari ni, saya boleh bagi diskaun 5% untuk pendaftaran online. Nak saya hantar link pembayaran sekarang?',
            nextStep: 'Latih teknik closing dengan insentif masa-terhad.', score: 55);

        RoleplayScenario::create([
            'organization_id' => $orgB->id, 'created_by' => null, 'training_type_id' => $typesB['Product Explanation'],
            'product_id' => $travel->id, 'title' => 'Terangkan Perlindungan Bagasi Hilang', 'customer_personality' => 'Curious, first-time traveller',
            'difficulty' => 'easy', 'language' => 'mixed', 'situation_brief' => 'Pelanggan first time travel luar negara, tanya banyak soalan asas.',
            'status' => 'active',
        ]);
        RoleplayScenario::create([
            'organization_id' => $orgB->id, 'created_by' => $farah->id, 'training_type_id' => $typesB['Objection Handling'],
            'product_id' => $travel->id, 'title' => 'Bantahan Peribadi: Pelanggan Kata Dah Ada Insurans Travel Lain', 'customer_personality' => 'Loyal to existing provider',
            'difficulty' => 'medium', 'language' => 'mixed', 'situation_brief' => 'Latihan peribadi Farah untuk kes pelanggan yang loyal dengan syarikat sedia ada.',
            'status' => 'active',
        ]);

        $scenarioWaitingPeriod = RoleplayScenario::create([
            'organization_id' => $orgC->id, 'created_by' => null, 'training_type_id' => $typesC['Product Explanation'],
            'product_id' => $health->id, 'title' => 'Jelaskan Tempoh Menunggu MediShield', 'customer_personality' => 'Detail-oriented, health-conscious',
            'difficulty' => 'easy', 'language' => 'mixed', 'situation_brief' => 'Pelanggan ada sejarah kencing manis, risau tempoh menunggu.',
            'status' => 'active',
        ]);
        $this->endedSession($orgC, $danial, $scenarioWaitingPeriod, [
            ['role' => 'agent', 'content' => 'MediShield ada tempoh menunggu 12 bulan untuk penyakit sedia ada yang diisytiharkan semasa permohonan, termasuk kencing manis kalau encik declare.'],
            ['role' => 'simulated_customer', 'content' => 'Ok, so dalam 12 bulan tu kalau saya kena masuk hospital sebab kencing manis, tak dapat tuntutan langsung ke?'],
            ['role' => 'agent', 'content' => 'Betul, dalam tempoh 12 bulan itu, rawatan berkaitan terus dengan kencing manis yang diisytiharkan tidak dilindungi. Tapi kecemasan lain seperti kemalangan tetap dilindungi dari hari pertama.'],
        ], strengths: ['Jawapan jelas dan tepat tentang tempoh menunggu', 'Bezakan antara penyakit sedia ada dengan kecemasan lain'],
            improvements: ['Boleh tunjuk empati lebih sebelum terus jawab teknikal'],
            missed: [],
            betterResponse: 'Saya faham risau tu — normal sebab ramai tanya soalan sama. Nak saya terangkan penuh macam mana tempoh 12 bulan ni berfungsi?',
            nextStep: 'Sesi ini sudah baik — teruskan latihan pada scenario objection handling untuk tingkatkan lagi.', score: 80);

        $scenarioObjectionClaim = RoleplayScenario::create([
            'organization_id' => $orgC->id, 'created_by' => null, 'training_type_id' => $typesC['Objection Handling'],
            'product_id' => $health->id, 'title' => 'Bantahan: Takut Klaim Ditolak', 'customer_personality' => 'Anxious, distrustful of insurance companies',
            'difficulty' => 'medium', 'language' => 'mixed', 'situation_brief' => 'Pelanggan ada kawan yang klaim insurans kesihatan ditolak, jadi trauma dan skeptikal.',
            'status' => 'active',
        ]);
        $this->endedSession($orgC, $elyana, $scenarioObjectionClaim, [
            ['role' => 'agent', 'content' => 'Saya faham kebimbangan tu. Boleh saya tahu apa sebenarnya sebab klaim kawan encik ditolak dulu?'],
            ['role' => 'simulated_customer', 'content' => 'Dia kata sebab ada penyakit yang tak declare masa mohon dulu.'],
            ['role' => 'agent', 'content' => 'Ah, itu sebab paling biasa klaim ditolak — bukan sebab syarikat insurans "nak elak bayar", tapi sebab maklumat tak lengkap semasa mohon. Selagi kita isytihar semua dengan jujur dan lengkap semasa permohonan, ini tak akan berlaku.'],
        ], strengths: ['Gali punca kebimbangan pelanggan dahulu', 'Jelaskan sebab sebenar penolakan klaim tanpa defensive'],
            improvements: ['Boleh berikan statistik/contoh kadar kelulusan klaim untuk lebih meyakinkan'],
            missed: ['Tidak tawarkan untuk bantu pelanggan lengkapkan borang deklarasi kesihatan bersama-sama'],
            betterResponse: 'Untuk pastikan ni tak berlaku pada encik, jom kita isi borang deklarasi kesihatan sama-sama sekarang — saya bantu pastikan semua lengkap dan betul.',
            nextStep: 'Latih teknik tawar bantuan konkrit (bukan sekadar jelaskan) selepas atasi objection.', score: 60);

        RoleplayScenario::create([
            'organization_id' => $orgC->id, 'created_by' => null, 'training_type_id' => $typesC['Cold Approach'],
            'product_id' => $health->id, 'title' => 'Cold Approach Prospek Keluarga Muda', 'customer_personality' => 'Polite but guarded',
            'difficulty' => 'easy', 'language' => 'mixed', 'situation_brief' => 'Prospek keluarga muda dengan anak kecil, belum pernah beli insurans kesihatan.',
            'status' => 'active',
        ]);
        RoleplayScenario::create([
            'organization_id' => $orgC->id, 'created_by' => $danial->id, 'training_type_id' => $typesC['Difficult Customer'],
            'product_id' => $health->id, 'title' => 'Latihan Peribadi: Soalan Sukar Pasal Pre-existing Condition', 'customer_personality' => 'Confrontational',
            'difficulty' => 'hard', 'language' => 'mixed', 'situation_brief' => 'Latihan peribadi Danial untuk kes pre-existing condition yang kompleks.',
            'status' => 'active',
        ]);
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  list<string>  $strengths
     * @param  list<string>  $improvements
     * @param  list<string>  $missed
     */
    private function endedSession(
        Organization $org, User $agent, RoleplayScenario $scenario, array $messages,
        array $strengths, array $improvements, array $missed, string $betterResponse, string $nextStep, int $score,
    ): RoleplaySession {
        $session = RoleplaySession::create([
            'organization_id' => $org->id, 'agent_id' => $agent->id, 'roleplay_scenario_id' => $scenario->id,
            'scenario_title' => $scenario->title, 'training_type_name' => $scenario->trainingType->name,
            'product_id' => $scenario->product_id, 'customer_personality' => $scenario->customer_personality,
            'difficulty' => $scenario->difficulty, 'language' => $scenario->language, 'situation_brief' => $scenario->situation_brief,
            'status' => 'ended',
            'coaching_strengths' => $strengths, 'coaching_improvement_areas' => $improvements, 'coaching_missed_concerns' => $missed,
            'coaching_better_response_example' => $betterResponse, 'coaching_recommended_next_step' => $nextStep, 'coaching_score' => $score,
            'ended_at' => now()->subDays(random_int(1, 5)),
        ]);
        foreach ($messages as $message) {
            RoleplayMessage::create([
                'organization_id' => $org->id, 'roleplay_session_id' => $session->id,
                'role' => $message['role'], 'content' => $message['content'],
            ]);
        }

        return $session;
    }

    private function abandonedSession(Organization $org, User $agent, RoleplayScenario $scenario): RoleplaySession
    {
        return RoleplaySession::create([
            'organization_id' => $org->id, 'agent_id' => $agent->id, 'roleplay_scenario_id' => $scenario->id,
            'scenario_title' => $scenario->title, 'training_type_name' => $scenario->trainingType->name,
            'product_id' => $scenario->product_id, 'customer_personality' => $scenario->customer_personality,
            'difficulty' => $scenario->difficulty, 'language' => $scenario->language, 'situation_brief' => $scenario->situation_brief,
            'status' => 'abandoned',
        ]);
    }

    private function seedConversations(
        Organization $orgA, Organization $orgB, Organization $orgC,
        User $leaderB,
        User $ali, User $beni, User $farah, User $danial,
        KnowledgeItem $itemClaimDuration, KnowledgeItem $itemMotorExclusions, KnowledgeItem $itemBaggage, KnowledgeItem $itemPreExisting,
        KnowledgeItem $itemClaimDocs, KnowledgeItem $itemTravelAge, KnowledgeItem $itemPanelHospitals,
    ): void {
        // Conv 1 — 3 turns. Turn 1 gatekeeper-style exact match (marked
        // helpful); turn 2 a genuine follow-up sourced from a second item;
        // turn 3 a plain acknowledgement, no source.
        $conv1 = Conversation::create(['organization_id' => $orgA->id, 'agent_id' => $ali->id, 'title' => 'Tuntutan Kemalangan Kereta']);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv1->id, 'role' => 'agent', 'content' => 'Berapa lama proses tuntutan kemalangan kereta?']);
        $reply1 = Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv1->id, 'role' => 'assistant',
            'content' => 'Tuntutan kemalangan kereta anda biasanya diproses dalam masa 14 hari bekerja selepas semua dokumen lengkap kami terima. Kami akan maklumkan status setiap langkah.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgA->id, 'message_id' => $reply1->id, 'knowledge_version_id' => $itemClaimDuration->current_version_id, 'chunk_source_field' => 'customer_response_example', 'chunk_index' => 0, 'similarity_score' => 1.0]);
        AnswerFeedback::create(['organization_id' => $orgA->id, 'message_id' => $reply1->id, 'agent_id' => $ali->id, 'feedback_type' => 'helpful', 'review_status' => 'pending']);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv1->id, 'role' => 'agent', 'content' => 'Ok. Apa dokumen yang saya perlu sediakan untuk pelanggan hantar?']);
        $reply1b = Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv1->id, 'role' => 'assistant',
            'content' => 'Dokumen yang diperlukan: (1) salinan laporan polis, (2) salinan geran kenderaan, (3) salinan lesen memandu sah, (4) gambar kerosakan kenderaan, (5) sebut harga bengkel panel. Semua perlu diserahkan dalam masa 24 jam selepas kejadian.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgA->id, 'message_id' => $reply1b->id, 'knowledge_version_id' => $itemClaimDocs->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.81]);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv1->id, 'role' => 'agent', 'content' => 'Baik, terima kasih!']);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv1->id, 'role' => 'assistant', 'content' => 'Sama-sama! Ada apa-apa lagi saya boleh bantu?', 'response_status' => 'canned']);

        // Conv 2 — 3 turns. Turn 1 reported incorrect, still pending
        // (feedback stays on this specific message, not later ones); turns
        // 2-3 continue the thread with 2 more sourced answers.
        $conv2 = Conversation::create(['organization_id' => $orgA->id, 'agent_id' => $beni->id, 'title' => 'Pengecualian Polisi Motor']);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv2->id, 'role' => 'agent', 'content' => 'Apa yang tak dilindungi dalam Motor Comprehensive Plus?']);
        $reply2 = Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv2->id, 'role' => 'assistant',
            'content' => 'Motor Comprehensive Plus tidak melindungi kerosakan akibat memandu di bawah pengaruh alkohol, kegunaan komersial tanpa deklarasi, dan pemandu tanpa lesen sah.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgA->id, 'message_id' => $reply2->id, 'knowledge_version_id' => $itemMotorExclusions->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.84]);
        AnswerFeedback::create(['organization_id' => $orgA->id, 'message_id' => $reply2->id, 'agent_id' => $beni->id, 'feedback_type' => 'incorrect', 'reason' => 'Pelanggan tanya pasal banjir, jawapan tak sebut langsung.', 'review_status' => 'pending']);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv2->id, 'role' => 'agent', 'content' => 'Kalau kereta kena banjir, still cover ke?']);
        $reply2b = Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv2->id, 'role' => 'assistant',
            'content' => 'Ya, perlindungan banjir dan kecurian termasuk dalam pelan asas Motor Comprehensive Plus.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgA->id, 'message_id' => $reply2b->id, 'knowledge_version_id' => $itemMotorExclusions->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.78]);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv2->id, 'role' => 'agent', 'content' => 'Ok. Kalau berlaku accident, apa langkah pertama yang pelanggan kena buat?']);
        $reply2c = Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv2->id, 'role' => 'assistant',
            'content' => 'Suruh pelanggan buat laporan polis secepat mungkin, dan sediakan salinan geran, lesen memandu, gambar kerosakan, dan sebut harga bengkel panel — semua dalam masa 24 jam selepas kejadian.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgA->id, 'message_id' => $reply2c->id, 'knowledge_version_id' => $itemClaimDocs->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.76]);

        // Conv 3 — 3 turns. Turn 1 reported incorrect, already reviewed;
        // turn 2 directly answers the claim-process question that a real
        // live test earlier came back "insufficient" for (the info exists,
        // it just needed the right phrasing/chunk match); turn 3 a plain ack.
        $conv3 = Conversation::create(['organization_id' => $orgB->id, 'agent_id' => $farah->id, 'title' => 'Perlindungan Bagasi']);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv3->id, 'role' => 'agent', 'content' => 'Berapa perlindungan kehilangan bagasi untuk Travel Guard Elite?']);
        $reply3 = Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv3->id, 'role' => 'assistant',
            'content' => 'Travel Guard Elite melindungi kehilangan bagasi sehingga RM5,000 setiap perjalanan, tertakluk kepada PIR daripada syarikat penerbangan.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgB->id, 'message_id' => $reply3->id, 'knowledge_version_id' => $itemBaggage->current_version_id, 'chunk_source_field' => 'customer_response_example', 'chunk_index' => 0, 'similarity_score' => 1.0]);
        AnswerFeedback::create(['organization_id' => $orgB->id, 'message_id' => $reply3->id, 'agent_id' => $farah->id, 'feedback_type' => 'incorrect', 'reason' => 'Pelanggan nak tau untuk item elektronik, bukan bagasi am.', 'review_status' => 'reviewed', 'reviewed_by' => $leaderB->id, 'reviewed_at' => now()->subDay()]);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv3->id, 'role' => 'agent', 'content' => 'Macam mana pula nak buat tuntutan kalau bagasi betul-betul hilang?']);
        $reply3b = Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv3->id, 'role' => 'assistant',
            'content' => 'Pelanggan perlu dapatkan Property Irregularity Report (PIR) daripada pihak penerbangan, dan sertakan resit pembelian item yang hilang jika ada, sebelum hantar tuntutan kepada kami.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgB->id, 'message_id' => $reply3b->id, 'knowledge_version_id' => $itemBaggage->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.79]);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv3->id, 'role' => 'agent', 'content' => 'Baik, saya akan maklumkan pelanggan.']);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv3->id, 'role' => 'assistant', 'content' => 'Sama-sama! Ada apa-apa lagi saya boleh bantu?', 'response_status' => 'canned']);

        // Conv 4 — 3 turns. Greeting (canned), then a genuine sourced
        // question, then a closing ack — shows a canned reply isn't a dead
        // end, the agent can keep going in the same thread.
        $conv4 = Conversation::create(['organization_id' => $orgB->id, 'agent_id' => $farah->id, 'title' => 'Salam Awal']);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv4->id, 'role' => 'agent', 'content' => 'Hi']);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv4->id, 'role' => 'assistant', 'content' => 'Hai! Ada apa yang saya boleh bantu berkaitan produk atau proses hari ini?', 'response_status' => 'canned']);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv4->id, 'role' => 'agent', 'content' => 'Berapa had umur untuk Travel Guard Elite?']);
        $reply4 = Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv4->id, 'role' => 'assistant',
            'content' => 'Travel Guard Elite terbuka kepada pemohon berumur 6 bulan hingga 75 tahun. Umur 66-75 tahun tertakluk kepada premium tambahan (loading) 50% dan pengisytiharan kesihatan tambahan.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgB->id, 'message_id' => $reply4->id, 'knowledge_version_id' => $itemTravelAge->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.82]);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv4->id, 'role' => 'agent', 'content' => 'Ok terima kasih.']);
        Message::create(['organization_id' => $orgB->id, 'conversation_id' => $conv4->id, 'role' => 'assistant', 'content' => 'Sama-sama! Ada apa-apa lagi saya boleh bantu?', 'response_status' => 'canned']);

        // Conv 5 — 3 turns. Turn 1 sourced answer (marked helpful); turn 2
        // clarifies a nuance of the same policy; turn 3 a second, different
        // sourced question in the same thread.
        $conv5 = Conversation::create(['organization_id' => $orgC->id, 'agent_id' => $danial->id, 'title' => 'Tempoh Menunggu Kesihatan']);
        Message::create(['organization_id' => $orgC->id, 'conversation_id' => $conv5->id, 'role' => 'agent', 'content' => 'Berapa lama tempoh menunggu untuk penyakit sedia ada dalam MediShield?']);
        $reply5 = Message::create(['organization_id' => $orgC->id, 'conversation_id' => $conv5->id, 'role' => 'assistant',
            'content' => 'MediShield mengenakan tempoh menunggu 12 bulan untuk penyakit sedia ada yang diisytiharkan semasa permohonan.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgC->id, 'message_id' => $reply5->id, 'knowledge_version_id' => $itemPreExisting->current_version_id, 'chunk_source_field' => 'customer_response_example', 'chunk_index' => 0, 'similarity_score' => 1.0]);
        AnswerFeedback::create(['organization_id' => $orgC->id, 'message_id' => $reply5->id, 'agent_id' => $danial->id, 'feedback_type' => 'helpful', 'review_status' => 'pending']);
        Message::create(['organization_id' => $orgC->id, 'conversation_id' => $conv5->id, 'role' => 'agent', 'content' => 'Kalau kecemasan macam accident, kena tunggu 12 bulan jugak ke?']);
        $reply5b = Message::create(['organization_id' => $orgC->id, 'conversation_id' => $conv5->id, 'role' => 'assistant',
            'content' => 'Tak, kecemasan seperti kemalangan tetap dilindungi dari hari pertama. Tempoh menunggu 12 bulan tu cuma untuk penyakit sedia ada yang diisytiharkan semasa permohonan.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgC->id, 'message_id' => $reply5b->id, 'knowledge_version_id' => $itemPreExisting->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.8]);
        Message::create(['organization_id' => $orgC->id, 'conversation_id' => $conv5->id, 'role' => 'agent', 'content' => 'Ok faham. Boleh saya tau hospital panel yang ada berdekatan Cheras?']);
        $reply5c = Message::create(['organization_id' => $orgC->id, 'conversation_id' => $conv5->id, 'role' => 'assistant',
            'content' => 'MediShield ada rangkaian lebih 200 hospital panel di seluruh Malaysia, termasuk semua hospital swasta utama di Klang Valley — rawatan di hospital panel tak perlukan pelanggan bayar dahulu (cashless admission).', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgC->id, 'message_id' => $reply5c->id, 'knowledge_version_id' => $itemPanelHospitals->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.77]);

        // Conv 6 — 3 turns, ADR-030 showcase: org A's agent gets an answer
        // sourced from org B's (sibling org) published knowledge, via the
        // knowledge_sharing_group retrieval widening (ADR-030 #7). No
        // feedback — this one's here to demo cross-org retrieval, not the
        // feedback flow.
        $conv6 = Conversation::create(['organization_id' => $orgA->id, 'agent_id' => $ali->id, 'title' => 'Travel Guard Elite Bagasi Tuntutan']);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv6->id, 'role' => 'agent', 'content' => 'Kalau pelanggan hilang bagasi masa travel, berapa banyak boleh tuntut dengan Travel Guard Elite?']);
        $reply6 = Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv6->id, 'role' => 'assistant',
            'content' => 'Travel Guard Elite melindungi kehilangan bagasi sehingga RM5,000 setiap perjalanan. Pelanggan perlu sertakan Property Irregularity Report (PIR) daripada pihak penerbangan, dan resit pembelian item yang hilang jika ada.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgA->id, 'message_id' => $reply6->id, 'knowledge_version_id' => $itemBaggage->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.79]);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv6->id, 'role' => 'agent', 'content' => 'Kalau item yang hilang tu takde resit, still boleh tuntut ke?']);
        $reply6b = Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv6->id, 'role' => 'assistant',
            'content' => 'Resit pembelian diperlukan jika ada — kalau tiada, tuntutan masih boleh diproses tapi mungkin dinilai berdasarkan anggaran nilai munasabah item tersebut. Sebaiknya galakkan pelanggan simpan apa-apa bukti pembelian yang ada.', 'response_status' => 'answered']);
        MessageSource::create(['organization_id' => $orgA->id, 'message_id' => $reply6b->id, 'knowledge_version_id' => $itemBaggage->current_version_id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.7]);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv6->id, 'role' => 'agent', 'content' => 'Baik, saya maklumkan pelanggan. Terima kasih!']);
        Message::create(['organization_id' => $orgA->id, 'conversation_id' => $conv6->id, 'role' => 'assistant', 'content' => 'Sama-sama! Ada apa-apa lagi saya boleh bantu?', 'response_status' => 'canned']);
    }
}
