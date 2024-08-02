<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserMedication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserMedicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    protected function setupValidDrugFakes(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([
                'rxcuiHistoryStatus' => [
                    'ingredientAndStrength' => [
                        ['baseName' => 'Test Ingredient'],
                    ],
                    'doseFormGroupConcept' => [
                        ['doseFormGroupName' => 'Oral Tablet'],
                    ],
                ],
            ], 200),
            'rxnav.nlm.nih.gov/REST/rxcui/*/properties' => Http::response([
                'properties' => [
                    'name' => 'Test Drug Name',
                ],
            ], 200),
        ]);
    }

    public function test_user_can_add_medication(): void
    {
        $this->setupValidDrugFakes();
        
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/medications', [
                'rxcui' => '123456',
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'message',
                'data' => [
                    'id',
                    'rxcui',
                    'drug_name',
                    'base_names',
                    'dose_form_group_names',
                ],
            ]);

        $this->assertDatabaseHas('user_medications', [
            'user_id' => $user->id,
            'rxcui' => '123456',
        ]);
    }

    public function test_user_cannot_add_duplicate_medication(): void
    {
        $this->setupValidDrugFakes();
        
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        UserMedication::create([
            'user_id' => $user->id,
            'rxcui' => '123456',
            'drug_name' => 'Test Drug',
            'base_names' => [],
            'dose_form_group_names' => [],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/medications', [
                'rxcui' => '123456',
            ]);

        $response->assertStatus(409)
            ->assertJson(['message' => 'Drug already exists in your medication list']);
    }

    public function test_user_cannot_add_invalid_rxcui(): void
    {
        // Clear cache to ensure fresh validation
        Cache::flush();
        
        // Mock a 404 response for invalid rxcui
        Http::fake(function ($request) {
            $url = (string) $request->url();
            // Check if URL contains invalid rxcui
            if (str_contains($url, '/rxcui/invalid/historystatus')) {
                return Http::response(['error' => 'Not found'], 404);
            }
            // Return empty response for other requests
            return Http::response([], 200);
        });

        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/medications', [
                'rxcui' => 'invalid',
            ]);

        $response->assertStatus(404)
            ->assertJson(['message' => 'Invalid rxcui. Drug not found.']);
    }

    public function test_user_can_delete_medication(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $medication = UserMedication::create([
            'user_id' => $user->id,
            'rxcui' => '123456',
            'drug_name' => 'Test Drug',
            'base_names' => [],
            'dose_form_group_names' => [],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->deleteJson('/api/medications/123456');

        $response->assertStatus(200)
            ->assertJson(['message' => 'Drug removed successfully']);

        $this->assertDatabaseMissing('user_medications', [
            'id' => $medication->id,
        ]);
    }

    public function test_user_cannot_delete_nonexistent_medication(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->deleteJson('/api/medications/999999');

        $response->assertStatus(404)
            ->assertJson(['message' => 'Drug not found in your medication list']);
    }

    public function test_user_can_get_all_medications(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        UserMedication::create([
            'user_id' => $user->id,
            'rxcui' => '123456',
            'drug_name' => 'Drug 1',
            'base_names' => ['Ingredient 1'],
            'dose_form_group_names' => ['Tablet'],
        ]);

        UserMedication::create([
            'user_id' => $user->id,
            'rxcui' => '123457',
            'drug_name' => 'Drug 2',
            'base_names' => ['Ingredient 2'],
            'dose_form_group_names' => ['Capsule'],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/medications');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'data' => [
                    '*' => [
                        'rxcui',
                        'drug_name',
                        'base_names',
                        'dose_form_group_names',
                    ],
                ],
            ])
            ->assertJsonCount(2, 'data');
    }

    public function test_user_can_only_see_own_medications(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();
        $token1 = $user1->createToken('test-token')->plainTextToken;

        UserMedication::create([
            'user_id' => $user1->id,
            'rxcui' => '123456',
            'drug_name' => 'User 1 Drug',
            'base_names' => [],
            'dose_form_group_names' => [],
        ]);

        UserMedication::create([
            'user_id' => $user2->id,
            'rxcui' => '123457',
            'drug_name' => 'User 2 Drug',
            'base_names' => [],
            'dose_form_group_names' => [],
        ]);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token1)
            ->getJson('/api/medications');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.drug_name', 'User 1 Drug');
    }

    public function test_unauthenticated_user_cannot_access_medications(): void
    {
        $response = $this->getJson('/api/medications');
        $response->assertStatus(401);

        $response = $this->postJson('/api/medications', ['rxcui' => '123456']);
        $response->assertStatus(401);

        $response = $this->deleteJson('/api/medications/123456');
        $response->assertStatus(401);
    }
}
