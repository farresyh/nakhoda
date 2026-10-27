<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * ADR-090 — the OCR fallback is unavailable on this host or in this
 * configuration, which is not the same thing as "this document has no text".
 *
 * Both used to return null and the ingestion job told the leader their file was
 * unreadable. When the provider or the PHP extension is the problem, every
 * scanned upload in every organisation fails the same way, and every leader is
 * told to check their document.
 */
class OcrUnavailableException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function rendererMissing(): self
    {
        return new self('imagick_missing', 'Imagick is not installed or enabled, so PDF pages cannot be rendered.');
    }

    public static function apiKeyMissing(): self
    {
        return new self('api_key_missing', 'No OpenAI API key is configured for OCR.');
    }
}
