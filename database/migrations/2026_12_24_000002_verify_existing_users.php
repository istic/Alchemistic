<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Nobody was ever asked to verify their address, so treat everyone who
     * already has an account as verified.
     */
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    /**
     * Who was unverified before isn't kept, so there is nothing to restore.
     */
    public function down(): void {}
};
