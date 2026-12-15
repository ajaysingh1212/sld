<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_records', function (Blueprint $table): void {
            $table->json('contacts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_records', function (Blueprint $table): void {
            $table->dropColumn('contacts');
        });
    }
};
