@extends('hr::layout')

@section('hr_content')
    @include('hr::search', ['lookup' => true])
    @if($results)
        <form class="card card-body" method="post" action="{{ route('hr.'.$section.'.open') }}">
            @csrf
            @include('hr::target')
            <label for="subject">Subject</label>
            <input class="form-control mb-3" id="subject" name="subject" maxlength="160" required>
            <label for="body">First interaction</label>
            <textarea class="form-control mb-3" id="body" name="body" rows="4" maxlength="10000" required></textarea>
            @if($opsec)
                <label><input type="checkbox" name="opsec" value="1"> Restrict entire ticket to OPSEC</label>
            @endif
            <button class="btn btn-primary align-self-start">Open ticket</button>
        </form>
    @endif
    <div class="card table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Ticket</th><th>Entity</th><th>Status</th><th>Updated</th></tr></thead>
            <tbody>
            @forelse($tickets as $item)
                <tr>
                    <td><a href="{{ route('hr.'.$section.'.show', $item->id) }}">#{{ $item->id }} {{ $item->subject }}</a>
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
