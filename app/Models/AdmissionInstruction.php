<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class AdmissionInstruction extends Model
{
    protected $table = 'admission_instructions';

    protected $primaryKey = 'admission_instruction_id';

    protected $fillable = [
        'class_id',
        'academic_yr',
        'title',
        'subtitle',
        'instructions_heading',
        'dates_heading',
        'documents_heading',
        'age_criteria_heading',
        'notes_heading',
        'contact_heading',
        'contact_details',
        'principal_name',
        'principal_designation',
        'application_button_text',
        'is_active',
        'sections',
    ];

    protected $casts = [
        'sections' => 'array',
    ];

    public function activeSection(string $section): Collection
    {
        return collect($this->sections[$section] ?? [])
            ->where('is_active', 'Y')
            ->sortBy('display_order')
            ->values();
    }
}
