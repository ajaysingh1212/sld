<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('system_key')->nullable()->unique();
            $table->json('permissions');
            $table->timestamps();
        });
        foreach (['super-admin' => 'Super admin', 'admin' => 'Admin', 'company' => 'Company', 'cnf' => 'CNF', 'distributor' => 'Distributor', 'dealer' => 'Dealer'] as $key => $name) {
            DB::table('roles')->insert(['name' => $name, 'system_key' => $key, 'permissions' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('role_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('permission_overrides')->nullable();
        });
        Schema::create('user_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
        Schema::create('user_group_members', function (Blueprint $table): void {
            $table->foreignId('user_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_group_id', 'user_id']);
        });
        Schema::create('business_records', function (Blueprint $table): void {
            $table->id();
            $table->string('module')->index();
            $table->string('name');
            $table->string('reference')->nullable();
            $table->date('record_date');
            $table->string('status')->default('draft');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_group_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('business_records')->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('business_records')->restrictOnDelete();
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedBigInteger('rate_paise')->default(0);
            $table->unsignedInteger('tax_basis_points')->default(0);
            $table->unsignedBigInteger('total_paise')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['created_by', 'module']);
            $table->index(['user_group_id', 'module']);
        });
        Schema::create('activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('description');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
        Schema::dropIfExists('business_records');
        Schema::dropIfExists('user_group_members');
        Schema::dropIfExists('user_groups');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn('permission_overrides');
        });
        Schema::dropIfExists('roles');
    }
};
