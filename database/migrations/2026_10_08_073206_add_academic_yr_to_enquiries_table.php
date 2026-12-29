<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Store the academic year of the class selected in the enquiry,
     * e.g. "2027-2028". Existing enquiries stay NULL.
     */
    public function up(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->string('academic_yr', 20)
                ->nullable()
                ->after('class')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('enquiries', function (Blueprint $table) {
            $table->dropColumn('academic_yr');
        });
    }
};