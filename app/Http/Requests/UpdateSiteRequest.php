<?php

namespace App\Http\Requests;

use App\Models\SitePage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSiteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'registration_enabled' => ['required', 'boolean'],
            'landing_enabled' => ['required', 'boolean'],
            'homepage_id' => ['nullable', 'integer', Rule::exists(SitePage::class, 'id')->where('published', true)->where('audience', 'public')],
            'site_name' => ['nullable', 'string', 'max:48'],
            'tagline' => ['nullable', 'string', 'max:90'],
            'accent' => ['nullable', 'regex:/\A#[a-f0-9]{6}\z/i'],
            'logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048', 'dimensions:max_width=3000,max_height=3000'],
            'favicon' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:512', 'dimensions:max_width=1024,max_height=1024'],
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
            'hero_title' => ['nullable', 'string', 'max:120'],
            'hero_description' => ['nullable', 'string', 'max:500'],
            'hero_button' => ['nullable', 'string', 'max:42'],
            'show_features' => ['boolean'],
            'show_faq' => ['boolean'],
            'meta_description' => ['nullable', 'string', 'max:200'],
            'allow_index' => ['boolean'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'regex:/\A\+?[0-9 \-()]{5,30}\z/'],
            'address' => ['nullable', 'string', 'max:200'],
            'instagram' => ['nullable', 'url:http,https', 'max:255'],
            'facebook' => ['nullable', 'url:http,https', 'max:255'],
            'youtube' => ['nullable', 'url:http,https', 'max:255'],
            'footer' => ['nullable', 'string', 'max:160'],
        ];
    }

    public function messages(): array
    {
        return [
            'homepage_id.exists' => 'Pilih halaman publik yang sudah diterbitkan untuk beranda.',
            'accent.regex' => 'Gunakan warna heksadesimal enam digit, misalnya #345bfa.',
            'phone.regex' => 'Gunakan nomor telepon yang valid.',
        ];
    }
}
