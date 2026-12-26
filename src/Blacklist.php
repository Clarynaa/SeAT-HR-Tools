<?php

namespace Clarynaa\Hr;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Seat\Web\Models\Squads\Squad;

class Blacklist
{
    public function add(array $target, int $actor, string $reason, ?int $ticket = null): void
    {
        $this->reconcile(function () use ($target, $actor, $reason, $ticket) {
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
        $this->reconcile(function () use ($id, $actor, $reason) {
            $changed = DB::table('hr_blacklist')->where('id', $id)->where('active', true)->update([
                'removed_by' => $actor, 'removal_reason' => $reason,
                'removed_at' => now(), 'active' => null,
            ]);
            abort_unless($changed, 404);
        });
    }

    private static function setting()
    {
        return DB::table('global_settings')->where('name', 'hr_blacklist_squad_id');
    }

    public static function squadId(): int
    {
        return (int) self::setting()->value('value');
    }

    public function configure(int $squadId): void
    {
        $this->reconcile(selection: $squadId);
    }

    public function sync(): void
    {
        $this->reconcile();
    }

    private function reconcile(?callable $change = null, ?int $selection = null): void
    {
        DB::transaction(function () use ($change, $selection) {
            // Lock the setting first so a concurrent sync cannot act on the previous squad.
            $setting = self::setting()->lockForUpdate()->first();
            if (! $setting) {
                throw ValidationException::withMessages(['squad' => 'Run the HR Tools migrations first.']);
            }
            $previous = (int) $setting->value;
            $squad = Squad::withoutGlobalScopes()->whereKey($selection ?? $previous)
                ->where('type', 'hidden')->lockForUpdate()->first();
            if (! $squad) {
                throw ValidationException::withMessages([
                    'squad' => 'Ask a SeAT administrator to select a hidden squad in HR Tools → Blacklist → Settings.',
                ]);
            }

            if ($change) {
                $change();
            }

            $wanted = $this->matchingUsers();
            $current = DB::table('squad_member')->where('squad_id', $squad->id)->pluck('user_id');
            if ($selection !== null && $selection !== $previous) {
                if ($current->diff($wanted)->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'squad' => 'This squad contains users outside the blacklist. Choose a dedicated empty squad.',
                    ]);
                }
                self::setting()->update(['value' => json_encode($selection), 'updated_at' => now()]);
            }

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
