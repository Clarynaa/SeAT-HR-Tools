<form method="get" action="{{ route('hr.'.$section) }}" class="mb-3">
    @if(isset($filter))
        <input type="hidden" name="tag" value="{{ $filter }}">
    @endif
    <label for="q">Exact pilot, corporation or alliance name</label>
    <div class="input-group">
        <input class="form-control" id="q" name="q" value="{{ request('q') }}" maxlength="100" required>
        <div class="input-group-append">
            <button class="btn btn-primary">{{ $lookup ? 'Search ESI' : 'Filter records' }}</button>
            <a class="btn btn-default" href="{{ route('hr.'.$section) }}">Clear</a>
        </div>
    </div>
</form>
@if(session('hr_lookup_error'))
    <p class="text-warning">{{ session('hr_lookup_error') }}</p>
@elseif($lookup && request()->filled('q') && !$results)
    <p>No matching pilot, corporation or alliance found in ESI.</p>
@endif
