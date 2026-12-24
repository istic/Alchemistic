<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'admin', 'label' => 'Admin'],
            ['name' => 'sftp_access', 'label' => 'SFTP Access'],
            ['name' => 'imap_access', 'label' => 'IMAP Access'],
            ['name' => 'helpdesk_admin', 'label' => 'Helpdesk Admin'],
            ['name' => 'helpdesk_istic', 'label' => 'Helpdesk: General inbox'],
            ['name' => 'helpdesk_bloom', 'label' => 'Helpdesk: Bloom'],
            ['name' => 'helpdesk_alchemistic', 'label' => 'Helpdesk: Alchemistic'],
            ['name' => 'helpdesk_dud', 'label' => 'Helpdesk: Death Unto Darkness'],
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission['name']], $permission);
        }
    }
}
