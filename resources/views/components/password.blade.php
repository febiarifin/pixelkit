@props(['label' => 'Kata sandi', 'name' => 'password', 'autocomplete' => 'new-password', 'optional' => false])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <div class="password-box">
        <input type="password" name="{{ $name }}" id="{{ $name }}" autocomplete="{{ $autocomplete }}" @required(! $optional) @if ($autocomplete === 'new-password') minlength="8" maxlength="72" placeholder="Minimal 8 karakter" @endif>
        <button type="button" class="icon-btn" data-password aria-label="Tampilkan kata sandi" aria-pressed="false"><i class="fa-solid fa-eye"></i></button>
    </div>
</div>
