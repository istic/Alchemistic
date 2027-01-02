<?php

namespace App\Actions\Invitations;

use App\Actions\Access\ApplyPendingServiceRoles;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

class AcceptInvitation
{
    public function __construct(private ApplyPendingServiceRoles $applyPendingServiceRoles) {}

    /**
     * Turn an invitation into an account, or return null if its link no longer works.
     *
     * @param  array{name: string, username: string, password: string}  $details
     */
    public function accept(string $token, array $details): ?User
    {
        $user = DB::transaction(function () use ($token, $details): ?User {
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
            $invitation->pendingServiceRoles()->update(['user_id' => $user->id, 'invitation_id' => null]);
            $invitation->delete();

            return $user;
        });

        if ($user !== null) {
            defer(fn () => $this->applyPendingServiceRoles->apply($user));
        }

        return $user;
    }
}
