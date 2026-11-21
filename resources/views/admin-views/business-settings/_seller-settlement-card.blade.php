<div class="card" id="seller-settlement-settings">
                <div class="card-body d-flex flex-column gap-3 gap-sm-20">
                    @php($settlementHoldDays = getWebConfig(name: 'seller_settlement_hold_days') ?? 15)
                    @php($settlementWorkingDays = getWebConfig(name: 'seller_settlement_working_days'))
                    @php($settlementWorkingDays = is_string($settlementWorkingDays) ? json_decode($settlementWorkingDays, true) : $settlementWorkingDays)
                    @php($settlementWorkingDays = is_array($settlementWorkingDays) ? $settlementWorkingDays : [0, 1, 2, 3, 4])
                    @php($settlementHolidays = getWebConfig(name: 'seller_settlement_holidays'))
                    @php($settlementHolidays = is_string($settlementHolidays) ? json_decode($settlementHolidays, true) : $settlementHolidays)
                    <div>
                        <h3 class="mb-1 text-capitalize">{{ translate('Seller_Settlement_Schedule') }}</h3>
                        <p class="mb-0 fs-12">{{ translate('seller_settlement_settings_snapshot_note') }}</p>
                    </div>
                    <div class="p-12 p-sm-20 bg-section rounded">
                        <div class="row g-4">
                            <div class="col-xl-4 col-md-6">
                                <label class="form-label" for="seller-settlement-hold-days">{{ translate('Settlement_Hold_Working_Days') }}</label>
                                <input type="number" min="0" max="15" class="form-control" name="seller_settlement_hold_days" id="seller-settlement-hold-days" value="{{ old('seller_settlement_hold_days', min(15, (int) $settlementHoldDays)) }}" required>
                                <small class="text-muted">الحد الأقصى 15 يوم عمل. المدة لا تظهر للتاجر؛ يرى تاريخ الاستحقاق فقط.</small>
                            </div>
                            <div class="col-xl-8 col-md-6">
                                <label class="form-label d-block">{{ translate('Settlement_Working_Days') }}</label>
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach([0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت'] as $dayValue => $dayLabel)
                                        <label class="form-check d-flex align-items-center gap-2 mb-0">
                                            <input class="form-check-input" type="checkbox" name="seller_settlement_working_days[]" value="{{ $dayValue }}" @checked(in_array($dayValue, array_map('intval', (array) old('seller_settlement_working_days', $settlementWorkingDays)), true))>
                                            <span>{{ $dayLabel }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="seller-settlement-holidays">{{ translate('Settlement_Holidays') }}</label>
                                <textarea class="form-control" rows="3" name="seller_settlement_holidays" id="seller-settlement-holidays" placeholder="2026-01-07, 2026-04-13">{{ old('seller_settlement_holidays', is_array($settlementHolidays) ? implode(', ', $settlementHolidays) : '') }}</textarea>
                                <small class="text-muted">{{ translate('settlement_holidays_yyyy_mm_dd_hint') }}</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="seller-settlement-pre-due-alert-days">{{ translate('settlement_pre_due_alert_days') }}</label>
                                <input type="number" min="1" max="30" class="form-control" name="seller_settlement_pre_due_alert_days" id="seller-settlement-pre-due-alert-days" value="{{ old('seller_settlement_pre_due_alert_days', getWebConfig(name: 'seller_settlement_pre_due_alert_days') ?? 5) }}" required>
                                <small class="text-muted">{{ translate('settlement_pre_due_alert_days_hint') }}</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="seller-settlement-overdue-escalation-days">{{ translate('settlement_overdue_escalation_days') }}</label>
                                <input type="number" min="1" max="30" class="form-control" name="seller_settlement_overdue_escalation_days" id="seller-settlement-overdue-escalation-days" value="{{ old('seller_settlement_overdue_escalation_days', getWebConfig(name: 'seller_settlement_overdue_escalation_days') ?? 2) }}" required>
                                <small class="text-muted">{{ translate('settlement_timezone_snapshot_hint') }}: {{ getWebConfig(name: 'timezone') ?: config('app.timezone') }}</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
