<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdmissionInstruction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdmissionInstructionController extends Controller
{
    /**
     * Get admission instructions for a particular class and academic year.
     */
    public function getInstructions(Request $request, $classId): JsonResponse
    {
        $data = $request->validate(['academic_yr' => 'required|string|max:20']);
        $instruction = AdmissionInstruction::query()
            ->where('class_id', $classId)
            ->where('academic_yr', $data['academic_yr'])
            ->where('is_active', 'Y')
            ->where('instruction_html', '<>', '')
            ->orderByDesc('admission_instruction_id')
            ->first(['admission_instruction_id', 'class_id', 'academic_yr', 'instruction_html', 'application_button_text']);

        if (!$instruction) {
            return response()->json(['success' => false, 'message' => 'Admission instructions not found.'], 404);
        }

        return response()->json(['success' => true, 'data' => $instruction]);
    }

    private function formatAmount($amount): ?string
    {
        return $amount === null ? null : number_format((float) $amount, 2, '.', '');
    }
}
