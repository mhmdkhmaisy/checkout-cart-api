{{-- Odds cell; drop-odds.js recalculates it for the drop rate typed in. $drop (WikiDrop), $rule, $bond --}}
@php
    $oneIn = \App\Services\Wiki\DropOdds::oneIn($rule, $drop->kind, (int) $drop->chance, (bool) $drop->rare, (bool) $bond, 0);
    $base = \App\Services\Wiki\DropOdds::format($oneIn);
@endphp
<span class="wk-odds is-{{ \App\Services\Wiki\DropOdds::rarity($oneIn) }}" data-odds data-base="{{ $base }}" data-rule="{{ $rule }}" data-kind="{{ $drop->kind }}"
      data-chance="{{ $drop->chance }}" data-rare="{{ $drop->rare ? 1 : 0 }}" data-bond="{{ $bond ? 1 : 0 }}">{{ $base }}</span>
