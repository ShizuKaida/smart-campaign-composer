<?php

namespace App\MockProvider;

use Illuminate\Support\Facades\DB;

/**
 * Outcomes queued for a recipient, such as "429, then accepted" (D-83). Requests to that recipient use them in order;
 * when they run out, the random simulation applies again. Other recipients are not affected.
 */
final class Scenarios
{
    /**
     * @param  list<Outcome>  $outcomes
     */
    public function queue(string $to, array $outcomes): void
    {
        DB::connection('provider')->table('provider_scenarios')->insert(array_map(
            fn (Outcome $outcome) => ['to' => $this->normalize($to), 'outcome' => $outcome->value],
            $outcomes,
        ));
    }

    /**
     * Takes the next queued outcome for a recipient, so two parallel requests never get the same one.
     */
    public function next(string $to): ?Outcome
    {
        $row = DB::connection('provider')->selectOne(
            'DELETE FROM provider_scenarios WHERE id = (
                SELECT id FROM provider_scenarios WHERE "to" = ? ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED
            ) RETURNING outcome',
            [$this->normalize($to)],
        );

        return $row === null ? null : Outcome::from($row->outcome);
    }

    public function clear(): void
    {
        DB::connection('provider')->table('provider_scenarios')->delete();
    }

    private function normalize(string $to): string
    {
        return mb_strtolower(trim($to));
    }
}
