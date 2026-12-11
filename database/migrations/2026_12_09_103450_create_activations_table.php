<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activations', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->uuid('submission_token')->unique();
            $table->foreignId('party_id')->constrained('business_records')->restrictOnDelete();
            $table->foreignId('role_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('claimed_stock_unit_id')->nullable()->unique()->constrained('stock_units')->restrictOnDelete();
            $table->foreignId('stock_record_id')->nullable()->unique()->constrained('business_records')->restrictOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->date('activation_date')->index();
            $table->date('expires_on')->index();
            $table->string('customer_name', 180);
            $table->string('customer_phone', 20);
            $table->string('vehicle_registration', 20)->index();
            $table->string('state', 50)->default('Bihar');
            $table->string('district', 100)->index();
            $table->string('city', 150);
            $table->string('pincode', 6)->nullable();
            $table->text('full_address');
            $table->text('notes')->nullable();
            $table->json('documents');
            $table->json('device_snapshot');
            $table->json('dealer_snapshot');
            $table->json('company_snapshot');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['party_id', 'status', 'activation_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activations');
    }
};
