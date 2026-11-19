{{-- Shown while the wiki is private (config wiki.public false). $import: the published WikiImport or null. --}}
@unless (config('wiki.public'))
    <div class="wk-note">
        <i class="fas fa-lock" aria-hidden="true"></i>
        <span>
            Private preview: only owners and wiki editors can open the wiki until it launches.
            @if ($import ?? null)
                Game data: {{ $import->source_branch }} @ {{ $import->shortCommit() }}, published {{ $import->published_at?->diffForHumans() }}.
            @endif
        </span>
    </div>
@endunless
