<?php

namespace App\Http\Requests\API\v3;

use App\Services\EgyptPhoneService;
use App\Traits\ResponseHandler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;

class SellerUpdateRequest extends FormRequest
{
    use ResponseHandler;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'f_name' => 'required|string|max:255',
            'l_name' => 'required|string|max:255',
            'phone' => ['bail', 'nullable', 'string', function (string $attribute, string $value, \Closure $fail): void {
                $phones = app(EgyptPhoneService::class);
                $submitted = $phones->normalizeLocal($value);
                if (!$submitted || $submitted !== $phones->normalizeLocal((string) $this->seller?->phone)) {
                    $fail(translate('vendor_login_phone_managed'));
                }
            }],
            'password' => 'prohibited',
            'bank_name' => 'sometimes|nullable|string|max:255',
            'branch' => 'sometimes|nullable|string|max:255',
            'account_no' => 'sometimes|nullable|string|max:255',
            'holder_name' => 'sometimes|nullable|string|max:255',
            'image' => getRulesStringForImageValidation(
                rules: ['nullable'],
                skipMimes: ['.svg', '.gif'],
                maxSize: getFileUploadMaxSize(unit: 'kb'),
                isDisallowed: true),
        ];
    }

    public function messages(): array
    {
       return [
           'password.prohibited' => translate('vendor_change_password_from_account'),
           'image.required' => translate('Profile image is required.'),
           'image.mimes' => translate('The profile image must be a file of type: ') . getFileUploadFormats(skip: ['.svg', '.gif'], asMessage: true),
           'image.max' => translate('The profile image may not be greater than ') . getFileUploadMaxSize() . ' MB.',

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
