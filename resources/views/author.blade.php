@if($portrait)
    {!! img('characters', 'portrait', $portrait, 32, ['class' => 'img-circle mr-1', 'alt' => ''], false) !!}
@endif
<strong>{{ $displayName ?: 'Unknown user' }}</strong> <span class="text-muted">#{{ $userId }}</span>
