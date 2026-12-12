<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('replacements', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->uuid('submission_token')->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('old_stock_unit_id')->unique()->constrained('stock_units')->restrictOnDelete();
            $table->foreignId('new_stock_unit_id')->constrained('stock_units')->restrictOnDelete();
            $table->foreignId('activation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('previous_replacement_id')->nullable()->constrained('replacements')->restrictOnDelete();
            $table->foreignId('record_id')->unique()->constrained('business_records')->restrictOnDelete();
            $table->foreignId('new_received_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('old_received_movement_id')->unique()->constrained('stock_movements')->restrictOnDelete();
            $table->string('item_type', 20)->index();
            $table->date('replacement_date')->index();
            $table->text('reason');
            $table->json('image');
            $table->json('old_snapshot');
            $table->json('new_snapshot');
            $table->json('party_snapshot');
            $table->json('activation_snapshot')->nullable();
            $table->unsignedBigInteger('sale_amount_paise');
            $table->string('status', 20)->default('posted');
            $table->timestamps();
            $table->index(['created_by', 'item_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('replacements');
    }
};
