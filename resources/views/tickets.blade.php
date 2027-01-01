@extends('hr::layout')

@section('hr_content')
    @if($section === 'diplomacy')
        @include('hr::tag-manager')
    @endif
    @include('hr::search', ['lookup' => true])
    @if($results)
        <form class="card card-body" method="post" action="{{ route('hr.'.$section.'.open') }}">
            @csrf
            @include('hr::target')
            <label for="subject">Subject</label>
            <input class="form-control mb-3" id="subject" name="subject" maxlength="160" required>
            <label for="body">First interaction</label>
            <textarea class="form-control mb-3" id="body" name="body" rows="4" maxlength="10000" required></textarea>
            @if($tags->isNotEmpty())
                @include('hr::tag-picker', ['selected' => []])
            @endif
            @if($opsec)
                <label><input type="checkbox" name="opsec" value="1"> Restrict entire ticket to OPSEC</label>
            @endif
            <button class="btn btn-primary align-self-start">Open ticket</button>
        </form>
    @endif
    @if($tags->isNotEmpty())
        <nav aria-label="Filter diplomacy tickets by tag" class="mb-3">
            <a class="btn btn-sm {{ $filter ? 'btn-default' : 'btn-dark' }}"
               href="{{ route('hr.diplomacy', request()->only('q')) }}">All tags</a>
            @foreach($tags as $tag)
                <a class="btn btn-sm btn-{{ $filter === $tag->id ? '' : 'outline-' }}{{ $tag->color }}"
                   href="{{ route('hr.diplomacy', request()->only('q') + ['tag' => $tag->id]) }}">
                    @if($filter === $tag->id)<i class="fas fa-check"></i>@endif
                    {{ $tag->name }}
                </a>
            @endforeach
        </nav>
    @endif
    <div class="card table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Ticket</th><th>Entity</th><th>Status</th><th>Updated</th></tr></thead>
            <tbody>
            @forelse($tickets as $item)
                <tr>
                    <td><a href="{{ route('hr.'.$section.'.show', $item->id) }}">#{{ $item->id }} {{ $item->subject }}</a>
                        @if($assigned->has($item->id))
                            <div>@include('hr::tag-badges', ['selected' => $assigned->get($item->id)])</div>
                        @endif
                        @if($item->opsec)<span class="badge badge-warning">OPSEC</span>@endif
                    </td>
                    <td>{{ $item->name }} · {{ ucfirst($item->kind) }}</td>
                    <td>{{ $item->closed ? 'Closed' : 'Open' }}</td>
                    <td>{{ $item->updated_at }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No tickets found. Search ESI to open a ticket.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $tickets->links('pagination::bootstrap-4') }}
@endsection
