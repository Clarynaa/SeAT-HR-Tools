<fieldset class="mb-2">
    <legend class="h6 font-weight-bold">Tags</legend>
    @foreach($tags as $tag)
        <label class="mr-3">
            <input type="checkbox" name="tags[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selected))>
            <span class="badge badge-{{ $tag->color }}">{{ $tag->name }}</span>
        </label>
    @endforeach
</fieldset>
