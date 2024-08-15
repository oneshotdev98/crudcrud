<?php

namespace Tests\Feature;

use App\Services\RxNormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RxNormServiceTest extends TestCase
{
    use RefreshDatabase;

    protected RxNormService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RxNormService();
        Cache::flush();
    }

    public function test_search_drugs_returns_results(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/drugs*' => Http::response([
                'drugGroup' => [
                    'conceptGroup' => [
                        [
                            'conceptProperties' => [
                                [
                                    'rxcui' => '123456',
                                    'name' => 'Aspirin 325 MG',
                                ],
                                [
                                    'rxcui' => '123457',
                                    'name' => 'Aspirin 81 MG',
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $results = $this->service->searchDrugs('aspirin');

        $this->assertIsArray($results);
        $this->assertCount(2, $results);
        $this->assertEquals('123456', $results[0]['rxcui']);
        $this->assertEquals('Aspirin 325 MG', $results[0]['name']);
    }

    public function test_search_drugs_limits_to_top_5(): void
    {
        $conceptProperties = [];
        for ($i = 1; $i <= 10; $i++) {
            $conceptProperties[] = [
                'rxcui' => (string)(100000 + $i),
                'name' => "Drug {$i}",
            ];
        }

        Http::fake([
            'rxnav.nlm.nih.gov/REST/drugs*' => Http::response([
                'drugGroup' => [
                    'conceptGroup' => [
                        [
                            'conceptProperties' => $conceptProperties,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $results = $this->service->searchDrugs('test');

        $this->assertCount(5, $results);
    }

    public function test_get_drug_details_returns_correct_structure(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([
                'rxcuiHistoryStatus' => [
                    'ingredientAndStrength' => [
                        ['baseName' => 'Aspirin'],
                        ['baseName' => 'Caffeine'],
                    ],
                    'doseFormGroupConcept' => [
                        ['doseFormGroupName' => 'Oral Tablet'],
                        ['doseFormGroupName' => 'Extended Release'],
                    ],
                ],
            ], 200),
        ]);

        $details = $this->service->getDrugDetails('123456');

        $this->assertNotNull($details);
        $this->assertEquals('123456', $details['rxcui']);
        $this->assertContains('Aspirin', $details['baseNames']);
        $this->assertContains('Caffeine', $details['baseNames']);
        $this->assertContains('Oral Tablet', $details['doseFormGroupNames']);
    }

    public function test_get_drug_details_handles_missing_data(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([
                'rxcuiHistoryStatus' => [
                    'ingredientAndStrength' => [],
                    'doseFormGroupConcept' => [],
                ],
            ], 200),
        ]);

        $details = $this->service->getDrugDetails('123456');

        $this->assertNotNull($details);
        $this->assertEquals([], $details['baseNames']);
        $this->assertEquals([], $details['doseFormGroupNames']);
    }

    public function test_validate_rxcui_returns_true_for_valid(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([
                'rxcuiHistoryStatus' => [
                    'ingredientAndStrength' => [],
                ],
            ], 200),
        ]);

        $isValid = $this->service->validateRxcui('123456');

        $this->assertTrue($isValid);
    }

    public function test_validate_rxcui_returns_false_for_invalid(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/rxcui/*/historystatus' => Http::response([], 404),
        ]);

        $isValid = $this->service->validateRxcui('invalid');

        $this->assertFalse($isValid);
    }

    public function test_get_drug_name_returns_name(): void
    {
        Http::fake([
            'rxnav.nlm.nih.gov/REST/rxcui/*/properties' => Http::response([
                'properties' => [
                    'name' => 'Aspirin 325 MG Oral Tablet',
                ],
            ], 200),
        ]);

        $name = $this->service->getDrugName('123456');

        $this->assertEquals('Aspirin 325 MG Oral Tablet', $name);
    }

    public function test_search_drugs_caches_results(): void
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
        ]);

        // First call
        $this->service->searchDrugs('cached');

        // Second call should use cache
        Http::fake([]);
        $results = $this->service->searchDrugs('cached');

        $this->assertCount(1, $results);
        $this->assertEquals('Cached Drug', $results[0]['name']);
    }
}
