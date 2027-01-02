<?php

namespace App\Services\Access;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sets what people can do on each Ludoistic site, through
 * contrib/wordpress/alchemistic-access.php, which has to be installed there.
 */
class Ludoistic implements ManagedService
{
    public function key(): string
    {
        return 'ludoistic';
    }

    public function label(): string
    {
        return 'Ludoistic';
    }

    public function permission(): string
    {
        return 'ludoistic';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.ludoistic.api_secret'));
    }

    public function resources(): array
    {
        return Cache::remember('ludoistic-sites', 60, function (): array {
            $sites = $this->send(
                fn (PendingRequest $request): Response => $request->get('/sites'),
                fn (mixed $answer): bool => is_array($answer) && array_is_list($answer) && collect($answer)->every(fn (mixed $site): bool => isset($site['id'], $site['name'], $site['url'])),
            );

            return collect($sites)->mapWithKeys(fn (array $site): array => [
                $site['id'] => $site['name'].' ('.Str::of($site['url'])->after('://')->rtrim('/').')',
            ])->all();
        });
    }

    public function roles(): array
    {
        return [
            'subscriber' => __('Subscriber'),
            'contributor' => __('Contributor'),
            'author' => __('Author'),
            'editor' => __('Editor'),
            'administrator' => __('Administrator'),
        ];
    }

    public function rolesFor(User $user): array
    {
        return $this->send(
            fn (PendingRequest $request): Response => $request->get("/users/{$user->getKey()}/roles", $user->hasVerifiedEmail() ? ['email' => $user->email] : []),
            $this->hasRoles(...),
        )['roles'];
    }

    public function setRole(User $user, string $resourceId, ?string $role): void
    {
        if ($role !== null && ! $user->hasVerifiedEmail()) {
            throw new ServiceRequestFailed(__('Their email address needs to be verified first.'));
        }

        $this->send(
            fn (PendingRequest $request): Response => $request->post("/users/{$user->getKey()}/roles", [
                'site' => (int) $resourceId,
                'role' => $role,
                ...$user->hasVerifiedEmail() ? [
                    'email' => $user->email,
                    'username' => $user->preferredUsername(),
                    'name' => $user->name,
                ] : [],
            ]),
            fn (mixed $answer): bool => $this->hasRoles($answer) && ($answer['roles'][$resourceId] ?? null) === $role,
        );
    }

    public function endSessions(User $user): void
    {
        $this->send(
            fn (PendingRequest $request): Response => $request->post("/users/{$user->getKey()}/logout"),
            fn (mixed $answer): bool => isset($answer['ended']),
        );
    }

    private function hasRoles(mixed $answer): bool
    {
        return is_array($answer) && is_array($answer['roles'] ?? null);
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @param  callable(mixed): bool  $isExpected  Whether the answer is from our plugin, and not a maintenance page, say
     * @return array<int|string, mixed>
     *
     * @throws ServiceRequestFailed
     */
    private function send(callable $request, callable $isExpected): array
    {
        try {
            $response = $request(Http::baseUrl(config('services.ludoistic.api_url'))
                ->withHeader('X-Alchemistic-Secret', config('services.ludoistic.api_secret'))
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(5));
        } catch (ConnectionException $exception) {
            throw $this->unreachable($exception);
        }

        if ($response->successful() && $isExpected($response->json())) {
            return $response->json();
        }

        $refusedByPlugin = in_array($response->status(), [400, 404, 409], true)
            && str_starts_with((string) $response->json('code'), 'alchemistic_');

        throw $refusedByPlugin
            ? new ServiceRequestFailed((string) $response->json('message'), previous: $response->toException())
            : $this->unreachable($response->toException());
    }

    private function unreachable(?Throwable $previous): ServiceRequestFailed
    {
        return new ServiceRequestFailed(__('Could not reach :service.', ['service' => $this->label()]), previous: $previous);
    }
}
