<?php

namespace App\Services;

use App\Collection;
use App\CollectionSubscription;
use App\Document;
use App\MetaFieldValue;
use App\Notifications\CollectionSubscriptionCreated;
use App\Notifications\CollectionSubscriptionPaymentCompleted;
use App\Permission;
use App\Taxonomy;
use App\User;
use App\UserPermission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class CollectionSubscriptionService
{
    public const PRICING_MODE_FIXED = 'fixed';
    public const PRICING_MODE_PLAN_BASED = 'plan_based';

    public const SUPPORTED_PLAN_NAMES = [
        'Life Membership',
        'Annual Membership',
        'Tri-Annual Membership',
        'Single Issue',
        'Back Volume',
        'Single Article',
    ];

    public const PURCHASE_SCOPE_PLAN_MAP = [
        'volume' => 'Back Volume',
        'issue' => 'Single Issue',
        'article' => 'Single Article',
    ];

    public function resolveMetadataFieldIds(Collection $collection): array
    {
        $config = $this->subscriptionConfig($collection);
        $volumeFieldId = !empty($config->soap_subscription_volume_field_id)
            ? (int) $config->soap_subscription_volume_field_id
            : null;
        $issueFieldId = !empty($config->soap_subscription_issue_field_id)
            ? (int) $config->soap_subscription_issue_field_id
            : null;

        if (!$volumeFieldId || !$issueFieldId) {
            $metaFields = $collection->meta_fields()->get(['id', 'label']);
            foreach ($metaFields as $field) {
                $label = strtolower(trim((string) $field->label));
                if (!$volumeFieldId && (str_contains($label, 'volume') || $label === 'vol' || str_starts_with($label, 'vol '))) {
                    $volumeFieldId = (int) $field->id;
                }
                if (!$issueFieldId && (str_contains($label, 'issue') || str_starts_with($label, 'iss '))) {
                    $issueFieldId = (int) $field->id;
                }
            }
        }

        return [
            'volume_field_id' => $volumeFieldId,
            'issue_field_id' => $issueFieldId,
        ];
    }

    public function itemPricing(Collection $collection, string $customerType): array
    {
        $plans = $this->activePlans($collection, $customerType);
        $result = [
            'volume' => null,
            'issue' => null,
            'article' => null,
        ];

        foreach (self::PURCHASE_SCOPE_PLAN_MAP as $scope => $planName) {
            foreach ($plans as $plan) {
                if (strcasecmp($plan['plan_name'], $planName) === 0) {
                    $result[$scope] = $plan;
                    break;
                }
            }
        }

        return $result;
    }

    public function browseCatalog(Collection $collection): array
    {
        $fieldIds = $this->resolveMetadataFieldIds($collection);
        $volumeFieldId = $fieldIds['volume_field_id'];
        $issueFieldId = $fieldIds['issue_field_id'];

        $documents = $collection->documents()
            ->select(['id', 'title', 'ori_filename', 'type', 'size', 'created_at'])
            ->orderByDesc('id')
            ->get();

        $docIds = $documents->pluck('id')->all();
        $targetFieldIds = array_values(array_filter([$volumeFieldId, $issueFieldId]));

        $metaLookup = [];
        if (!empty($docIds) && !empty($targetFieldIds)) {
            $fieldTypes = $collection->meta_fields()
                ->whereIn('id', $targetFieldIds)
                ->pluck('type', 'id')
                ->all();

            $rows = MetaFieldValue::query()
                ->whereIn('document_id', $docIds)
                ->whereIn('meta_field_id', $targetFieldIds)
                ->get(['document_id', 'meta_field_id', 'value']);

            $taxonomyIds = [];
            foreach ($rows as $row) {
                $fieldType = $fieldTypes[(int) $row->meta_field_id] ?? '';
                if ($fieldType === 'TaxonomyTree') {
                    $decoded = json_decode((string) $row->value, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $tid) {
                            if (is_numeric($tid)) {
                                $taxonomyIds[] = (int) $tid;
                            }
                        }
                    }
                }
            }

            $taxonomyLabels = !empty($taxonomyIds)
                ? Taxonomy::whereIn('id', array_unique($taxonomyIds))->pluck('label', 'id')->all()
                : [];

            foreach ($rows as $row) {
                $raw = trim((string) $row->value);
                if ($raw === '') {
                    continue;
                }

                $fieldType = $fieldTypes[(int) $row->meta_field_id] ?? '';
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    if ($fieldType === 'TaxonomyTree') {
                        $parts = [];
                        foreach ($decoded as $tid) {
                            if (isset($taxonomyLabels[(int) $tid])) {
                                $parts[] = trim((string) $taxonomyLabels[(int) $tid]);
                            }
                        }
                        $val = implode(', ', array_filter($parts));
                    } else {
                        $val = implode(', ', array_filter(array_map('trim', array_map('strval', $decoded))));
                    }
                } else {
                    $val = trim(strip_tags($raw));
                }

                if ($val !== '') {
                    $metaLookup[(int) $row->document_id][(int) $row->meta_field_id] = $val;
                }
            }
        }

        $volumesMap = [];
        $issuesMap = [];
        $hierarchy = [];

        foreach ($documents as $doc) {
            $docMeta = $metaLookup[(int) $doc->id] ?? [];
            $volRaw = $volumeFieldId && isset($docMeta[$volumeFieldId]) ? $docMeta[$volumeFieldId] : '';
            $issRaw = $issueFieldId && isset($docMeta[$issueFieldId]) ? $docMeta[$issueFieldId] : '';

            $volLabel = $volRaw !== ''
                ? (preg_match('/^vol(ume)?\b/i', $volRaw) ? $volRaw : 'Volume ' . $volRaw)
                : 'General';
            $issLabel = $issRaw !== ''
                ? (preg_match('/^iss(ue)?\b/i', $issRaw) ? $issRaw : 'Issue ' . $issRaw)
                : 'General';
            $issueKey = $volLabel . '::' . $issLabel;

            if (!isset($volumesMap[$volLabel])) {
                $volumesMap[$volLabel] = [
                    'key' => $volLabel,
                    'label' => $volLabel,
                    'issues' => [],
                    'document_ids' => [],
                ];
            }
            $volumesMap[$volLabel]['issues'][$issLabel] = true;
            $volumesMap[$volLabel]['document_ids'][] = (int) $doc->id;

            if (!isset($issuesMap[$issueKey])) {
                $issuesMap[$issueKey] = [
                    'key' => $issueKey,
                    'volume_label' => $volLabel,
                    'issue_label' => $issLabel,
                    'document_ids' => [],
                ];
            }
            $issuesMap[$issueKey]['document_ids'][] = (int) $doc->id;

            $hierarchy[$volLabel][$issLabel][] = [
                'id' => (int) $doc->id,
                'title' => (string) $doc->title,
                'type' => (string) $doc->type,
                'volume_label' => $volLabel,
                'issue_label' => $issLabel,
            ];
        }

        $volumes = [];
        foreach ($volumesMap as $vol) {
            $volumes[] = [
                'key' => $vol['key'],
                'label' => $vol['label'],
                'issue_count' => count($vol['issues']),
                'document_count' => count($vol['document_ids']),
                'document_ids' => $vol['document_ids'],
            ];
        }

        usort($volumes, function ($a, $b) {
            if ($a['label'] === 'General') return 1;
            if ($b['label'] === 'General') return -1;
            return strnatcasecmp($b['label'], $a['label']);
        });

        $issuesByVolume = [];
        foreach ($issuesMap as $iss) {
            $issuesByVolume[$iss['volume_label']][] = [
                'key' => $iss['key'],
                'volume_label' => $iss['volume_label'],
                'issue_label' => $iss['issue_label'],
                'document_count' => count($iss['document_ids']),
                'document_ids' => $iss['document_ids'],
            ];
        }

        uksort($issuesByVolume, function ($a, $b) {
            if ($a === 'General') return 1;
            if ($b === 'General') return -1;
            return strnatcasecmp($b, $a);
        });
        foreach ($issuesByVolume as &$volIssues) {
            usort($volIssues, function ($a, $b) {
                return strnatcasecmp($a['issue_label'], $b['issue_label']);
            });
        }
        unset($volIssues);

        uksort($hierarchy, function ($a, $b) {
            if ($a === 'General') return 1;
            if ($b === 'General') return -1;
            return strnatcasecmp($b, $a);
        });
        foreach ($hierarchy as &$volIssues) {
            uksort($volIssues, function ($a, $b) {
                return strnatcasecmp($a, $b);
            });
        }
        unset($volIssues);

        return [
            'volumes' => $volumes,
            'issues_by_volume' => $issuesByVolume,
            'articles_hierarchy' => $hierarchy,
            'field_ids' => $fieldIds,
        ];
    }

    public function syncUserExtraAttributes(User $user, array $input): void
    {
        $postalAddress = trim((string) ($input['postal_address'] ?? ''));
        $country = trim((string) ($input['country'] ?? ''));

        if ($postalAddress === '' && $country === '') {
            return;
        }

        $existing = json_decode((string) ($user->extra_attributes ?? ''), true);
        if (!is_array($existing)) {
            $existing = [];
        }

        if ($postalAddress !== '') {
            $existing['postal_address'] = $postalAddress;
        }
        if ($country !== '') {
            $existing['country'] = $country;
        }

        $user->extra_attributes = json_encode($existing);
        $user->save();
    }

    public function createItemPurchaseSubscription(Collection $collection, array $input, ?User $actor = null): CollectionSubscription
    {
        $config = $this->subscriptionConfig($collection);
        $scope = trim((string) ($input['purchase_scope'] ?? ''));
        $customerType = trim((string) ($input['customer_type'] ?? ''));
        $selectedKeys = array_values(array_unique(array_filter(array_map('strval', $input['selected_items'] ?? []))));

        if (!isset(self::PURCHASE_SCOPE_PLAN_MAP[$scope])) {
            throw new \InvalidArgumentException('Invalid purchase scope.');
        }

        if (!in_array($customerType, self::SUPPORTED_CUSTOMER_TYPES, true)) {
            throw new \InvalidArgumentException('Invalid customer type.');
        }

        if (empty($selectedKeys)) {
            throw new \InvalidArgumentException('Please select at least one item to purchase.');
        }

        $pricing = $this->itemPricing($collection, $customerType);
        $plan = $pricing[$scope] ?? null;
        if (!$plan) {
            throw new \InvalidArgumentException('Pricing plan is not configured for the selected item type and customer type.');
        }

        $catalog = $this->browseCatalog($collection);
        $selectedDocumentIds = [];
        $resolvedLabels = [];

        if ($scope === 'volume') {
            $byKey = [];
            foreach ($catalog['volumes'] as $vol) {
                $byKey[$vol['key']] = $vol;
            }
            foreach ($selectedKeys as $key) {
                if (!isset($byKey[$key])) {
                    throw new \InvalidArgumentException('One or more selected volumes are invalid.');
                }
                $resolvedLabels[] = $byKey[$key]['label'];
                $selectedDocumentIds = array_merge($selectedDocumentIds, $byKey[$key]['document_ids']);
            }
        } elseif ($scope === 'issue') {
            $byKey = [];
            foreach ($catalog['issues_by_volume'] as $volIssues) {
                foreach ($volIssues as $iss) {
                    $byKey[$iss['key']] = $iss;
                }
            }
            foreach ($selectedKeys as $key) {
                if (!isset($byKey[$key])) {
                    throw new \InvalidArgumentException('One or more selected issues are invalid.');
                }
                $resolvedLabels[] = $byKey[$key]['volume_label'] . ' - ' . $byKey[$key]['issue_label'];
                $selectedDocumentIds = array_merge($selectedDocumentIds, $byKey[$key]['document_ids']);
            }
        } elseif ($scope === 'article') {
            $byId = [];
            foreach ($catalog['articles_hierarchy'] as $volIssues) {
                foreach ($volIssues as $docs) {
                    foreach ($docs as $doc) {
                        $byId[(string) $doc['id']] = $doc;
                    }
                }
            }
            foreach ($selectedKeys as $key) {
                if (!isset($byId[$key])) {
                    throw new \InvalidArgumentException('One or more selected documents are invalid.');
                }
                $resolvedLabels[] = $byId[$key]['title'];
                $selectedDocumentIds[] = (int) $byId[$key]['id'];
            }
        }

        $selectedDocumentIds = array_values(array_unique(array_map('intval', $selectedDocumentIds)));
        $quantity = count($selectedKeys);
        $resolvedPricing = $this->resolvePlanCurrencyAndAmount($plan, $input['country'] ?? null);
        $currency = $resolvedPricing['currency'];
        $unitAmount = $resolvedPricing['amount'];
        $totalAmount = round($unitAmount * $quantity, 2);
        $tillDate = $plan['validity_days'] === null
            ? null
            : $this->resolveTillDate($config, (int) $plan['validity_days']);

        $payload = [
            'name' => $input['name'] ?? null,
            'email' => $input['email'],
            'mobile' => $input['mobile'] ?? null,
            'postal_address' => $input['postal_address'] ?? null,
            'country' => $input['country'] ?? null,
            'purchase_scope' => $scope,
            'selected_items' => $selectedKeys,
            'selected_labels' => $resolvedLabels,
            'selected_document_ids' => $selectedDocumentIds,
            'quantity' => $quantity,
            'unit_amount' => $unitAmount,
            'plan_code' => $plan['plan_code'],
            'plan_name' => $plan['plan_name'],
            'customer_type' => $plan['customer_type'],
            'validity_days' => $plan['validity_days'],
            'currency' => $currency,
        ];

        $subscription = new CollectionSubscription();
        $subscription->collection_id = $collection->id;
        $subscription->user_id = $actor ? $actor->id : null;
        $subscription->user_email = $input['email'];
        $subscription->user_name = $input['name'] ?? null;
        $subscription->user_mobile = $input['mobile'] ?? null;
        $subscription->amount = $totalAmount;
        $subscription->payment_status = 'pending';
        $subscription->till_date = $tillDate;
        $subscription->payment_payload = json_encode($payload);
        $subscription->save();

        if ($actor) {
            $this->syncUserExtraAttributes($actor, $input);
        }

        $maxAttempts = 5;
        for ($i = 0; $i < $maxAttempts; $i++) {
            try {
                $subscription->challan = $this->generateChallanNumber($subscription, $config);
                $subscription->save();
                break;
            } catch (\Illuminate\Database\QueryException $e) {
                $errorCode = $e->errorInfo[1] ?? null;
                if ($errorCode == 1062 && $i < $maxAttempts - 1) {
                    usleep(random_int(50000, 150000));
                    continue;
                }
                throw $e;
            }
        }

        return $subscription->fresh(['collection', 'user']);
    }

    public function userHasDocumentAccess(?User $user, Document $document): bool
    {
        if (!$user) {
            return false;
        }

        $today = Carbon::now()->format('Y-m-d');
        $subscriptions = CollectionSubscription::query()
            ->where('collection_id', $document->collection_id)
            ->where('payment_status', 'success')
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereRaw('LOWER(user_email) = ?', [strtolower($user->email)]);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('till_date')
                    ->orWhere('till_date', '>=', $today);
            })
            ->get(['id', 'payment_payload']);

        foreach ($subscriptions as $sub) {
            $payload = json_decode($sub->payment_payload ?? '{}', true) ?: [];
            if (empty($payload['purchase_scope'])) {
                continue;
            }
            $docIds = array_map('intval', $payload['selected_document_ids'] ?? []);
            if (in_array((int) $document->id, $docIds, true)) {
                return true;
            }
        }

        return false;
    }

    public function userPurchasedItems(User $user, ?int $collectionId = null): array
    {
        $today = Carbon::now()->format('Y-m-d');
        $query = CollectionSubscription::query()
            ->with('collection')
            ->where('payment_status', 'success')
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhereRaw('LOWER(user_email) = ?', [strtolower($user->email)]);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('till_date')
                    ->orWhere('till_date', '>=', $today);
            })
            ->orderByDesc('paid_at')
            ->orderByDesc('id');

        if ($collectionId !== null) {
            $query->where('collection_id', $collectionId);
        }

        $items = [];
        foreach ($query->get() as $sub) {
            $payload = json_decode($sub->payment_payload ?? '{}', true) ?: [];
            if (empty($payload['purchase_scope'])) {
                continue;
            }

            $docIds = array_values(array_unique(array_map('intval', $payload['selected_document_ids'] ?? [])));
            $docs = !empty($docIds)
                ? Document::whereIn('id', $docIds)->get(['id', 'collection_id', 'title', 'type'])
                : collect();

            $items[] = [
                'subscription' => $sub,
                'collection' => $sub->collection,
                'purchase_scope' => $payload['purchase_scope'],
                'selected_labels' => $payload['selected_labels'] ?? [],
                'till_date' => $sub->till_date,
                'documents' => $docs,
            ];
        }

        return $items;
    }

    public function isReadOnlyItemAccess(Collection $collection): bool
    {
        $config = $this->subscriptionConfig($collection);
        $delivery = trim((string) ($config->soap_subscription_item_delivery ?? 'read_only'));

        return $delivery !== 'download';
    }

    public const SUPPORTED_CUSTOMER_TYPES = [
        'Individual',
        'Institutional',
    ];

    public function subscriptionConfig(Collection $collection): object
    {
        return json_decode($collection->column_config) ?? new \stdClass();
    }

    public function pricingMode(Collection $collection): string
    {
        $config = $this->subscriptionConfig($collection);
        $mode = trim((string) ($config->soap_subscription_pricing_mode ?? self::PRICING_MODE_FIXED));

        return $mode === self::PRICING_MODE_PLAN_BASED
            ? self::PRICING_MODE_PLAN_BASED
            : self::PRICING_MODE_FIXED;
    }

    public function plans(Collection $collection): array
    {
        $config = $this->subscriptionConfig($collection);
        $rawPlans = $config->soap_subscription_plans ?? [];

        if (!is_array($rawPlans)) {
            return [];
        }

        $normalized = [];
        foreach ($rawPlans as $plan) {
            $planArr = is_object($plan) ? (array) $plan : (is_array($plan) ? $plan : null);
            if (!$planArr) {
                continue;
            }

            $planName = trim((string) ($planArr['plan_name'] ?? ''));
            $planCode = trim((string) ($planArr['plan_code'] ?? ''));
            $customerType = trim((string) ($planArr['customer_type'] ?? ''));
            $amount = isset($planArr['amount']) ? (float) $planArr['amount'] : 0.0;
            $usdAmount = isset($planArr['usd_amount']) && $planArr['usd_amount'] !== '' && $planArr['usd_amount'] !== null
                ? round((float) $planArr['usd_amount'], 2)
                : null;
            $hardcopyAmount = isset($planArr['hardcopy_amount']) && $planArr['hardcopy_amount'] !== '' && $planArr['hardcopy_amount'] !== null
                ? round((float) $planArr['hardcopy_amount'], 2)
                : null;
            $rawValidity = $planArr['validity_days'] ?? null;
            $isLifetime = ($planName === 'Life Membership') && ($rawValidity === null || $rawValidity === '' || (int) $rawValidity <= 0);
            $validityDays = $isLifetime ? null : max(1, (int) $rawValidity);
            $active = !empty($planArr['active']);

            if ($planName === '' || $planCode === '' || !in_array($customerType, self::SUPPORTED_CUSTOMER_TYPES, true)) {
                continue;
            }

            $normalized[] = [
                'plan_name' => $planName,
                'plan_code' => $planCode,
                'customer_type' => $customerType,
                'amount' => round($amount, 2),
                'usd_amount' => $usdAmount,
                'hardcopy_amount' => $hardcopyAmount,
                'validity_days' => $validityDays,
                'active' => $active,
            ];
        }

        return $normalized;
    }

    public function activePlans(Collection $collection, ?string $customerType = null): array
    {
        return array_values(array_filter($this->plans($collection), function (array $plan) use ($customerType) {
            if (!$plan['active']) {
                return false;
            }

            if ($customerType !== null && $customerType !== '') {
                return strcasecmp($plan['customer_type'], $customerType) === 0;
            }

            return true;
        }));
    }

    public function resolveActivePlan(Collection $collection, string $planCode, ?string $customerType = null): ?array
    {
        $needle = trim($planCode);
        if ($needle === '') {
            return null;
        }

        foreach ($this->activePlans($collection, $customerType) as $plan) {
            if (strcasecmp($plan['plan_code'], $needle) === 0) {
                return $plan;
            }
        }

        return null;
    }

    public function isEnabled(Collection $collection): bool
    {
        $config = $this->subscriptionConfig($collection);

        return $collection->type === 'Members Only' && !empty($config->soap_subscription_enabled);
    }

    public function paymentUri(Collection $collection): string
    {
        $config = $this->subscriptionConfig($collection);

        return trim((string) ($config->soap_subscription_payment_uri ?? ''));
    }

    public function notificationEmails(Collection $collection): array
    {
        $config = $this->subscriptionConfig($collection);
        $emails = trim((string) ($config->soap_subscription_notification_email ?? ''));

        if ($emails === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/\s*,\s*/', $emails))));
    }

    public function createPendingSubscription(Collection $collection, array $input, ?User $actor = null): CollectionSubscription
    {
        $config = $this->subscriptionConfig($collection);
        $pricingMode = $this->pricingMode($collection);

        $amount = $this->subscriptionAmount($config);
        $tillDate = $this->resolveTillDate($config);

        if ($pricingMode === self::PRICING_MODE_PLAN_BASED) {
            $planCode = trim((string) ($input['plan_code'] ?? ''));
            $customerType = trim((string) ($input['customer_type'] ?? ''));
            $selectedPlan = $this->resolveActivePlan($collection, $planCode, $customerType !== '' ? $customerType : null);

            if (!$selectedPlan) {
                throw new \InvalidArgumentException('Selected subscription plan is invalid or inactive.');
            }

            $resolvedPricing = $this->resolvePlanCurrencyAndAmount($selectedPlan, $input['country'] ?? null);
            $amount = $resolvedPricing['amount'];
            $tillDate = $selectedPlan['validity_days'] === null
                ? null
                : $this->resolveTillDate($config, (int) $selectedPlan['validity_days']);

            $input['plan_code'] = $selectedPlan['plan_code'];
            $input['plan_name'] = $selectedPlan['plan_name'];
            $input['customer_type'] = $selectedPlan['customer_type'];
            $input['validity_days'] = $selectedPlan['validity_days'];
            $input['currency'] = $resolvedPricing['currency'];
        }

        $subscription = new CollectionSubscription();
        $subscription->collection_id = $collection->id;
        $subscription->user_id = $actor ? $actor->id : null;
        $subscription->user_email = $input['email'];
        $subscription->user_name = $input['name'] ?? null;
        $subscription->user_mobile = $input['mobile'] ?? null;
        $subscription->amount = $amount;
        $subscription->payment_status = 'pending';
        $subscription->till_date = $tillDate;
        $subscription->payment_payload = json_encode($input);
        $subscription->save();

        if ($actor) {
            $this->syncUserExtraAttributes($actor, $input);
        }

        $maxAttempts = 5;
        for ($i = 0; $i < $maxAttempts; $i++) {
            try {
                $subscription->challan = $this->generateChallanNumber($subscription, $config);
                $subscription->save();
                break;
            } catch (\Illuminate\Database\QueryException $e) {
                $errorCode = $e->errorInfo[1] ?? null;
                if ($errorCode == 1062 && $i < $maxAttempts - 1) {
                    usleep(random_int(50000, 150000));
                    continue;
                }
                throw $e;
            }
        }

        return $subscription->fresh(['collection', 'user']);
    }

    public function successfulSubscriptionFor(Collection $collection, ?User $actor = null, ?string $email = null): ?CollectionSubscription
    {
        $query = CollectionSubscription::query()
            ->where('collection_id', $collection->id)
            ->where('payment_status', 'success');

        $query->where(function ($subQuery) use ($actor, $email) {
            if ($actor) {
                $subQuery->where('user_id', $actor->id);
            }

            if (!empty($email)) {
                $subQuery->orWhereRaw('LOWER(user_email) = ?', [strtolower($email)]);
            }
        });

        return $query->orderByDesc('paid_at')->orderByDesc('id')->first();
    }

    public function buildGatewayPayload(CollectionSubscription $subscription, Collection $collection): array
    {
        $config = $this->subscriptionConfig($collection);
        $reconciliationUri = trim((string) ($config->soap_subscription_reconciliation_uri ?? ''));
        $applicationId   = trim((string) ($config->soap_subscription_application_id   ?? ''));
        $applicationName = trim((string) ($config->soap_subscription_application_name ?? $collection->name));
        $mlcCode         = trim((string) ($config->soap_subscription_mlc_code         ?? ''));

        // SPPU payment gateway expects these exact field names.
        // See Technical Payment Integration Document for the full contract.
        // AccountID = MLC Code (per SPPU OJMS integration instructions).
        return [
            'ApplicationName' => $applicationName,
            'ApplicationID'   => $applicationId,
            'AccountID'       => $mlcCode,
            'ChallanNo'       => (string) $subscription->challan,
            'FullName'        => (string) $subscription->user_name,
            'MobileNo'        => (string) $subscription->user_mobile,
            'EmailID'         => (string) $subscription->user_email,
            'Amount'          => number_format((float) $subscription->amount, 2, '.', ''),
            // Internal fields kept as hidden inputs so our reconcile endpoint
            // can look up the subscription on callback.
            'subscription_id'     => $subscription->id,
            'reconciliation_uri'  => $reconciliationUri !== '' ? $reconciliationUri : URL::to('/collection/' . $collection->id . '/soap-subscription/reconcile'),
        ];
    }

    /**
     * Encrypts the given clear text (ChallanNo) to match SPPU's AES C# encryption logic.
     * C# logic uses Rfc2898DeriveBytes (PBKDF2 with SHA1, 1000 iterations) with a specific salt
     * to derive a 256-bit Key and 128-bit IV from the EncryptionKey.
     */
    public function encryptChallanNo(string $clearText): string
    {
        $encryptionKey = "MAKV2SPBNI99212";
        // C# Encoding.Unicode is UTF-16LE
        $clearBytes = mb_convert_encoding($clearText, 'UTF-16LE', 'UTF-8');

        // SPPU's salt from C#: new byte[] { 0x49, 0x76, 0x61, 0x6e, 0x20, 0x4d, 0x65, 0x64, 0x76, 0x65, 0x64, 0x65, 0x76 }
        // This decodes to "Ivan Medved"
        $salt = "Ivan Medvedev";

        // Derive Key and IV (48 bytes total: 32 for key, 16 for IV)
        $derived = hash_pbkdf2("sha1", $encryptionKey, $salt, 1000, 48, true);

        $key = substr($derived, 0, 32);
        $iv  = substr($derived, 32, 16);

        // Encrypt using AES-256-CBC
        $encrypted = openssl_encrypt($clearBytes, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        return base64_encode($encrypted);
    }

    /**
     * Decrypts an encrypted query string token (like encrypted ChallanNo or Application_ID)
     * using SPPU's AES decryption logic (Technical Integration Document, Section 2.4 DecryptQueryString).
     */
    public function decryptChallanNo(string $cipherText): ?string
    {
        try {
            $cipherText = str_replace(' ', '+', trim($cipherText));
            $cipherBytes = base64_decode($cipherText);

            if ($cipherBytes === false || strlen($cipherBytes) === 0) {
                return null;
            }

            $encryptionKey = "MAKV2SPBNI99212";
            $salt = "Ivan Medvedev";

            $derived = hash_pbkdf2("sha1", $encryptionKey, $salt, 1000, 48, true);
            $key = substr($derived, 0, 32);
            $iv  = substr($derived, 32, 16);

            $decryptedBytes = openssl_decrypt($cipherBytes, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

            if ($decryptedBytes === false) {
                return null;
            }

            return trim(mb_convert_encoding($decryptedBytes, 'UTF-8', 'UTF-16LE'));
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Call the SPPU GetPaymentDetails() registration endpoint before opening
     * the payment page. Returns true on success, false (or throws) on failure.
     *
     * SPPU requires the challan to be registered server-side via their
     * SOAP endpoint before the browser is sent to the payment page.
     */
    public function registerWithSppuGateway(CollectionSubscription $subscription, Collection $collection): bool
    {
        $payload = $this->buildGatewayPayload($subscription, $collection);

        $payloadData = json_decode($subscription->payment_payload ?? '{}', true) ?: [];
        $address1 = htmlspecialchars(trim((string) ($payloadData['postal_address'] ?? '')));
        $country = htmlspecialchars(trim((string) ($payloadData['country'] ?? '')));

        // Construct the XML required by SPPU
        // AccountID carries the MLC Code as per SPPU OJMS integration document.
        $accountIdXml = $payload['AccountID'] !== '' ? "\n<AccountID>{$payload['AccountID']}</AccountID>" : '';
        $xmlParam = htmlspecialchars("<Challan>\r\n<ApplicationName>{$payload['ApplicationName']}</ApplicationName>\r\n<ApplicationID>{$payload['ApplicationID']}</ApplicationID>{$accountIdXml}\r\n<ChallanNo>{$payload['ChallanNo']}</ChallanNo>\r\n<FullName>{$payload['FullName']}</FullName>\r\n<MobileNo>{$payload['MobileNo']}</MobileNo>\r\n<EmailID>{$payload['EmailID']}</EmailID>\r\n<Amount>{$payload['Amount']}</Amount>\r\n<Address1>{$address1}</Address1>\r\n<Address2></Address2>\r\n<City></City>\r\n<Pincode></Pincode>\r\n<State></State>\r\n<Country>{$country}</Country>\r\n<ChallanDate>" . date('Y-m-d\TH:i:s.v') . "</ChallanDate>\r\n<IPAddress>" . (request()->ip() ?? '127.0.0.1') . "</IPAddress>\r\n</Challan>");

        $soapEnvelope = '<?xml version="1.0" encoding="utf-8"?>
<soap:Envelope xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema" xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
  <soap:Body>
    <GetPaymentDetails xmlns="http://tempuri.org/">
      <xml>' . $xmlParam . '</xml>
    </GetPaymentDetails>
  </soap:Body>
</soap:Envelope>';

        try {
            $serviceUrl = 'https://ops.unipune.ac.in/sppupgway/sppupgway.asmx';
            
            $response = Http::timeout(15)
                ->withHeaders([
                    'Content-Type' => 'text/xml; charset=utf-8',
                    'SOAPAction'   => '"http://tempuri.org/GetPaymentDetails"'
                ])
                ->withoutVerifying()
                ->send('POST', $serviceUrl, [
                    'body' => $soapEnvelope
                ]);

            if ($response->failed() || !str_contains($response->body(), '<GetPaymentDetailsResult>1</GetPaymentDetailsResult>')) {
                $body = $response->body();
                Log::warning('SPPU GetPaymentDetails() failed or returned non-1 result.', [
                    'subscription_id' => $subscription->id,
                    'status'          => $response->status(),
                    'body'            => $body,
                ]);
                
                $resultCode = 'Unknown';
                if (preg_match('/<GetPaymentDetailsResult>(.*?)<\/GetPaymentDetailsResult>/', $body, $matches)) {
                    $resultCode = $matches[1];
                }
                
                throw new \Exception("Gateway rejected the request. Result Code: {$resultCode}. Body: " . Str::limit($body, 200));
            }

            Log::info('SPPU GetPaymentDetails() registration succeeded.', [
                'subscription_id' => $subscription->id,
                'challan_no'      => $payload['ChallanNo']
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('Exception during SPPU GetPaymentDetails() call.', [
                'subscription_id' => $subscription->id,
                'error'           => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function reconcile(CollectionSubscription $subscription, array $payload): CollectionSubscription
    {
        $reconciled = DB::transaction(function () use ($subscription, $payload) {
            $lockedSubscription = CollectionSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSubscription->payment_status === 'success') {
                return $lockedSubscription;
            }

            $status = $this->normalizeStatus($payload['payment_status'] ?? $payload['status'] ?? null);
            $postedAmount = $payload['amount'] ?? $payload['Amount'] ?? $payload['transaction_amount'] ?? null;

            if ($status === 'success' && $postedAmount !== null && $lockedSubscription->amount !== null) {
                if ((float) $postedAmount !== (float) $lockedSubscription->amount) {
                    $status = 'failed';
                }
            }

            $lockedSubscription->payment_status = $status;
            $lockedSubscription->payment_reference = $payload['transaction_id'] ?? $payload['reference_no'] ?? $payload['reference'] ?? null;
            $lockedSubscription->reconciliation_payload = json_encode($payload);

            if ($status === 'success') {
                $lockedSubscription->paid_at = $lockedSubscription->paid_at ?: now();
                $lockedSubscription->save();
                $user = $this->grantAccess($lockedSubscription);
                $this->notifySuccess($lockedSubscription, $user);
            } else {
                $lockedSubscription->save();
            }

            return $lockedSubscription;
        });

        // Trigger Finance Service Integration (Finance Challan Submission Service) upon successful payment
        if ($reconciled->payment_status === 'success') {
            try {
                $this->submitToFinanceService($reconciled, $payload);
            } catch (\Exception $e) {
                Log::error('Finance Service Submission failed for Challan ' . $reconciled->challan . ': ' . $e->getMessage());
            }
        }

        return $reconciled->fresh(['collection', 'user']);
    }

    /**
     * Resolves the Indian academic year format YYYY-YY (e.g. 2026-27).
     */
    public function resolveAcademicYear(?object $config = null): string
    {
        if ($config && !empty($config->soap_subscription_acad_year)) {
            return trim((string) $config->soap_subscription_acad_year);
        }

        $now = now();
        $year = (int) $now->format('Y');
        $month = (int) $now->format('n');

        if ($month >= 6) {
            $nextYearTwoDigits = substr((string) ($year + 1), 2, 2);
            return "{$year}-{$nextYearTwoDigits}";
        }

        $prevYear = $year - 1;
        $currYearTwoDigits = substr((string) $year, 2, 2);
        return "{$prevYear}-{$currYearTwoDigits}";
    }

    /**
     * Builds the XML required by the Finance Challan Submission Service (ImportChallanXMLNew).
     * Reference: Technical Payment Integration Document, Section 1 & Section 3.
     */
    public function buildFinanceChallanXml(CollectionSubscription $subscription, ?array $callbackPayload = null): string
    {
        $collection = $subscription->collection ?: Collection::find($subscription->collection_id);
        $config = $collection ? $this->subscriptionConfig($collection) : new \stdClass();

        $challanNo = (string) $subscription->challan;
        $appNo = trim((string) ($config->soap_subscription_application_id ?? '')) ?: (string) $subscription->id;
        $acadYear = $this->resolveAcademicYear($config);

        $bankName = $callbackPayload['bank_type'] ?? ($callbackPayload['BankType'] ?? ($callbackPayload['bank_name'] ?? 'Bank of Maharashtra'));
        $isBom = stripos($bankName, 'maharashtra') !== false;
        $bankCode = $isBom ? '1' : '2';

        $amtType = 'ONLINE';
        $amount = number_format((float) $subscription->amount, 2, '.', '');
        $accountId = trim((string) ($config->soap_subscription_mlc_code ?? '411049'));

        // Name parsing (FirstName, MiddleName, SurName)
        $fullName = trim((string) ($subscription->user_name ?? ''));
        $nameParts = array_values(array_filter(preg_split('/\s+/', $fullName)));
        $firstName = $nameParts[0] ?? 'User';
        $middleName = count($nameParts) > 2 ? $nameParts[1] : '';
        $surName = count($nameParts) > 2 ? implode(' ', array_slice($nameParts, 2)) : ($nameParts[1] ?? '');

        // Address info from stored payload or sensible defaults
        $payloadData = json_decode($subscription->payment_payload ?? '{}', true) ?: [];
        $address = htmlspecialchars($payloadData['postal_address'] ?? ($payloadData['address'] ?? ''));
        $city = htmlspecialchars($payloadData['city'] ?? 'PUNE');
        $dist = htmlspecialchars($payloadData['dist'] ?? 'PUNE');
        $state = htmlspecialchars($payloadData['state'] ?? 'Maharashtra');
        $pin = htmlspecialchars($payloadData['pincode'] ?? '411007');

        // College info
        $collegeName = htmlspecialchars(trim((string) ($config->soap_subscription_college_name ?? ($config->soap_subscription_application_name ?? ($collection ? $collection->name : 'SPPU')))));
        $collegeCode = htmlspecialchars(trim((string) ($config->soap_subscription_college_code ?? '1042')));

        $entryDate = now()->format('d-M-Y');

        return "<Challan>\r\n" .
            "<ChallanNo>{$challanNo}</ChallanNo>\r\n" .
            "<ApplicationNumber>{$appNo}</ApplicationNumber>\r\n" .
            "<facultyCode></facultyCode>\r\n" .
            "<bankName>" . htmlspecialchars($bankName) . "</bankName>\r\n" .
            "<bankCode>{$bankCode}</bankCode>\r\n" .
            "<Acad_Year>{$acadYear}</Acad_Year>\r\n" .
            "<amtType>{$amtType}</amtType>\r\n" .
            "<AMOUNT>{$amount}</AMOUNT>\r\n" .
            "<GLAmt>\r\n" .
            "<GL>\r\n" .
            "<AccountID>" . htmlspecialchars($accountId) . "</AccountID>\r\n" .
            "<AMOUNT>{$amount}</AMOUNT>\r\n" .
            "<DBCRType>C</DBCRType>\r\n" .
            "<StudCount>1</StudCount>\r\n" .
            "</GL>\r\n" .
            "</GLAmt>\r\n" .
            "<Student>\r\n" .
            "<Name>\r\n" .
            "<FirstName>" . htmlspecialchars($firstName) . "</FirstName>\r\n" .
            "<MiddleName>" . htmlspecialchars($middleName) . "</MiddleName>\r\n" .
            "<SurName>" . htmlspecialchars($surName) . "</SurName>\r\n" .
            "<MotherName></MotherName>\r\n" .
            "</Name>\r\n" .
            "<emailId>" . htmlspecialchars((string) $subscription->user_email) . "</emailId>\r\n" .
            "<PRNNo></PRNNo>\r\n" .
            "<AddressDet>\r\n" .
            "<Address>{$address}</Address>\r\n" .
            "<City>{$city}</City>\r\n" .
            "<Dist>{$dist}</Dist>\r\n" .
            "<State>{$state}</State>\r\n" .
            "<Pin>{$pin}</Pin>\r\n" .
            "</AddressDet>\r\n" .
            "</Student>\r\n" .
            "<Collage>\r\n" .
            "<Info>\r\n" .
            "<CollegeName>{$collegeName}</CollegeName>\r\n" .
            "<CollegeCode>{$collegeCode}</CollegeCode>\r\n" .
            "</Info>\r\n" .
            "</Collage>\r\n" .
            "<Status>3</Status>\r\n" .
            "<userid>1</userid>\r\n" .
            "<EntryDate>{$entryDate}</EntryDate>\r\n" .
            "</Challan>";
    }

    /**
     * Submits the challan to the SPPU Finance Reconciliation Service (ImportChallanXMLNew).
     * Reference: Technical Payment Integration Document, Section 1 & Section 5.
     */
    public function submitToFinanceService(CollectionSubscription $subscription, ?array $callbackPayload = null): array
    {
        $collection = $subscription->collection ?: Collection::find($subscription->collection_id);
        $config = $collection ? $this->subscriptionConfig($collection) : new \stdClass();

        $serviceUrl = trim((string) ($config->soap_subscription_finance_uri ?? '')) ?: 'https://mkclreconcile.unipune.ac.in/Service.svc';
        $financeKey = trim((string) ($config->soap_subscription_finance_key ?? '')) ?: 'd709ie08dn2dg4201fi1';
        $staticToken = base64_encode($financeKey);

        $challanXml = $this->buildFinanceChallanXml($subscription, $callbackPayload);
        $challanNo = (string) $subscription->challan;

        $soapEnvelope = '<?xml version="1.0" encoding="utf-8"?>' . "\r\n" .
            '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tem="http://tempuri.org/">' . "\r\n" .
            '   <soapenv:Header/>' . "\r\n" .
            '   <soapenv:Body>' . "\r\n" .
            '      <tem:ImportChallanXMLNew>' . "\r\n" .
            '         <tem:StaticToken>' . $staticToken . '</tem:StaticToken>' . "\r\n" .
            '         <tem:ChallanNo>' . $challanNo . '</tem:ChallanNo>' . "\r\n" .
            '         <tem:XML><![CDATA[' . $challanXml . ']]></tem:XML>' . "\r\n" .
            '      </tem:ImportChallanXMLNew>' . "\r\n" .
            '   </soapenv:Body>' . "\r\n" .
            '</soapenv:Envelope>';

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'Content-Type' => 'text/xml; charset=utf-8',
                    'SOAPAction'   => 'http://tempuri.org/IService/ImportChallanXMLNew',
                ])
                ->withoutVerifying()
                ->send('POST', $serviceUrl, [
                    'body' => $soapEnvelope,
                ]);

            $body = $response->body();
            $resultCode = null;
            if (preg_match('/<Result>(.*?)<\/Result>/i', $body, $matches)) {
                $resultCode = $matches[1];
            }

            Log::info("SPPU Finance Service ImportChallanXMLNew response for Challan: {$challanNo}", [
                'status' => $response->status(),
                'result' => $resultCode,
                'body'   => Str::limit($body, 300),
            ]);

            // Save Finance response into reconciliation payload
            $reconcileData = json_decode($subscription->reconciliation_payload ?? '{}', true) ?: [];
            $reconcileData['finance_service'] = [
                'submitted_at' => now()->toIso8601String(),
                'status_code'  => $response->status(),
                'result'       => $resultCode,
                'raw_response' => Str::limit($body, 1000),
            ];
            $subscription->reconciliation_payload = json_encode($reconcileData);
            $subscription->save();

            return [
                'success' => $response->successful(),
                'result'  => $resultCode,
                'status'  => $response->status(),
            ];
        } catch (\Exception $e) {
            Log::error("SPPU Finance Service ImportChallanXMLNew Exception for Challan {$challanNo}: " . $e->getMessage());

            $reconcileData = json_decode($subscription->reconciliation_payload ?? '{}', true) ?: [];
            $reconcileData['finance_service'] = [
                'submitted_at' => now()->toIso8601String(),
                'error'        => $e->getMessage(),
            ];
            $subscription->reconciliation_payload = json_encode($reconcileData);
            $subscription->save();

            return [
                'success' => false,
                'error'   => $e->getMessage(),
            ];
        }
    }

    public function grantAccess(CollectionSubscription $subscription): User
    {
        $collection = $subscription->collection()->firstOrFail();
        $config = $this->subscriptionConfig($collection);
        $payloadData = json_decode($subscription->payment_payload ?? '{}', true) ?: [];
        $isLifetimePlan = array_key_exists('validity_days', $payloadData) && $payloadData['validity_days'] === null;
        $tillDate = $subscription->till_date
            ?: ($isLifetimePlan ? null : $this->resolveTillDate($config));

        $user = $subscription->user ?: User::where('email', $subscription->user_email)->first();
        $createdUser = false;

        if (!$user) {
            $createdUser = true;
            $user = User::create([
                'name' => $subscription->user_name ?: Str::before($subscription->user_email, '@'),
                'email' => $subscription->user_email,
                'password' => bcrypt(Str::random(40)),
                'email_verified_at' => now(),
            ]);

            $token = Password::broker()->createToken($user);
            $resetUrl = URL::to('/password/reset/' . $token . '?email=' . urlencode($user->email));
            $loginUrl = URL::to('/login');
            $user->notify(new CollectionSubscriptionCreated($resetUrl, $loginUrl));
        }

        $subscription->user_id = $user->id;
        $subscription->save();

        $this->syncUserExtraAttributes($user, $payloadData);

        // Item-level purchases (volume, issue, article) grant access only to
        // selected_document_ids via DocumentView middleware, not full-collection VIEW.
        if (empty($payloadData['purchase_scope'])) {
            $viewPermission = Permission::firstOrCreate(
                ['name' => 'VIEW'],
                ['description' => 'Can view any content']
            );

            UserPermission::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'collection_id' => $collection->id,
                    'permission_id' => $viewPermission->id,
                ],
                [
                    'till_date' => $tillDate,
                ]
            );
        }

        if (empty($user->email_verified_at)) {
            $user->email_verified_at = now();
            $user->save();
        }

        return $user;
    }

    public function notifySuccess(CollectionSubscription $subscription, User $user): void
    {
        $collection = $subscription->collection()->firstOrFail();
        $notification = new CollectionSubscriptionPaymentCompleted($subscription->fresh(['collection']));

        $user->notify($notification);

        foreach ($this->notificationEmails($collection) as $email) {
            if (strtolower($email) === strtolower($user->email)) {
                continue;
            }

            Notification::route('mail', $email)->notify($notification);
        }
    }

    public function applicationId(Collection $collection): string
    {
        $config = $this->subscriptionConfig($collection);
        return trim((string) ($config->soap_subscription_application_id ?? ''));
    }

    public function applicationName(Collection $collection): string
    {
        $config = $this->subscriptionConfig($collection);
        $name = trim((string) ($config->soap_subscription_application_name ?? ''));
        return $name !== '' ? $name : $collection->name;
    }

    public function resolvePlanCurrencyAndAmount(array $plan, ?string $country): array
    {
        $normalizedCountry = trim((string) $country);
        $isIndia = $normalizedCountry === '' || strcasecmp($normalizedCountry, 'India') === 0;

        if ($isIndia) {
            return [
                'currency' => 'INR',
                'amount' => round((float) $plan['amount'], 2),
            ];
        }

        $usdAmount = $plan['usd_amount'] ?? null;
        if ($usdAmount === null || (float) $usdAmount <= 0) {
            throw new \InvalidArgumentException('USD price is not configured for the selected plan.');
        }

        return [
            'currency' => 'USD',
            'amount' => round((float) $usdAmount, 2),
        ];
    }

    protected function subscriptionAmount(object $config): ?float
    {
        $amount = trim((string) ($config->soap_subscription_amount ?? ''));

        return $amount === '' ? null : (float) $amount;
    }

    protected function resolveTillDate(object $config, ?int $overrideValidDays = null): ?string
    {
        $validDays = $overrideValidDays !== null
            ? $overrideValidDays
            : (int) ($config->soap_subscription_valid_days ?? 365);

        if ($validDays < 1) {
            $validDays = 365;
        }

        return Carbon::now()->addDays($validDays)->format('Y-m-d');
    }

    protected function generateChallanNumber(CollectionSubscription $subscription, object $config): string
    {
        $template = trim((string) ($config->soap_subscription_challan_template ?? ''));

        $sequenceLength = (int) ($config->soap_subscription_sequence_length ?? 5);
        if ($sequenceLength < 1) {
            $sequenceLength = 5;
        }

        $processCode = trim((string) ($config->soap_subscription_process_code ?? ''));
        if ($processCode === '') {
            $processCode = '00';
        }

        $year = now()->format('y');
        $monthCode = str_pad((string) ((int) now()->format('n') + 36), 2, '0', STR_PAD_LEFT);
        $prefix = $year . str_pad($processCode, 2, '0', STR_PAD_LEFT) . $monthCode;

        $lastSequence = CollectionSubscription::query()
            ->where('challan', 'like', $prefix . '%')
            ->whereNotNull('challan')
            ->orderByDesc('id')
            ->value('challan');

        $sequence = 1;
        if (!empty($lastSequence) && strlen($lastSequence) > strlen($prefix)) {
            $sequence = ((int) substr($lastSequence, -$sequenceLength)) + 1;
        }

        $sequence = str_pad((string) $sequence, $sequenceLength, '0', STR_PAD_LEFT);

        if ($template === '') {
            return $prefix . $sequence;
        }

        $replacements = [
            '{{year}}' => $year,
            '{{process_code}}' => str_pad($processCode, 2, '0', STR_PAD_LEFT),
            '{{month}}' => $monthCode,
            '{{sequence}}' => $sequence,
            '{{amount}}' => number_format((float) ($subscription->amount ?? 0), 2, '.', ''),
            '{{collection_id}}' => (string) $subscription->collection_id,
            '{{subscription_id}}' => (string) $subscription->id,
        ];

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    protected function normalizeStatus($status): string
    {
        $normalized = strtolower(trim((string) $status));

        if (in_array($normalized, ['success', 'paid', 'completed', 'successful'], true)) {
            return 'success';
        }

        if (in_array($normalized, ['failed', 'failure'], true)) {
            return 'failed';
        }

        return $normalized !== '' ? $normalized : 'pending';
    }
}