<form method="post" class="mt-3" action="{{ route('hr.blacklist.remove') }}">
    @csrf
    @isset($entry)
        <input type="hidden" name="entry" value="{{ $entry->id }}">
    @else
        <label>Blacklist entry ID <input class="form-control" type="number" min="1" name="entry" required></label>
    @endisset
    <label>Removal reason <input class="form-control" name="reason" maxlength="5000" required></label>
    <button class="btn btn-outline-danger">Remove entry</button>
</form>
