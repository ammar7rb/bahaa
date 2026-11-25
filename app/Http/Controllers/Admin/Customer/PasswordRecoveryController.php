<?php
namespace App\Http\Controllers\Admin\Customer;
use App\Http\Controllers\Controller;
use App\Services\AdminAccountPasswordService;
use App\Services\CustomerPasswordRecoveryService;
use App\Utils\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PasswordRecoveryController extends Controller {
    /**
     * Whoever manages customers and vendors ("people") can reset both kinds of
     * account here; the specific password permissions still grant it on their own.
     */
    public static function canReset(string $type): bool {
        return Helpers::module_permission_check('people')
            || Helpers::module_permission_check($type === 'customer' ? 'customer_password_reset' : 'vendor_password_reset');
    }
    public function index(Request $request, AdminAccountPasswordService $accounts){
        abort_unless(\App\Utils\Helpers::module_permission_check('people'),403);
        $filters=$request->validate(['contact_id'=>'nullable|integer|min:1','type'=>'nullable|in:customer,vendor','q'=>'nullable|string|max:191']);
        $canResetCustomer = self::canReset('customer');
        $canResetVendor = self::canReset('vendor');
        $type = $filters['type'] ?? ($canResetCustomer || !$canResetVendor ? 'customer' : 'vendor');
        $canReset = $type === 'customer' ? $canResetCustomer : $canResetVendor;
        $term=trim((string)($filters['q']??''));
        // Recent support conversations about passwords (customers and vendors), newest activity first.
        $conversations=\App\Models\Contact::query()
            ->where(fn($q)=>$q->where('subject','like','%كلمة المرور%')
                ->orWhereIn('id',DB::table('customer_password_recovery_requests')->whereNotNull('contact_id')->select('contact_id')))
            ->when($request->filled('contact_id'),fn($q)=>$q->whereKey($request->integer('contact_id')))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();
        $requests=DB::table('customer_password_recovery_requests')->leftJoin('users','users.id','=','customer_password_recovery_requests.customer_id')
            ->select('customer_password_recovery_requests.*','users.f_name','users.l_name','users.phone','users.email')
            ->whereIn('contact_id',$conversations->pluck('id'))->orderByDesc('customer_password_recovery_requests.id')->get()->unique('contact_id')->keyBy('contact_id');
        return view('admin-views.customer.password-recovery',[
            'conversations'=>$conversations,'requests'=>$requests,'type'=>$type,'term'=>$term,
            'canReset'=>$canReset,'canResetCustomer'=>$canResetCustomer,'canResetVendor'=>$canResetVendor,
            'results'=>$canReset&&$term!==''?$accounts->search($type,$term):collect(),
            'pendingCount'=>DB::table('customer_password_recovery_requests')->whereIn('status',['pending','verified'])->count(),
            'channel'=>'support_chat']);
    }
    public function reset(Request $request, AdminAccountPasswordService $accounts){
        abort_unless(\App\Utils\Helpers::module_permission_check('people'),403);
        // Any password the administration types is accepted (digits only is fine);
        // the account owner can change it later.
        $data=$request->validate(['type'=>'required|in:customer,vendor','account_id'=>'required|integer|min:1',
            'password'=>'required|string|max:72','must_change'=>'nullable|boolean'],['password.required'=>'اكتب كلمة السر الجديدة.']);
        abort_unless(self::canReset($data['type']), 403);
        $accounts->reset($data['type'],(int)$data['account_id'],$data['password'],(int)auth('admin')->id(),$data['type']==='customer'&&$request->boolean('must_change'));
        return back()->with('recovery_message','تم تغيير كلمة السر، وكل الأجهزة اللي كانت داخلة على الحساب اتعمل لها خروج. ابعت الكلمة الجديدة لصاحب الحساب بنفسك.');
    }
    public function verify(Request $request,int $id,CustomerPasswordRecoveryService $service){
        abort_unless(\App\Utils\Helpers::module_permission_check('people'),403);
        $data=$request->validate(['identity_verified'=>'required|accepted','verification_note'=>'required|string|min:10|max:2000']);
        $record=DB::table('customer_password_recovery_requests')->where('id',$id)->first();abort_unless($record?->customer_id,422);
        $service->verify($id,(int)auth('admin')->id(),$data['verification_note']);return back()->with('recovery_message','تم تسجيل التحقق من صاحب الحساب.');
    }
    public function issue(int $id,CustomerPasswordRecoveryService $service){
        abort_unless(\App\Utils\Helpers::module_permission_check('people'),403);
        $service->issue($id,(int)auth('admin')->id());return back()->with('recovery_message','تم إصدار الكلمة المؤقتة وإرسالها عبر القناة المعتمدة.');
    }
}
