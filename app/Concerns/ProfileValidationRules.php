<?php

namespace App\Concerns;

use App\Models\User;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, \Illuminate\Contracts\Validation\Rule|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, \Illuminate\Contracts\Validation\Rule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate usernames. Any name made by User::usernameFromName() fits.
     *
     * @return array<int, \Illuminate\Contracts\Validation\Rule|array<mixed>|string>
     */
    protected function usernameRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'max:50',
            'regex:/^(?=.*[A-Za-z0-9])[A-Za-z0-9 _.-]+$/D',
            function (string $attribute, mixed $value, Closure $fail) use ($userId): void {
                $isTaken = User::query()
                    ->whereRaw('lower(username) = ?', [Str::lower($value)])
                    ->when($userId, fn ($query) => $query->whereKeyNot($userId))
                    ->exists();

                if ($isTaken) {
                    $fail('validation.unique')->translate();
                }
            },
        ];
    }

    /**
     * Tidy a username from a form, using the person's name if they left it blank.
     */
    protected function usernameOrDefault(string $username, string $name): string
    {
        return Str::squish($username) ?: User::usernameFromName($name);
    }

    /**
     * @return array<string, string>
     */
    protected function usernameMessages(): array
    {
        return [
            'username.regex' => __('Use only unaccented letters, numbers, spaces, dots, dashes and underscores.'),
        ];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, \Illuminate\Contracts\Validation\Rule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}
