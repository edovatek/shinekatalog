<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Missing records must never leak "No query results for model [App\Models\...]" to the storefront. */
class FriendlyNotFoundTest extends TestCase
{
    use RefreshDatabase;

    public function test_favorite_on_unpublished_or_missing_store_returns_a_plain_message(): void
    {
        $this->putJson('/api/public/stores/not-a-store/products/1/favorite', [
            'visitor_id' => str_repeat('a', 20),
            'favorite' => true,
        ])->assertNotFound()
            ->assertExactJson(['message' => 'This store is not published yet or could not be found.']);
    }

    public function test_missing_public_store_page_returns_a_plain_message(): void
    {
        $response = $this->getJson('/api/public/stores/not-a-store')->assertNotFound();

        $this->assertStringNotContainsString('App\\Models', $response->getContent());
    }
}
