@extends('hr::layout')

@section('hr_content')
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
                <small>Added by user #{{ $entry->added_by }} · {{ $entry->added_at }}</small>
                <p class="text-break" style="white-space:pre-wrap">{{ $entry->reason }}</p>
                @if($entry->ticket_id)
                    @can('global.hr_diplomacy')
                        <a href="{{ route('hr.diplomacy.show', $entry->ticket_id) }}">Diplomacy ticket #{{ $entry->ticket_id }}</a>
                    @endcan
                @endif
                @if(!$entry->active)
                    <small>Removed by user #{{ $entry->removed_by }} · {{ $entry->removed_at }}</small>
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
