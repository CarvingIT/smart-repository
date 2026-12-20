@extends('layouts.app', ['class' => 'off-canvas-sidebar'])

@section('content')
<style>
    .bb-tabs {
        display: flex;
        gap: 8px;
        border-bottom: 2px solid #eee;
        padding-bottom: 12px;
        margin-bottom: 16px;
        flex-wrap: wrap;
    }
    .bb-tab-btn {
        border: 1px solid #ddd;
        background: #fff;
        color: #555;
        padding: 8px 18px;
        border-radius: 20px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
        text-decoration: none !important;
    }
    .bb-tab-btn:hover {
        border-color: #9c27b0;
        color: #9c27b0;
    }
    .bb-tab-btn.active {
        background: #9c27b0;
        border-color: #9c27b0;
        color: #fff !important;
        box-shadow: 0 2px 8px rgba(156, 39, 176, 0.25);
    }
    .bb-catalog-box {
        max-height: 440px;
        overflow-y: auto;
        border: 1px solid #e6e6e6;
        border-radius: 8px;
        background: #f9f9fb;
        padding: 14px;
    }
    .bb-group-header {
        font-size: 13px;
        font-weight: 700;
        color: #333;
        background: #eceef2;
        padding: 7px 12px;
        border-radius: 6px;
        margin-bottom: 8px;
        letter-spacing: 0.2px;
    }
    .bb-subgroup-header {
        font-size: 12.5px;
        font-weight: 600;
        color: #555;
        background: #fff;
        border-left: 3px solid #9c27b0;
        padding: 5px 10px;
        margin-bottom: 6px;
        border-radius: 0 4px 4px 0;
    }
    .bb-item-card {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #fff;
        border: 1px solid #e5e7eb;
        border-radius: 6px;
        padding: 10px 14px;
        margin-bottom: 8px;
        transition: border-color 0.15s ease, background-color 0.15s ease;
        cursor: pointer;
    }
    .bb-item-card:hover {
        border-color: #9c27b0;
    }
    .bb-item-card.is-selected {
        border-color: #9c27b0;
        background: #faf3fc;
    }
    .bb-price-tag {
        font-size: 12px;
        font-weight: 600;
        color: #6a1b9a;
        background: #f3e5f5;
        padding: 4px 10px;
        border-radius: 12px;
        white-space: nowrap;
        margin-left: 12px;
    }
    .bb-checkout-card {
        background: #f8f9fb;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        padding: 18px;
    }
