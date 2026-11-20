<?php

namespace App\Services;

use App\Models\{Order, OrderDetail, RefundRequest, RefundStatus, RefundTransaction, VendorFulfillmentRequest};
use DomainException;
use Illuminate\Support\Facades\{DB, Schema};

/** Administration-owned customer refunds. Vendor fees and vendor receivables are separate ledgers. */
class VendorFulfillmentRefundService
{
    public function prepare(int $requestId,int $lineId,float $amount,int $adminId,string $reason): RefundRequest
    {
        if(!is_finite($amount)||$amount<=0||trim($reason)==='')throw new DomainException('حدد مبلغ رد العميل وسبب المراجعة.');
        $orderId=VendorFulfillmentRequest::findOrFail($requestId)->order_id;
        return DB::transaction(function()use($orderId,$requestId,$lineId,$amount,$adminId,$reason){
            $order=Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            $row=VendorFulfillmentRequest::lockForUpdate()->findOrFail($requestId);
            if(!in_array($row->status,['canceled','rejected'],true)||$order->payment_status!=='paid')throw new DomainException('رد العميل متاح بعد إغلاق الجزء المدفوع ومراجعة الإدارة.');
            if(!DB::table('vendor_fulfillment_request_items')->where('request_id',$requestId)->where('order_detail_id',$lineId)->exists())abort(404);
            $line=OrderDetail::where('order_id',$order->id)->lockForUpdate()->findOrFail($lineId);
            $amount=round($amount,2);
            // Administration applies the existing discount/tax/refund rules. The
            // explicit amount cannot exceed the paid customer line or order balance.
            $maximum=$this->lineValue($line);
            // A fully canceled order may also return its shipping; the order-wide cap below still applies.
            if($order->order_status==='canceled')$maximum=max($maximum,(float)$order->order_amount-(float)RefundRequest::where('order_id',$order->id)->where('status','!=','rejected')->where('order_details_id','!=',$lineId)->sum('amount'));
            if($amount>$maximum+0.00000001)throw new DomainException('مبلغ الرد يتجاوز قيمة بند العميل. راجع الخصومات والضرائب قبل الاعتماد.');
            $existing=RefundRequest::where('order_details_id',$lineId)->lockForUpdate()->first();
            if($existing){
                if((int)$existing->fulfillment_request_id!==$requestId||abs((float)$existing->amount-$amount)>0.00000001)throw new DomainException('يوجد طلب رد سابق للبند بشروط مختلفة؛ راجعه بدل إنشاء رد ثانٍ.');
                return $existing;
            }
            app(OrderRefundBoundary::class)->assertNoOrderWideRefund($order);
            $reserved=(float)RefundRequest::where('order_id',$order->id)->where('status','!=','rejected')->sum('amount');
            if($reserved+$amount>(float)$order->order_amount+0.00000001)throw new DomainException('إجمالي الردود يتجاوز مبلغ العميل المدفوع.');
            $refund=RefundRequest::create(['fulfillment_request_id'=>$requestId,'order_details_id'=>$lineId,'customer_id'=>$order->is_guest ? 0 : $order->customer_id,
                'order_id'=>$order->id,'product_id'=>$line->product_id,'amount'=>$amount,'status'=>'pending','refund_reason'=>$reason,'images'=>[],'change_by'=>'admin']);
            $lineRefundBefore = $line->refund_request;
            $line->update(['refund_request'=>1]);
            app(OrderFinancialAuditService::class)->record($order,'vendor_portion_refund_prepared','refund_requests',$refund->id,
                ['request_id'=>$requestId,'customer_refund_amount'=>$amount,
                    'financial_before'=>['reserved_refunds'=>$reserved,'line_refund_request'=>$lineRefundBefore],
                    'financial_after'=>['reserved_refunds'=>$reserved+$amount,'line_refund_request'=>1]],$adminId);
            return $refund;
        },3);
    }

