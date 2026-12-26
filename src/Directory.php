<?php

namespace Clarynaa\Hr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class Directory
{
    public function find(string $name): array
    {
        try {
            $response = Http::acceptJson()->timeout(10)
                ->withUserAgent('SeAT-HR-Tools/1.0 (+https://github.com/Clarynaa/SeAT-HR-Tools)')
                ->post('https://esi.evetech.net/latest/universe/ids/', [trim($name)]);
        } catch (ConnectionException) {
            $response = null;
        }

        if (! $response?->successful() || ! is_array($response->json())) {
            throw ValidationException::withMessages(['q' => 'ESI is unavailable. Please try again later.']);
        }

        $targets = [];
        foreach (['characters' => 'character', 'corporations' => 'corporation', 'alliances' => 'alliance'] as $key => $kind) {
            foreach ($response->json($key, []) as $item) {
                $targets[] = ['kind' => $kind, 'entity_id' => $item['id'], 'name' => $item['name']];
            }
        }

        return $targets;
    }
}
