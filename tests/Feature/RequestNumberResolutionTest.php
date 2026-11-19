<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\RequestNumberRule;
use App\Models\Vessel;
use App\Services\Extraction\RequestNumberResolver;
use Tests\TestCase;

class RequestNumberResolutionTest extends TestCase
{
    public function test_prefix_rule_maps_tn_number_to_vessel_and_customer(): void
    {
        $customer = Customer::create(['code' => 'CUST-TN', 'name' => 'PT INDO SAMUDERA LINE', 'is_active' => true]);
        $vessel = Vessel::create([
            'code' => 'TNO',
            'name' => 'TIANO',
            'customer_id' => $customer->id,
            'is_active' => true,
        ]);

        RequestNumberRule::create([
            'format_key' => 'TN',
            'company_code' => 'TN',
            'vessel_code' => null,
            'customer_id' => $customer->id,
            'vessel_id' => $vessel->id,
            'confidence' => 0.95,
            'evidence_count' => 1,
            'source' => 'manual',
            'is_active' => true,
        ]);

        $result = app(RequestNumberResolver::class)->resolve('TN-001-102-D');

        $this->assertSame($vessel->id, $result['vessel_id']);
        $this->assertSame($customer->id, $result['customer_id']);
        $this->assertSame('rule', $result['source']);
        $this->assertFalse($result['needs_confirmation']);
    }

    public function test_vessel_name_word_resolves_number_without_explicit_rule(): void
    {
        $customer = Customer::create(['code' => 'CUST-SAP', 'name' => 'PT NEWPORT GEMILANG JAYA', 'is_active' => true]);
        $vessel = Vessel::create([
            'code' => 'NMS',
            'name' => 'NMS SAPPHIRE',
            'customer_id' => $customer->id,
            'is_active' => true,
        ]);

        $result = app(RequestNumberResolver::class)->resolve('SAPPHIRE-01-2026');

        $this->assertSame($vessel->id, $result['vessel_id']);
        $this->assertSame($customer->id, $result['customer_id']);
    }
}
