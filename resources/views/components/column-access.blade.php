@props(['caption', 'name', 'mode', 'locked' => false, 'limit' => 'edit'])
<label class="column-permission">
    <span>{{ $caption }}</span>
    <select name="{{ $name }}" data-column-mode @disabled($locked)>
        @foreach (\App\Models\Role::COLUMN_MODES as $value => $label)
            @php($blocked = $value !== 'hidden' && ($limit === 'hidden' || ($value === 'edit' && $limit === 'view')))
            <option value="{{ $value }}" @selected($value === $mode) @disabled($blocked)>{{ $label }}</option>
        @endforeach
    </select>
</label>
