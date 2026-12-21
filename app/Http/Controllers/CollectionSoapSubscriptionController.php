<?php

namespace App\Http\Controllers;

use App\Collection;
use App\CollectionSubscription;
use App\Services\CollectionSubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

class CollectionSoapSubscriptionController extends Controller
{
    public function __construct(protected CollectionSubscriptionService $subscriptionService)
    {
    }

    public function showForm($collection_id)
    {
        $collection = Collection::findOrFail($collection_id);

        abort_unless($this->subscriptionService->isEnabled($collection), 404);

        $itemPlanNames = array_values(CollectionSubscriptionService::PURCHASE_SCOPE_PLAN_MAP);
        $membershipPlans = array_values(array_filter(
            $this->subscriptionService->activePlans($collection),
            function (array $plan) use ($itemPlanNames) {
                return !in_array($plan['plan_name'], $itemPlanNames, true);
            }
        ));

        return view('collection-subscription', [
            'collection' => $collection,
            'subscriptionConfig' => $this->subscriptionService->subscriptionConfig($collection),
            'pricingMode' => $this->subscriptionService->pricingMode($collection),
            'activePlans' => $membershipPlans,
            'activePage' => 'collections',
        ]);
    }

    public function start(Request $request, $collection_id)
    {
        $collection = Collection::findOrFail($collection_id);

        abort_unless($this->subscriptionService->isEnabled($collection), 404);

        $pricingMode = $this->subscriptionService->pricingMode($collection);
        $rules = [
            'name'           => ['required', 'string', 'max:255'],
            'email'          => ['required', 'email', 'max:255'],
            'mobile'         => ['required', 'string', 'max:20'],
            'postal_address' => ['required', 'string', 'max:500'],
            'country'        => ['required', 'string', 'max:100'],
        ];

        if ($pricingMode === CollectionSubscriptionService::PRICING_MODE_PLAN_BASED) {
            $rules['customer_type'] = ['required', 'string', 'in:' . implode(',', CollectionSubscriptionService::SUPPORTED_CUSTOMER_TYPES)];
            $rules['plan_code'] = ['required', 'string', 'max:64'];
        }

        $validated = $request->validate($rules);

        $name   = $validated['name']   ?? optional($request->user())->name;
        $email  = $validated['email']  ?? optional($request->user())->email;
        $mobile = $validated['mobile'] ?? null;

        if ($pricingMode === CollectionSubscriptionService::PRICING_MODE_PLAN_BASED) {
            $selectedPlan = $this->subscriptionService->resolveActivePlan(
                $collection,
                $validated['plan_code'],
                $validated['customer_type']
            );

            $itemPlanNames = array_values(CollectionSubscriptionService::PURCHASE_SCOPE_PLAN_MAP);
            if (!$selectedPlan || in_array($selectedPlan['plan_name'], $itemPlanNames, true)) {
                return back()
                    ->withErrors(['plan_code' => 'The selected subscription plan is invalid or inactive.'])
                    ->withInput();
            }
        }

        $existingSuccess = $this->subscriptionService->successfulSubscriptionFor($collection, $request->user(), $email);
        if ($existingSuccess) {
            Session::flash('alert-success', 'You are already subscribed to this collection.');
            return redirect('/collection/' . $collection->id);
        }

        if (empty($email)) {
            return back()->withErrors(['email' => 'An email address is required to start the subscription.']);
        }

        $paymentUri = $this->subscriptionService->paymentUri($collection);
        if ($paymentUri === '') {
            Session::flash('alert-danger', 'Payment URI is not configured for this collection.');
            return back()->withInput();
        }

        $subscriptionInput = [
            'name'           => $name,
            'email'          => $email,
            'mobile'         => $mobile,
            'postal_address' => trim((string) $validated['postal_address']),
            'country'        => trim((string) $validated['country']),
        ];

        if ($pricingMode === CollectionSubscriptionService::PRICING_MODE_PLAN_BASED) {
            $subscriptionInput['customer_type'] = $validated['customer_type'];
            $subscriptionInput['plan_code'] = $validated['plan_code'];
        }

        try {
            $subscription = $this->subscriptionService->createPendingSubscription($collection, $subscriptionInput, $request->user());
        } catch (\InvalidArgumentException $e) {
            Session::flash('alert-danger', $e->getMessage());
            return back()->withInput();
        }

        try {
            // Step 1: Submit challan to Finance Service (ImportChallanXMLNew) FIRST.
            // SPPU requires Finance Service to be called before the Payment Gateway Service.
            $this->subscriptionService->submitToFinanceService($subscription);
        } catch (\Exception $e) {
            // Log but do not block — Finance Service failure should not prevent payment from proceeding.
            \Illuminate\Support\Facades\Log::warning('Finance Service pre-registration failed, proceeding to gateway.', [
                'subscription_id' => $subscription->id,
                'error'           => $e->getMessage(),
            ]);
        }

        try {
            // Step 2: Pre-register with the SPPU Payment Gateway (GetPaymentDetails SOAP call).
            $this->subscriptionService->registerWithSppuGateway($subscription, $collection);
        } catch (\Exception $e) {
            Session::flash('alert-danger', 'Gateway Registration Failed: ' . $e->getMessage());
            return back()->withInput();
        }

        // SPPU requires redirection to the Payment URI with Application_ID = Encrypted ChallanNo
        $encryptedChallan = $this->subscriptionService->encryptChallanNo($subscription->challan);
        $redirectUrl = rtrim($paymentUri, '/') . '?Application_ID=' . urlencode($encryptedChallan);

        return redirect()->away($redirectUrl);
    }

