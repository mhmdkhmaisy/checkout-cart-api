<form class="wk-search" action="{{ route('wiki.search') }}" method="GET" role="search">
    <i class="fas fa-search" aria-hidden="true"></i>
    <input type="search" name="q" value="{{ $q ?? '' }}" placeholder="Search monsters and items by name or id" aria-label="Search the wiki" minlength="2" required>
    <button type="submit">Search</button>
</form>
