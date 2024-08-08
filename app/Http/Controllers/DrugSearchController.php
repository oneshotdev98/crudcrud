<?php

namespace App\Http\Controllers;

use App\Services\RxNormService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

class DrugSearchController extends Controller
{
    public function __construct(
        private RxNormService $rxNormService
    ) {}

    /**
     * Search for drugs (public endpoint with rate limiting)
     */
    public function search(Request $request): JsonResponse
    {
        // Rate limiting: 60 requests per minute per IP
        $key = 'drug_search:' . $request->ip();
        
        if (RateLimiter::tooManyAttempts($key, 60)) {
            return response()->json([
                'message' => 'Too many requests. Please try again later.',
            ], 429);
        }

        RateLimiter::hit($key, 60); // 60 seconds

        $validated = $request->validate([
            'drug_name' => 'required|string|min:2|max:255',
        ]);

        $drugs = $this->rxNormService->searchDrugs($validated['drug_name']);

        if (empty($drugs)) {
            return response()->json([
                'message' => 'No drugs found',
                'data' => [],
            ]);
        }

        // Get additional details for each drug
        $results = [];
        foreach ($drugs as $drug) {
            if (!$drug['rxcui']) {
                continue;
            }

            $details = $this->rxNormService->getDrugDetails($drug['rxcui']);
            
            $results[] = [
                'rxcui' => $drug['rxcui'],
                'drug_name' => $drug['name'] ?? 'Unknown',
                'ingredient_base_names' => $details['baseNames'] ?? [],
                'dosage_form' => $details['doseFormGroupNames'] ?? [],
            ];
        }

        return response()->json([
            'message' => 'Search completed successfully',
            'data' => $results,
        ]);
    }
}
