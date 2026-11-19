{{-- Category listing (both designs). $category, $pages --}}
<section class="wk-block" aria-label="Pages in {{ $category->name }}">
    <div class="wk-block-head"><h2>Pages</h2><span class="wk-count">{{ $pages->count() }}</span></div>
    @if ($pages->isEmpty())
        <p class="wk-empty">No pages in this category yet.</p>
    @else
        <ul class="wk-pagelist">
            @foreach ($pages as $p)
                <li>
                    <a href="{{ $p->url() }}">{{ $p->title }}</a>
                    @unless ($p->isPublished()) <span class="wk-tag wk-tag-draft">Draft</span> @endunless
                    @if ($p->summary) <small>{{ $p->summary }}</small> @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
