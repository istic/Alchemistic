<?php

namespace App\Actions\Invitations;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AcceptInvitation
{
    /**
     * Turn an invitation into an account, or return null if its link no longer works.
     *
     * @param  array{name: string, username: string, password: string}  $details
     */
    public function accept(string $token, array $details): ?User
    {
        return DB::transaction(function () use ($token, $details): ?User {
            $invitation = Invitation::findUsable($token, lock: true);

            if ($invitation === null) {
                return null;
            }

            $user = User::create([
                'name' => $details['name'],
                'username' => $details['username'],
                'email' => $invitation->email,
                'password' => $details['password'],
            ]);

            $user->markEmailAsVerified();
            $user->permissions()->attach($invitation->permissions()->pluck('permissions.id'));
            $invitation->delete();

            return $user;
        });
    }
}
