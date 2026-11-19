{{-- A written page (both designs). $page, $rendered (html, toc, missing), $defaults (side, main), $subject,
     $subjectGone, $canEdit. Edit and History are tabs in the wiki top bar; category and last-edited are set by
     wiki/page.blade.php. --}}
@if ($canEdit && !$page->isPublished())
    <div class="wk-notice wk-notice-draft"><span class="wk-tag wk-tag-draft">Draft</span> Only owners and wiki editors can see this page.</div>
@endif

@if ($subjectGone)
    <div class="wk-gone"><i class="fas fa-ghost" aria-hidden="true"></i> This {{ $page->type === 'npc' ? 'NPC' : 'item' }} ({{ $page->subject_id }}) is no longer in the published game data.</div>
@endif

<div class="wk-layout">
    @if ($defaults['side'])
        <div class="wk-side">{!! $defaults['side'] !!}</div>
    @endif
    <div class="wk-main">
        <article class="wk-article">
            @if (trim((string) $page->content) === '')
                <p class="wk-empty">No article written yet.@if ($canEdit) <a href="{{ route('wiki.manage.pages.edit', $page) }}">Write it</a>.@endif</p>
            @else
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
                <div class="wk-prose">
                    {!! $rendered['html'] !!}
                </div>
            @endif
        </article>
        @foreach ($defaults['main'] as $blockHtml)
            {!! $blockHtml !!}
        @endforeach
    </div>
</div>
