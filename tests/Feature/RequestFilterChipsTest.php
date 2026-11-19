<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vessel;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Filter chips must round-trip selected Vessel and PIC filters. */
class RequestFilterChipsTest extends TestCase
{
    private function admin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'filter-admin@sillo.test'],
            ['name' => 'Uji Filter', 'password' => bcrypt('password')],
        );
        $user->syncRoles(['super-admin']);

        return $user;
    }

    #[Test]
    public function filter_vessel_diteruskan_ke_props_dan_menyaring_daftar(): void
    {
        $vessel = Vessel::whereNotNull('customer_id')->firstOrFail();
        $response = $this->actingAs($this->admin())->get("/requests?owner=all&vessel_id={$vessel->id}");
        $response->assertOk();
        $props = $response->viewData('page')['props'];
        $this->assertSame((string) $vessel->id, (string) $props['filters']['vessel_id']);
        foreach ($props['items']['data'] as $row) {
            $this->assertSame($vessel->id, $row['vessel_id']);
        }
    }

    #[Test]
    public function filter_pic_diteruskan_ke_props_dan_menyaring_daftar(): void
    {
        $pic = $this->admin();
        $response = $this->actingAs($pic)->get("/requests?owner=all&pic_id={$pic->id}");
        $response->assertOk();
        $props = $response->viewData('page')['props'];
        $this->assertSame((string) $pic->id, (string) $props['filters']['pic_id']);
        foreach ($props['items']['data'] as $row) {
            $this->assertSame($pic->id, $row['pic_id']);
        }
    }
}
