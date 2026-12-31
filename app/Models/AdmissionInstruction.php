<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmissionInstruction extends Model
{
    protected $table = 'admission_instructions';

    protected $primaryKey = 'admission_instruction_id';

    protected $fillable = [
        'class_id',
        'academic_yr',
        'instruction_html',
        'title',
        'application_button_text',
        'is_active',
    ];
}
