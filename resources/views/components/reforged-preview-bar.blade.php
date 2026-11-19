{{-- Thin bar shown on every page while the owner-only Aragon Reforged preview is active. Self-styled so it works in any layout. --}}
@reforged
<div style="position:relative;z-index:2000;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;padding:6px 16px;background:#14070a;border-bottom:1px solid #6b1020;color:#e8d9c8;font:600 13px/1.4 system-ui,-apple-system,'Segoe UI',sans-serif;">
    <img src="{{ asset('assets/reforged/icon.png') }}" alt="" width="18" height="18">
    <span>Aragon Reforged preview: only you can see this design.</span>
    <a href="{{ request()->fullUrlWithQuery(['classic' => 1]) }}" style="color:#d4a574;text-decoration:underline;">View current site</a>
    <form method="POST" action="{{ route('admin.reforged-preview.toggle') }}" style="margin:0;">
        @csrf
        <input type="hidden" name="enabled" value="0">
        <button type="submit" style="cursor:pointer;padding:2px 10px;border-radius:4px;border:1px solid #c41e3a;background:transparent;color:#f0f0f0;font:inherit;">Turn off</button>
    </form>
</div>
@endreforged
