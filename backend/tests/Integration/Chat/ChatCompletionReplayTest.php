<?php

namespace Tests\Integration\Chat;

use App\Models\Conversation;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * ADR-092/093 follow-up: the versioned completion acknowledgement and its replay
 * must survive the real PostgreSQL stack, not just SQLite-in-memory.
 *
 * The SQLite feature suite cannot see three things this suite covers:
 *  1. Laravel's string trimming happens before validation, so exact answer bytes
 *     must survive both the middleware and a `text` column round trip;
 *  2. `similarity_score` is a float8 in PostgreSQL, so a high-precision score has
 *     its own textual representation that the ack and a replay must match exactly;
 *  3. an identical replay must be a true no-op at the storage layer.
 *
 * Opt-in only: guarded environment, dedicated database, real migrations.
 */
class ChatCompletionReplayTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $agent;

    private Conversation $conversation;

    protected function setUp(): void
    {
        require_once __DIR__.'/../../Support/chat-guard.php';
        chatAssertEnvironment($_SERVER + getenv());
        chatAssertDisposableCheckout(dirname(__DIR__, 3));

        parent::setUp();

        chatAssertRuntimeDatabase(DB::connection()->getPdo());
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('r2');

        $this->organization = Organization::factory()->create();
        $this->agent = User::factory()->create([
            'organization_id' => $this->organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
        $this->conversation = Conversation::factory()->create([
            'organization_id' => $this->organization->id,
            'agent_id' => $this->agent->id,
        ]);
        $this->actingAs($this->agent);
    }

    private function pending(): Message
    {
        return Message::factory()->create([
            'organization_id' => $this->organization->id,
            'conversation_id' => $this->conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);
    }

    private function source(float $score = 0.83): array
    {
        $version = KnowledgeVersion::factory()->create(['organization_id' => $this->organization->id]);

        return [
            'knowledge_version_id' => $version->id,
            'chunk_source_field' => 'approved_content',
            'chunk_index' => 0,
            'similarity_score' => $score,
        ];
    }

    private function complete(Message $message, array $overrides = [])
    {
        return $this->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1,
            'content' => 'Synthetic answer.',
            'response_status' => 'answered',
            'sources' => [$this->source()],
            ...$overrides,
        ]);
    }

    /** @return array{content: ?string, score_text: ?string, source_rows: int} */
    private function stored(int $messageId): array
    {
        $row = DB::selectOne(
            'select m.id, m.content, m.response_status, m.updated_at::text as updated_at_text,
                    m.xmin::text as message_row_version,
                    (select count(*) from message_sources s where s.message_id = m.id) as source_rows,
                    (select s.similarity_score::text from message_sources s where s.message_id = m.id order by s.id limit 1) as score_text,
                    (select s.xmin::text from message_sources s where s.message_id = m.id order by s.id limit 1) as source_row_version
               from messages m where m.id = ?',
            [$messageId]
        );

        // xmin is the PostgreSQL row version: it changes on any real UPDATE, so it
        // is the only reliable way to prove a replay wrote nothing. Timestamps are
        // second-precision and identical values can hide a rewriting UPDATE.
        return [
            'content' => $row->content,
            'score_text' => $row->score_text,
            'source_rows' => (int) $row->source_rows,
            'status' => $row->response_status,
            'updated_at_text' => $row->updated_at_text,
            'message_row_version' => $row->message_row_version,
            'source_row_version' => $row->source_row_version,
        ];
    }

    public function test_faq_rollback_and_exact_replay_use_one_postgresql_transaction(): void
    {
        $message = $this->pending();
        $data = [
            'response_status' => 'gatekeeper_match',
            'sources' => [[...$this->source(1.0), 'chunk_source_field' => 'customer_response_example']],
        ];
        $failOnce = true;
        Message::updating(function (Message $row) use ($message, &$failOnce) {
            if ($failOnce && $row->id === $message->id && $row->response_status === 'gatekeeper_match') {
                $failOnce = false;
                $this->assertSame(1, $row->sources()->count());
                throw new RuntimeException('Synthetic interrupted FAQ commit.');
            }
        });
        $this->complete($message, $data)->assertServerError();
        $this->assertFalse($failOnce);
        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertNull($message->fresh()->content);
        $this->assertSame(0, $message->sources()->count());

        $this->complete($message, $data)->assertOk();
        $before = $this->stored($message->id);
        $this->complete($message, $data)->assertOk();
        $this->assertSame($before, $this->stored($message->id));
        $this->assertSame(1, $message->sources()->count());
    }

    public function test_answer_bytes_survive_middleware_and_postgres_text_column(): void
    {
        $message = $this->pending();
        $answer = "  Jawapan: ruang di hadapan, NBSP\u{00A0}di tengah, emoji 😀 dan baris baru.\n";

        $response = $this->complete($message, ['content' => $answer]);

        $response->assertOk();
        $this->assertSame($answer, $response->json('message.content'), 'the ack must return the exact submitted bytes');
        $this->assertSame($answer, $this->stored($message->id)['content'], 'postgres must store the exact bytes');
    }

    public function test_high_precision_source_score_round_trips_and_replays_identically(): void
    {
        $message = $this->pending();
        $score = 0.123456789012345;
        // Build the source once: a replay must resend the same version id, or it
        // is a different payload and 409 is the correct answer.
        $sources = [$this->source($score)];

        $this->complete($message, ['sources' => $sources])->assertOk();
        $storedAfterFirst = $this->stored($message->id);

        // ADR-092 clarification: Laravel binds floats as PDO::PARAM_STR at PHP's
        // configured precision, so the stored representation is the canonicalised
        // one — not a bit-exact copy of the submitted double. What must hold on
        // PostgreSQL is that the stored text is exactly that canonical value and
        // that a replay neither renormalises it nor duplicates the row.
        $canonical = (float) (string) (float) $score;
        $this->assertSame($canonical, (float) $storedAfterFirst['score_text'], 'the stored score must equal the PDO-bound representation');

        $this->complete($message, ['sources' => $sources])->assertOk();
        $storedAfterReplay = $this->stored($message->id);

        $this->assertSame($storedAfterFirst['score_text'], $storedAfterReplay['score_text'], 'a replay must not renormalise the stored score');
        $this->assertSame($storedAfterFirst['source_row_version'], $storedAfterReplay['source_row_version'], 'a replay must not rewrite the source row');
        $this->assertSame($storedAfterFirst['message_row_version'], $storedAfterReplay['message_row_version'], 'a replay must not UPDATE the message row');
        $this->assertSame(1, $storedAfterReplay['source_rows'], 'a replay must not duplicate source rows');
    }

    public function test_ordinary_precision_source_score_survives_the_postgres_round_trip(): void
    {
        $message = $this->pending();
        $score = 0.83;

        $this->complete($message, ['sources' => [$this->source($score)]])->assertOk();

        // Real re-ranker scores are short decimals: these must round trip exactly.
        $this->assertSame($score, (float) $this->stored($message->id)['score_text']);
    }

    public function test_identical_replay_is_a_storage_level_no_op(): void
    {
        $message = $this->pending();
        $payload = ['content' => 'Synthetic answer with trailing space ', 'sources' => [$this->source(0.5)]];

        $first = $this->complete($message, $payload);
        $first->assertOk();
        $before = $this->stored($message->id);

        $second = $this->complete($message, $payload);
        $second->assertOk();

        $this->assertSame($first->json('message'), $second->json('message'), 'the replay ack must be byte-identical');
        $after = $this->stored($message->id);
        $this->assertSame($before['content'], $after['content']);
        $this->assertSame($before['score_text'], $after['score_text']);
        $this->assertSame($before['updated_at_text'], $after['updated_at_text'], 'a no-op replay must not bump updated_at');
        $this->assertSame($before['message_row_version'], $after['message_row_version'], 'a no-op replay must not UPDATE the message row');
        $this->assertSame($before['source_row_version'], $after['source_row_version'], 'a no-op replay must not rewrite the source row');
        $this->assertSame(1, $after['source_rows']);
    }

    public function test_differing_replay_is_rejected_and_leaves_the_row_intact(): void
    {
        $message = $this->pending();
        $this->complete($message)->assertOk();
        $before = $this->stored($message->id);

        $conflict = $this->complete($message, ['content' => 'A different answer.']);

        $conflict->assertStatus(409);
        $after = $this->stored($message->id);
        $this->assertSame($before['content'], $after['content']);
        $this->assertSame($before['score_text'], $after['score_text']);
        $this->assertSame($before['updated_at_text'], $after['updated_at_text']);
        $this->assertSame('answered', $after['status']);
    }

    public function test_unicode_blank_answer_is_rejected_without_writing_a_row(): void
    {
        $message = $this->pending();

        $response = $this->complete($message, ['content' => "\u{00A0}\u{200B} "]);

        $response->assertStatus(422);
        $after = $this->stored($message->id);
        $this->assertNull($after['content'], 'a rejected blank answer must not persist content');
        $this->assertSame('in_progress', $after['status']);
        $this->assertSame(0, $after['source_rows'], 'a rejected answer must not persist sources');
    }
}
