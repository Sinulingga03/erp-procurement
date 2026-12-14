<?php

namespace Tests\Unit;

use App\Models\Item;
use App\Models\ItemAlias;
use App\Models\Unit;
use App\Services\Items\ItemMasterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ItemMasterServiceTest extends TestCase
{
    use RefreshDatabase;

    private function unit(): Unit
    {
        return Unit::firstOrCreate(
            ['code' => 'PCS'],
            ['name' => 'Piece', 'is_active' => true],
        );
    }

    #[Test]
    public function it_generates_next_number_and_reuses_normalized_item_on_repeat(): void
    {
        $unit = $this->unit();
        Item::create([
            'code' => 'ITM-008',
            'name' => 'Item Existing',
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);
        $service = app(ItemMasterService::class);

        $first = $service->resolveOrCreate('  Filter  Solar FF-5052 ', $unit->id);
        $again = $service->resolveOrCreate('filter solar ff 5052', $unit->id);

        $this->assertSame('ITM-009', $first['item']->code);
        $this->assertTrue($first['created']);
        $this->assertFalse($again['created']);
        $this->assertSame($first['item']->id, $again['item']->id);
        $this->assertSame(1, Item::where('normalized_name', 'filter solar ff 5052')->count());
    }

    #[Test]
    public function it_matches_similar_master_name_and_saves_pdf_name_as_alias(): void
    {
        $unit = $this->unit();
        $existing = Item::create([
            'code' => 'ITM-001',
            'name' => 'Tali Tambat Polypropylene 8 Strand 45mm',
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        $result = app(ItemMasterService::class)->resolveOrCreate(
            'Tali Tambat Polypropylene 8 Strand 45mm ISO',
            $unit->id,
        );

        $this->assertFalse($result['created']);
        $this->assertSame($existing->id, $result['item']->id);
        $this->assertGreaterThanOrEqual(ItemMasterService::SIMILARITY_THRESHOLD, $result['similarity']);
        $this->assertTrue(ItemAlias::where('item_id', $existing->id)
            ->where('alias_normalized', 'tali tambat polypropylene 8 strand 45 mm iso')
            ->exists());
    }

    #[Test]
    public function it_does_not_match_unrelated_name_sharing_a_short_substring(): void
    {
        $unit = $this->unit();
        $existing = Item::create([
            'code' => 'ITM-001',
            'name' => 'Oil Filter A',
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        $result = app(ItemMasterService::class)->resolveOrCreate('Oil Filter B', $unit->id);

        $this->assertTrue($result['created']);
        $this->assertNotSame($existing->id, $result['item']->id);
        $this->assertSame('ITM-002', $result['item']->code);
        }

        #[Test]
        public function it_truncates_long_name_to_255_chars_avoiding_db_overflow(): void
        {
            $unit = $this->unit();
            $service = app(ItemMasterService::class);

            // nama > 255 karakter (mengikuti kasus PDF PR_STL_GR_12_26_000221 item #38)
            $longName = '[311513] HARNESS S\'GL D-RING VEST STYLE, MSA HARNESS S\'GL D-RING VEST STYLE, MSA WORKMAN LIGHT L 10115528 WORKMAN LIGHT M 10115527 Fall Protection personal protective equipment is used by workers in many industries. It is designed and used to prevent accidents at work or to protect against consequences of accidents at work. MSA Workman Light The MSA Workman Light, single D-ring SIZE M';
            $this->assertGreaterThan(255, mb_strlen($longName));

            // Tidak boleh throw exception "Data too long for column 'name'"
            $result = $service->resolveOrCreate($longName, $unit->id);

            $this->assertTrue($result['created']);
            $this->assertLessThanOrEqual(255, mb_strlen($result['item']->name));
            $this->assertLessThanOrEqual(255, mb_strlen($result['item']->normalized_name));
            $this->assertSame('ITM-001', $result['item']->code);
        }
}
