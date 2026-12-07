<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->string('actor_name')->nullable();
        });
        DB::table('users')->select(['id', 'name'])->orderBy('id')->each(function (stdClass $user): void {
            DB::table('activities')->where('actor_id', $user->id)->update(['actor_name' => $user->name]);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropColumn('actor_name');
        });
    }
};
