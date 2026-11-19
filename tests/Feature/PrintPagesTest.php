<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPo;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\Item;
use App\Models\Quotation;
use App\Models\Request as RequestModel;
use App\Models\TukarFaktur;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\VendorPo;
use App\Models\VendorPr;
use App\Models\VendorQuotation;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PrintPagesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $user;
    protected Company $company;
    protected Customer $customer;
    protected Vendor $vendor;
    protected Vessel $vessel;
    protected Item $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::first() ?? User::factory()->create();
        $this->actingAs($this->user);

        $this->company = Company::firstOrCreate(
            ['code' => 'SIM'],
            ['name' => 'PT. SILLO MARITIME PERDANA TBK', 'is_active' => true]
        );

        $this->customer = Customer::firstOrCreate(
            ['code' => 'CUST01'],
            ['name' => 'PT Pelayaran Nasional', 'is_active' => true]
        );

        $this->vendor = Vendor::firstOrCreate(
            ['code' => 'VEND01'],
            ['name' => 'PT Vendor Utama', 'is_active' => true]
        );

        $this->vessel = Vessel::firstOrCreate(
            ['code' => 'VES01', 'customer_id' => $this->customer->id],
            ['name' => 'KM Sillo 01', 'is_active' => true]
        );

        $unit = Unit::firstOrCreate(['code' => 'PCS'], ['name' => 'Pieces']);
        $this->item = Item::firstOrCreate(
            ['code' => 'ITEM01'],
            ['name' => 'Sparepart Mesin', 'unit_id' => $unit->id, 'reference_price' => 50000, 'is_active' => true]
        );
    }

    public function testPrintRequest(): void
    {
        $req = RequestModel::create([
            'request_number' => 'REQ/TEST/001',
            'customer_id'    => $this->customer->id,
            'vessel_id'      => $this->vessel->id,
            'pic_id'         => $this->user->id,
            'request_date'   => now()->toDateString(),
            'status'         => 'submitted',
        ]);
        $req->items()->create(['item_id' => $this->item->id, 'quantity' => 5]);

        $this->get(route('print.request', $req))->assertOk();
    }

    public function testPrintQuotation(): void
    {
        $req = RequestModel::create([
            'request_number' => 'REQ/TEST/002',
            'customer_id'    => $this->customer->id,
            'vessel_id'      => $this->vessel->id,
            'pic_id'         => $this->user->id,
            'request_date'   => now()->toDateString(),
            'status'         => 'submitted',
        ]);
        $quotation = Quotation::create([
            'quotation_number' => 'QUO/TEST/001',
            'request_id'       => $req->id,
            'company_id'       => $this->company->id,
            'pic_id'           => $this->user->id,
            'quotation_date'   => now()->toDateString(),
            'current_revision' => 1,
            'status'           => 'approved',
        ]);
        $rev = $quotation->revisions()->create([
            'revision_number' => 1,
            'company_id'      => $this->company->id,
            'pic_id'          => $this->user->id,
            'revision_date'   => now()->toDateString(),
            'status'          => 'approved',
        ]);
        $rev->items()->create([
            'item_id'     => $this->item->id,
            'quantity'    => 2,
            'unit_price'  => 100000,
            'total_price' => 200000,
        ]);

        $this->get(route('print.quotation', $quotation))->assertOk();
    }

    public function testPrintCustomerPo(): void
    {
        $po = CustomerPo::create([
            'po_number'    => 'PO/TEST/001',
            'customer_id'  => $this->customer->id,
            'vessel_id'    => $this->vessel->id,
            'po_date'      => now()->toDateString(),
            'status'       => 'active',
            'total_amount' => 500000,
        ]);
        $po->items()->create([
            'item_id'     => $this->item->id,
            'quantity'    => 5,
            'unit_price'  => 100000,
            'total_price' => 500000,
        ]);

        $this->get(route('print.customer-po', $po))->assertOk();
    }

    public function testPrintVendorPr(): void
    {
        $pr = VendorPr::create([
            'pr_number'    => 'PR/TEST/001',
            'requested_by' => $this->user->id,
            'pr_date'      => now()->toDateString(),
            'status'       => 'approved',
        ]);
        $pr->items()->create(['item_id' => $this->item->id, 'quantity' => 10, 'specs' => 'Spec A']);

        $this->get(route('print.vendor-pr', $pr))->assertOk();
    }

    public function testPrintVendorQuotation(): void
    {
        $pr = VendorPr::create([
            'pr_number'    => 'PR/TEST/002',
            'requested_by' => $this->user->id,
            'pr_date'      => now()->toDateString(),
            'status'       => 'approved',
        ]);
        $vq = VendorQuotation::create([
            'quotation_number' => 'VQ/TEST/001',
            'vendor_id'        => $this->vendor->id,
            'vendor_pr_id'     => $pr->id,
            'quotation_date'   => now()->toDateString(),
            'current_revision' => 1,
            'status'           => 'accepted',
        ]);
        $rev = $vq->revisions()->create([
            'revision_number' => 1,
            'revision_date'   => now()->toDateString(),
            'total_amount'    => 400000,
        ]);
        $rev->items()->create([
            'item_id'     => $this->item->id,
            'quantity'    => 4,
            'unit_price'  => 100000,
            'total_price' => 400000,
        ]);

        $this->get(route('print.vendor-quotation', $vq))->assertOk();
    }

    public function testPrintVendorPo(): void
    {
        $po = VendorPo::create([
            'po_number'    => 'VPO/TEST/001',
            'company_id'   => $this->company->id,
            'vendor_id'    => $this->vendor->id,
            'po_date'      => now()->toDateString(),
            'top_days'     => 30,
            'total_amount' => 300000,
            'status'       => 'issued',
        ]);
        $po->items()->create([
            'item_id'     => $this->item->id,
            'quantity'    => 3,
            'unit_price'  => 100000,
            'total_price' => 300000,
        ]);

        $this->get(route('print.vendor-po', $po))->assertOk();
    }

    public function testPrintGoodsReceipt(): void
    {
        $po = VendorPo::create([
            'po_number'    => 'VPO/TEST/002',
            'company_id'   => $this->company->id,
            'vendor_id'    => $this->vendor->id,
            'po_date'      => now()->toDateString(),
            'status'       => 'issued',
        ]);
        $poItem = $po->items()->create([
            'item_id'     => $this->item->id,
            'quantity'    => 3,
            'unit_price'  => 100000,
            'total_price' => 300000,
        ]);
        $gr = GoodsReceipt::create([
            'receipt_number' => 'GR/TEST/001',
            'vendor_po_id'   => $po->id,
            'received_by'    => $this->user->id,
            'receipt_date'   => now()->toDateString(),
        ]);
        $gr->items()->create([
            'vendor_po_item_id' => $poItem->id,
            'item_id'           => $this->item->id,
            'quantity_received' => 3,
            'condition'         => 'good',
        ]);

        $this->get(route('print.goods-receipt', $gr))->assertOk();
    }

    public function testPrintVendorInvoice(): void
    {
        $po = VendorPo::create([
            'po_number'    => 'VPO/TEST/003',
            'company_id'   => $this->company->id,
            'vendor_id'    => $this->vendor->id,
            'po_date'      => now()->toDateString(),
            'status'       => 'issued',
        ]);
        $vi = VendorInvoice::create([
            'invoice_number' => 'INV/VEND/001',
            'vendor_id'      => $this->vendor->id,
            'vendor_po_id'   => $po->id,
            'invoice_date'   => now()->toDateString(),
            'received_date'  => now()->toDateString(),
            'amount'         => 300000,
            'status'         => 'verified',
        ]);

        $this->get(route('print.vendor-invoice', $vi))->assertOk();
    }

    public function testPrintTukarFaktur(): void
    {
        $tf = TukarFaktur::create([
            'tf_number'    => 'TF/TEST/001',
            'company_id'   => $this->company->id,
            'vendor_id'    => $this->vendor->id,
            'tf_date'      => now()->toDateString(),
            'top_days'     => 30,
            'due_date'     => now()->addDays(30)->toDateString(),
            'total_amount' => 500000,
            'status'       => 'submitted',
        ]);

        $this->get(route('print.tukar-faktur', $tf))->assertOk();
    }

    public function testPrintDeliveryOrder(): void
    {
        $do = DeliveryOrder::create([
            'do_number'   => 'DO/TEST/001',
            'company_id'  => $this->company->id,
            'customer_id' => $this->customer->id,
            'vessel_id'   => $this->vessel->id,
            'do_date'     => now()->toDateString(),
            'status'      => 'delivered',
            'driver_name' => 'Budi',
        ]);
        $do->items()->create(['item_id' => $this->item->id, 'quantity' => 2]);

        $this->get(route('print.delivery-order', $do))->assertOk();
    }

    public function testPrintCustomerInvoice(): void
    {
        $inv = CustomerInvoice::create([
            'invoice_number' => 'INV/TEST/001',
            'company_id'     => $this->company->id,
            'customer_id'    => $this->customer->id,
            'invoice_date'   => now()->toDateString(),
            'due_date'       => now()->addDays(30)->toDateString(),
            'subtotal'       => 200000,
            'tax_rate'       => 11,
            'tax_amount'     => 22000,
            'total_amount'   => 222000,
            'status'         => 'sent',
        ]);
        $inv->items()->create([
            'item_id'     => $this->item->id,
            'quantity'    => 2,
            'unit_price'  => 100000,
            'total_price' => 200000,
        ]);

        $this->get(route('print.customer-invoice', $inv))->assertOk();
    }
}