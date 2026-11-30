<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class FeedRefreshException extends RuntimeException
{
    /**
     * Create a feed refresh failure with its retry classification.
     *
     * @param  string  $message  The feed-facing failure message.
     * @param  bool  $retryable  Whether a queue retry can reasonably recover it.
     * @param  Throwable|null  $previous  The original failure, when available.
     */
    public function __construct(string $message, public bool $retryable = true, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
