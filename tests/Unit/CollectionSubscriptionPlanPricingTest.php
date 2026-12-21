<?php

namespace Tests\Unit;

use App\Collection;
use App\Services\CollectionSubscriptionService;
use PHPUnit\Framework\TestCase;

class CollectionSubscriptionPlanPricingTest extends TestCase
{
    public function testPricingModeDefaultsToFixedWhenUnset(): void
    {
        $service = new CollectionSubscriptionService();
        $collection = new Collection();
        $collection->column_config = json_encode([
            'soap_subscription_enabled' => 1,
            'soap_subscription_amount' => '500.00',
        ]);

        $this->assertSame(CollectionSubscriptionService::PRICING_MODE_FIXED, $service->pricingMode($collection));
    }

    public function testPlanBasedModeNormalizesAndFiltersActivePlans(): void
    {
        $service = new CollectionSubscriptionService();
        $collection = new Collection();
        $collection->column_config = json_encode([
            'soap_subscription_enabled' => 1,
            'soap_subscription_pricing_mode' => 'plan_based',
            'soap_subscription_plans' => [
                [
                    'plan_name' => 'Annual Membership',
                    'plan_code' => 'ANNUAL_IND',
                    'customer_type' => 'Individual',
                    'amount' => '1000',
                    'validity_days' => 365,
                    'active' => true,
                ],
                [
                    'plan_name' => 'Annual Membership',
                    'plan_code' => 'ANNUAL_INST',
                    'customer_type' => 'Institutional',
                    'amount' => '3000.50',
                    'validity_days' => 365,
                    'active' => true,
                ],
                [
                    'plan_name' => 'Life Membership',
                    'plan_code' => 'LIFE_IND',
                    'customer_type' => 'Individual',
                    'amount' => '15000',
                    'validity_days' => 36500,
                    'active' => false,
                ],
            ],
        ]);

        $this->assertSame(CollectionSubscriptionService::PRICING_MODE_PLAN_BASED, $service->pricingMode($collection));
        $this->assertCount(3, $service->plans($collection));
        $this->assertCount(2, $service->activePlans($collection));
        $this->assertCount(1, $service->activePlans($collection, 'Individual'));
        $this->assertCount(1, $service->activePlans($collection, 'Institutional'));

        $resolved = $service->resolveActivePlan($collection, 'annual_inst', 'Institutional');
        $this->assertNotNull($resolved);
        $this->assertSame(3000.5, $resolved['amount']);
        $this->assertSame(365, $resolved['validity_days']);

        // Inactive plan should not resolve
        $this->assertNull($service->resolveActivePlan($collection, 'LIFE_IND', 'Individual'));
        // Mismatched customer type should not resolve
        $this->assertNull($service->resolveActivePlan($collection, 'ANNUAL_IND', 'Institutional'));
    }

    public function testLifeMembershipAllowsNullLifetimeValidity(): void
    {
        $service = new CollectionSubscriptionService();
        $collection = new Collection();
        $collection->column_config = json_encode([
            'soap_subscription_enabled' => 1,
            'soap_subscription_pricing_mode' => 'plan_based',
            'soap_subscription_plans' => [
                [
                    'plan_name' => 'Life Membership',
                    'plan_code' => 'LIFE_IND',
                    'customer_type' => 'Individual',
                    'amount' => '5000',
                    'validity_days' => null,
                    'active' => true,
                ],
            ],
        ]);

        $resolved = $service->resolveActivePlan($collection, 'LIFE_IND', 'Individual');
        $this->assertNotNull($resolved);
        $this->assertSame(5000.0, $resolved['amount']);
        $this->assertNull($resolved['validity_days']);
    }

    public function testItemPricingAndReadOnlyAccessConfig(): void
    {
        $service = new CollectionSubscriptionService();
        $collection = new Collection();
        $collection->column_config = json_encode([
            'soap_subscription_enabled' => 1,
            'soap_subscription_pricing_mode' => 'plan_based',
            'soap_subscription_item_delivery' => 'read_only',
            'soap_subscription_plans' => [
                [
                    'plan_name' => 'Back Volume',
                    'plan_code' => 'BACKVOL_IND',
                    'customer_type' => 'Individual',
                    'amount' => '800',
                    'validity_days' => 30,
                    'active' => true,
                ],
                [
                    'plan_name' => 'Single Issue',
                    'plan_code' => 'SINGLE_IND',
                    'customer_type' => 'Individual',
                    'amount' => '150',
                    'validity_days' => 30,
                    'active' => true,
                ],
                [
                    'plan_name' => 'Single Article',
                    'plan_code' => 'ARTICLE_IND',
                    'customer_type' => 'Individual',
                    'amount' => '50',
                    'validity_days' => 30,
                    'active' => true,
                ],
            ],
        ]);

        $pricing = $service->itemPricing($collection, 'Individual');
        $this->assertSame(800.0, $pricing['volume']['amount']);
        $this->assertSame(150.0, $pricing['issue']['amount']);
        $this->assertSame(50.0, $pricing['article']['amount']);
        $this->assertTrue($service->isReadOnlyItemAccess($collection));
    }

    public function testResolvePlanCurrencyAndAmountUsesInrForIndiaAndUsdForOthers(): void
    {
        $service = new CollectionSubscriptionService();
        $plan = [
            'amount' => 600.0,
            'usd_amount' => 100.0,
        ];

        $india = $service->resolvePlanCurrencyAndAmount($plan, 'India');
        $this->assertSame('INR', $india['currency']);
        $this->assertSame(600.0, $india['amount']);

        $us = $service->resolvePlanCurrencyAndAmount($plan, 'United States');
        $this->assertSame('USD', $us['currency']);
        $this->assertSame(100.0, $us['amount']);

        $this->expectException(\InvalidArgumentException::class);
        $service->resolvePlanCurrencyAndAmount(['amount' => 600.0, 'usd_amount' => null], 'United Kingdom');
    }
}
