<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The helpdesk now keeps its own brands and admins. */
    private const array OLD = ['helpdesk_admin', 'helpdesk_istic', 'helpdesk_bloom', 'helpdesk_alchemistic', 'helpdesk_dud'];

    /**
     * Give everyone who holds an old helpdesk permission the one that replaces
     * them all, then remove the old ones.
     */
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'helpdesk',
            'label' => 'Helpdesk',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $helpdesk = DB::table('permissions')->where('name', 'helpdesk')->value('id');
        $old = DB::table('permissions')->whereIn('name', self::OLD)->pluck('id');
        $holders = DB::table('user_permissions')->whereIn('permission_id', $old)->distinct()->pluck('user_id');

        DB::table('user_permissions')->insertOrIgnore(
            $holders->map(fn (int $user) => ['user_id' => $user, 'permission_id' => $helpdesk])->all(),
        );
        DB::table('user_permissions')->whereIn('permission_id', $old)->delete();
        DB::table('permissions')->whereIn('id', $old)->delete();
    }

    /**
     * Who held which old permission isn't kept, so there is nothing to restore.
     */
    public function down(): void {}
};
