<?php

namespace Clarynaa\Hr;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DiplomacyTags
{
    public const COLORS = [
        'primary' => 'Blue', 'success' => 'Green', 'warning' => 'Yellow',
        'danger' => 'Red', 'info' => 'Teal', 'secondary' => 'Grey',
    ];

    public static function all()
    {
        return DB::table('hr_diplomacy_tags')->orderBy('name')->get()->keyBy('id');
    }

    public static function forTickets(array $ids)
    {
        return DB::table('hr_ticket_tags')->whereIn('ticket_id', $ids)->get()
            ->groupBy('ticket_id')->map(fn ($rows) => $rows->pluck('tag_id')->all());
    }

    public function save(Request $request)
    {
        Gate::authorize('global.hr_diplomacy');
        $data = $request->validate([
            'name' => 'required|string|max:40',
            'color' => ['required', Rule::in(array_keys(self::COLORS))],
        ]);
        $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']));
        if ($data['name'] === '') {
            throw ValidationException::withMessages(['name' => 'Enter a tag name.']);
        }
        $data['normalized_name'] = mb_strtolower($data['name']);

        try {
            if ($request->route('tag') !== null) {
                $tag = DB::table('hr_diplomacy_tags')->where('id', $request->route('tag'));
                abort_unless($tag->exists(), 404);
                $tag->update($data);
            } else {
                DB::table('hr_diplomacy_tags')->insert($data);
            }
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'A tag with that name already exists.']);
        }

        return redirect()->route('hr.diplomacy')->with('hr_message', 'Diplomacy tag saved.');
    }

    public function delete(Request $request)
    {
        Gate::authorize('global.hr_diplomacy');
        DB::transaction(function () use ($request) {
            $id = $request->route('tag');
            $tag = DB::table('hr_diplomacy_tags')->where('id', $id)->lockForUpdate();
            abort_unless($tag->first(), 404);
            if (DB::table('hr_ticket_tags')->where('tag_id', $id)->exists()) {
                throw ValidationException::withMessages(['tag' => 'Remove this tag from its tickets before deleting it.']);
            }
            $tag->delete();
        });

        return redirect()->route('hr.diplomacy')->with('hr_message', 'Diplomacy tag deleted.');
    }

    public function assign(Request $request)
    {
        Gate::authorize('global.hr_diplomacy');
        $id = $request->route('id');
        DB::transaction(function () use ($request, $id) {
            $ticket = DB::table('hr_tickets')->where('section', 'diplomacy')
                ->where('opsec', false)->lockForUpdate()->find($id);
            abort_unless($ticket, 404);
            self::sync($id, $request);
        });

        return redirect()->route('hr.diplomacy.show', $id)->with('hr_message', 'Ticket tags updated.');
    }

    // Called inside the ticket creation or assignment transaction.
    public static function sync(int $ticketId, Request $request): void
    {
        $data = $request->validate(['tags' => 'array', 'tags.*' => 'required|integer|min:1|distinct']);
        $ids = $data['tags'] ?? [];
        $valid = DB::table('hr_diplomacy_tags')->whereIn('id', $ids)->lockForUpdate()->pluck('id');
        if ($valid->count() !== count($ids)) {
            throw ValidationException::withMessages(['tags' => 'A selected tag no longer exists. Refresh the ticket.']);
        }

        DB::table('hr_ticket_tags')->where('ticket_id', $ticketId)->delete();
        if ($valid->isNotEmpty()) {
            DB::table('hr_ticket_tags')->insert($valid->map(fn ($id) => [
                'ticket_id' => $ticketId, 'tag_id' => $id,
            ])->all());
        }
    }
}
