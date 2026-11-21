<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\VendorSettingsRequest;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VendorSettingsController extends BaseController
{

    public function __construct(
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $sales_commission = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'sales_commission']);
        if (!isset($sales_commission)) {
            $this->businessSettingRepo->add(data: ['type' => 'sales_commission', 'value' => 0]);
        }

        $seller_registration = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'seller_registration']);
        if (!isset($seller_registration)) {
            $this->businessSettingRepo->add(data: ['type' => 'seller_registration', 'value' => 1]);
        }
        return view('admin-views.business-settings.seller-settings');
    }

    /** Settlement timing has its own page; it saves only the settlement values. */
    public function settlement(): View
    {
        return view('admin-views.business-settings.seller-settlement-settings');
    }

    public function update(VendorSettingsRequest $request): RedirectResponse
    {
        $holidayValues = preg_split('/[,\r\n\s]+/', trim((string) $request->get('seller_settlement_holidays', '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $holidays = [];
        foreach ($holidayValues as $holiday) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $holiday);
            if (! $date || $date->format('Y-m-d') !== $holiday) {
                return back()->withErrors(['seller_settlement_holidays' => translate('settlement_holidays_must_use_yyyy_mm_dd')])->withInput();
            }
            $holidays[] = $holiday;
        }

        $section = $request->input('section');
        if ($section !== 'settlement') {
            // Vendor POS, vendor minimum order and vendor order editing are retired: they stay off.
            $this->businessSettingRepo->updateOrInsert(type: 'seller_pos', value: 0);
            $this->businessSettingRepo->updateOrInsert(type: 'minimum_order_amount_by_seller', value: 0);
            $this->businessSettingRepo->updateOrInsert(type: 'vendor_can_edit_order', value: 0);
            $this->businessSettingRepo->updateOrInsert(type: 'seller_registration', value: $request->get('seller_registration', 0));
            $this->businessSettingRepo->updateOrInsert(type: 'vendor_review_reply_status', value: $request->get('vendor_review_reply_status', 0));
            $this->businessSettingRepo->updateOrInsert(type: 'vendor_forgot_password_method', value: $request->get('vendor_forgot_password_method', 'phone'));
        }
        if ($section === 'general') {
            ToastMagic::success(translate('Updated_successfully'));
            return redirect()->back();
        }
        $this->businessSettingRepo->updateOrInsert(
            type: 'seller_settlement_hold_days',
            value: $request->integer('seller_settlement_hold_days', 15)
        );
        $this->businessSettingRepo->updateOrInsert(
            type: 'seller_settlement_working_days',
            value: json_encode(array_values(array_unique($request->input('seller_settlement_working_days', [0, 1, 2, 3, 4]))))
        );
        $this->businessSettingRepo->updateOrInsert(
            type: 'seller_settlement_holidays',
            value: json_encode(array_values(array_unique($holidays)))
        );
        $this->businessSettingRepo->updateOrInsert(
            type: 'seller_settlement_pre_due_alert_days',
            value: $request->integer('seller_settlement_pre_due_alert_days', 5)
        );
        $this->businessSettingRepo->updateOrInsert(
            type: 'seller_settlement_overdue_escalation_days',
            value: $request->integer('seller_settlement_overdue_escalation_days', 2)
        );
        ToastMagic::success(translate('Updated_successfully'));
        return redirect()->back();
    }

}
