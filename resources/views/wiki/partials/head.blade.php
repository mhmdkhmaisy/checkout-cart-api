{{-- Page heading for the current design. $heading, optional $sub, $crumbs ([label => url|null]) --}}
<header class="wk-head">
    <nav class="wk-crumbs" aria-label="Breadcrumb">
        <a href="{{ route('wiki.index') }}"><i class="fas fa-book-open" aria-hidden="true"></i> Wiki</a>
        @foreach ($crumbs ?? [] as $label => $url)
            <span aria-hidden="true">&rsaquo;</span>
            @if ($url) <a href="{{ $url }}">{{ $label }}</a> @else <span>{{ $label }}</span> @endif
        @endforeach
    </nav>
    <h1>{{ $heading }}</h1>
    @if (!empty($sub)) <p>{{ $sub }}</p> @endif
</header>
@include('wiki.partials.private-note')
