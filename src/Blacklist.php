<?php

namespace Clarynaa\Hr;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Seat\Web\Models\Squads\Squad;

class Blacklist
{
    public function add(array $target, int $actor, string $reason, ?int $ticket = null): void
    {
        $this->sync(function () use ($target, $actor, $reason, $ticket) {
            if (DB::table('hr_blacklist')->where('active', true)
                ->where('kind', $target['kind'])->where('entity_id', $target['entity_id'])->exists()) {
                throw ValidationException::withMessages(['reason' => 'This entity is already blacklisted.']);
            }

            DB::table('hr_blacklist')->insert($target + [
                'ticket_id' => $ticket, 'added_by' => $actor, 'reason' => $reason,
                'added_at' => now(), 'active' => true,
            ]);
        });
    }

    public function remove(int $id, int $actor, string $reason): void
    {
        $this->sync(function () use ($id, $actor, $reason) {
            $changed = DB::table('hr_blacklist')->where('id', $id)->where('active', true)->update([
                'removed_by' => $actor, 'removal_reason' => $reason,
                'removed_at' => now(), 'active' => null,
            ]);
            abort_unless($changed, 404);
        });
    }

    public function sync(?callable $change = null): void
    {
        DB::transaction(function () use ($change) {
            // Serialize changes against the same dedicated squad, including scheduled runs.
            $squad = Squad::withoutGlobalScopes()->whereKey(config('seat-hr.squad_id'))
                ->where('type', 'hidden')->lockForUpdate()->first();
            if (! $squad) {
                throw ValidationException::withMessages([
                    'squad' => 'Configure SEAT_HR_BLACKLIST_SQUAD_ID with a dedicated hidden squad.',
                ]);
            }

            if ($change) {
                $change();
            }

            $wanted = $this->matchingUsers();
            $current = DB::table('squad_member')->where('squad_id', $squad->id)->pluck('user_id');
            $departing = $current->diff($wanted);
            if ($departing->isNotEmpty()) {
                $squad->members()->detach($departing->all());
            }

            // Explicit pivot IDs trigger SeAT's SquadMemberObserver for role changes.
            $others = DB::table('squad_member')->whereIn('user_id', $wanted)
                ->where('squad_id', '<>', $squad->id)->get()->groupBy('squad_id');
            foreach (Squad::withoutGlobalScopes()->whereIn('id', $others->keys())->get() as $other) {
                $other->members()->detach($others[$other->id]->pluck('user_id')->all());
            }

            $joining = $wanted->diff($current);
            if ($joining->isNotEmpty()) {
                $squad->members()->attach($joining->all());
            }
        }, 3);
    }

    public function matchingUsers()
    {
        $ids = fn ($kind) => DB::table('hr_blacklist')->select('entity_id')
            ->where('active', true)->where('kind', $kind);

        return DB::table('refresh_tokens as t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('character_affiliations as a', 'a.character_id', '=', 't.character_id')
            ->whereNull('t.deleted_at')->where('u.name', '<>', 'admin')
            ->where(function ($query) use ($ids) {
                $query->whereIn('t.character_id', $ids('character'))
                    ->orWhereIn('a.corporation_id', $ids('corporation'))
                    ->orWhereIn('a.alliance_id', $ids('alliance'));
            })->distinct()->pluck('t.user_id');
    }
}
