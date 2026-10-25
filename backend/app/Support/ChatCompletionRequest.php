<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * ADR-092: one definition of a version-1 completion write.
 *
 * Two questions are deliberately separate:
 *  - hasVersionedIntent(): the client claims protocol 1, so the request MUST be
 *    validated as versioned and must fail closed if the claim is malformed.
 *  - isVersionedCompletion(): the claim is exactly valid, so request trimming
 *    may be skipped to preserve the acknowledged answer bytes verbatim.
 *
 * Keeping both here stops the middleware skip and the controller branch from
 * drifting apart, which would reintroduce a false persistence failure.
 */
final class ChatCompletionRequest
{
    public static function hasVersionedIntent(Request $request): bool
    {
        return $request->isMethod('PUT') && $request->exists('completion_version');
    }

    public static function isVersionedCompletion(Request $request): bool
    {
        return self::hasVersionedIntent($request)
            && preg_match('#\Aapi/messages/[0-9]+\z#', $request->path()) === 1
            && $request->input('completion_version') === 1;
    }
}
