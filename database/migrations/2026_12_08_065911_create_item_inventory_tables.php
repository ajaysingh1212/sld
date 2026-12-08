<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_record_id')->unique()->constrained('business_records')->restrictOnDelete();
            $table->string('code', 30)->unique();
            $table->boolean('serial_tracking')->default(false);
            $table->unsignedBigInteger('purchase_gst_paise')->default(0);
            $table->unsignedBigInteger('purchase_cash_paise')->default(0);
            $table->unsignedBigInteger('purchase_total_paise')->default(0);
            $table->unsignedBigInteger('sales_gst_paise')->default(0);
            $table->unsignedBigInteger('sales_cash_paise')->default(0);
            $table->unsignedBigInteger('sales_total_paise')->default(0);
            $table->string('hsn', 8)->nullable();
            $table->string('brand', 100)->nullable();
            $table->string('model_number', 100)->nullable();
            $table->timestamps();
        });
        Schema::create('stock_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('source_record_id')->constrained('business_records')->restrictOnDelete();
            $table->string('item_type', 20)->index();
            $table->string('serial_number', 100)->unique();
            $table->string('rto_serial_number', 100)->nullable()->unique();
            $table->string('status', 20)->default('in_stock')->index();
            $table->unsignedBigInteger('purchase_gst_paise');
            $table->unsignedBigInteger('purchase_cash_paise');
            $table->unsignedBigInteger('cost_paise');
            $table->date('received_on')->index();
            $table->timestamps();
            $table->index(['item_id', 'status', 'item_type']);
        });
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_record_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('stock_unit_id')->constrained()->restrictOnDelete();
            $table->smallInteger('direction');
            $table->unsignedBigInteger('cost_paise');
            $table->date('movement_date')->index();
            $table->timestamps();
            $table->unique(['business_record_id', 'stock_unit_id']);
        });
        DB::table('business_records')->where('module', 'items')->orderBy('id')->chunkById(200, function ($records): void {
            foreach ($records as $record) {
                DB::table('items')->insert(['business_record_id' => $record->id, 'code' => 'IT-'.str_pad((string) $record->id, 10, '0', STR_PAD_LEFT), 'created_at' => $record->created_at, 'updated_at' => $record->updated_at]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_units');
        Schema::dropIfExists('items');
    }
};
