@extends('hr::layout')

@section('hr_content')
    <a href="{{ route('hr.'.$section) }}">← All tickets</a>
    <div class="card card-body mt-3">
        <h4>#{{ $ticket->id }} {{ $ticket->subject }} · {{ $ticket->closed ? 'Closed' : 'Open' }}</h4>
        <p>{{ $ticket->name }} · {{ ucfirst($ticket->kind) }} #{{ $ticket->entity_id }}</p>
        @if($section === 'diplomacy')
            @if($tags->isNotEmpty())
                <div class="mb-2">@include('hr::tag-badges')</div>
                <details class="mb-3" @if($errors->has('tags')) open @endif>
                    <summary>Edit tags</summary>
                    <form class="mt-2" method="post" action="{{ route('hr.diplomacy.tags.assign', $ticket->id) }}">
                        @csrf
                        @include('hr::tag-picker')
                        <button class="btn btn-sm btn-primary">Save tags</button>
                    </form>
                </details>
            @else
                <p><a href="{{ route('hr.diplomacy') }}">Define tags on the Diplomacy page</a></p>
            @endif
        @endif
        @foreach($notes as $note)
            <div class="border-top pt-2">
                @include('hr::author', [
                    'displayName' => $note->author_name ?? $note->current_name,
                    'characterId' => $note->author_name === null ? $note->current_character_id : $note->author_character_id,
                ])
                <small>· {{ $note->created_at }}</small>
                @if($note->opsec)<span class="badge badge-warning">OPSEC</span>@endif
                <p class="text-break" style="white-space:pre-wrap">{{ $note->body }}</p>
            </div>
        @endforeach
        <form method="post" action="{{ route('hr.'.$section.'.update', $ticket->id) }}">
            @csrf
            <label for="body">{{ $ticket->closed ? 'Reason to reopen' : 'Interaction or closing reason' }}</label>
            <textarea class="form-control mb-2" id="body" name="body" rows="4" maxlength="10000" required></textarea>
            @if($ticket->closed)
                <button class="btn btn-primary" name="action" value="reopen">Reopen ticket</button>
            @else
                <button class="btn btn-primary" name="action" value="note">Add note</button>
                @if($opsec && !$ticket->opsec)
                    <button class="btn btn-warning" name="action" value="private">Add OPSEC note</button>
                @endif
                <button class="btn btn-default" name="action" value="close">Close ticket</button>
            @endif
        </form>
    </div>
    @if($section === 'diplomacy')
        @can('global.hr_blacklist_add')
            <details class="card card-body">
                <summary class="text-danger">Blacklist {{ $ticket->name }}</summary>
                @include('hr::add')
            </details>
        @endcan
    @endif
@endsection
