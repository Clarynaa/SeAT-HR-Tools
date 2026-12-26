<form method="post" action="{{ route('hr.blacklist.add') }}">
    @csrf
    @isset($ticket)
        <input type="hidden" name="ticket" value="{{ $ticket->id }}">
    @else
        @include('hr::target')
    @endisset
    <label for="reason">Blacklist reason</label>
    <textarea class="form-control mb-2" id="reason" name="reason" maxlength="5000" required></textarea>
    <p class="text-danger">All matching accounts, including linked alts, will lose every other squad. Lifting this entry will not restore those memberships.</p>
    <button class="btn btn-danger">Confirm blacklist</button>
</form>
