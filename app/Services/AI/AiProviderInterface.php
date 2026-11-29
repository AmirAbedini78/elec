<?php
declare(strict_types=1);

namespace Myar\Services\AI;

interface AiProviderInterface
{
    public function name(): string;

    /**
     * @param array<int, array{role:string, content:string}> $messages
     * @return array{ok:bool, text?:string, raw?:mixed, error?:string, usage?:array, model?:string, latency_ms?:int}
     */
    public function chat(array $messages, array $options = []): array;
}
