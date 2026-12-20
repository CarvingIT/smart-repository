@extends('layouts.app',['class'=> 'off-canvas-sidebar'])

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header card-header-primary">
                    <h4 class="card-title">{{ $collection->name }} :: {{ __('SOAP based subscription') }}</h4>
                </div>
                <div class="card-body">
                    @if(session('alert-danger'))
                        <div class="alert alert-danger">{{ session('alert-danger') }}</div>
                    @endif
                    <p>{{ __('Enter the subscriber details below. A challan will be generated and you will be sent to the payment gateway.') }}</p>

                    @php
                        $pricingMode = $pricingMode ?? 'fixed';
                        $activePlans = $activePlans ?? [];
                        $defaultCustomerType = old('customer_type');
                        if (empty($defaultCustomerType) && !empty($activePlans)) {
                            $defaultCustomerType = $activePlans[0]['customer_type'] ?? 'Individual';
                        }
                        $defaultCustomerType = $defaultCustomerType ?: 'Individual';
                    @endphp

                    @if($pricingMode === 'plan_based')
                        @if(empty($activePlans))
                            <div class="alert alert-warning">
                                {{ __('No active subscription plans are currently configured for this collection.') }}
                            </div>
                        @else
                            <div class="mb-3 p-3" id="plan-summary-box" style="background: #f8f9fa; border: 1px solid #e0e0e0; border-radius: 4px;">
                                <div><strong>{{ __('Selected Plan') }}:</strong> <span id="summary-plan-name">-</span> (<span id="summary-customer-type">-</span>)</div>
                                <div><strong>{{ __('Amount (INR)') }}:</strong> &#8377;<span id="summary-amount">0.00</span></div>
                                <div><strong>{{ __('Validity') }}:</strong> <span id="summary-validity">-</span></div>
                            </div>
                        @endif
                    @else
                        <div class="mb-3">
                            <strong>{{ __('Amount') }}:</strong>
                            @if(isset($subscriptionConfig->soap_subscription_amount) && $subscriptionConfig->soap_subscription_amount !== '')
                                {{ $subscriptionConfig->soap_subscription_amount }}
                            @else
                                {{ __('Not configured') }}
                            @endif
                        </div>
                    @endif

                    <form method="POST" action="/collection/{{ $collection->id }}/soap-subscription">
                        @csrf
                        @if($pricingMode === 'plan_based')
                        <div class="row align-items-center mb-3">
                            <label for="customer_type" class="col-md-4 col-form-label text-md-right" style="color: black;">{{ __('Customer Type') }} :</label>
                            <div class="col-md-5">
                                <select name="customer_type" id="customer_type" class="form-control" required @if(empty($activePlans)) disabled @endif>
                                    <option value="Individual" @if($defaultCustomerType === 'Individual') selected @endif>{{ __('Individual') }}</option>
                                    <option value="Institutional" @if($defaultCustomerType === 'Institutional') selected @endif>{{ __('Institutional') }}</option>
                                </select>
                                @error('customer_type')
                                    <small class="text-danger d-block mt-1">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>
                        <div class="row align-items-center mb-3">
                            <label for="plan_code" class="col-md-4 col-form-label text-md-right" style="color: black;">{{ __('Subscription Plan') }} :</label>
                            <div class="col-md-5">
                                <select name="plan_code" id="plan_code" class="form-control" required @if(empty($activePlans)) disabled @endif>
                                </select>
                                @error('plan_code')
                                    <small class="text-danger d-block mt-1">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>
                        @endif
                        <div class="row align-items-center mb-3">
                            <label for="name" class="col-md-4 col-form-label text-md-right" style="color: black;">{{ __('Name') }} :</label>
                            <div class="col-md-5">
                                <div class="form-group bmd-form-group m-0" style="padding-top: 0;">
                                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name', optional(auth()->user())->name) }}" required />
                                </div>
                            </div>
                        </div>
                        <div class="row align-items-center mb-3">
                            <label for="email" class="col-md-4 col-form-label text-md-right" style="color: black;">{{ __('Email') }} :</label>
                            <div class="col-md-5">
                                <div class="form-group bmd-form-group m-0" style="padding-top: 0;">
                                    <input type="email" name="email" id="email" class="form-control" value="{{ old('email', optional(auth()->user())->email) }}" required />
                                </div>
                                @error('email')
                                    <small class="text-danger d-block mt-1">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>
                        <div class="row align-items-center mb-3">
                            <label for="mobile" class="col-md-4 col-form-label text-md-right" style="color: black;">{{ __('Mobile No.') }} :</label>
                            <div class="col-md-5">
                                <div class="form-group bmd-form-group m-0" style="padding-top: 0;">
                                    <input type="text" name="mobile" id="mobile" class="form-control" value="{{ old('mobile') }}" placeholder="{{ __('e.g. 9876543210') }}" required />
                                </div>
                                @error('mobile')
                                    <small class="text-danger d-block mt-1">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>

                        <div class="form-group row mb-0">
                            <div class="col-md-8 offset-md-4">
                                <button type="submit" class="btn btn-primary" @if($pricingMode === 'plan_based' && empty($activePlans)) disabled @endif>{{ __('Generate Challan') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@if($pricingMode === 'plan_based' && !empty($activePlans))
<script>
(function() {
    var allPlans = @json($activePlans);
    var oldPlanCode = @json(old('plan_code'));
    var customerTypeEl = document.getElementById('customer_type');
    var planSelectEl = document.getElementById('plan_code');
    var summaryPlanNameEl = document.getElementById('summary-plan-name');
    var summaryCustomerTypeEl = document.getElementById('summary-customer-type');
    var summaryAmountEl = document.getElementById('summary-amount');
    var summaryValidityEl = document.getElementById('summary-validity');

    function updateSummary() {
        var selectedCode = planSelectEl.value;
        var selectedPlan = null;
        for (var i = 0; i < allPlans.length; i++) {
            if (allPlans[i].plan_code === selectedCode) {
                selectedPlan = allPlans[i];
                break;
            }
        }
        if (selectedPlan) {
            summaryPlanNameEl.textContent = selectedPlan.plan_name;
            summaryCustomerTypeEl.textContent = selectedPlan.customer_type;
            summaryAmountEl.textContent = Number(selectedPlan.amount).toFixed(2);
            summaryValidityEl.textContent = selectedPlan.validity_days === null ? 'Lifetime' : (selectedPlan.validity_days + ' days');
        } else {
            summaryPlanNameEl.textContent = '-';
            summaryCustomerTypeEl.textContent = customerTypeEl.value || '-';
            summaryAmountEl.textContent = '0.00';
            summaryValidityEl.textContent = '-';
        }
    }

    function populatePlans() {
        var selectedType = customerTypeEl.value;
        var filtered = allPlans.filter(function(plan) {
            return plan.customer_type === selectedType;
        });

        planSelectEl.innerHTML = '';
        if (filtered.length === 0) {
            var emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = 'No active plans for ' + selectedType;
            planSelectEl.appendChild(emptyOpt);
        } else {
            filtered.forEach(function(plan) {
                var opt = document.createElement('option');
                opt.value = plan.plan_code;
                opt.textContent = plan.plan_name;
                if (oldPlanCode && oldPlanCode === plan.plan_code) {
                    opt.selected = true;
                }
                planSelectEl.appendChild(opt);
            });
            oldPlanCode = null;
        }
        updateSummary();
    }

    customerTypeEl.addEventListener('change', populatePlans);
    planSelectEl.addEventListener('change', updateSummary);
    populatePlans();
})();
</script>
@endif
@endsection