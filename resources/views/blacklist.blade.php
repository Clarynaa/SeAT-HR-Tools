@extends('hr::layout')

@section('hr_content')
    @if($settings)
        <details class="card card-body" @if(!$settings['squads']->has($settings['selected']) || $errors->has('squad')) open @endif>
            <summary><i class="fas fa-cog"></i> Settings · Blacklist squad
                — {{ $settings['squads']->get($settings['selected'], 'Not configured') }}
            </summary>
            @if($settings['squads']->isEmpty())
                <p class="mt-3">Create a dedicated hidden squad in SeAT, then return here to select it.</p>
            @else
                <form method="post" action="{{ route('hr.blacklist.settings') }}" class="mt-3">
                    @csrf
                    <label for="squad">Dedicated hidden squad</label>
                    <select class="form-control mb-2" id="squad" name="squad" required>
                        <option value="">Select a squad</option>
                        @foreach($settings['squads'] as $id => $name)
                            <option value="{{ $id }}" @selected($id == $settings['selected'])>{{ $name }} (#{{ $id }})</option>
                        @endforeach
                    </select>
                    <p>Use an empty squad with no privileged roles. Saving immediately moves all matching accounts into this squad and removes their other memberships.</p>
                    <button class="btn btn-primary">Save and synchronize</button>
                </form>
            @endif
        </details>
    @endif
    @if($add || $entries)
        @include('hr::search', ['lookup' => $add])
    @endif
    @if($results)
        <div class="card card-body">
            @include('hr::add')
        </div>
    @endif
    @if($entries)
        @forelse($entries as $entry)
            <div class="card card-body">
                <h5>#{{ $entry->id }} · {{ $entry->name }} · {{ ucfirst($entry->kind) }} #{{ $entry->entity_id }}
                    <span class="badge {{ $entry->active ? 'badge-danger' : 'badge-secondary' }}">{{ $entry->active ? 'Active' : 'Removed' }}</span>
                </h5>
                <small>Added by
                    @include('hr::author', [
                        'userId' => $entry->added_by,
                        'displayName' => $actors->get($entry->added_by)?->name,
                        'portrait' => $actors->get($entry->added_by)?->main_character_id,
                    ]) · {{ $entry->added_at }}</small>
                <p class="text-break" style="white-space:pre-wrap">{{ $entry->reason }}</p>
                @if($entry->ticket_id)
                    @can('global.hr_diplomacy')
                        <a href="{{ route('hr.diplomacy.show', $entry->ticket_id) }}">Diplomacy ticket #{{ $entry->ticket_id }}</a>
                    @endcan
                @endif
                @if(!$entry->active)
                    <small>Removed by
                    @include('hr::author', [
                        'userId' => $entry->removed_by,
                        'displayName' => $actors->get($entry->removed_by)?->name,
                        'portrait' => $actors->get($entry->removed_by)?->main_character_id,
                    ]) · {{ $entry->removed_at }}</small>
                    <p class="text-break" style="white-space:pre-wrap">{{ $entry->removal_reason }}</p>
                @elseif($remove)
                    @include('hr::remove')
                @endif
            </div>
        @empty
            <p>No blacklist entries found.</p>
        @endforelse
        {{ $entries->links('pagination::bootstrap-4') }}
    @elseif($remove)
        @include('hr::remove')
    @endif
@endsection