</style>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card">
                <div class="card-header card-header-primary d-flex justify-content-between align-items-center">
                    <h4 class="card-title mb-0">{{ $collection->name }} :: {{ __('Buy Volumes / Issues / Articles') }}</h4>
                    @auth
                        <a href="/my-purchases" class="btn btn-sm" style="background: #fff; color: #9c27b0; font-weight: 600; box-shadow: none;">
                            {{ __('My Purchases') }}
                        </a>
                    @endauth
                </div>
                <div class="card-body">
                    @if(session('alert-danger'))
                        <div class="alert alert-danger">{{ session('alert-danger') }}</div>
                    @endif
                    @if($errors->any())
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="/collection/{{ $collection->id }}/browse-buy" id="browse-buy-form">
                        @csrf
                        <input type="hidden" name="purchase_scope" id="purchase_scope" value="{{ old('purchase_scope', 'volume') }}" />

                        <div class="row align-items-end mb-3">
                            <div class="col-md-4 mb-2">
                                <label for="customer_type" style="color: #333; font-weight: 600; font-size: 13px;">{{ __('Customer Type') }}</label>
                                <select name="customer_type" id="customer_type" class="form-control">
                                    <option value="Individual" @if(old('customer_type', 'Individual') === 'Individual') selected @endif>{{ __('Individual') }}</option>
                                    <option value="Institutional" @if(old('customer_type') === 'Institutional') selected @endif>{{ __('Institutional') }}</option>
                                </select>
                            </div>
                            <div class="col-md-8 mb-2">
                                <label for="catalog-search" style="color: #333; font-weight: 600; font-size: 13px;">{{ __('Search') }}</label>
                                <input type="text" id="catalog-search" class="form-control" placeholder="{{ __('Search by volume, issue, or article title...') }}" />
                            </div>
                        </div>

                        <div class="bb-tabs" id="browse-buy-tabs" role="tablist">
                            <a class="bb-tab-btn active" id="tab-volume" data-scope="volume" href="#pane-volume" role="tab">
                                {{ __('Volumes') }}
                            </a>
                            <a class="bb-tab-btn" id="tab-issue" data-scope="issue" href="#pane-issue" role="tab">
                                {{ __('Issues') }}
                            </a>
                            <a class="bb-tab-btn" id="tab-article" data-scope="article" href="#pane-article" role="tab">
                                {{ __('Articles / Documents') }}
                            </a>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                            <small class="text-muted" id="active-scope-hint">{{ __('Select one or more volumes to purchase') }}</small>
                            <span class="bb-price-tag" id="active-scope-rate">-</span>
                        </div>

                        <div id="scope-not-configured-alert" class="alert alert-warning d-none">
                            {{ __('Pricing is not configured for this category and customer type.') }}
                        </div>

                        <div class="bb-catalog-box mb-4">
                            {{-- Volumes Tab --}}
                            <div class="tab-pane active" id="pane-volume" data-scope-pane="volume">
                                @forelse($catalog['volumes'] as $vol)
                                    <label class="bb-item-card catalog-item" data-search="{{ strtolower($vol['label']) }}">
                                        <span class="d-flex align-items-center" style="color: #222;">
                                            <input type="checkbox" class="mr-3 scope-checkbox" data-scope="volume" value="{{ $vol['key'] }}" />
                                            <span>
                                                <strong style="font-size: 14px;">{{ $vol['label'] }}</strong>
                                                <div class="text-muted" style="font-size: 12px;">
                                                    {{ $vol['issue_count'] }} {{ $vol['issue_count'] === 1 ? __('issue') : __('issues') }} &bull;
                                                    {{ $vol['document_count'] }} {{ $vol['document_count'] === 1 ? __('article') : __('articles') }}
                                                </div>
                                            </span>
                                        </span>
                                    </label>
                                @empty
                                    <p class="text-muted mb-0 text-center py-3">{{ __('No volumes found in this collection.') }}</p>
                                @endforelse
                            </div>

                            {{-- Issues Tab --}}
                            <div class="tab-pane d-none" id="pane-issue" data-scope-pane="issue">
                                @forelse($catalog['issues_by_volume'] as $volLabel => $issues)
                                    <div class="catalog-group mb-3">
                                        <div class="bb-group-header">{{ $volLabel }}</div>
                                        @foreach($issues as $iss)
                                            <label class="bb-item-card catalog-item ml-2" data-search="{{ strtolower($volLabel . ' ' . $iss['issue_label']) }}">
                                                <span class="d-flex align-items-center" style="color: #222;">
                                                    <input type="checkbox" class="mr-3 scope-checkbox" data-scope="issue" value="{{ $iss['key'] }}" />
                                                    <span>
                                                        <strong style="font-size: 14px;">{{ $iss['issue_label'] }}</strong>
                                                        <div class="text-muted" style="font-size: 12px;">
                                                            {{ $iss['document_count'] }} {{ $iss['document_count'] === 1 ? __('article') : __('articles') }}
                                                        </div>
                                                    </span>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @empty
                                    <p class="text-muted mb-0 text-center py-3">{{ __('No issues found in this collection.') }}</p>
                                @endforelse
                            </div>

                            {{-- Articles / Documents Tab --}}
                            <div class="tab-pane d-none" id="pane-article" data-scope-pane="article">
                                @forelse($catalog['articles_hierarchy'] as $volLabel => $issuesMap)
                                    <div class="catalog-group mb-3">
                                        <div class="bb-group-header">{{ $volLabel }}</div>
                                        @foreach($issuesMap as $issLabel => $docs)
                                            <div class="catalog-subgroup ml-2 mb-2">
                                                <div class="bb-subgroup-header">{{ $issLabel }}</div>
                                                @foreach($docs as $doc)
                                                    <label class="bb-item-card catalog-item ml-2" data-search="{{ strtolower($volLabel . ' ' . $issLabel . ' ' . $doc['title']) }}">
                                                        <span class="d-flex align-items-center" style="color: #222;">
                                                            <input type="checkbox" class="mr-3 scope-checkbox" data-scope="article" value="{{ $doc['id'] }}" />
                                                            <span style="font-size: 13.5px; font-weight: 500;">{{ $doc['title'] }}</span>
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </div>
                                @empty
                                    <p class="text-muted mb-0 text-center py-3">{{ __('No documents found in this collection.') }}</p>
                                @endforelse
                            </div>
                        </div>

                        {{-- Hidden container populated with active tab's selected items on submit --}}
                        <div id="selected-items-inputs"></div>

                        {{-- Summary & Subscriber Checkout --}}
                        <div class="bb-checkout-card">
                            <div class="row text-center text-md-left mb-3 pb-3" style="border-bottom: 1px solid #e5e7eb;">
                                <div class="col-md-4 mb-2 mb-md-0">
                                    <div class="text-muted" style="font-size: 12px;">{{ __('Selected Items') }}</div>
                                    <div style="font-size: 18px; font-weight: 700; color: #222;" id="summary-count">0</div>
                                </div>
                                <div class="col-md-4 mb-2 mb-md-0">
                                    <div class="text-muted" style="font-size: 12px;">{{ __('Access Validity') }}</div>
                                    <div style="font-size: 18px; font-weight: 700; color: #222;" id="summary-validity">-</div>
                                </div>
                                <div class="col-md-4">
                                    <div class="text-muted" style="font-size: 12px;">{{ __('Total Amount (INR)') }}</div>
                                    <div style="font-size: 20px; font-weight: 700; color: #9c27b0;">&#8377;<span id="summary-total">0.00</span></div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-2">
                                    <label for="name" style="color: #333; font-weight: 600; font-size: 13px;">{{ __('Name') }}</label>
                                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name', optional(auth()->user())->name) }}" required />
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label for="email" style="color: #333; font-weight: 600; font-size: 13px;">{{ __('Email') }}</label>
                                    <input type="email" name="email" id="email" class="form-control" value="{{ old('email', optional(auth()->user())->email) }}" required />
                                </div>
                                <div class="col-md-4 mb-2">
                                    <label for="mobile" style="color: #333; font-weight: 600; font-size: 13px;">{{ __('Mobile No.') }}</label>
                                    <input type="text" name="mobile" id="mobile" class="form-control" value="{{ old('mobile') }}" placeholder="{{ __('e.g. 9876543210') }}" required />
                                </div>
                            </div>

                            <div class="mt-3 d-flex justify-content-end">
                                <button type="submit" id="proceed-pay-btn" class="btn btn-primary" disabled>{{ __('Proceed to Pay') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var pricingByType = @json($pricingByCustomerType);
    var activeScope = document.getElementById('purchase_scope').value || 'volume';
    var customerTypeEl = document.getElementById('customer_type');
    var searchEl = document.getElementById('catalog-search');
    var selectedInputsEl = document.getElementById('selected-items-inputs');
    var summaryCountEl = document.getElementById('summary-count');
    var summaryValidityEl = document.getElementById('summary-validity');
    var summaryTotalEl = document.getElementById('summary-total');
    var proceedBtnEl = document.getElementById('proceed-pay-btn');
    var notConfiguredAlertEl = document.getElementById('scope-not-configured-alert');
    var activeScopeHintEl = document.getElementById('active-scope-hint');
    var activeScopeRateEl = document.getElementById('active-scope-rate');

    var scopeHints = {
        volume: 'Select one or more volumes to purchase',
        issue: 'Select one or more issues under their volume',
        article: 'Select one or more individual articles / documents'
    };

    var scopeUnitNames = {
        volume: 'volume',
        issue: 'issue',
        article: 'article'
    };

    function currentPlan(scope) {
        var cType = customerTypeEl.value || 'Individual';
        return (pricingByType[cType] && pricingByType[cType][scope]) ? pricingByType[cType][scope] : null;
    }

    function updateRatesUI() {
        var activePlan = currentPlan(activeScope);
        activeScopeHintEl.textContent = scopeHints[activeScope] || '';
        activeScopeRateEl.textContent = activePlan
            ? ('₹' + Number(activePlan.amount).toFixed(2) + ' / ' + scopeUnitNames[activeScope])
            : 'Rate not configured';
    }

    function updateSummary() {
        var plan = currentPlan(activeScope);
        var checked = Array.prototype.slice.call(
            document.querySelectorAll('.scope-checkbox[data-scope="' + activeScope + '"]:checked')
        );

        document.querySelectorAll('.bb-item-card').forEach(function(card) {
            var cb = card.querySelector('.scope-checkbox');
            card.classList.toggle('is-selected', !!(cb && cb.checked));
        });

        selectedInputsEl.innerHTML = '';
        checked.forEach(function(cb) {
            var hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = 'selected_items[]';
            hidden.value = cb.value;
            selectedInputsEl.appendChild(hidden);
        });

        var count = checked.length;
        summaryCountEl.textContent = count;

        if (plan) {
            notConfiguredAlertEl.classList.add('d-none');
            var total = Number(plan.amount) * count;
            summaryTotalEl.textContent = total.toFixed(2);
            summaryValidityEl.textContent = plan.validity_days === null ? 'Lifetime' : (plan.validity_days + ' days');
            proceedBtnEl.disabled = count === 0;
        } else {
            notConfiguredAlertEl.classList.remove('d-none');
            summaryTotalEl.textContent = '0.00';
            summaryValidityEl.textContent = '-';
            proceedBtnEl.disabled = true;
        }
    }

    function switchTab(scope) {
        activeScope = scope;
        document.getElementById('purchase_scope').value = scope;

        document.querySelectorAll('#browse-buy-tabs .bb-tab-btn').forEach(function(link) {
            link.classList.toggle('active', link.getAttribute('data-scope') === scope);
        });
        document.querySelectorAll('[data-scope-pane]').forEach(function(pane) {
            var isMatch = pane.getAttribute('data-scope-pane') === scope;
            pane.classList.toggle('active', isMatch);
            pane.classList.toggle('d-none', !isMatch);
        });

        updateRatesUI();
        updateSummary();
    }

    function filterCatalog() {
        var q = (searchEl.value || '').trim().toLowerCase();
        var activePane = document.querySelector('[data-scope-pane="' + activeScope + '"]');
        if (!activePane) return;

        activePane.querySelectorAll('.catalog-item').forEach(function(item) {
            var hay = item.getAttribute('data-search') || '';
            var match = q === '' || hay.indexOf(q) !== -1;
            item.style.display = match ? 'flex' : 'none';
        });

        activePane.querySelectorAll('.catalog-subgroup').forEach(function(sub) {
            var hasVisible = false;
            sub.querySelectorAll('.catalog-item').forEach(function(it) {
                if (it.style.display !== 'none') hasVisible = true;
            });
            sub.style.display = hasVisible ? '' : 'none';
        });

        activePane.querySelectorAll('.catalog-group').forEach(function(grp) {
            var hasVisible = false;
            grp.querySelectorAll('.catalog-item').forEach(function(it) {
                if (it.style.display !== 'none') hasVisible = true;
            });
            grp.style.display = hasVisible ? '' : 'none';
        });
    }

    document.querySelectorAll('#browse-buy-tabs .bb-tab-btn').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            switchTab(this.getAttribute('data-scope'));
            filterCatalog();
        });
    });

    document.querySelectorAll('.scope-checkbox').forEach(function(cb) {
        cb.addEventListener('change', updateSummary);
    });

    customerTypeEl.addEventListener('change', function() {
        updateRatesUI();
        updateSummary();
    });

    searchEl.addEventListener('input', filterCatalog);

    switchTab(activeScope);
})();
</script>
@endsection
