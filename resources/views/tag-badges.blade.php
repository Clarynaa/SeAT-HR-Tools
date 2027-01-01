@foreach($tags->only($selected) as $tag)
    <a class="badge badge-{{ $tag->color }}" href="{{ route('hr.diplomacy', ['tag' => $tag->id]) }}">{{ $tag->name }}</a>
@endforeach
