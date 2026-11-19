{{-- A written page (both designs). $page, $title, $rendered (html, toc, missing), $defaults (side, main), $subject,
     $subjectGone, $canEdit --}}
@if ($canEdit)
    <div class="wk-pagebar">
        @unless ($page->isPublished())
            <span class="wk-tag wk-tag-draft">Draft</span><span class="wk-pagebar-note">Only owners and wiki editors can see this page.</span>
        @endunless
        <span class="wk-pagebar-actions">
            <a href="{{ route('wiki.manage.pages.edit', $page) }}" class="wk-btn wk-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> Edit</a>
            <a href="{{ route('wiki.manage.pages.history', $page) }}" class="wk-btn wk-btn-sm wk-btn-ghost"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> History</a>
        </span>
    </div>
@endif

@if ($subjectGone)
    <div class="wk-gone"><i class="fas fa-ghost" aria-hidden="true"></i> This {{ $page->type === 'npc' ? 'NPC' : 'item' }} ({{ $page->subject_id }}) is no longer in the published game data.</div>
@endif

<div class="wk-layout {{ $defaults['side'] ? '' : 'wk-layout-full' }}">
    <div class="wk-main">
        <article class="wk-block wk-article">
            @if (count($rendered['toc']) >= 3)
                <nav class="wk-toc" aria-label="Contents">
                    <div class="wk-toc-title">Contents</div>
                    <ol>
                        @foreach ($rendered['toc'] as $h)
                            <li class="wk-toc-{{ $h['level'] }}"><a href="#{{ $h['id'] }}">{{ $h['text'] }}</a></li>
                        @endforeach
                    </ol>
                </nav>
            @endif
            @if (trim((string) $page->content) === '')
                <p class="wk-empty">No article written yet.@if ($canEdit) <a href="{{ route('wiki.manage.pages.edit', $page) }}">Write it</a>.@endif</p>
            @else
                <div class="wk-prose">
                    {!! $rendered['html'] !!}
                </div>
            @endif
            <footer class="wk-article-foot">
                @if ($page->category)
                    <a href="{{ route('wiki.category', $page->category->slug) }}" class="wk-tag"><i class="fas fa-folder" aria-hidden="true"></i> {{ $page->category->name }}</a>
                @endif
                <span>Last edited {{ $page->updated_at->diffForHumans() }}@if ($page->editor) by {{ $page->editor->username }}@endif.</span>
            </footer>
        </article>
        @foreach ($defaults['main'] as $blockHtml)
            {!! $blockHtml !!}
        @endforeach
    </div>
    @if ($defaults['side'])
        <div class="wk-side">{!! $defaults['side'] !!}</div>
    @endif
</div>