    public function reconcile(Request $request, $collection_id)
    {
        $collection = Collection::findOrFail($collection_id);

        $subscription = CollectionSubscription::query()
            ->where('collection_id', $collection->id)
            ->where(function ($query) use ($request) {
                if ($request->filled('challan') && $request->filled('subscription_id')) {
                    $query->where('challan', $request->input('challan'))
                        ->orWhere('id', $request->input('subscription_id'));
                    return;
                }

                if ($request->filled('challan')) {
                    $query->where('challan', $request->input('challan'));
                    return;
                }

                if ($request->filled('subscription_id')) {
                    $query->where('id', $request->input('subscription_id'));
                }
            })
            ->firstOrFail();

        $reconciled = $this->subscriptionService->reconcile($subscription, $request->all());

        if ($reconciled->payment_status === 'success') {
            Session::flash('alert-success', 'Payment recorded and access granted successfully.');
            $payload = json_decode($reconciled->payment_payload ?? '{}', true) ?: [];
            if (!empty($payload['purchase_scope'])) {
                return redirect('/my-purchases');
            }
            return redirect('/collection/' . $collection->id);
        }

        Session::flash('alert-danger', 'Payment reconciliation failed.');
        return redirect('/collection/' . $collection->id . '/soap-subscription');
    }

    public function showBrowseBuy($collection_id)
    {
        $collection = Collection::findOrFail($collection_id);

        abort_unless($this->subscriptionService->isEnabled($collection), 404);

        $catalog = $this->subscriptionService->browseCatalog($collection);
        $pricingByCustomerType = [
            'Individual' => $this->subscriptionService->itemPricing($collection, 'Individual'),
            'Institutional' => $this->subscriptionService->itemPricing($collection, 'Institutional'),
        ];

        return view('collection-browse-buy', [
            'collection' => $collection,
            'catalog' => $catalog,
            'pricingByCustomerType' => $pricingByCustomerType,
            'activePage' => 'collections',
        ]);
    }

    public function startBrowseBuy(Request $request, $collection_id)
    {
        $collection = Collection::findOrFail($collection_id);

        abort_unless($this->subscriptionService->isEnabled($collection), 404);

        $validated = $request->validate([
            'purchase_scope' => ['required', 'string', 'in:volume,issue,article'],
            'customer_type'  => ['required', 'string', 'in:' . implode(',', CollectionSubscriptionService::SUPPORTED_CUSTOMER_TYPES)],
            'selected_items' => ['required', 'array', 'min:1'],
            'selected_items.*' => ['required', 'string', 'max:255'],
            'name'           => ['required', 'string', 'max:255'],
            'email'          => ['required', 'email', 'max:255'],
            'mobile'         => ['required', 'string', 'max:20'],
            'postal_address' => ['required', 'string', 'max:500'],
            'country'        => ['required', 'string', 'max:100'],
        ]);

        $paymentUri = $this->subscriptionService->paymentUri($collection);
        if ($paymentUri === '') {
            Session::flash('alert-danger', 'Payment URI is not configured for this collection.');
            return back()->withInput();
        }

        try {
            $subscription = $this->subscriptionService->createItemPurchaseSubscription($collection, [
                'purchase_scope' => $validated['purchase_scope'],
                'customer_type'  => $validated['customer_type'],
                'selected_items' => $validated['selected_items'],
                'name'           => $validated['name'],
                'email'          => $validated['email'],
                'mobile'         => $validated['mobile'],
                'postal_address' => trim((string) $validated['postal_address']),
                'country'        => trim((string) $validated['country']),
            ], $request->user());
        } catch (\InvalidArgumentException $e) {
            Session::flash('alert-danger', $e->getMessage());
            return back()->withInput();
        }

        try {
            $this->subscriptionService->submitToFinanceService($subscription);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('Finance Service pre-registration failed for item purchase.', [
                'subscription_id' => $subscription->id,
                'error'           => $e->getMessage(),
            ]);
        }

        try {
            $this->subscriptionService->registerWithSppuGateway($subscription, $collection);
        } catch (\Exception $e) {
            Session::flash('alert-danger', 'Gateway Registration Failed: ' . $e->getMessage());
            return back()->withInput();
        }

        $encryptedChallan = $this->subscriptionService->encryptChallanNo($subscription->challan);
        $redirectUrl = rtrim($paymentUri, '/') . '?Application_ID=' . urlencode($encryptedChallan);

        return redirect()->away($redirectUrl);
    }

    public function myPurchases(Request $request)
    {
        $purchases = $this->subscriptionService->userPurchasedItems($request->user());

        return view('my-purchases', [
            'purchases' => $purchases,
            'activePage' => 'collections',
        ]);
    }
}