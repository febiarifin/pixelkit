@props(['role', 'menu', 'group', 'action', 'subject', 'enabled'])
@php
    $available = $menu->ownerKey() !== null;
    $limited = auth()->user()->role->ownOnly($menu, $action);
    $own = $limited || old("scopes.$group.$action", $role->ownOnly($menu, $action) ? 'own' : 'all') === 'own';
@endphp
<select class="data-scope" name="scopes[{{ $group }}][{{ $action }}]" data-scope="{{ $action }}"
    aria-label="Cakupan {{ \App\Models\Role::ACTIONS[$action] }} {{ $subject }}"
    @if ($limited) data-limited @endif @if (! $available) hidden @endif @disabled(! $enabled || ! $available)>
    <option value="all" @disabled($limited) @selected(! $own)>Semua data</option>
    <option value="own" @selected($own)>Data sendiri</option>
</select>
