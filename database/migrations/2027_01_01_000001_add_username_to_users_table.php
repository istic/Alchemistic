<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * People who already have an account get their display name as their username,
     * in the plain letters that apps were already being sent. If several people
     * share a name, the oldest account gets it and the others get a number.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique();
        });

        $taken = [];

        foreach (DB::table('users')->orderBy('id')->get(['id', 'name']) as $user) {
            $name = Str::of($user->name)
                ->ascii()
                ->replaceMatches('/[^A-Za-z0-9 _.-]/', '')
                ->squish()
                ->limit(50, '')
                ->trim()
                ->toString();

            if (! preg_match('/[A-Za-z0-9]/', $name)) {
                $name = 'user-'.$user->id;
            }

            $username = $name;

            for ($number = 2; isset($taken[Str::lower($username)]); $number++) {
                $username = rtrim(Str::substr($name, 0, 49 - strlen((string) $number))).' '.$number;
            }

            $taken[Str::lower($username)] = true;
            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
