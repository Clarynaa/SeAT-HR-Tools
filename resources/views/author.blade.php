@if($characterId)
    <a href="{{ route('seatcore::character.view.sheet', ['character' => $characterId]) }}">
        {!! img('characters', 'portrait', $characterId, 32, ['class' => 'img-circle mr-1', 'alt' => ''], false) !!}
        <strong>{{ $displayName ?: 'Unknown user' }}</strong>
    </a>
@else
    <strong>{{ $displayName ?: 'Unknown user' }}</strong>
@endif
