<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_stock_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('invoice_line_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_party_id')->nullable()->constrained('business_records')->restrictOnDelete();
            $table->foreignId('buyer_party_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('receipt_record_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('issued_movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('received_movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->unsignedBigInteger('previous_gst_paise')->nullable();
            $table->unsignedBigInteger('previous_cash_paise')->nullable();
            $table->unsignedBigInteger('previous_cost_paise');
            $table->date('previous_received_on');
            $table->unsignedBigInteger('buyer_gst_paise');
            $table->unsignedBigInteger('buyer_cash_paise');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['invoice_id', 'active']);
            $table->unique('issued_movement_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_stock_allocations');
    }
};
