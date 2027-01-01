<form class="form-inline py-1" method="post"
      action="{{ $definition ? route('hr.diplomacy.tags.edit', $definition->id) : route('hr.diplomacy.tags.create') }}">
    @csrf
    <input class="form-control form-control-sm mr-2 my-1" name="name" maxlength="40" required
           aria-label="Tag name" placeholder="New tag name" value="{{ $definition->name ?? '' }}">
    <select class="form-control form-control-sm mr-2 my-1" name="color" aria-label="Tag color">
        @foreach(\Clarynaa\Hr\DiplomacyTags::COLORS as $color => $label)
            <option value="{{ $color }}" @selected(($definition->color ?? 'primary') === $color)>{{ $label }}</option>
        @endforeach
    </select>
    <button class="btn btn-sm {{ $definition ? 'btn-outline-primary' : 'btn-primary' }} mr-2">
        {{ $definition ? 'Save' : 'Create tag' }}
    </button>
</form>
