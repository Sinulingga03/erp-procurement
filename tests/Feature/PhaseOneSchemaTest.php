<?php

namespace Tests\Feature;

use App\Models\TaxRate;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PhaseOneSchemaTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function tax_rates_table_exists_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('tax_rates'));

        foreach (['id', 'name', 'rate', 'active', 'valid_from', 'valid_to'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('tax_rates', $column),
                "tax_rates is missing column {$column}"
            );
        }
    }

    #[Test]
    public function tax_rate_seeder_provides_four_rates(): void
    {
        $this->seed(TaxRateSeeder::class);
        $this->assertEquals(4, TaxRate::count());
        $this->assertEquals(
            ['0.0000', '0.1000', '0.1100', '0.1200'],
            TaxRate::orderBy('rate')->pluck('rate')->all()
        );
        $this->assertTrue(TaxRate::where('rate', 0.11)->first()->active);
    }

    #[Test]
    public function requests_table_has_extraction_columns(): void
    {
        foreach (['ordered_by', 'source_attachment_id', 'extraction_status', 'version'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('requests', $column),
                "requests is missing column {$column}"
            );
        }
    }

    #[Test]
    public function request_items_table_allows_null_item_id_and_has_extraction_columns(): void
    {
        foreach (['line_no', 'name_raw', 'unit_id', 'spec', 'needs_review', 'version'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('request_items', $column),
                "request_items is missing column {$column}"
            );
        }

        $this->assertFalse(
            Schema::getColumns('request_items')[array_search(
                'item_id',
                array_column(Schema::getColumns('request_items'), 'name')
            )]['nullable'] === false,
            'request_items.item_id must be nullable until master match is confirmed'
        );
    }

    #[Test]
    public function remark_tables_and_price_options_exist(): void
    {
        $this->assertTrue(Schema::hasTable('request_remark_columns'));
        $this->assertTrue(Schema::hasTable('request_item_remarks'));
        $this->assertTrue(Schema::hasTable('price_options'));

        foreach (['kind', 'label', 'cost_price', 'price_includes_tax', 'is_selected', 'source'] as $column) {
            $this->assertTrue(Schema::hasColumn('price_options', $column));
        }
    }

    #[Test]
    public function quotation_tables_have_tax_and_pricing_columns(): void
    {
        foreach ([
            'tax_mode', 'tax_rate_id', 'tax_rate_snapshot', 'subtotal',
            'tax_amount', 'total', 'print_remark_columns', 'approved_by',
            'approved_at', 'return_reason',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('quotation_revisions', $column),
                "quotation_revisions is missing column {$column}"
            );
        }

        foreach (['request_item_id', 'price_option_id', 'markup_pct', 'line_subtotal'] as $column) {
            $this->assertTrue(
                Schema::hasColumn('quotation_items', $column),
                "quotation_items is missing column {$column}"
            );
        }
    }

    #[Test]
    public function extraction_and_alias_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable('extraction_runs'));
        $this->assertTrue(Schema::hasTable('item_aliases'));

        foreach (['method', 'parser_version', 'status', 'raw_output', 'field_confidence', 'duration_ms', 'error'] as $column) {
            $this->assertTrue(Schema::hasColumn('extraction_runs', $column));
        }
    }

    #[Test]
    public function attachments_and_items_got_metadata_columns(): void
    {
        foreach (['kind', 'original_name', 'mime', 'size', 'sha256', 'is_private'] as $column) {
            $this->assertTrue(Schema::hasColumn('attachments', $column));
        }

        $this->assertTrue(Schema::hasColumn('items', 'normalized_name'));
    }

    #[Test]
    public function request_number_is_unique_per_customer_not_globally(): void
    {
        $indexes = collect(Schema::getIndexes('requests'));

        $composite = $indexes->firstWhere('name', 'requests_customer_id_request_number_unique');
        $this->assertNotNull($composite, 'Composite unique (customer_id, request_number) is missing');
        $this->assertTrue($composite['unique']);

        $this->assertNull(
            $indexes->firstWhere('name', 'requests_request_number_unique'),
            'Old global unique on request_number must be dropped'
        );
    }
}
