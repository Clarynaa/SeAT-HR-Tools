<details class="card card-body mb-3" @if($errors->hasAny(['name', 'color', 'tag'])) open @endif>
    <summary><i class="fas fa-tags mr-1"></i> Manage tags ({{ $tags->count() }})</summary>
    <p class="mt-2 mb-1">Tags are shared across Diplomacy. Editing a tag updates every ticket using it.</p>
    @include('hr::tag-form', ['definition' => null])
    @foreach($tags as $definition)
        <div class="d-flex flex-wrap align-items-center border-top py-2">
            <div class="flex-grow-1">
                @include('hr::tag-form', ['definition' => $definition])
            </div>
            <form method="post" action="{{ route('hr.diplomacy.tags.delete', $definition->id) }}">
                @csrf
                <button class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $definition->name }}">Delete</button>
            </form>
        </div>
    @endforeach
    @if($tags->isNotEmpty())
        <small class="text-muted">Only unused tags can be deleted.</small>
    @endif
</details>
