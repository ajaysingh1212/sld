<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_documents', function (Blueprint $table): void {
            $table->foreignId('credit_note_id')->nullable()->unique()->constrained('business_records')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_documents', function (Blueprint $table): void {
            $table->dropForeign(['credit_note_id']);
            $table->dropUnique(['credit_note_id']);
            $table->dropColumn('credit_note_id');
        });
    }
};
