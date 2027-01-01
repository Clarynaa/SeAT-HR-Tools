<?php

namespace Clarynaa\Hr;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class HrController
{
    private function search(Request $request): array
    {
        if (! $request->filled('q')) {
            return [];
        }

        $name = $request->validate(['q' => 'required|string|max:100'])['q'];
        $directory = new Directory();
        try {
            $matches = $directory->find($name);
        } catch (ValidationException $error) {
            // Keep local records available even if ESI is down.
            $request->session()->now('hr_lookup_error', $error->errors()['q'][0]);
            $matches = [];
        }
        $results = [];
        foreach ($matches as $match) {
            $results[$match['kind'].'-'.$match['entity_id']] = $match;
        }
        // Only server-resolved targets may be submitted.
        $request->session()->put('hr.lookup', $results);

        return $directory->profiles($results);
    }

    private function target(Request $request): array
    {
        $key = $request->validate(['target' => 'required|string'])['target'];
        $target = $request->session()->get('hr.lookup', [])[$key] ?? null;
        if (! $target) {
            throw ValidationException::withMessages(['target' => 'Search again to verify the selected entity.']);
        }

        return $target;
    }

    private function access(Request $request): array
    {
        $section = $request->route('section');
        $opsec = $section === 'recruitment' && Gate::allows('global.hr_opsec');
        abort_unless($opsec || Gate::allows("global.hr_$section"), 403);

        return [$section, $opsec];
    }

    private function visible(string $section, bool $opsec)
    {
        return DB::table('hr_tickets')->where('section', $section)
            ->when(! $opsec, fn ($query) => $query->where('opsec', false));
    }

    public function tickets(Request $request)
    {
        [$section, $opsec] = $this->access($request);
        $tags = $section === 'diplomacy' ? DiplomacyTags::all() : collect();
        $filter = null;
        if ($section === 'diplomacy' && $request->filled('tag')) {
            $filter = (int) $request->validate(['tag' => 'integer|min:1'])['tag'];
            abort_unless($tags->has($filter), 404);
        }
        $results = $this->search($request);
        $tickets = $this->visible($section, $opsec)
            ->when($filter, fn ($query) => $query->whereIn('id',
                DB::table('hr_ticket_tags')->select('ticket_id')->where('tag_id', $filter)))
            ->when($request->filled('q'), fn ($query) => $query->where('name', trim($request->input('q'))))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)->withQueryString();

        $assigned = $tags->isEmpty() ? collect() : DiplomacyTags::forTickets($tickets->pluck('id')->all());

