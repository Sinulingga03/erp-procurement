<?php

namespace Tests\Feature;

use App\Models\RequestItem;
use PHPUnit\Framework\Attributes\Test;

class RequestItemLeadTimeValidationTest extends RequestItemInlineEditTest
{
    #[Test]
    public function accepts_numeric_lead_time_when_marking_item_indent(): void
    {
        [$request, $item] = $this->createRequestWithItem();

        $response = $this->actingAs($this->admin())
            ->patchJson("/requests/{$request->id}/items/{$item->id}", [
                'availability' => 'indent',
                'lead_time' => 14,
                'lead_time_unit' => 'hari',
                'version' => (int) $request->version,
            ]);

        $response->assertOk();
        $this->assertSame('14', (string) $item->fresh()->lead_time);
        $this->assertSame('indent', $item->fresh()->availability);
    }
}
