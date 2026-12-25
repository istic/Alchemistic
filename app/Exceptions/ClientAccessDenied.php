<?php

namespace App\Exceptions;

use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Someone tried to sign in to a service they don't have the permission for.
 */
class ClientAccessDenied extends HttpException
{
    public function __construct(public readonly string $clientName)
    {
        parent::__construct(403, "You don't have access to {$clientName}.");
    }

    public function render(): Response
    {
        return response()->view('oauth.no-access', ['clientName' => $this->clientName], 403);
    }
}
