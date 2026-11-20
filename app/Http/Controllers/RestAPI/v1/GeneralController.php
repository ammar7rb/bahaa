<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\GuestUser;
use App\Models\HelpTopic;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class GeneralController extends Controller
{
    public function faq(): JsonResponse
    {
        return response()->json(HelpTopic::orderBy('ranking')->get(), 200);
    }

    public function get_guest_id(Request $request): JsonResponse
    {
        $guestToken = Str::random(64);
        $guest = new GuestUser();
        $guest->ip_address = $request->ip();
        if (Schema::hasColumn('guest_users', 'access_token_hash')) {
            $guest->access_token_hash = hash('sha256', $guestToken);
        } else {
            $guestToken = null;
        }
        $guest->save();

        // guest_token proves ownership of guest orders; only its hash is stored.
        return response()->json(['guest_id' => $guest->id, 'guest_token' => $guestToken], 200);
    }

    public function contact_store(Request $request): JsonResponse
    {
        if (is_string($request->input('mobile_number'))) {
            $request->merge(['mobile_number' => app(\App\Services\EgyptPhoneService::class)->normalizeLocal($request->input('mobile_number')) ?: null]);
        }
        $validator = Validator::make($request->all(), [
            // A phone number OR an email is enough (e.g. password reset support).
            'mobile_number' => 'required_without:email|nullable|string|regex:/^01[0125][0-9]{8}$/',
            'subject' => 'required',
            'message' => 'required',
            'email' => 'required_without:mobile_number|nullable|email',
            'name' => 'required',
        ], [
            'name.required' => 'اكتب الاسم.',
            'mobile_number.required_without' => 'أدخل رقم الموبايل أو البريد الإلكتروني.',
            'email.required_without' => 'أدخل رقم الموبايل أو البريد الإلكتروني.',
            'mobile_number.regex' => 'أدخل رقم موبايل مصري صحيح من 11 رقمًا.',
            'email.email' => 'البريد الإلكتروني غير صحيح.',
            'subject.required' => 'اكتب عنوان الرسالة.',
            'message.required' => 'اكتب الرسالة.',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $contact = Contact::create([
            'name' => $request['name'],
            'email' => $request['email'] ?? '',
            'mobile_number' => $request['mobile_number'] ?? '',
            'subject' => $request['subject'],
            'message' => $request['message']
        ]);

        return response()->json([
            'message' => 'your_message_send_successfully',
            'conversation_url' => \Illuminate\Support\Facades\URL::temporarySignedRoute('contact.conversation', now()->addMinutes(30), ['contact' => $contact->id]),
        ], 200);
    }
}
