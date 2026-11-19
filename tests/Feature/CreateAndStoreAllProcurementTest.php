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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreateAndStoreAllProcurementTest extends TestCase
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

        $this->user = User::where('email', 'doski@sillo.group')->first();
        if (!$this->user) {
            $this->user = User::factory()->create(['email' => 'doski@sillo.group']);
            $this->user->assignRole('super-admin');
        }
        $this->actingAs($this->user);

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

        // Request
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

        // Quotation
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

        // Customer PO
        $this->customerPo = CustomerPo::create([
            'po_number'         => 'CPO-TEST-001',
            'customer_id'       => $this->customer->id,
            'vessel_id'         => $this->vessel->id,
            'quotation_id'      => $this->quotation->id,
            'po_date'           => now()->toDateString(),
            'delivery_due_date' => now()->addDays(30)->toDateString(),
            'total_amount'      => 500000,
            'status'            => 'active',
        ]);
        CustomerPoItem::create([
            'customer_po_id' => $this->customerPo->id,
            'item_id'        => $this->item->id,
            'quantity'       => 10,
            'unit_price'     => 50000,
            'total_price'    => 500000,
        ]);

        // Vendor PR
        $this->vendorPr = VendorPr::create([
            'pr_number'     => 'VPR-TEST-001',
            'customer_po_id' => $this->customerPo->id,
            'requested_by'  => $this->user->id,
            'pr_date'       => now()->toDateString(),
            'status'        => 'draft',
        ]);
        VendorPrItem::create([
            'vendor_pr_id' => $this->vendorPr->id,
            'item_id'      => $this->item->id,
            'quantity'     => 10,
            'specs'        => 'Test spec',
        ]);

        // Vendor Quotation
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

        // Vendor PO
        $this->vendorPo = VendorPo::create([
            'po_number'             => 'VPO-TEST-001',
            'company_id'            => $this->company->id,
            'vendor_id'             => $this->vendor->id,
            'vendor_quotation_id'   => $this->vendorQuotation->id,
            'customer_po_id'        => $this->customerPo->id,
            'po_date'               => now()->toDateString(),
            'top_days'              => 30,
            'status'                => 'issued',
        ]);
        VendorPoItem::create([
            'vendor_po_id' => $this->vendorPo->id,
            'item_id'        => $this->item->id,
            'quantity'       => 10,
            'unit_price'     => 45000,
            'total_price'    => 450000,
        ]);

        // Vendor Invoice
        $this->vendorInvoice = VendorInvoice::create([
            'vendor_id'   => $this->vendor->id,
            'vendor_po_id' => $this->vendorPo->id,
            'invoice_number' => 'VI-TEST-001',
            'invoice_date'   => now()->toDateString(),
            'received_date'  => now()->toDateString(),
            'amount'         => 450000,
            'status'         => 'received',
        ]);

        // Tukar Faktur
        $this->tukarFaktur = TukarFaktur::create([
            'tf_number'   => 'TF-TEST-001',
            'company_id'  => $this->company->id,
            'vendor_id'   => $this->vendor->id,
            'vendor_invoice_id' => $this->vendorInvoice->id,
            'tf_date'     => now()->toDateString(),
            'top_days'    => 30,
            'due_date'    => now()->addDays(30)->toDateString(),
            'total_amount'=> 450000,
            'po_sillo'    => 'PO-SIL-001',
            'do_sillo'    => 'DO-SIL-001',
            'notes'       => 'Test',
            'status'      => 'draft',
        ]);

        // Goods Receipt
        $this->goodsReceipt = GoodsReceipt::create([
            'receipt_number'               => 'GR-TEST-001',
            'vendor_po_id'                 => $this->vendorPo->id,
            'received_by'                  => $this->user->id,
            'receipt_date'                 => now()->toDateString(),
            'vendor_delivery_note_number'  => 'DN-TEST-001',
        ]);
        GoodsReceiptItem::create([
            'goods_receipt_id' => $this->goodsReceipt->id,
            'vendor_po_item_id' => $this->vendorPo->items()->first()->id,
            'item_id'           => $this->item->id,
            'quantity_received' => 10,
            'condition' => 'good',
        ]);

        // Delivery Order
        $this->deliveryOrder = DeliveryOrder::create([
            'do_number'              => 'DO-TEST-001',
            'company_id'             => $this->company->id,
            'customer_id'            => $this->customer->id,
            'vessel_id'              => $this->vessel->id,
            'customer_po_id'         => $this->customerPo->id,
            'delivery_destination_type' => 'warehouse',
            'do_date'                => now()->toDateString(),
            'driver_name'            => 'Driver A',
            'driver_phone'           => '08123456789',
            'prepared_by_name'       => 'Prepared A',
            'status'                 => 'draft',
        ]);
        DeliveryOrderItem::create([
            'delivery_order_id' => $this->deliveryOrder->id,
            'item_id'           => $this->item->id,
            'quantity'          => 10,
        ]);

        // Delivery
        $this->delivery = Delivery::create([
            'delivery_order_id' => $this->deliveryOrder->id,
            'departed_at'       => now(),
            'arrived_at'        => now()->addHours(2),
            'status'            => 'delivered',
            'handover_notes'    => 'OK',
        ]);

        // Customer Invoice
        $this->customerInvoice = CustomerInvoice::create([
            'invoice_number' => 'CI-TEST-001',
            'company_id'     => $this->company->id,
            'customer_id'    => $this->customer->id,
            'delivery_order_id' => $this->deliveryOrder->id,
            'invoice_date'   => now()->toDateString(),
            'due_date'       => now()->addDays(30)->toDateString(),
            'tax_rate'       => 11,
            'status'         => 'draft',
        ]);
        CustomerInvoiceItem::create([
            'customer_invoice_id' => $this->customerInvoice->id,
            'item_id'             => $this->item->id,
            'quantity'            => 10,
            'unit_price'          => 50000,
            'total_price'         => 500000,
        ]);
    }

    #[Test]
    public function requests_create_page_loads()
    {
        $this->get(route('requests.create'))->assertStatus(200);
    }

    #[Test]
    public function requests_can_be_created_with_all_fields()
    {
        $countBefore = Request::count();
        $payload = [
            'request_date'     => now()->toDateString(),
            'customer_id'      => $this->customer->id,
            'vessel_id'        => $this->vessel->id,
            'pic_id'           => $this->user->id,
            'notes'            => 'Test request notes',
            'items' => [[
                'item_id'   => $this->item->id,
                'quantity'  => 5,
                'unit_price' => 50000,
                'notes'     => 'Item note',
            ]],
        ];
        $this->post(route('requests.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, Request::count());
    }

    #[Test]
    public function quotations_create_page_loads()
    {
        $this->get(route('quotations.create'))->assertStatus(200);
    }

    #[Test]
    public function quotations_can_be_created_with_all_fields()
    {
        $countBefore = Quotation::count();
        $payload = [
            'quotation_date'   => now()->toDateString(),
            'company_id'       => $this->company->id,
            'request_id'       => $this->request->id,
            'pic_id'           => $this->user->id,
            'notes'            => 'Test quotation notes',
            'items' => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 55000,
            ]],
        ];
        $this->post(route('quotations.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, Quotation::count());
    }

    #[Test]
    public function customer_pos_create_page_loads()
    {
        $this->get(route('customer-pos.create'))->assertStatus(200);
    }

    #[Test]
    public function customer_pos_can_be_created_with_all_fields()
    {
        $countBefore = CustomerPo::count();
        $payload = [
            'po_number'          => 'CPO-NEW-001',
            'po_date'            => now()->toDateString(),
            'customer_id'        => $this->customer->id,
            'vessel_id'          => $this->vessel->id,
            'quotation_id'       => $this->quotation->id,
            'delivery_due_date'  => now()->addDays(30)->toDateString(),
            'notes'              => 'Test PO notes',
            'items' => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 55000,
            ]],
        ];
        $this->post(route('customer-pos.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, CustomerPo::count());
    }

    #[Test]
    public function vendor_prs_create_page_loads()
    {
        $this->get(route('vendor-prs.create'))->assertStatus(200);
    }

    #[Test]
    public function vendor_prs_can_be_created_with_all_fields()
    {
        $countBefore = VendorPr::count();
        $payload = [
            'customer_po_id' => $this->customerPo->id,
            'pr_date'        => now()->toDateString(),
            'notes'          => 'Test Vendor PR notes',
            'items' => [[
                'item_id' => $this->item->id,
                'quantity'=> 5,
                'specs'   => 'Spec',
            ]],
        ];
        $this->post(route('vendor-prs.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, VendorPr::count());
    }

    #[Test]
    public function vendor_quotations_create_page_loads()
    {
        $this->get(route('vendor-quotations.create'))->assertStatus(200);
    }

    #[Test]
    public function vendor_quotations_can_be_created_with_all_fields()
    {
        $countBefore = VendorQuotation::count();
        $payload = [
            'vendor_id'        => $this->vendor->id,
            'vendor_pr_id'     => $this->vendorPr->id,
            'quotation_number' => 'VQ-NEW-001',
            'quotation_date'   => now()->toDateString(),
            'notes'            => 'Test VQ notes',
            'items' => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 48000,
            ]],
        ];
        $this->post(route('vendor-quotations.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, VendorQuotation::count());
    }

    #[Test]
    public function vendor_pos_create_page_loads()
    {
        $this->get(route('vendor-pos.create'))->assertStatus(200);
    }

    #[Test]
    public function vendor_pos_can_be_created_with_all_fields()
    {
        $countBefore = VendorPo::count();
        $payload = [
            'company_id'            => $this->company->id,
            'vendor_id'             => $this->vendor->id,
            'vendor_quotation_id'   => $this->vendorQuotation->id,
            'customer_po_id'        => $this->customerPo->id,
            'po_date'               => now()->toDateString(),
            'top_days'              => 30,
            'notes'                 => 'Test VPO notes',
            'items' => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 48000,
            ]],
        ];
        $this->post(route('vendor-pos.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, VendorPo::count());
    }

    #[Test]
    public function goods_receipts_create_page_loads()
    {
        $this->get(route('goods-receipts.create'))->assertStatus(200);
    }

    #[Test]
    public function goods_receipts_can_be_created_with_all_fields()
    {
        $countBefore = GoodsReceipt::count();
        $payload = [
            'vendor_po_id'                 => $this->vendorPo->id,
            'receipt_date'                 => now()->toDateString(),
            'vendor_delivery_note_number'  => 'DN-NEW-001',
            'notes'                        => 'Test GR notes',
            'items' => [[
                'item_id'            => $this->item->id,
                'quantity_received'  => 5,
                'condition'          => 'good',
                'notes'              => 'Item note',
            ]],
        ];
        $this->post(route('goods-receipts.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, GoodsReceipt::count());
    }

    #[Test]
    public function tukar_fakturs_create_page_loads()
    {
        $this->get(route('tukar-fakturs.create'))->assertStatus(200);
    }

    #[Test]
    public function tukar_fakturs_can_be_created_with_all_fields()
    {
        $countBefore = TukarFaktur::count();
        $payload = [
            'company_id'          => $this->company->id,
            'vendor_id'           => $this->vendor->id,
            'vendor_invoice_id'   => $this->vendorInvoice->id,
            'tf_date'             => now()->toDateString(),
            'top_days'            => 30,
            'due_date'            => now()->addDays(30)->toDateString(),
            'total_amount'        => 450000,
            'po_sillo'            => 'PO-SIL-NEW',
            'do_sillo'            => 'DO-SIL-NEW',
            'notes'               => 'Test TF notes',
        ];
        $this->post(route('tukar-fakturs.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, TukarFaktur::count());
    }

    #[Test]
    public function vendor_invoices_create_page_loads()
    {
        $this->get(route('vendor-invoices.create'))->assertStatus(200);
    }

    #[Test]
    public function vendor_invoices_can_be_created_with_all_fields()
    {
        $countBefore = VendorInvoice::count();
        $payload = [
            'vendor_id'      => $this->vendor->id,
            'vendor_po_id'   => $this->vendorPo->id,
            'invoice_number' => 'VI-NEW-001',
            'invoice_date'   => now()->toDateString(),
            'received_date'  => now()->toDateString(),
            'amount'         => 480000,
            'status'         => 'received',
            'notes'          => 'Test VI notes',
        ];
        $this->post(route('vendor-invoices.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, VendorInvoice::count());
    }

    #[Test]
    public function delivery_orders_create_page_loads()
    {
        $this->get(route('delivery-orders.create'))->assertStatus(200);
    }

    #[Test]
    public function delivery_orders_can_be_created_with_all_fields()
    {
        $countBefore = DeliveryOrder::count();
        $payload = [
            'company_id'                  => $this->company->id,
            'customer_id'                 => $this->customer->id,
            'vessel_id'                   => $this->vessel->id,
            'customer_po_id'              => $this->customerPo->id,
            'delivery_destination_type'   => 'warehouse',
            'do_date'                     => now()->toDateString(),
            'driver_name'                 => 'Driver B',
            'driver_phone'                => '08129998888',
            'prepared_by_name'            => 'Prepared B',
            'notes'                       => 'Test DO notes',
            'items' => [[
                'item_id'   => $this->item->id,
                'quantity'  => 5,
                'notes'     => 'Item note',
            ]],
        ];
        $this->post(route('delivery-orders.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, DeliveryOrder::count());
    }

    #[Test]
    public function deliveries_create_page_loads()
    {
        $this->get(route('deliveries.create'))->assertStatus(200);
    }

    #[Test]
    public function deliveries_can_be_created_with_all_fields()
    {
        $countBefore = Delivery::count();
        $payload = [
            'delivery_order_id' => $this->deliveryOrder->id,
            'departed_at'       => now()->toDateTimeString(),
            'arrived_at'        => now()->addHours(2)->toDateTimeString(),
            'status'            => 'delivered',
            'handover_notes'    => 'Delivered OK',
        ];
        $this->post(route('deliveries.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, Delivery::count());
    }

    #[Test]
    public function customer_invoices_create_page_loads()
    {
        $this->get(route('customer-invoices.create'))->assertStatus(200);
    }

    #[Test]
    public function customer_invoices_can_be_created_with_all_fields()
    {
        $countBefore = CustomerInvoice::count();
        $payload = [
            'company_id'        => $this->company->id,
            'customer_id'       => $this->customer->id,
            'delivery_order_id' => $this->deliveryOrder->id,
            'invoice_date'      => now()->toDateString(),
            'due_date'          => now()->addDays(30)->toDateString(),
            'tax_rate'          => 11,
            'notes'             => 'Test CI notes',
            'items' => [[
                'item_id'    => $this->item->id,
                'quantity'   => 5,
                'unit_price' => 55000,
            ]],
        ];
        $this->post(route('customer-invoices.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
        $this->assertEquals($countBefore + 1, CustomerInvoice::count());
    }
}