        return view('hr::tickets', compact('section', 'opsec', 'tickets', 'results', 'tags', 'assigned', 'filter'));
    }

    public function open(Request $request)
    {
        [$section, $opsec] = $this->access($request);
        $private = $request->boolean('opsec');
        abort_if($private && ! $opsec, 403);
        $data = $request->validate(['subject' => 'required|string|max:160', 'body' => 'required|string|max:10000']);
        $target = $this->target($request);
        $id = DB::transaction(function () use ($section, $private, $target, $data, $request) {
            $id = DB::table('hr_tickets')->insertGetId($target + [
                'section' => $section, 'subject' => $data['subject'], 'opsec' => $private,
                'author' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->note($id, $data['body'], $private);

            if ($section === 'diplomacy' && $request->has('tags')) {
                DiplomacyTags::sync($id, $request);
            }

            return $id;
        });

        return redirect()->route("hr.$section.show", $id);
    }

    private function note(int $id, string $body, bool $private): void
    {
        $author = auth()->user();
        DB::table('hr_notes')->insert([
            'ticket_id' => $id, 'body' => $body, 'opsec' => $private,
            'author' => $author->id, 'author_name' => $author->name,
            'author_character_id' => $author->main_character_id, 'created_at' => now(),
        ]);
    }

    public function show(Request $request)
    {
        [$section, $opsec] = $this->access($request);
        $ticket = $this->visible($section, $opsec)->find($request->route('id'));
        abort_unless($ticket, 404);
        $notes = DB::table('hr_notes as n')->leftJoin('users as u', 'u.id', '=', 'n.author')
            ->where('n.ticket_id', $ticket->id)
            ->when(! $opsec, fn ($query) => $query->where('n.opsec', false))
            ->orderBy('n.id')->get(['n.*', 'u.name as current_name', 'u.main_character_id as current_character_id']);

        $tags = $section === 'diplomacy' ? DiplomacyTags::all() : collect();
        $selected = $tags->isEmpty() ? [] : DiplomacyTags::forTickets([$ticket->id])->get($ticket->id, []);

        return view('hr::show', compact('section', 'opsec', 'ticket', 'notes', 'tags', 'selected'));
    }

    public function update(Request $request)
    {
        [$section, $opsec] = $this->access($request);
        $data = $request->validate(['action' => 'required|in:note,private,close,reopen', 'body' => 'required|string|max:10000']);
        $private = $data['action'] === 'private';
        abort_if($private && ! $opsec, 403);

        DB::transaction(function () use ($request, $section, $opsec, $data, $private) {
            $ticket = $this->visible($section, $opsec)->lockForUpdate()->find($request->route('id'));
            abort_unless($ticket, 404);
            $action = $data['action'];
            abort_if((bool) $ticket->closed !== ($action === 'reopen'), 409, 'Ticket status changed. Reload the page.');
            $prefix = match ($action) {
                'close' => 'Closed · ',
                'reopen' => 'Reopened · ',
                default => '',
            };
            $this->note($ticket->id, $prefix.$data['body'], $private || $ticket->opsec);
            if (! $private) {
                DB::table('hr_tickets')->where('id', $ticket->id)
                    ->update(['closed' => $action === 'close', 'updated_at' => now()]);
            }
        });

        return redirect()->route("hr.$section.show", $request->route('id'));
    }

    public function entries(Request $request)
    {
        $view = Gate::allows('global.hr_blacklist_view');
        $add = Gate::allows('global.hr_blacklist_add');
        $remove = Gate::allows('global.hr_blacklist_remove');
        abort_unless($view || $add || $remove, 403);
        $section = 'blacklist';
        $results = $add ? $this->search($request) : [];
        $entries = $view ? DB::table('hr_blacklist')
            ->when($request->filled('q'), fn ($query) => $query->where('name', trim($request->input('q'))))
            ->orderByDesc('active')->orderByDesc('id')->paginate(20)->withQueryString() : null;

        $actors = $entries ? DB::table('users')
            ->whereIn('id', $entries->pluck('added_by')->merge($entries->pluck('removed_by'))->filter()->unique())
            ->get(['id', 'name', 'main_character_id'])->keyBy('id') : null;

        $settings = Gate::allows('global.superuser') ? [
            'selected' => Blacklist::squadId(),
            'squads' => DB::table('squads')->where('type', 'hidden')->orderBy('name')->pluck('name', 'id'),
        ] : null;

        return view('hr::blacklist', compact('section', 'results', 'entries', 'actors', 'add', 'remove', 'settings'));
    }

    public function saveSettings(Request $request, Blacklist $blacklist)
    {
        Gate::authorize('global.superuser');
        $data = $request->validate(['squad' => 'required|integer|min:1']);
        $blacklist->configure((int) $data['squad']);

        return redirect()->route('hr.blacklist')->with('hr_message', 'Blacklist squad saved and memberships synchronized.');
    }

    public function add(Request $request, Blacklist $blacklist)
    {
        Gate::authorize('global.hr_blacklist_add');
        $data = $request->validate(['reason' => 'required|string|max:5000', 'ticket' => 'nullable|integer|min:1']);
        $id = $data['ticket'] ?? null;
        if ($id) {
            Gate::authorize('global.hr_diplomacy');
            $ticket = $this->visible('diplomacy', false)->find($id, ['kind', 'name', 'entity_id']);
            abort_unless($ticket, 404);
            $target = (array) $ticket;
        } else {
            $target = $this->target($request);
        }
        $blacklist->add($target, auth()->id(), $data['reason'], $id);

        return redirect()->route('hr.blacklist')->with('hr_message', 'Blacklist entry added and squads synchronized.');
    }

    public function remove(Request $request, Blacklist $blacklist)
    {
        Gate::authorize('global.hr_blacklist_remove');
        $reason = $request->validate(['reason' => 'required|string|max:5000'])['reason'];
        $blacklist->remove($request->validate(['entry' => 'required|integer|min:1'])['entry'], auth()->id(), $reason);

        return redirect()->route('hr.blacklist')->with('hr_message', 'Entry removed. Previous squads were not restored.');
    }
}
