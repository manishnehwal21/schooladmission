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
        $academicYear = $request->query('academic_yr');

        if (!$academicYear) {
            return response()->json([
                'success' => false,
                'message' => 'academic_yr is required.'
            ], 422);
        }

        $instruction = AdmissionInstruction::query()
            ->where('class_id', $classId)
            ->where('academic_yr', $academicYear)
            ->where('is_active', 'Y')
            ->first([
                'admission_instruction_id', 'class_id', 'academic_yr', 'title', 'subtitle', 'sections',
                'contact_heading', 'contact_details', 'principal_name', 'principal_designation',
                'application_button_text',
            ]);

        if (!$instruction) {
            return response()->json([
                'success' => false,
                'message' => 'Admission instructions not found for this class and academic year.'
            ], 404);
        }

        $instructions = $instruction->activeSection('items')->map(function ($item) {
            return [
                'instruction_item_id' => $item['instruction_item_id'],
                'instruction' => $item['instruction'],
                'display_order' => $item['display_order'],
            ];
        });

        $importantDates = $instruction->activeSection('dates')->map(function ($date) {
            return [
                'instruction_date_id' => $date['instruction_date_id'],
                'event_date' => $date['event_date'],
                'event_time' => $date['event_time'],
                'description' => $date['description'],
                'display_order' => $date['display_order'],
            ];
        });

        $requiredDocuments = $instruction->activeSection('documents')->map(function ($document) {
            return [
                'instruction_document_id' => $document['instruction_document_id'],
                'document_title' => $document['document_title'],
                'description' => $document['description'],
                'display_order' => $document['display_order'],
            ];
        });

        $ageCriteria = $instruction->activeSection('age_criteria')->map(function ($criteria) {
            return [
                'age_criteria_id' => $criteria['age_criteria_id'],
                'class_id' => $criteria['class_id'],
                'minimum_age' => $criteria['minimum_age'],
                'maximum_age' => $criteria['maximum_age'],
                'cutoff_date' => $criteria['cutoff_date'],
                'description' => $criteria['description'],
                'display_order' => $criteria['display_order'],
            ];
        });

        $installments = $instruction->activeSection('installments')->map(function ($installment) {
            return [
                'instruction_installment_id' => $installment['instruction_installment_id'],
                'first_installment' => $this->formatAmount($installment['first_installment']),
                'second_installment' => $this->formatAmount($installment['second_installment']),
                'third_installment' => $this->formatAmount($installment['third_installment']),
                'payment_instructions' => $installment['payment_instructions'],
                'display_order' => $installment['display_order'],
            ];
        });

        $totalAnnualFee = $installments->sum(fn ($installment) =>
            (float) $installment['first_installment']
            + (float) $installment['second_installment']
            + (float) $installment['third_installment']
        );

        $notes = $instruction->activeSection('notes')->map(function ($note) {
            return [
                'instruction_note_id' => $note['instruction_note_id'],
                'note_title' => $note['note_title'],
                'note' => $note['note'],
                'note_number' => $note['note_number'],
                'icon' => $note['icon'],
                'display_order' => $note['display_order'],
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'admission_instruction_id' => $instruction->admission_instruction_id,
                'class_id' => $instruction->class_id,
                'academic_yr' => $instruction->academic_yr,
                'title' => $instruction->title,
                'subtitle' => $instruction->subtitle,
                'instructions' => $instructions,
                'important_dates' => $importantDates,
                'required_documents' => $requiredDocuments,
                'age_criteria' => $ageCriteria,
                'fee_structure' => [
                    'total_annual_fee' => number_format($totalAnnualFee, 2, '.', ''),
                    'installments' => $installments,
                    'payment_instructions' => $installments->first()['payment_instructions'] ?? null,
                ],
                'notes' => $notes,
                'final_sections' => [
                    'contact_heading' => $instruction->contact_heading,
                    'contact_details' => $instruction->contact_details,
                    'principal_name' => $instruction->principal_name,
                    'principal_designation' => $instruction->principal_designation,
                    'application_button_text' => $instruction->application_button_text,
                ],
            ],
        ]);
    }

    private function formatAmount($amount): ?string
    {
        return $amount === null ? null : number_format((float) $amount, 2, '.', '');
    }
}
