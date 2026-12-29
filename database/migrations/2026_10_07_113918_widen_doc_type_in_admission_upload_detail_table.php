<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * admission_upload_detail.doc_type is too short for codes such as
     * BPSC (Baptism Certificate), which gives:
     * SQLSTATE[22001] Data too long for column 'doc_type'.
     *
     * Widen it to 20 characters, the same size as
     * admission_document_types.code (and the max:20 upload validation).
     */
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE admission_upload_detail MODIFY doc_type VARCHAR(20) NOT NULL'
        );
    }

    public function down(): void
    {
        // Intentionally left empty: shrinking the column could truncate data.
    }
};