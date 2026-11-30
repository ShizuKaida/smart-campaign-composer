<?php

namespace App\Domain\Campaign;

use RuntimeException;

/**
 * A campaign operation that cannot go ahead, with the error code and parameters the API returns (D-56).
 */
final class CampaignBlocked extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly array $params = [],
        public readonly int $status = 422,
    ) {
        parent::__construct($errorCode);
    }
}
