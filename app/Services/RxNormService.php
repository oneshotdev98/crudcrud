<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RxNormService
{
    private const BASE_URL = 'https://rxnav.nlm.nih.gov/REST';
    private const CACHE_TTL = 3600; // 1 hour

    /**
     * Search for drugs using getDrugs endpoint with tty=SBD
     *
     * @param string $drugName
     * @return array
     */
    public function searchDrugs(string $drugName): array
    {
        $cacheKey = "rxnorm_search_{$drugName}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($drugName) {
            try {
                $response = Http::timeout(10)->get(self::BASE_URL . '/drugs.json', [
                    'name' => $drugName,
                    'tty' => 'SBD'
                ]);

                if (!$response->successful()) {
                    Log::error('RxNorm API error', [
                        'status' => $response->status(),
                        'body' => $response->body()
                    ]);
                    return [];
                }

                $data = $response->json();
                $drugGroup = $data['drugGroup']['conceptGroup'] ?? [];
                
                $results = [];
                foreach ($drugGroup as $group) {
                    if (isset($group['conceptProperties'])) {
                        foreach ($group['conceptProperties'] as $concept) {
                            $results[] = [
                                'rxcui' => $concept['rxcui'] ?? null,
                                'name' => $concept['name'] ?? null,
                            ];
                        }
                    }
                }

                return array_slice($results, 0, 5);
            } catch (\Exception $e) {
                Log::error('RxNorm search error', ['error' => $e->getMessage()]);
                return [];
            }
        });
    }

    /**
     * Get drug details including base names and dose form groups
     *
     * @param string $rxcui
     * @return array|null
     */
    public function getDrugDetails(string $rxcui): ?array
    {
        $cacheKey = "rxnorm_details_{$rxcui}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($rxcui) {
            try {
                $response = Http::timeout(10)->get(self::BASE_URL . '/rxcui/' . $rxcui . '/historystatus.json');

                if (!$response->successful()) {
                    Log::error('RxNorm history status API error', [
                        'rxcui' => $rxcui,
                        'status' => $response->status()
                    ]);
                    return null;
                }

                $data = $response->json();
                $rxcuiStatusHistory = $data['rxcuiStatusHistory'] ?? null;

                // If rxcuiStatusHistory doesn't exist or is null, return null
                if ($rxcuiStatusHistory === null) {
                    return null;
                }

                $baseNames = [];
                $doseFormGroupNames = [];

                // Extract base names from ingredientAndStrength
                $definitionalFeatures = $rxcuiStatusHistory['definitionalFeatures'] ?? [];
                if (isset($definitionalFeatures['ingredientAndStrength']) && is_array($definitionalFeatures['ingredientAndStrength'])) {
                    foreach ($definitionalFeatures['ingredientAndStrength'] as $ingredient) {
                        if (isset($ingredient['baseName'])) {
                            $baseNames[] = $ingredient['baseName'];
                        }
                    }
                }

                // Extract dose form group names
                if (isset($definitionalFeatures['doseFormGroupConcept']) && is_array($definitionalFeatures['doseFormGroupConcept'])) {
                    foreach ($definitionalFeatures['doseFormGroupConcept'] as $doseForm) {
                        if (isset($doseForm['doseFormGroupName'])) {
                            $doseFormGroupNames[] = $doseForm['doseFormGroupName'];
                        }
                    }
                }

                return [
                    'rxcui' => $rxcui,
                    'baseNames' => array_unique($baseNames),
                    'doseFormGroupNames' => array_unique($doseFormGroupNames),
                ];
            } catch (\Exception $e) {
                Log::error('RxNorm details error', [
                    'rxcui' => $rxcui,
                    'error' => $e->getMessage()
                ]);
                return null;
            }
        });
    }

    /**
     * Validate if an rxcui exists
     *
     * @param string $rxcui
     * @return bool
     */
    public function validateRxcui(string $rxcui): bool
    {
        $cacheKey = "rxnorm_validate_{$rxcui}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($rxcui) {
            try {
                $response = Http::timeout(10)->get(self::BASE_URL . '/rxcui/' . $rxcui . '/historystatus.json');

                if (!$response->successful() || $response->status() === 404) {
                    return false;
                }

                $data = $response->json();
                return isset($data['rxcuiStatusHistory']);
            } catch (\Exception $e) {
                Log::error('RxNorm validate error', [
                    'rxcui' => $rxcui,
                    'error' => $e->getMessage()
                ]);
                return false;
            }
        });
    }

    /**
     * Get drug name by rxcui
     *
     * @param string $rxcui
     * @return string|null
     */
    public function getDrugName(string $rxcui): ?string
    {
        $cacheKey = "rxnorm_name_{$rxcui}";
        
        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($rxcui) {
            try {
                $response = Http::timeout(10)->get(self::BASE_URL . '/rxcui/' . $rxcui . '/properties.json');

                if (!$response->successful()) {
                    return null;
                }

                $data = $response->json();
                return $data['properties']['name'] ?? null;
            } catch (\Exception $e) {
                Log::error('RxNorm name error', [
                    'rxcui' => $rxcui,
                    'error' => $e->getMessage()
                ]);
                return null;
            }
        });
    }
}

