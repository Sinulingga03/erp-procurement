<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoiceItem;
use App\Models\CustomerPo;
use App\Models\CustomerPoItem;
use App\Models\Delivery;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\QuotationRevision;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\TukarFaktur;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\VendorPo;
use App\Models\VendorPoItem;
use App\Models\VendorPr;
use App\Models\VendorPrItem;
use App\Models\VendorQuotation;
use App\Models\VendorQuotationItem;
use App\Models\VendorQuotationRevision;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementSmokeTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected Company $company;
    protected Customer $customer;
    protected Vessel $vessel;
    protected Item $item;
    protected Unit $unit;
    protected Vendor $vendor;
    protected Request $request;
    protected Quotation $quotation;
    protected CustomerPo $customerPo;
    protected VendorPr $vendorPr;
    protected VendorQuotation $vendorQuotation;
    protected VendorPo $vendorPo;
    protected VendorInvoice $vendorInvoice;
    protected TukarFaktur $tukarFaktur;
    protected GoodsReceipt $goodsReceipt;
    protected DeliveryOrder $deliveryOrder;
    protected Delivery $delivery;
    protected CustomerInvoice $customerInvoice;

    protected function setUp(): void
    {
        parent::setUp();

        // login as super-admin
        $this->user = User::where('email', 'doski@sillo.group')->first();
        if (!$this->user) {
            $this->user = User::factory()->create(['email' => 'doski@sillo.group']);
            $this->user->assignRole('super-admin');
        }
        $this->actingAs($this->user);

        // reference data: fetch or create once (dev DB already has these)
        $this->unit = Unit::firstOrCreate(['code' => 'PCS'], ['name' => 'Pieces']);
        $this->company = Company::firstOrCreate(['code' => 'SIL'], ['name' => 'Sillo Group', 'is_active' => true]);
        $this->customer = Customer::firstOrCreate(['code' => 'CUST01'], ['name' => 'Customer A', 'is_active' => true]);
        $this->vendor = Vendor::firstOrCreate(['code' => 'VND01'], ['name' => 'Vendor A', 'is_active' => true, 'default_top_days' => 30]);
        $this->vessel = Vessel::firstOrCreate(
            ['customer_id' => $this->customer->id, 'code' => 'VSL01'],
            ['name' => 'Vessel One', 'is_active' => true]
        );
        $this->item = Item::firstOrCreate(
            ['code' => 'ITM01'],
            ['name' => 'Test Item', 'unit_id' => $this->unit->id, 'is_active' => true]
        );

        // create Request
        $this->request = Request::create([
            'request_number' => 'REQ-TEST-001',
            'customer_id'    => $this->customer->id,
            'vessel_id'      => $this->vessel->id,
            'pic_id'         => $this->user->id,
            'request_date'   => now()->toDateString(),
            'status'         => 'draft',
        ]);
        RequestItem::create([
            'request_id' => $this->request->id,
            'item_id'    => $this->item->id,
            'quantity'   => 10,
            'specs'      => 'Test spec',
        ]);

        // create Quotation (with revision + items)
        $this->quotation = Quotation::create([
            'quotation_number' => 'QT-TEST-001',
            'company_id'       => $this->company->id,
            'request_id'       => $this->request->id,
            'pic_id'           => $this->user->id,
            'quotation_date'   => now()->toDateString(),
            'status'           => 'draft',
            'current_revision' => 1,
        ]);
        $rev = QuotationRevision::create([
            'quotation_id'    => $this->quotation->id,
            'revision_number' => 1,
            'company_id'      => $this->company->id,
            'pic_id'          => $this->user->id,
            'revision_date'   => now()->toDateString(),
            'revision_reason' => 'Initial',
            'status'          => 'draft',
        ]);
        QuotationItem::create([
            'quotation_revision_id' => $rev->id,
            'item_id'               => $this->item->id,
            'quantity'              => 10,
            'unit_price'            => 50000,
            'total_price'           => 500000,
        ]);

        // create Customer PO
        $this->customerPo = CustomerPo::create([
            'po_number'          => 'CPO-TEST-001',
            'customer_id'        => $this->customer->id,
            'vessel_id'          => $this->vessel->id,
            'quotation_id'       => $this->quotation->id,
            'po_date'            => now()->toDateString(),
            'delivery_due_date'  => now()->addDays(30)->toDateString(),
            'total_amount'       => 500000,
            'status'             => 'active',
        ]);
        CustomerPoItem::create([
            'customer_po_id'    => $this->customerPo->id,
            'item_id'           => $this->item->id,
            'quantity'          => 10,
            'unit_price'        => 50000,
            'total_price'       => 500000,
            'delivered_quantity'=> 0,
        ]);

        // create Vendor PR
        $this->vendorPr = VendorPr::create([
            'pr_number'      => 'VPR-TEST-001',
            'customer_po_id' => $this->customerPo->id,
            'requested_by'   => $this->user->id,
            'pr_date'        => now()->toDateString(),
            'status'         => 'draft',
        ]);
        VendorPrItem::create([
            'vendor_pr_id' => $this->vendorPr->id,
            'item_id'      => $this->item->id,
            'quantity'     => 10,
            'specs'        => 'Vendor PR spec',
        ]);

        // create Vendor Quotation (with revision + items)
        $this->vendorQuotation = VendorQuotation::create([
            'quotation_number' => 'VQ-TEST-001',
            'vendor_id'        => $this->vendor->id,
            'vendor_pr_id'     => $this->vendorPr->id,
            'quotation_date'   => now()->toDateString(),
            'status'           => 'received',
            'current_revision' => 1,
        ]);
        $vqRev = VendorQuotationRevision::create([
            'vendor_quotation_id' => $this->vendorQuotation->id,
            'revision_number'     => 1,
            'revision_date'       => now()->toDateString(),
            'total_amount'        => 450000,
            'revision_reason'     => 'Initial',
        ]);
        VendorQuotationItem::create([
            'vendor_quotation_revision_id' => $vqRev->id,
            'item_id'                      => $this->item->id,
            'quantity'                     => 10,
            'unit_price'                   => 45000,
            'total_price'                  => 450000,
        ]);

        // create Vendor PO
        $this->vendorPo = VendorPo::create([
            'po_number'           => 'VPO-TEST-001',
            'company_id'          => $this->company->id,
            'vendor_id'           => $this->vendor->id,
            'vendor_quotation_id' => $this->vendorQuotation->id,
            'customer_po_id'      => $this->customerPo->id,
            'po_date'             => now()->toDateString(),
            'top_days'            => 30,
            'due_date'            => now()->addDays(30)->toDateString(),
            'total_amount'        => 450000,
            'status'              => 'confirmed',
        ]);
        VendorPoItem::create([
            'vendor_po_id'      => $this->vendorPo->id,
            'item_id'           => $this->item->id,
            'quantity'          => 10,
            'unit_price'        => 45000,
            'total_price'       => 450000,
            'received_quantity' => 0,
        ]);

        // create Vendor Invoice
        $this->vendorInvoice = VendorInvoice::create([
            'invoice_number' => 'VI-TEST-001',
            'vendor_id'      => $this->vendor->id,
            'vendor_po_id'   => $this->vendorPo->id,
            'invoice_date'   => now()->toDateString(),
            'received_date'  => now()->toDateString(),
            'amount'         => 450000,
            'status'         => 'draft',
        ]);

        // create Tukar Faktur
        $this->tukarFaktur = TukarFaktur::create([
            'tf_number'        => 'TF-TEST-001',
            'company_id'       => $this->company->id,
            'vendor_id'        => $this->vendor->id,
            'vendor_invoice_id'=> $this->vendorInvoice->id,
            'tf_date'          => now()->toDateString(),
            'top_days'         => 30,
            'due_date'         => now()->addDays(30)->toDateString(),
            'total_amount'     => 450000,
            'status'           => 'draft',
        ]);

        // create Goods Receipt
        $this->goodsReceipt = GoodsReceipt::create([
            'receipt_number'               => 'GR-TEST-001',
            'vendor_po_id'                 => $this->vendorPo->id,
            'receipt_date'                 => now()->toDateString(),
            'vendor_delivery_note_number'  => 'DN-001',
            'received_by'                  => $this->user->id,
        ]);
        // need a vendor_po_item_id for FK
        $vpi = $this->vendorPo->items->first();
        GoodsReceiptItem::create([
            'goods_receipt_id'  => $this->goodsReceipt->id,
            'vendor_po_item_id' => $vpi->id,
            'item_id'           => $this->item->id,
            'quantity_received' => 10,
            'condition'         => 'good',
        ]);

        // create Delivery Order
        $this->deliveryOrder = DeliveryOrder::create([
            'do_number'                 => 'DO-TEST-001',
            'company_id'                => $this->company->id,
            'customer_id'               => $this->customer->id,
            'vessel_id'                 => $this->vessel->id,
            'customer_po_id'            => $this->customerPo->id,
            'delivery_destination_type' => 'vessel',
            'do_date'                   => now()->toDateString(),
            'status'                    => 'printed',
        ]);
        DeliveryOrderItem::create([
            'delivery_order_id' => $this->deliveryOrder->id,
            'item_id'           => $this->item->id,
            'quantity'          => 10,
        ]);

        // create Delivery
        $this->delivery = Delivery::create([
            'delivery_order_id' => $this->deliveryOrder->id,
            'status'            => 'pending',
        ]);

        // create Customer Invoice
        $this->customerInvoice = CustomerInvoice::create([
            'invoice_number'    => 'CI-TEST-001',
            'company_id'        => $this->company->id,
            'customer_id'       => $this->customer->id,
            'delivery_order_id' => $this->deliveryOrder->id,
            'invoice_date'      => now()->toDateString(),
            'due_date'          => now()->addDays(30)->toDateString(),
            'subtotal'          => 500000,
            'tax_rate'          => 11,
            'tax_amount'        => 55000,
            'total_amount'      => 555000,
            'status'            => 'draft',
        ]);
        CustomerInvoiceItem::create([
            'customer_invoice_id' => $this->customerInvoice->id,
            'item_id'             => $this->item->id,
            'quantity'            => 10,
            'unit_price'          => 50000,
            'total_price'         => 500000,
        ]);
    }

    /** Helper to assert Inertia page component matches expected module */
    protected function assertInertia($response, string $component): void
    {
        $response->assertInertia(fn($page) => $page->component() === $component);
    }

    // ============ REQUEST ============
    public function testRequestIndex(): void
    {
        $this->get(route('requests.index'))->assertOk();
    }

    public function testRequestCreate(): void
    {
        $this->get(route('requests.create'))->assertOk();
    }

    public function testRequestStore(): void
    {
        $payload = [
            'customer_id'  => $this->customer->id,
            'vessel_id'    => $this->vessel->id,
            'pic_id'       => $this->user->id,
            'request_date' => now()->toDateString(),
            'items'        => [[
                'item_id' => $this->item->id,
                'quantity'=> 5,
                'specs'   => 'Test request item',
            ]],
        ];
        $this->post(route('requests.store'), $payload)->assertRedirect(route('requests.index'));
        $this->assertDatabaseHas('requests', ['customer_id' => $this->customer->id]);
    }

    public function testRequestShow(): void
    {
        $this->get(route('requests.show', $this->request))->assertOk();
    }

    public function testRequestEdit(): void
    {
        $this->get(route('requests.edit', $this->request))->assertOk();
    }

    public function testRequestUpdate(): void
    {
        $payload = [
            'customer_id'  => $this->customer->id,
            'vessel_id'    => $this->vessel->id,
            'pic_id'       => $this->user->id,
            'request_date' => now()->addDay()->toDateString(),
            'notes'        => 'Updated notes',
            'version'      => $this->request->version ?? 1,
        ];
        $this->put(route('requests.update', $this->request), $payload)->assertRedirect(route('requests.index'));
        $this->request->refresh();
        $this->assertEquals('Updated notes', $this->request->notes);
    }

    public function testRequestDestroy(): void
    {
        $id = $this->request->id;
        $this->delete(route('requests.destroy', $this->request), [
            'reason'  => 'Dibatalkan saat pengujian',
            'version' => $this->request->version ?? 1,
        ])->assertRedirect(route('requests.index'));
        $this->assertSoftDeleted('requests', ['id' => $id]);
    }

    // ============ QUOTATION ============
    public function testQuotationIndex(): void
    {
        $this->get(route('quotations.index'))->assertOk();
    }

    public function testQuotationCreate(): void
    {
        $this->get(route('quotations.create'))->assertOk();
    }

    public function testQuotationStore(): void
    {
        $payload = [
            'company_id'     => $this->company->id,
            'request_id'     => $this->request->id,
            'pic_id'         => $this->user->id,
            'quotation_date' => now()->toDateString(),
            'items'          => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 55000,
            ]],
        ];
        $this->post(route('quotations.store'), $payload)->assertRedirect(route('quotations.index'));
        $this->assertDatabaseHas('quotations', ['request_id' => $this->request->id]);
        $this->assertDatabaseHas('quotation_revisions', ['quotation_id' => $this->quotation->id]);
    }

    public function testQuotationShow(): void
    {
        $this->get(route('quotations.show', $this->quotation))->assertOk();
    }

    public function testQuotationEdit(): void
    {
        $this->get(route('quotations.edit', $this->quotation))->assertOk();
    }

    public function testQuotationUpdate(): void
    {
        $payload = [
            'company_id'     => $this->company->id,
            'request_id'     => $this->request->id,
            'pic_id'         => $this->user->id,
            'quotation_date' => now()->toDateString(),
            'items'          => [[
                'item_id'    => $this->item->id,
                'quantity'   => 8,
                'unit_price' => 60000,
            ]],
        ];
        $this->put(route('quotations.update', $this->quotation), $payload)->assertRedirect(route('quotations.index'));
        $this->assertEquals(2, $this->quotation->fresh()->current_revision);
    }

    public function testQuotationDestroy(): void
    {
        $id = $this->quotation->id;
        $this->delete(route('quotations.destroy', $this->quotation))->assertRedirect(route('quotations.index'));
        $this->assertSoftDeleted('quotations', ['id' => $id]);
    }

    // ============ CUSTOMER PO ============
    public function testCustomerPoIndex(): void
    {
        $this->get(route('customer-pos.index'))->assertOk();
    }

    public function testCustomerPoCreate(): void
    {
        $this->get(route('customer-pos.create'))->assertOk();
    }

    public function testCustomerPoStore(): void
    {
        $payload = [
            'customer_id'        => $this->customer->id,
            'vessel_id'          => $this->vessel->id,
            'quotation_id'       => $this->quotation->id,
            'po_date'            => now()->toDateString(),
            'delivery_due_date'  => now()->addDays(30)->toDateString(),
            'items'              => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 55000,
            ]],
        ];
        $this->post(route('customer-pos.store'), $payload)->assertRedirect(route('customer-pos.index'));
        $this->assertDatabaseHas('customer_pos', ['customer_id' => $this->customer->id]);
    }

    public function testCustomerPoShow(): void
    {
        $this->get(route('customer-pos.show', $this->customerPo))->assertOk();
    }

    public function testCustomerPoEdit(): void
    {
        $this->get(route('customer-pos.edit', $this->customerPo))->assertOk();
    }

    public function testCustomerPoUpdate(): void
    {
        $payload = [
            'po_date'           => now()->addDay()->toDateString(),
            'delivery_due_date' => now()->addDays(40)->toDateString(),
            'items'             => [[
                'item_id'    => $this->item->id,
                'quantity'   => 7,
                'unit_price' => 60000,
            ]],
        ];
        $this->put(route('customer-pos.update', $this->customerPo), $payload)->assertRedirect(route('customer-pos.index'));
        $this->assertEquals(420000, $this->customerPo->fresh()->total_amount);
    }

    public function testCustomerPoDestroy(): void
    {
        $id = $this->customerPo->id;
        $this->delete(route('customer-pos.destroy', $this->customerPo))->assertRedirect(route('customer-pos.index'));
        $this->assertSoftDeleted('customer_pos', ['id' => $id]);
    }

    // ============ VENDOR PR ============
    public function testVendorPrIndex(): void
    {
        $this->get(route('vendor-prs.index'))->assertOk();
    }

    public function testVendorPrCreate(): void
    {
        $this->get(route('vendor-prs.create'))->assertOk();
    }

    public function testVendorPrStore(): void
    {
        $payload = [
            'customer_po_id' => $this->customerPo->id,
            'pr_date'        => now()->toDateString(),
            'items'          => [[
                'item_id'   => $this->item->id,
                'quantity'  => 5,
                'specs'     => 'Vendor PR test',
            ]],
        ];
        $this->post(route('vendor-prs.store'), $payload)->assertRedirect(route('vendor-prs.index'));
        $this->assertDatabaseHas('vendor_prs', ['customer_po_id' => $this->customerPo->id]);
    }

    public function testVendorPrShow(): void
    {
        $this->get(route('vendor-prs.show', $this->vendorPr))->assertOk();
    }

    public function testVendorPrEdit(): void
    {
        $this->get(route('vendor-prs.edit', $this->vendorPr))->assertOk();
    }

    public function testVendorPrUpdate(): void
    {
        $payload = [
            'pr_date' => now()->addDay()->toDateString(),
            'items'   => [[
                'item_id'  => $this->item->id,
                'quantity' => 8,
                'specs'    => 'Updated vendor PR',
            ]],
        ];
        $this->put(route('vendor-prs.update', $this->vendorPr), $payload)->assertRedirect(route('vendor-prs.index'));
        $this->vendorPr->refresh();
        $this->assertEquals(8, $this->vendorPr->items->sum('quantity'));
    }

    public function testVendorPrDestroy(): void
    {
        $id = $this->vendorPr->id;
        $this->delete(route('vendor-prs.destroy', $this->vendorPr))->assertRedirect(route('vendor-prs.index'));
        $this->assertSoftDeleted('vendor_prs', ['id' => $id]);
    }

    // ============ VENDOR QUOTATION ============
    public function testVendorQuotationIndex(): void
    {
        $this->get(route('vendor-quotations.index'))->assertOk();
    }

    public function testVendorQuotationCreate(): void
    {
        $this->get(route('vendor-quotations.create'))->assertOk();
    }

    public function testVendorQuotationStore(): void
    {
        $payload = [
            'vendor_id'        => $this->vendor->id,
            'vendor_pr_id'     => $this->vendorPr->id,
            'quotation_date'   => now()->toDateString(),
            'items'            => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 47000,
            ]],
        ];
        $this->post(route('vendor-quotations.store'), $payload)->assertRedirect(route('vendor-quotations.index'));
        $this->assertDatabaseHas('vendor_quotations', ['vendor_id' => $this->vendor->id]);
    }

    public function testVendorQuotationShow(): void
    {
        $this->get(route('vendor-quotations.show', $this->vendorQuotation))->assertOk();
    }

    public function testVendorQuotationEdit(): void
    {
        $this->get(route('vendor-quotations.edit', $this->vendorQuotation))->assertOk();
    }

    public function testVendorQuotationUpdate(): void
    {
        $payload = [
            'vendor_id'      => $this->vendor->id,
            'vendor_pr_id'   => $this->vendorPr->id,
            'quotation_date' => now()->toDateString(),
            'items'          => [[
                'item_id'    => $this->item->id,
                'quantity'   => 6,
                'unit_price' => 48000,
            ]],
        ];
        $this->put(route('vendor-quotations.update', $this->vendorQuotation), $payload)->assertRedirect(route('vendor-quotations.index'));
        $this->assertEquals(2, $this->vendorQuotation->fresh()->current_revision);
    }

    public function testVendorQuotationDestroy(): void
    {
        $id = $this->vendorQuotation->id;
        $this->delete(route('vendor-quotations.destroy', $this->vendorQuotation))->assertRedirect(route('vendor-quotations.index'));
        $this->assertSoftDeleted('vendor_quotations', ['id' => $id]);
    }

    // ============ VENDOR PO ============
    public function testVendorPoIndex(): void
    {
        $this->get(route('vendor-pos.index'))->assertOk();
    }

    public function testVendorPoCreate(): void
    {
        $this->get(route('vendor-pos.create'))->assertOk();
    }

    public function testVendorPoStore(): void
    {
        $payload = [
            'company_id'           => $this->company->id,
            'vendor_id'            => $this->vendor->id,
            'vendor_quotation_id'  => $this->vendorQuotation->id,
            'customer_po_id'       => $this->customerPo->id,
            'po_date'              => now()->toDateString(),
            'top_days'             => 30,
            'items'                => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 47000,
            ]],
        ];
        $this->post(route('vendor-pos.store'), $payload)->assertRedirect(route('vendor-pos.index'));
        $this->assertDatabaseHas('vendor_pos', ['vendor_id' => $this->vendor->id]);
    }

    public function testVendorPoShow(): void
    {
        $this->get(route('vendor-pos.show', $this->vendorPo))->assertOk();
    }

    public function testVendorPoEdit(): void
    {
        $this->get(route('vendor-pos.edit', $this->vendorPo))->assertOk();
    }

    public function testVendorPoUpdate(): void
    {
        $payload = [
            'po_date'      => now()->addDay()->toDateString(),
            'top_days'     => 45,
            'items'        => [[
                'item_id'    => $this->item->id,
                'quantity'   => 7,
                'unit_price' => 48000,
            ]],
        ];
        $this->put(route('vendor-pos.update', $this->vendorPo), $payload)->assertRedirect(route('vendor-pos.index'));
        $this->assertEquals(336000, $this->vendorPo->fresh()->total_amount);
    }

    public function testVendorPoDestroy(): void
    {
        $id = $this->vendorPo->id;
        $this->delete(route('vendor-pos.destroy', $this->vendorPo))->assertRedirect(route('vendor-pos.index'));
        $this->assertSoftDeleted('vendor_pos', ['id' => $id]);
    }

    // ============ VENDOR INVOICE ============
    public function testVendorInvoiceIndex(): void
    {
        $this->get(route('vendor-invoices.index'))->assertOk();
    }

    public function testVendorInvoiceCreate(): void
    {
        $this->get(route('vendor-invoices.create'))->assertOk();
    }

    public function testVendorInvoiceStore(): void
    {
        $payload = [
            'vendor_id'       => $this->vendor->id,
            'vendor_po_id'    => $this->vendorPo->id,
            'invoice_number'  => 'VI-NEW-001',
            'invoice_date'    => now()->toDateString(),
            'received_date'   => now()->toDateString(),
            'amount'          => 480000,
        ];
        $this->post(route('vendor-invoices.store'), $payload)->assertRedirect(route('vendor-invoices.index'));
        $this->assertDatabaseHas('vendor_invoices', ['invoice_number' => 'VI-NEW-001']);
    }

    public function testVendorInvoiceShow(): void
    {
        $this->get(route('vendor-invoices.show', $this->vendorInvoice))->assertOk();
    }

    public function testVendorInvoiceEdit(): void
    {
        $this->get(route('vendor-invoices.edit', $this->vendorInvoice))->assertOk();
    }

    public function testVendorInvoiceUpdate(): void
    {
        $payload = [
            'invoice_date'  => now()->addDay()->toDateString(),
            'received_date' => now()->addDay()->toDateString(),
            'amount'        => 490000,
        ];
        $this->put(route('vendor-invoices.update', $this->vendorInvoice), $payload)->assertRedirect(route('vendor-invoices.index'));
        $this->assertEquals(490000, $this->vendorInvoice->fresh()->amount);
    }

    public function testVendorInvoiceDestroy(): void
    {
        $id = $this->vendorInvoice->id;
        $this->delete(route('vendor-invoices.destroy', $this->vendorInvoice))->assertRedirect(route('vendor-invoices.index'));
        $this->assertSoftDeleted('vendor_invoices', ['id' => $id]);
    }

    // ============ TUKAR FAKTUR ============
    public function testTukarFakturIndex(): void
    {
        $this->get(route('tukar-fakturs.index'))->assertOk();
    }

    public function testTukarFakturCreate(): void
    {
        $this->get(route('tukar-fakturs.create'))->assertOk();
    }

    public function testTukarFakturStore(): void
    {
        $payload = [
            'company_id'         => $this->company->id,
            'vendor_id'          => $this->vendor->id,
            'vendor_invoice_id'  => $this->vendorInvoice->id,
            'tf_date'            => now()->toDateString(),
            'top_days'           => 30,
            'due_date'           => now()->addDays(30)->toDateString(),
            'total_amount'       => 480000,
        ];
        $this->post(route('tukar-fakturs.store'), $payload)->assertRedirect(route('tukar-fakturs.index'));
        $this->assertDatabaseHas('tukar_fakturs', ['company_id' => $this->company->id]);
    }

    public function testTukarFakturShow(): void
    {
        $this->get(route('tukar-fakturs.show', $this->tukarFaktur))->assertOk();
    }

    public function testTukarFakturEdit(): void
    {
        $this->get(route('tukar-fakturs.edit', $this->tukarFaktur))->assertOk();
    }

    public function testTukarFakturUpdate(): void
    {
        $payload = [
            'company_id'        => $this->company->id,
            'vendor_id'         => $this->vendor->id,
            'tf_date'           => now()->addDay()->toDateString(),
            'top_days'          => 45,
            'due_date'          => now()->addDays(45)->toDateString(),
            'total_amount'      => 490000,
        ];
        $this->put(route('tukar-fakturs.update', $this->tukarFaktur), $payload)->assertRedirect(route('tukar-fakturs.index'));
        $this->assertEquals(490000, $this->tukarFaktur->fresh()->total_amount);
    }

    public function testTukarFakturDestroy(): void
    {
        $id = $this->tukarFaktur->id;
        $this->delete(route('tukar-fakturs.destroy', $this->tukarFaktur))->assertRedirect(route('tukar-fakturs.index'));
        $this->assertSoftDeleted('tukar_fakturs', ['id' => $id]);
    }

    // ============ GOODS RECEIPT ============
    public function testGoodsReceiptIndex(): void
    {
        $this->get(route('goods-receipts.index'))->assertOk();
    }

    public function testGoodsReceiptCreate(): void
    {
        $this->get(route('goods-receipts.create'))->assertOk();
    }

    public function testGoodsReceiptStore(): void
    {
        $vpi = $this->vendorPo->items->first();
        $payload = [
            'vendor_po_id'                => $this->vendorPo->id,
            'receipt_date'                => now()->toDateString(),
            'vendor_delivery_note_number' => 'DN-NEW-001',
            'items'                       => [[
                'item_id'            => $this->item->id,
                'quantity_received'  => 5,
                'condition'          => 'good',
            ]],
        ];
        $this->post(route('goods-receipts.store'), $payload)->assertRedirect(route('goods-receipts.index'));
        $this->assertDatabaseHas('goods_receipts', ['vendor_po_id' => $this->vendorPo->id]);
    }

    public function testGoodsReceiptShow(): void
    {
        $this->get(route('goods-receipts.show', $this->goodsReceipt))->assertOk();
    }

    public function testGoodsReceiptEdit(): void
    {
        $this->get(route('goods-receipts.edit', $this->goodsReceipt))->assertOk();
    }

    public function testGoodsReceiptUpdate(): void
    {
        $payload = [
            'receipt_date'                => now()->addDay()->toDateString(),
            'vendor_delivery_note_number' => 'DN-UPDATED',
            'items'                       => [[
                'item_id'            => $this->item->id,
                'quantity_received'  => 8,
                'condition'          => 'good',
            ]],
        ];
        $this->put(route('goods-receipts.update', $this->goodsReceipt), $payload)->assertRedirect(route('goods-receipts.index'));
        $this->goodsReceipt->refresh();
        $this->assertEquals('DN-UPDATED', $this->goodsReceipt->vendor_delivery_note_number);
    }

    public function testGoodsReceiptDestroy(): void
    {
        $id = $this->goodsReceipt->id;
        $this->delete(route('goods-receipts.destroy', $this->goodsReceipt))->assertRedirect(route('goods-receipts.index'));
        $this->assertSoftDeleted('goods_receipts', ['id' => $id]);
    }

    // ============ DELIVERY ORDER ============
    public function testDeliveryOrderIndex(): void
    {
        $this->get(route('delivery-orders.index'))->assertOk();
    }

    public function testDeliveryOrderCreate(): void
    {
        $this->get(route('delivery-orders.create'))->assertOk();
    }

    public function testDeliveryOrderStore(): void
    {
        $payload = [
            'company_id'                => $this->company->id,
            'customer_id'               => $this->customer->id,
            'vessel_id'                 => $this->vessel->id,
            'customer_po_id'            => $this->customerPo->id,
            'delivery_destination_type' => 'vessel',
            'do_date'                   => now()->toDateString(),
            'items'                     => [[
                'item_id'  => $this->item->id,
                'quantity' => 5,
            ]],
        ];
        $this->post(route('delivery-orders.store'), $payload)->assertRedirect(route('delivery-orders.index'));
        $this->assertDatabaseHas('delivery_orders', ['customer_id' => $this->customer->id]);
    }

    public function testDeliveryOrderShow(): void
    {
        $this->get(route('delivery-orders.show', $this->deliveryOrder))->assertOk();
    }

    public function testDeliveryOrderEdit(): void
    {
        $this->get(route('delivery-orders.edit', $this->deliveryOrder))->assertOk();
    }

    public function testDeliveryOrderUpdate(): void
    {
        $payload = [
            'do_date'                   => now()->addDay()->toDateString(),
            'delivery_destination_type' => 'warehouse',
            'items'                     => [[
                'item_id'  => $this->item->id,
                'quantity' => 7,
            ]],
        ];
        $this->put(route('delivery-orders.update', $this->deliveryOrder), $payload)->assertRedirect(route('delivery-orders.index'));
        $this->assertEquals('warehouse', $this->deliveryOrder->fresh()->delivery_destination_type);
    }

    public function testDeliveryOrderDestroy(): void
    {
        $id = $this->deliveryOrder->id;
        $this->delete(route('delivery-orders.destroy', $this->deliveryOrder))->assertRedirect(route('delivery-orders.index'));
        $this->assertSoftDeleted('delivery_orders', ['id' => $id]);
    }

    // ============ DELIVERY ============
    public function testDeliveryIndex(): void
    {
        $this->get(route('deliveries.index'))->assertOk();
    }

    public function testDeliveryCreate(): void
    {
        $this->get(route('deliveries.create'))->assertOk();
    }

    public function testDeliveryStore(): void
    {
        $payload = [
            'delivery_order_id' => $this->deliveryOrder->id,
            'status'            => 'in_transit',
        ];
        $this->post(route('deliveries.store'), $payload)->assertRedirect(route('deliveries.index'));
        $this->assertDatabaseHas('deliveries', ['delivery_order_id' => $this->deliveryOrder->id]);
    }

    public function testDeliveryShow(): void
    {
        $this->get(route('deliveries.show', $this->delivery))->assertOk();
    }

    public function testDeliveryEdit(): void
    {
        $this->get(route('deliveries.edit', $this->delivery))->assertOk();
    }

    public function testDeliveryUpdate(): void
    {
        $payload = [
            'delivery_order_id' => $this->deliveryOrder->id,
            'status'            => 'delivered',
        ];
        $this->put(route('deliveries.update', $this->delivery), $payload)->assertRedirect(route('deliveries.index'));
        $this->assertEquals('delivered', $this->delivery->fresh()->status);
    }

    public function testDeliveryDestroy(): void
    {
        $id = $this->delivery->id;
        $this->delete(route('deliveries.destroy', $this->delivery))->assertRedirect(route('deliveries.index'));
        $this->assertDatabaseMissing('deliveries', ['id' => $id]);
    }

    // ============ CUSTOMER INVOICE ============
    public function testCustomerInvoiceIndex(): void
    {
        $this->get(route('customer-invoices.index'))->assertOk();
    }

    public function testCustomerInvoiceCreate(): void
    {
        $this->get(route('customer-invoices.create'))->assertOk();
    }

    public function testCustomerInvoiceStore(): void
    {
        $payload = [
            'company_id'        => $this->company->id,
            'customer_id'       => $this->customer->id,
            'delivery_order_id' => $this->deliveryOrder->id,
            'invoice_date'      => now()->toDateString(),
            'due_date'          => now()->addDays(30)->toDateString(),
            'tax_rate'          => 11,
            'items'             => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 55000,
            ]],
        ];
        $this->post(route('customer-invoices.store'), $payload)->assertRedirect(route('customer-invoices.index'));
        $this->assertDatabaseHas('customer_invoices', ['customer_id' => $this->customer->id]);
    }

    public function testCustomerInvoiceShow(): void
    {
        $this->get(route('customer-invoices.show', $this->customerInvoice))->assertOk();
    }

    public function testCustomerInvoiceEdit(): void
    {
        $this->get(route('customer-invoices.edit', $this->customerInvoice))->assertOk();
    }

    public function testCustomerInvoiceUpdate(): void
    {
        $payload = [
            'invoice_date' => now()->addDay()->toDateString(),
            'due_date'     => now()->addDays(40)->toDateString(),
            'tax_rate'     => 11,
            'items'        => [[
                'item_id'    => $this->item->id,
                'quantity'   => 6,
                'unit_price' => 56000,
            ]],
        ];
        $this->put(route('customer-invoices.update', $this->customerInvoice), $payload)->assertRedirect(route('customer-invoices.index'));
        $this->assertEquals(372960, $this->customerInvoice->fresh()->total_amount); // 6*56000*1.11
    }

    public function testCustomerInvoiceDestroy(): void
    {
        $id = $this->customerInvoice->id;
        $this->delete(route('customer-invoices.destroy', $this->customerInvoice))->assertRedirect(route('customer-invoices.index'));
        $this->assertSoftDeleted('customer_invoices', ['id' => $id]);
    }
}