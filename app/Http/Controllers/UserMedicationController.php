<?php

namespace App\Http\Controllers;

use App\Models\UserMedication;
use App\Services\RxNormService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class UserMedicationController extends Controller
{
    public function __construct(
        private RxNormService $rxNormService
    ) {}

    /**
     * Add a drug to user's medication list
     */
    public function add(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'rxcui' => 'required|string',
        ]);

        $user = $request->user();

        // Validate rxcui exists
        if (!$this->rxNormService->validateRxcui($validated['rxcui'])) {
            return response()->json([
                'message' => 'Invalid rxcui. Drug not found.',
            ], 404);
        }

        // Check if already exists
        $existing = UserMedication::where('user_id', $user->id)
            ->where('rxcui', $validated['rxcui'])
            ->first();

        if ($existing) {
            return response()->json([
                'message' => 'Drug already exists in your medication list',
            ], 409);
        }

        // Get drug details
        $details = $this->rxNormService->getDrugDetails($validated['rxcui']);
        $drugName = $this->rxNormService->getDrugName($validated['rxcui']) ?? 'Unknown';

        $medication = UserMedication::create([
            'user_id' => $user->id,
            'rxcui' => $validated['rxcui'],
            'drug_name' => $drugName,
            'base_names' => $details['baseNames'] ?? [],
            'dose_form_group_names' => $details['doseFormGroupNames'] ?? [],
        ]);

        return response()->json([
            'message' => 'Drug added successfully',
            'data' => [
                'id' => $medication->id,
                'rxcui' => $medication->rxcui,
                'drug_name' => $medication->drug_name,
                'base_names' => $medication->base_names,
                'dose_form_group_names' => $medication->dose_form_group_names,
            ],
        ], 201);
    }

    /**
     * Delete a drug from user's medication list
     */
    public function delete(Request $request, string $rxcui): JsonResponse
    {
        $user = $request->user();

        $medication = UserMedication::where('user_id', $user->id)
            ->where('rxcui', $rxcui)
            ->first();

        if (!$medication) {
            return response()->json([
                'message' => 'Drug not found in your medication list',
            ], 404);
        }

        $medication->delete();

        return response()->json([
            'message' => 'Drug removed successfully',
        ]);
    }

    /**
     * Get all drugs from user's medication list
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $medications = UserMedication::where('user_id', $user->id)
            ->get()
            ->map(function ($medication) {
                return [
                    'rxcui' => $medication->rxcui,
                    'drug_name' => $medication->drug_name,
                    'base_names' => $medication->base_names ?? [],
                    'dose_form_group_names' => $medication->dose_form_group_names ?? [],
                ];
            });

        return response()->json([
            'message' => 'Medications retrieved successfully',
            'data' => $medications,
        ]);
    }
}