    public function process(int $id,array $data,int $adminId): RefundRequest
    {
        validator($data,['refund_status'=>'required|in:pending,approved,rejected,refunded','payment_method'=>'nullable|string|max:100',
            'payment_info'=>'nullable|string|max:1000','approved_note'=>'nullable|string|max:2000','rejected_note'=>'nullable|string|max:2000'])->validate();
        $orderId=RefundRequest::findOrFail($id)->order_id;
        return DB::transaction(function()use($orderId,$id,$data,$adminId){
            $order=Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            $refund=RefundRequest::lockForUpdate()->findOrFail($id);$row=VendorFulfillmentRequest::findOrFail($refund->fulfillment_request_id);
            if((int)$row->order_id!==(int)$order->id||!in_array($row->status,['canceled','rejected'],true))throw new DomainException('طلب رد العميل لا يطابق جزءًا مغلقًا.');
            $status=$data['refund_status'];
            $method=(string)($data['payment_method']??'');
            $reference=trim((string)($data['payment_info']??''));
            if($status==='refunded')$this->assertGuestRefundMethod($order,$method,$reference);
            if($refund->status===$status)return $refund;
            if($refund->status==='refunded')throw new DomainException('تم رد هذا المبلغ بالفعل؛ لا يمكن تكراره أو تعديل تاريخه.');
            if(!in_array($status,['pending','approved','rejected','refunded'],true))throw new DomainException('حالة الاسترداد غير صحيحة.');
            $beforeStatus = $refund->status;
            $update=['status'=>$status,'change_by'=>'admin'];
            if($status==='refunded'){
                if($order->payment_status!=='paid')throw new DomainException('لم يؤكد دفع العميل.');
                app(OrderRefundBoundary::class)->assertNoOrderWideRefund($order);
                $paid=(float)RefundRequest::where('order_id',$order->id)->where('status','refunded')->sum('amount');
                if($paid+(float)$refund->amount>(float)$order->order_amount+0.00000001)throw new DomainException('إجمالي الاسترداد يتجاوز المبلغ المدفوع.');
                if($method===''||$reference==='')throw new DomainException('حدد وسيلة رد العميل ومرجع تأكيدها.');
                $walletBefore = null; $walletAfter = null;
                if(in_array($method,['customer_wallet','purchase_wallet'],true)){
                    if((int)getWebConfig('wallet_status')!==1||(int)getWebConfig('wallet_add_refund')!==1)throw new DomainException('رد العميل إلى المحفظة غير مفعل في إعدادات الاسترداد الحالية.');
                    $walletBefore = (float) DB::table('users')->where('id', $refund->customer_id)->lockForUpdate()->value('wallet_balance');
                    $transaction=app(CustomerPurchaseWalletPolicyService::class)->creditPurchaseRefundBaseCurrency((int)$refund->customer_id,(float)$refund->amount,'vendor-fulfillment-refund-'.$refund->id);
                    if(abs((float)$transaction->credit-(float)$refund->amount)>0.00000001||(int)$transaction->user_id!==(int)$refund->customer_id)throw new DomainException('مرجع المحفظة لا يطابق رد العميل.');
                    $walletAfter = (float) DB::table('users')->where('id', $refund->customer_id)->value('wallet_balance');
                }
                RefundTransaction::create(['order_id'=>$order->id,'payment_for'=>'Refund Request','payer_id'=>$adminId,'payment_receiver_id'=>$order->is_guest ? null : $refund->customer_id,
                    'paid_by'=>'admin','paid_to'=>'customer','payment_method'=>$method,'payment_status'=>'paid','amount'=>$refund->amount,
                    'transaction_type'=>'Refund','order_details_id'=>$refund->order_details_id,'refund_id'=>$refund->id]);
                $update['payment_info']=$reference;
                if(!$order->is_guest)app(CustomerPurchaseLimitService::class)->returnRefundedOrderDetailLimit($order,OrderDetail::findOrFail($refund->order_details_id),$refund->id);
                app(OrderFinancialAuditService::class)->record($order,'vendor_portion_customer_refunded','refund_requests',$refund->id,
                    ['request_id'=>$row->id,'customer_refund_amount'=>$refund->amount,'vendor_debit'=>0,'method'=>$method,'reference'=>$reference,
                        'financial_before'=>['refunded_total'=>$paid, 'customer_wallet'=>$walletBefore, 'refund_status'=>$beforeStatus],
                        'financial_after'=>['refunded_total'=>$paid+(float)$refund->amount, 'customer_wallet'=>$walletAfter, 'refund_status'=>$status]],$adminId);
            }
            foreach(['approved_note','rejected_note'] as $field)if(isset($data[$field]))$update[$field]=$data[$field];
            if($order->is_guest)$update['customer_id']=0;
            $refund->update($update);OrderDetail::whereKey($refund->order_details_id)->update(['refund_request'=>['pending'=>1,'approved'=>2,'rejected'=>3,'refunded'=>4][$status]]);
            $statusReceipt = RefundStatus::create(['refund_request_id'=>$id,'change_by'=>'admin','change_by_id'=>$adminId,'status'=>$status,'message'=>$data['approved_note']??$data['rejected_note']??$data['payment_info']??null]);
            app(OrderFinancialAuditService::class)->record($order,'vendor_portion_refund_status_changed','refund_statuses',$statusReceipt->id,
                ['financial_before'=>['refund_status'=>$beforeStatus, 'refund_amount'=>(float)$refund->amount],
                    'financial_after'=>['refund_status'=>$status, 'refund_amount'=>(float)$refund->amount]],$adminId);
            DB::afterCommit(fn()=>\App\Events\RefundEvent::dispatch($status,$order,$refund,OrderDetail::findOrFail($refund->order_details_id)));
            return $refund->fresh();
        },3);
    }

