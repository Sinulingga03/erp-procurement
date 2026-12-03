<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Item;
use App\Models\Request as RequestModel;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Spasi di akhir ketikan remark harus dipertahankan, bukan dipangkas server. */
class RemarkWhitespaceTest extends TestCase
{
    use DatabaseTransactions;

    private function pic(): User
    {
        return User::firstOrCreate(
            ['email' => 'remark.space@test'],
            ['name' => 'Remark Space User', 'password' => bcrypt('password')]
        );
    }

    private function requestWithItem(User $user): array
    {
        $request = RequestModel::create([
            'request_number'    => 'PR/SPACE/' . random_int(10000, 99999),
            'customer_id'       => Customer::firstOrFail()->id,
            'vessel_id'         => Vessel::firstOrFail()->id,
            'pic_id'            => $user->id,
            'request_date'      => now()->toDateString(),
            'status'            => 'draft',
            'extraction_status' => 'in_pricing',
            'version'           => 1,
        ]);

        $item = $request->items()->create([
            'line_no'  => 1,
            'name_raw' => 'Item Remark',
            'item_id'  => Item::firstOrFail()->id,
            'quantity' => 1,
        ]);

        $column = $request->remarkColumns()->create([
            'label'              => 'Remark / Deskripsi',
            'position'           => 1,
            'print_on_quotation' => true,
        ]);

        return [$request, $item, $column];
    }

    #[Test]
    public function remark_value_keeps_trailing_and_inner_spaces(): void
    {
        $user = $this->pic();
        [$request, $item, $column] = $this->requestWithItem($user);
        $typed = 'Kondisi baik  kondisi  ';

        $this->actingAs($user)
            ->withHeaders([
                'Accept'           => 'application/json',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->post(route('requests.items.remarks.update', [$request, $item]), [
                'column_id' => $column->id,
                'value'     => $typed,
            ])
            ->assertStatus(200)
            ->assertJsonPath('value', $typed);

        $this->assertSame($typed, $item->fresh()->remarks->first()->value);
    }
}
