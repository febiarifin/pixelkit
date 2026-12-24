<x-panel :title="$user->exists ? 'Edit pengguna' : 'Tambah pengguna'" section="Pengguna">
    <form class="card max-w-2xl" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" method="POST">
        @csrf
        @if ($user->exists) @method('PUT') @endif
        <div class="form-stack p-6">
            <div class="field">
                <label for="name">Nama lengkap</label>
                <input name="name" id="name" value="{{ old('name', $user->name) }}" required maxlength="100">
            </div>
            <div class="field">
                <label for="email">Email</label>
                <input name="email" id="email" value="{{ old('email', $user->email) }}" type="email" required maxlength="255">
            </div>
            <div class="field">
                <label for="role_id">Role</label>
                @php($selectedRole = (int) old('role_id', $user->role_id))
                <select name="role_id" id="role_id" required @disabled($user->is(auth()->user()))>
                    <option disabled value="" @selected(! $roles->contains('id', $selectedRole))>Pilih role</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected($role->id === $selectedRole)>{{ $role->name }}</option>
                    @endforeach
                </select>
                @if ($user->is(auth()->user()))
                    <input type="hidden" name="role_id" value="{{ $user->role_id }}">
                    <small>Anda tidak dapat mengubah role sendiri.</small>
                @elseif (! auth()->user()->isAdmin())
                    <small>Anda hanya dapat memilih role dengan izin yang juga Anda miliki.</small>
                @endif
            </div>
            @if ($user->is(auth()->user()))
                @can('edit-profile')
                    <a href="{{ route('profile') }}" class="link text-sm">Ubah kata sandi di Profil saya</a>
                @endcan
            @else
                @if ($user->exists)<p class="text-sm">Kosongkan kolom kata sandi jika tidak ingin mengubahnya.</p>@endif
                <x-password :optional="$user->exists" />
                <x-password name="password_confirmation" label="Konfirmasi kata sandi" :optional="$user->exists" />
            @endif
        </div>
        <div class="form-actions">
            <a class="btn" href="{{ route('admin.users.index') }}">Batal</a>
            <button class="btn primary" type="submit">{{ $user->exists ? 'Simpan perubahan' : 'Tambah pengguna' }}</button>
        </div>
    </form>
</x-panel>
