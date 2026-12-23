<?php

namespace App\Support\GitHub;

use RuntimeException;

/** A GitHub call failed. The message is safe to show to a manager; it never holds the token. */
class GitHubException extends RuntimeException
{
    public function status(): int
    {
        return $this->getCode();
    }

    /** Worth trying again later: network trouble, rate limits and GitHub's own errors. */
    public function retryable(): bool
    {
        return in_array($this->getCode(), [0, 403, 429], true) || $this->getCode() >= 500;
    }
}
