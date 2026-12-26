<?php

namespace Clarynaa\Hr;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class Directory
{
    private function request(string $path, ?array $body = null): ?array
    {
        $client = Http::baseUrl('https://esi.evetech.net/latest')->acceptJson()
            ->connectTimeout(3)->timeout(6)
            ->withUserAgent('SeAT-HR-Tools/0.2.0 (+https://github.com/Clarynaa/SeAT-HR-Tools)');
        try {
            $response = $body === null ? $client->get($path) : $client->post($path, $body);
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() && is_array($response->json()) ? $response->json() : null;
    }

    public function find(string $name): array
    {
        $response = $this->request('universe/ids/', [trim($name)]);
        if ($response === null) {
            throw ValidationException::withMessages(['q' => 'ESI is unavailable. Please try again later.']);
        }

        $targets = [];
        foreach (['characters' => 'character', 'corporations' => 'corporation', 'alliances' => 'alliance'] as $key => $kind) {
            foreach ($response[$key] ?? [] as $item) {
                $targets[] = ['kind' => $kind, 'entity_id' => $item['id'], 'name' => $item['name']];
            }
        }

        return $targets;
    }

    public function profiles(array $targets): array
    {
        $canSeeLinks = Gate::allows('global.hr_linked_characters') || Gate::allows('global.hr_opsec');
        $profiles = [];
        $ids = [];
        foreach ($targets as $key => $target) {
            $kind = $target['kind'];
            $id = $target['entity_id'];
            $data = match ($kind) {
                'character' => $this->request("characters/$id/"),
                'corporation' => $this->request("corporations/$id/"),
                'alliance' => [],
            };

            $affiliations = array_filter([
                'Corporation' => $data['corporation_id'] ?? null,
                'Alliance' => $data['alliance_id'] ?? null,
            ]);
            $ids = array_merge($ids, array_values($affiliations));
            $profiles[$key] = $target + [
                'available' => $data !== null,
                'affiliations' => $affiliations,
                'birthday' => isset($data['birthday']) ? substr($data['birthday'], 0, 10) : null,
                'security' => $data['security_status'] ?? null,
                'members' => $data['member_count'] ?? null,
                'linked' => $canSeeLinks ? $this->linkedCharacters($kind, $id) : null,
            ];
        }

        // Resolve public affiliations in one batch. Never send local account links to ESI.
        $names = $ids ? array_column($this->request('universe/names/', array_values(array_unique($ids))) ?? [], 'name', 'id') : [];
        foreach ($profiles as $key => $profile) {
            foreach ($profile['affiliations'] as $label => $id) {
                $profiles[$key]['affiliations'][$label] = $names[$id] ?? "#$id";
            }
        }

        return $profiles;
    }

    private function linkedCharacters(string $kind, int $id)
    {
        $query = DB::table('refresh_tokens as t')
            ->leftJoin('character_infos as c', 'c.character_id', '=', 't.character_id')
            ->whereNull('t.deleted_at')->whereNotNull('t.user_id');

        if ($kind === 'character') {
            $query->whereIn('t.user_id', DB::table('refresh_tokens')->select('user_id')
                ->where('character_id', $id)->whereNull('deleted_at'))
                ->where('t.character_id', '<>', $id);
        } else {
            $query->join('character_affiliations as a', 'a.character_id', '=', 't.character_id')
                ->where("a.{$kind}_id", $id);
        }

        return $query->orderBy('c.name')->pluck('c.name', 't.character_id');
    }
}
