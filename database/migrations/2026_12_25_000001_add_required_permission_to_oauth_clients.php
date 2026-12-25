<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->string('required_permission')->nullable();
        });

        DB::table('permissions')->insertOrIgnore([
            'name' => 'ludoistic',
            'label' => 'Ludoistic',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The permission stays, so that people don't lose it if this is run again.
     */
    public function down(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropColumn('required_permission');
        });
    }
};
