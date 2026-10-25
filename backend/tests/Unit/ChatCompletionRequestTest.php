<?php

namespace Tests\Unit;

use App\Support\ChatCompletionRequest;
use Illuminate\Http\Request;
use Tests\TestCase;

/** ADR-092: the middleware skip and the controller branch share one predicate. */
class ChatCompletionRequestTest extends TestCase
{
    private function request(string $method, string $uri, array $body = []): Request
    {
        $request = Request::create($uri, $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body));
        $request->headers->set('Accept', 'application/json');

        return $request;
    }

    public function test_exact_version_one_put_is_the_only_trim_skip(): void
    {
        $this->assertTrue(ChatCompletionRequest::isVersionedCompletion(
            $this->request('PUT', '/api/messages/12', ['completion_version' => 1])
        ));
    }

    public function test_non_exact_version_claims_keep_normal_trimming(): void
    {
        // JSON cannot distinguish 1 from 1.0, so only wire-representable shapes
        // are listed; a float claim arrives either as 1 (accepted) or as text.
        foreach ([['completion_version' => '1'], ['completion_version' => '1.0'], ['completion_version' => true], ['completion_version' => 2], ['completion_version' => null], ['completion_version' => [1]], []] as $body) {
            $this->assertFalse(
                ChatCompletionRequest::isVersionedCompletion($this->request('PUT', '/api/messages/12', $body)),
                json_encode($body).' must not skip trimming'
            );
        }
    }

    public function test_other_methods_and_paths_never_skip_trimming(): void
    {
        $this->assertFalse(ChatCompletionRequest::isVersionedCompletion(
            $this->request('POST', '/api/messages/12', ['completion_version' => 1])
        ));
        foreach (['/api/messages/12/sources', '/api/messages/12/feedback', '/api/messages/abc', '/api/conversations/12'] as $uri) {
            $this->assertFalse(ChatCompletionRequest::isVersionedCompletion(
                $this->request('PUT', $uri, ['completion_version' => 1])
            ), $uri.' must not skip trimming');
        }
    }

    public function test_any_version_claim_still_requires_versioned_validation(): void
    {
        $this->assertTrue(ChatCompletionRequest::hasVersionedIntent(
            $this->request('PUT', '/api/messages/12', ['completion_version' => '1'])
        ));
        $this->assertFalse(ChatCompletionRequest::hasVersionedIntent(
            $this->request('PUT', '/api/messages/12', ['content' => 'legacy'])
        ));
        $this->assertFalse(ChatCompletionRequest::hasVersionedIntent(
            $this->request('PATCH', '/api/messages/12', ['completion_version' => 1])
        ));
    }
}