    private function lineValue(OrderDetail $line): float
    {
        return max(0,(float)$line->price*(int)$line->qty-(float)$line->discount+($line->tax_model==='include'?0:(float)$line->tax));
    }

    /**
     * Amount the customer paid for each closed line of this portion, still not refunded.
     * When the whole order was canceled, the shipping the customer paid is added to the last line.
     *
     * @return array<int, float> order_detail_id => suggested refund
     */
    public function suggested(VendorFulfillmentRequest $row, Order $order): array
    {
        $lineIds=DB::table('vendor_fulfillment_request_items')->where('request_id',$row->id)->pluck('order_detail_id')->map(fn($id)=>(int)$id)->all();
        $lines=OrderDetail::where('order_id',$order->id)->whereIn('id',$lineIds)->orderBy('id')->get();
        $reserved=(float)RefundRequest::where('order_id',$order->id)->where('status','!=','rejected')->sum('amount');
        $remaining=max(0,(float)$order->order_amount-$reserved);
        $result=[];
        foreach($lines as $line){
            if(RefundRequest::where('order_details_id',$line->id)->where('status','!=','rejected')->exists())continue;
            $value=min($this->lineValue($line),$remaining);
            $result[$line->id]=round($value,2);$remaining-=$value;
        }
        if($result&&$order->order_status==='canceled'&&$remaining>0){
            $last=array_key_last($result);$result[$last]=round($result[$last]+$remaining,2);
        }
        return array_filter($result,fn($amount)=>$amount>0);
    }

    /**
     * One administrative action: prepares and completes the customer refund for every
     * closed line of the portion, then records the portion's financial review as done.
     *
     * @param array<int, float> $amounts order_detail_id => amount
     * @return RefundRequest[]
     */
    public function refundNow(int $requestId,array $amounts,string $method,?string $reference,string $note,int $adminId): array
    {
        if(!in_array($method,['purchase_wallet','manual'],true))throw new DomainException('اختر طريقة رد المبلغ.');
        $reference=trim((string)$reference);
        if($method==='manual'&&$reference==='')throw new DomainException('اكتب مرجع التحويل اليدوي للعميل.');
        $amounts=array_filter(array_map(fn($a)=>round((float)$a,2),$amounts),fn($a)=>$a>0);
        if(!$amounts)throw new DomainException('حدد مبلغ الرد.');
        $orderId=VendorFulfillmentRequest::findOrFail($requestId)->order_id;
        return DB::transaction(function()use($orderId,$requestId,$amounts,$method,$reference,$note,$adminId){
            $order=Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            $this->assertGuestRefundMethod($order,$method,$reference);
            $refunds=[];
            foreach($amounts as $lineId=>$amount){
                $refund=$this->prepare($requestId,(int)$lineId,$amount,$adminId,$note);
                $refunds[]=$this->process($refund->id,['refund_status'=>'refunded','payment_method'=>$method==='purchase_wallet'?'purchase_wallet':'manual',
                    'payment_info'=>$method==='purchase_wallet'?'purchase-wallet-refund-'.$refund->id:$reference,'approved_note'=>$note],$adminId);
            }
            $review=DB::table('vendor_fulfillment_financial_reviews')->where('request_id',$requestId)->lockForUpdate()->first();
            if($review&&$review->status!=='reviewed'){
                DB::table('vendor_fulfillment_financial_reviews')->where('id',$review->id)->update(['status'=>'reviewed',
                    'admin_note'=>'رد للعميل '.collect($refunds)->map(fn($r)=>'#'.$r->id.' ('.number_format((float)$r->amount,2).')')->implode('، ').' — '.$note,
                    'reviewed_by'=>$adminId,'reviewed_at'=>now(),'updated_at'=>now()]);
                if(Schema::hasTable('order_operational_alerts'))\App\Models\OrderOperationalAlert::where('idempotency_key','vendor-portion-review-'.$requestId)->update(['resolved_at'=>now()]);
            }
            return $refunds;
        },3);
    }

    private function assertGuestRefundMethod(Order $order,string $method,string $reference): void
    {
        if($order->is_guest&&($method!=='manual'||$reference===''))throw new DomainException('طلب زائر: الرد يدوي فقط للمرسل الأصلي مع رقم مرجع التحويل.');
    }
}
