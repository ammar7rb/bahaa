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
        $validator = Validator::make($request->all(), [
            'mobile_number' => 'required',
            'subject' => 'required',
            'message' => 'required',
            'email' => 'required',
            'name' => 'required',
        ], [
            'name.required' => 'Name is Empty!',
            'mobile_number.required' => 'Mobile Number is Empty!',
            'subject.required' => ' Subject is Empty!',
            'message.required' => 'Message is Empty!',
            'email.required' => 'Email is Empty!',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $contact = Contact::create([
            'name' => $request['name'],
            'email' => $request['email'],
            'mobile_number' => $request['mobile_number'],
            'subject' => $request['subject'],
            'message' => $request['message']
        ]);

        return response()->json([
            'message' => 'your_message_send_successfully',
            'conversation_url' => \Illuminate\Support\Facades\URL::temporarySignedRoute('contact.conversation', now()->addMinutes(30), ['contact' => $contact->id]),
        ], 200);
    }
}
