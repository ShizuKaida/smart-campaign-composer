<?php

namespace Tests\Concerns;

trait MakesSpaRequests
{
    /**
     * Sanctum only starts a session for requests coming from a configured frontend origin (D-61).
     *
     * @return array<string, string>
     */
    protected function spaHeaders(): array
    {
        return ['Origin' => 'http://'.config('sanctum.stateful')[0]];
    }
}
