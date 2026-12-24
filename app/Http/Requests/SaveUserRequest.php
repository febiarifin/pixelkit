<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class SaveUserRequest extends RegisterRequest
{
    public function rules(): array
    {
        $user = $this->route('user');
        $rules = parent::rules();

        $rules['role_id'] = ['required', 'integer', 'exists:roles,id'];

        if ($user && $this->user()->is($user)) {
            $rules['role_id'][] = Rule::in([$this->user()->role_id]);
            $rules['password'] = ['prohibited'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'role_id.in' => 'Anda tidak dapat mengubah role sendiri.',
            'password.prohibited' => 'Ubah kata sandi sendiri melalui Profil saya.',
        ];
    }
}
