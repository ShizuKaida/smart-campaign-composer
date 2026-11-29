<?php

namespace App\Domain\Generation;

/**
 * Something that happened while content was generated, for the stream to the screen (D-13): `attempt` when a try
 * starts, `delta` for each piece of text Claude writes.
 */
final readonly class GenerationEvent
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $name,
        public array $data,
    ) {}
}
