<?php

namespace App\Http\Requests\Vendor;

use App\Traits\ResponseHandler;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class LoginRequest extends FormRequest
{
    use ResponseHandler;

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'max:191', function (string $attribute, string $value, \Closure $fail) {
                if (filter_var(trim($value), FILTER_VALIDATE_EMAIL)) return;
                if (!app(\App\Services\EgyptPhoneService::class)->isValid($value)) {
                    $fail(orderUiText('seller_login_identity'));
                }
            }],
            'password' => 'required|string|max:255',
        ];
    }

    /**
     * @return array
     * Get the validation error message
     */
    public function messages(): array
    {
        return [
            'email.required' => translate('The_email_field_is_required'),
            'password.required' => translate('The_password_field_is_required'),
            'password.min' => 'كلمة المرور يجب ألا تقل عن 6 أحرف.',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json(['errors' => $this->errorProcessor($validator)], 422));
        }

        parent::failedValidation($validator);
    }
}
