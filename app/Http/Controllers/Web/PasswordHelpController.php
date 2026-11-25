<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Services\CustomerPasswordRecoveryService;
use App\Services\EgyptPhoneService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One "forgot password" page for customers and vendors. The request opens a
 * support conversation; the administration checks the owner and sets a new
 * password from "كلمات السر واستعادة الحسابات".
 */
class PasswordHelpController extends Controller
{
    public const TYPES = ['customer', 'vendor'];

    public function show(Request $request)
    {
        $type = in_array($request->query('type'), self::TYPES, true) ? $request->query('type') : 'customer';
        return response()->view('account-help.password', ['type' => $type])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, CustomerPasswordRecoveryService $recovery, EgyptPhoneService $phones)
    {
        $request->merge([
            'phone' => $phones->normalizeLocal($request->input('phone')),
            'name' => trim((string) $request->input('name')),
            'email' => ($email = strtolower(trim((string) $request->input('email')))) !== '' ? $email : null,
        ]);
        $data = $request->validate([
            'type' => 'required|in:customer,vendor',
            'name' => 'required|string|max:100',
            'phone' => ['required', 'regex:/^01[0125][0-9]{8}$/'],
            'email' => 'nullable|email|max:191',
        ], [
            'type.required' => 'اختار نوع الحساب.',
            'name.required' => 'اكتب اسمك.',
            'phone.required' => 'اكتب رقم الموبايل المسجل.',
            'phone.regex' => 'اكتب رقم موبايل مصري من 11 رقم يبدأ بـ 010 أو 011 أو 012 أو 015.',
            'email.email' => 'الإيميل مش مكتوب صح.',
        ]);

        if ($data['type'] === 'customer') {
            $token = $request->session()->get('customer_recovery_token') ?? bin2hex(random_bytes(32));
            $request->session()->put('customer_recovery_token', $token);
            $contactId = (int) $recovery->request($data['phone'], $token, $data)->contact_id;
        } else {
            $contactId = $this->vendorRequest($data);
        }

        $ids = $request->session()->get('contact_conversation_ids', []);
        $ids[] = $contactId;
        $request->session()->put('contact_conversation_ids', array_values(array_unique($ids)));
        return redirect()->route('contact.conversation', $contactId)
            ->with('conversation_notice', 'وصل طلبك للدعم. هنتأكد إن الحساب بتاعك ونرد عليك هنا في المحادثة دي.');
    }

    private function vendorRequest(array $data): int
    {
        $body = "أطلب استعادة كلمة السر لحساب تاجر.\nالاسم: {$data['name']}\nالموبايل: {$data['phone']}"
            .($data['email'] ? "\nالإيميل: {$data['email']}" : '');
        return DB::transaction(function () use ($data, $body) {
            $contact = Contact::create([
                'sender_type' => 'vendor', 'name' => $data['name'], 'email' => $data['email'] ?? '',
                'mobile_number' => $data['phone'], 'subject' => 'استعادة كلمة المرور — تاجر',
                'message' => $body, 'seen' => false,
            ]);
            DB::table('contact_conversation_messages')->insert([
                'contact_id' => $contact->id, 'sender' => 'requester', 'body' => $body,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return (int) $contact->id;
        });
    }
}
