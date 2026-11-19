{{-- Switch for the owner-only Aragon Reforged preview, shown at the bottom of the admin dashboard (works in both designs). --}}
@php($previewOn = (bool) auth()->user()?->reforged_preview)
<form method="POST" action="{{ route('admin.reforged-preview.toggle') }}" class="inline-flex">
    @csrf
    <input type="hidden" name="enabled" value="{{ $previewOn ? 0 : 1 }}">
    <button type="submit"
            title="{{ $previewOn ? 'Only you see the Reforged design. Click to switch back.' : 'Preview the Aragon Reforged design. Only you will see it.' }}"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border text-sm font-semibold whitespace-nowrap transition-colors {{ $previewOn ? 'bg-dragon-red border-dragon-red-bright text-white hover:bg-dragon-red-bright' : 'bg-transparent border-dragon-border text-dragon-silver hover:border-dragon-red' }}">
        <img src="{{ asset('assets/reforged/icon.png') }}" alt="" width="18" height="18">
        Reforged preview: {{ $previewOn ? 'On' : 'Off' }}
    </button>
</form>
