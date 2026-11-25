<?php

namespace App\Http\Requests\API\v3;

use App\Traits\ResponseHandler;
use App\Services\EgyptPhoneService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;

class SellerRegistrationRequest extends FormRequest
{
    use ResponseHandler;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = strtolower(trim((string) $this->input('email')));
        $this->merge([
            'email' => $email !== '' ? $email : null,
            'phone' => app(EgyptPhoneService::class)->normalizeLocal($this->input('phone')),
            'f_name' => trim((string) $this->input('f_name')),
        ]);
    }

    public function rules(): array
    {
        return [
            'f_name' => 'nullable|string|max:100',
            'email' => ['nullable', 'email', \App\Rules\UniqueAccountEmail::vendor()],
            'phone' => ['required', 'regex:/^01[0125][0-9]{8}$/', new \App\Rules\UniqueSellerPhone],
            'password' => 'required|string|min:6|max:255',
            // The current vendor app sends shop details later, not at sign-up.
            'shop_name' => 'nullable|string|max:255',
            'shop_address' => 'nullable|string|max:1000',
            'image' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|extensions:jpg,jpeg,png,webp,gif|max:5120|dimensions:max_width=4096,max_height=4096',
            'logo' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|extensions:jpg,jpeg,png,webp,gif|max:5120|dimensions:max_width=4096,max_height=4096',
            'banner' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|extensions:jpg,jpeg,png,webp,gif|max:5120|dimensions:max_width=4096,max_height=4096',
            'bottom_banner' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|extensions:jpg,jpeg,png,webp,gif|max:5120|dimensions:max_width=4096,max_height=4096',
            'tin_certificate' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg|extensions:pdf,doc,docx,jpg,jpeg|max:5120',
            'policy_version_ids' => 'nullable|array',
            'policy_version_ids.*' => 'integer',
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' => translate('Email is required.'),
            'email.unique' => translate('This email is already registered.'),
            'phone.unique' => translate('This phone number is already registered.'),
            'phone.regex' => 'أدخل رقم موبايل مصري من 11 رقمًا يبدأ بـ 010 أو 011 أو 012 أو 015',
            'password.min' => 'كلمة المرور 6 أحرف على الأقل.',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            response()->json([
                'message' => $this->errorProcessor($validator)
            ], 403)
        );
    }
}
