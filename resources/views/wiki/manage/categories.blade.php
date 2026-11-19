@extends('wiki.manage.layout')

@section('manage-title', 'Categories')

@section('manage')
<section class="wk-block">
    <div class="wk-block-head"><h2>Add a category</h2></div>
    <form method="POST" action="{{ route('wiki.manage.categories.store') }}" class="wk-form-grid">
        @csrf
        <label class="wk-field"><span>Name</span><input name="name" maxlength="100" required class="wk-input" value="{{ old('name') }}" placeholder="e.g. Bosses"></label>
        <label class="wk-field"><span>Order <small>(lower first)</small></span><input name="sort" type="number" min="0" max="65535" class="wk-input" value="{{ old('sort', 0) }}"></label>
        <label class="wk-field wk-field-wide"><span>Description <small>(optional)</small></span><input name="description" maxlength="255" class="wk-input" value="{{ old('description') }}"></label>
        <div class="wk-form-actions"><button class="wk-btn wk-btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> Add</button></div>
    </form>
</section>

<section class="wk-block">
    <div class="wk-block-head"><h2>Categories</h2><span class="wk-count">{{ $categories->count() }}</span></div>
    @forelse ($categories as $category)
        <form method="POST" action="{{ route('wiki.manage.categories.update', $category) }}" class="wk-catrow">
            @csrf
            @method('PUT')
            <input name="name" value="{{ $category->name }}" maxlength="100" required class="wk-input" aria-label="Name">
            <input name="sort" type="number" min="0" max="65535" value="{{ $category->sort }}" class="wk-input wk-input-num" aria-label="Order">
            <input name="description" value="{{ $category->description }}" maxlength="255" class="wk-input" aria-label="Description" placeholder="Description">
            <a href="{{ route('wiki.category', $category->slug) }}" class="wk-muted">{{ $category->pages_count }} {{ $category->pages_count === 1 ? 'page' : 'pages' }}</a>
            <button class="wk-btn wk-btn-sm wk-btn-ghost">Save</button>
            <button class="wk-btn wk-btn-sm wk-btn-danger" form="del-{{ $category->id }}">Delete</button>
        </form>
        <form method="POST" action="{{ route('wiki.manage.categories.destroy', $category) }}" id="del-{{ $category->id }}" hidden
              onsubmit="return confirm({{ json_encode('Delete the category ' . $category->name . '? Its pages stay, without a category.') }})">
            @csrf
            @method('DELETE')
        </form>
    @empty
        <p class="wk-empty">No categories yet.</p>
    @endforelse
</section>
@endsection
