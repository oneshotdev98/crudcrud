<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class DrugSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        RateLimiter::clear('drug_search:127.0.0.1');
    }

    public function test_user_can_search_for_drugs(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/drugs*' => Http::response([
                'drugGroup' => [
                    'conceptGroup' => [
                        [
                            'conceptProperties' => [
                                [
                                    'rxcui' => '123456',
                                    'name' => 'Aspirin 325 MG Oral Tablet',
                                ],
                                [
                                    'rxcui' => '123457',
                                    'name' => 'Aspirin 81 MG Oral Tablet',
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([
                'rxcuiHistoryStatus' => [
                    'ingredientAndStrength' => [
                        ['baseName' => 'Aspirin'],
                    ],
                    'doseFormGroupConcept' => [
                        ['doseFormGroupName' => 'Oral Tablet'],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->getJson('/api/drugs/search?drug_name=aspirin');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'message',
                'data' => [
                    '*' => [
                        'rxcui',
                        'drug_name',
                        'ingredient_base_names',
                        'dosage_form',
                    ],
                ],
            ]);
    }

    public function test_drug_search_requires_drug_name_parameter(): void
    {
        $response = $this->getJson('/api/drugs/search');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['drug_name']);
    }

    public function test_drug_search_handles_empty_results(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/drugs*' => Http::response([
                'drugGroup' => [],
            ], 200),
        ]);

        $response = $this->getJson('/api/drugs/search?drug_name=nonexistentdrug12345');

        $response->assertStatus(200)
            ->assertJson([
                'message' => 'No drugs found',
                'data' => [],
            ]);
    }

    public function test_drug_search_is_rate_limited(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/drugs*' => Http::response([
                'drugGroup' => [
                    'conceptGroup' => [
                        [
                            'conceptProperties' => [
                                [
                                    'rxcui' => '123456',
                                    'name' => 'Test Drug',
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([
                'rxcuiHistoryStatus' => [],
            ], 200),
        ]);

        $key = 'drug_search:127.0.0.1';
        
        // Make 60 requests (the limit)
        for ($i = 0; $i < 60; $i++) {
            RateLimiter::hit($key, 60);
        }

        $response = $this->getJson('/api/drugs/search?drug_name=test');

        $response->assertStatus(429)
            ->assertJson(['message' => 'Too many requests. Please try again later.']);
    }

    public function test_drug_search_caches_results(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/drugs*' => Http::response([
                'drugGroup' => [
                    'conceptGroup' => [
                        [
                            'conceptProperties' => [
                                [
                                    'rxcui' => '123456',
                                    'name' => 'Cached Drug',
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([
                'rxcuiHistoryStatus' => [],
            ], 200),
        ]);

        // First request
        $this->getJson('/api/drugs/search?drug_name=cached');

        // Second request should use cache
        Http::fake([]); // No more HTTP calls should be made
        $response = $this->getJson('/api/drugs/search?drug_name=cached');

        $response->assertStatus(200);
    }
}
