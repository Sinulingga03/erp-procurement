<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Request as RequestModel;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Perusahaan (PT/CV) pada review menentukan kop surat dokumen cetak. */
class CompanyLetterheadTest extends TestCase
{
    private function admin(): User
    {
        return User::where('email', 'doski@sillo.group')->firstOrFail();
    }

    private function company(string $code = 'SIM'): Company
    {
        return Company::firstOrCreate(
            ['code' => $code],
            ['name' => 'PT Uji ' . $code, 'type' => 'PT', 'address' => 'Jl. Uji No. 1', 'npwp' => '01.234.567.8-012.000', 'is_active' => true]
        );
    }

    private function makeRequest(?Company $company = null, string $status = 'approved'): RequestModel
    {
        return RequestModel::create([
            'request_number'    => 'PR/CO/' . random_int(10000, 99999),
            'customer_id'       => Customer::where('code', 'CUST-SEED-01')->firstOrFail()->id,
            'company_id'        => $company?->id,
            'vessel_id'         => Vessel::where('code', 'VES-SEED-01')->firstOrFail()->id,
            'pic_id'            => $this->admin()->id,
            'request_date'      => now()->toDateString(),
            'status'            => $status,
            'extraction_status' => $status,
            'version'           => 1,
        ]);
    }

    #[Test]
    public function confirm_saves_selected_company(): void
    {
        $company = $this->company('TIP');
        $target = $this->makeRequest(null, 'needs_review');

        $this->actingAs($this->admin())
            ->post("/requests/{$target->id}/confirm-extraction", [
                'version' => $target->version,
                'header'  => [
                    'customer_id'  => $target->customer_id,
                    'company_id'   => $company->id,
                    'request_date' => now()->toDateString(),
                ],
                'items' => [[
                    'line_no'  => 1,
                    'name_raw' => 'Item Kop Surat',
                    'quantity' => 1,
                ]],
            ])
            ->assertRedirect();

        $this->assertSame($company->id, (int) $target->fresh()->company_id);
    }

    #[Test]
    public function confirm_rejects_unknown_company(): void
    {
        $target = $this->makeRequest(null, 'needs_review');

        $this->actingAs($this->admin())
            ->post("/requests/{$target->id}/confirm-extraction", [
                'version' => $target->version,
                'header'  => [
                    'customer_id'  => $target->customer_id,
                    'company_id'   => 999999,
                    'request_date' => now()->toDateString(),
                ],
                'items' => [[
                    'line_no'  => 1,
                    'name_raw' => 'Item',
                    'quantity' => 1,
                ]],
            ])
            ->assertSessionHasErrors('header.company_id');
    }

    #[Test]
    public function request_print_uses_selected_company(): void
    {
        $company = $this->company('CJA');
        $request = $this->makeRequest($company);

        $this->actingAs($this->admin())
            ->get("/print/request/{$request->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Print/Request')
                ->where('company.id', $company->id)
                ->where('company.name', $company->name));
    }

    #[Test]
    public function quotation_print_uses_selected_company_for_letterhead(): void
    {
        $company = $this->company('KTS');
        $request = $this->makeRequest($company, 'approved');
        $request->items()->create([
            'line_no'  => 1,
            'name_raw' => 'Item Quotation',
            'quantity' => 1,
            'unit_id'  => \App\Models\Unit::where('code', 'PCS')->firstOrFail()->id,
        ])->priceOptions()->create([
            'kind'        => 'vendor',
            'label'       => 'Vendor Kop',
            'cost_price'  => 100000,
            'tax_rate_id' => TaxRate::where('rate', 0.11)->firstOrFail()->id,
            'is_selected' => true,
            'source'      => 'manual',
        ]);

        $this->actingAs($this->admin())
            ->get("/print/request-quotation/{$request->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Print/Quotation')
                ->where('quotation.company.id', $company->id)
                ->where('quotation.company.name', $company->name));
    }
}
