<label for="target">Select an ESI result</label>
<select class="form-control mb-3" id="target" name="target" required>
    <option value="">Choose an entity</option>
    @foreach($results as $key => $result)
        <option value="{{ $key }}">{{ $result['name'] }} · {{ ucfirst($result['kind']) }} #{{ $result['entity_id'] }}</option>
    @endforeach
</select>
