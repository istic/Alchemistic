# Service Access Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let admins see and set each person's role on each Ludoistic site from Alchemistic, including while inviting them, through a module other services can join.

**Architecture:** Each service is a class implementing `ManagedService`, listed in `config/access.php`. The admin screens only know that interface. Ludoistic's class calls a small REST API that we add to WordPress as a must-use plugin. Roles are read from and written to WordPress live, so Alchemistic keeps no copy except roles waiting for an invited person to have an account.

**Tech Stack:** Laravel 12, Livewire 4, Flux UI Free 2, Pest 4, WordPress multisite with OpenID Connect Generic.

**Spec:** [Ticket 86](https://github.com/istic/Alchemistic/issues/86), plus the decisions below, which settle the questions it leaves open.

## Decisions

| Question in the ticket | Decision | Why |
|---|---|---|
| How to reach WordPress | Our own must-use plugin, with a shared secret | Needs no network admin login, and uses WordPress's functions instead of its tables. We already ship one this way. |
| Which side is in charge | WordPress. Alchemistic shows and changes what is there | With no second copy, a role changed in WordPress simply shows up. Nothing gets overwritten. |
| People who haven't signed in | Setting a role creates their WordPress account | The sign-in plugin links it at first sign-in by verified email, as it does for existing accounts. |
| Removing access | Losing `ludoistic` ends their WordPress sessions and keeps their roles | They can't sign in again through Alchemistic, and giving the permission back restores everything. |

Not included: Optimistic, SigNoz and Matomo themselves, network (super) admins, creating sites, and WordPress passwords or application passwords, which Alchemistic doesn't control.

## Global Constraints

- No new Composer or npm dependencies. Production has no queue worker, so use `defer()`, not queued jobs.
- New code outside `app/Services/Access/Ludoistic.php`, config and docs must not mention Ludoistic or WordPress.
- Roles are exactly `administrator`, `editor`, `author`, `contributor`, `subscriber`.
- WordPress API base: `https://ludoistic.com/wp-json/alchemistic/v1`. Secret header: `X-Alchemistic-Secret`. WordPress constant: `ALCHEMISTIC_API_SECRET`.
- HTTP timeouts: 3 seconds to connect, 5 in total. No automatic retries.
- People are identified to WordPress by `sub`, which is `(string) $user->getKey()`.
- Everything here is admin only. Each Livewire component checks that in `boot()`, as `⚡users.blade.php` does.
- Follow `CLAUDE.md`: activate its Livewire, Flux and Pest skills, and run Pint before each commit. Commands below use Sail. In a cloud container, run the same Artisan commands in the `php:8.4-cli` image with `OTEL_SDK_DISABLED=true`.

## Review Focus

1. **WordPress is down, or answers 200 with an HTML page:** show an error, never "No access" for every site (Tasks 2, 3).
2. **A role we don't list, such as `shop_manager`:** show it as it is, and don't change it unless the admin does (Task 3).
3. **A WordPress account with the same email already belongs to someone else's `sub`:** refuse, don't take it over (Task 1).
4. **A site is deleted between inviting and accepting:** the account is still created, and the admin can discard the waiting role (Tasks 4, 5).
5. **An admin loses `ludoistic` but is still an admin:** they still have access, so don't sign them out (Task 6).

## File Structure

| File | Responsibility |
|---|---|
| `contrib/wordpress/alchemistic-access.php` | WordPress side of the API |
| `app/Services/Access/ManagedService.php` | Interface every service implements |
| `app/Services/Access/ServiceRegistry.php` | Finds the configured services |
| `app/Services/Access/ServiceRequestFailed.php` | The one exception services throw |
| `app/Services/Access/Ludoistic.php` | Calls the WordPress API |
| `config/access.php` | List of service classes |
| `resources/views/pages/admin/⚡service-access.blade.php` | One person's roles on one service |
| `app/Models/PendingServiceRole.php` | A role waiting to be applied |
| `app/Actions/Access/ApplyPendingServiceRoles.php` | Applies waiting roles |
| `app/Actions/Access/EndServiceSessions.php` | Signs someone out of services |
| `app/Observers/UserObserver.php` | Signs people out when their account is deleted |

---

### Task 1: WordPress API

**Files:**
- Create: `contrib/wordpress/alchemistic-access.php`
- Modify: `docs/oauth-clients.md` (WordPress section)

**Interfaces:**
- Produces, under `/wp-json/alchemistic/v1`:

| Request | Body or query | 200 response |
|---|---|---|
| `GET /sites` | none | `[{"id":3,"name":"Chess","url":"https://chess.ludoistic.com/"}]` |
| `GET /users/{sub}/roles` | `email` (optional) | `{"roles":{"3":"editor"}}`, or `{"roles":{}}` if there is no account |
| `POST /users/{sub}/roles` | `site` (int), `role` (string or null), `email`, `username`, `name` | `{"roles":{…}}` after the change |
| `POST /users/{sub}/logout` | none | `{"ended":true}`, or `false` if there is no account |

Errors use `WP_Error`: 401 wrong or missing secret, 400 unknown role, 404 unknown site, 409 account conflict.

- [ ] **Step 1: Write the plugin**

Copy the header style and multisite guard from `ludoistic-login-relay.php`. These points aren't free choices:

- **Secret:** the `permission_callback` on every route compares `X-Alchemistic-Secret` to `ALCHEMISTIC_API_SECRET` with `hash_equals`, and refuses if the constant is missing or empty.
- **Caching:** every response sends `Cache-Control: no-store`.
- **Sites:** leave out archived, deleted and spam sites, and don't stop at `get_sites()`'s default limit of 100.
- **Roles:** a person's role is the first one they hold on each site. Return any role name, including ones we don't list.
- **Finding an account** uses this order, in `alchemistic_find_user(string $sub, ?string $email): WP_User|WP_Error|null`:
  1. Network-wide user meta `alchemistic_user_id` equal to `$sub`.
  2. Any user meta whose key ends in `openid-connect-generic-subject-identity` and whose value is exactly `$sub`. The sign-in plugin adds a site prefix to this key since 3.10.4, so match the end of the key with `$wpdb`.
  3. The email address. Compare again in PHP with `strtolower`, because MySQL treats `josé@` and `jose@` as equal. If the addresses differ, or the account holds a different `sub` under either key, return the 409 error.
- **Remembering the link:** save `alchemistic_user_id` when a role is set, and also on the sign-in plugin's `openid-connect-generic-user-create` and `openid-connect-generic-update-user-using-current-claim` actions. Both pass the `WP_User` and the claim, which holds `sub`.
- **Setting a role:** validate the site and role before creating anything. Create a missing account with `wp_insert_user`, as a `subscriber` on the main site with a random password. Clean the username with `sanitize_user($username, true)` and add 2, 3 and so on if it's taken. Then call `add_user_to_blog`. If the person isn't on the main site, add them there as `subscriber`, because Alchemistic's link opens My Sites there.
- **Removing a role** (`role` is null): call `remove_user_from_blog`. Never create an account for this, and don't add them back to the main site.
- **Logout:** `WP_Session_Tokens::get_instance($id)->destroy_all()`.

- [ ] **Step 2: Check it on a throwaway multisite**

The repository has no WordPress tests, so do as PR 88 did: run WordPress multisite in Docker with OpenID Connect Generic, this plugin and the relay. Create three sites: main, `3` and `4`. Call the API with `curl` and confirm each line:

| Check | Expected |
|---|---|
| No secret, wrong secret, and constant not defined | 401 each time |
| `GET /sites` with one site archived | The archived site is missing |
| Set `editor` on site 3 for an unknown `sub` | Account created, `editor` on 3, `subscriber` on main |
| That person then signs in through Alchemistic | Same account, still `editor`, no duplicate |
| Set `role: null` on site 3 | Gone from 3, still on main, their posts kept |
| Set a role by email on an account holding another `sub` | 409, and the account is unchanged |
| `josé@example.com` when only `jose@example.com` exists | 409, and `jose@` is not linked. WordPress can't hold both addresses |
| Unknown role, then unknown site, for an unknown `sub` | 400, then 404, and no account created |
| `POST /users/{sub}/logout` while signed in | The next page load asks them to sign in |

Keep the results for the pull request description.

- [ ] **Step 3: Document it**

In `docs/oauth-clients.md`, add a step for copying the plugin to `wp-content/mu-plugins`, defining `ALCHEMISTIC_API_SECRET` in `wp-config.php` (generate it with `openssl rand -hex 32`), and setting `LUDOISTIC_API_SECRET` to the same value in Alchemistic. Correct the sentences saying roles are only set in WordPress. Say that WordPress passwords and application passwords still work after `ludoistic` is removed unless they're removed in WordPress.

- [ ] **Step 4: Commit**

```bash
git add contrib/wordpress/alchemistic-access.php docs/oauth-clients.md
git commit -m "Add a WordPress API for managing site roles"
```

---

### Task 2: Service module and Ludoistic client

**Files:**
- Create: `app/Services/Access/ManagedService.php`, `ServiceRegistry.php`, `ServiceRequestFailed.php`, `Ludoistic.php`
- Create: `config/access.php`, `tests/Fakes/FakeService.php`
- Modify: `config/services.php`, `.env.example`
- Test: `tests/Feature/Access/LudoisticTest.php`, `tests/Feature/Access/ServiceRegistryTest.php`

**Interfaces:**
- Consumes: the API in Task 1.
- Produces:

```php
interface ManagedService
{
    public function key(): string;            // 'ludoistic'
    public function label(): string;          // 'Ludoistic'
    public function permission(): string;     // 'ludoistic'
    public function isConfigured(): bool;

    /** @return array<int|string, string> Resource id => label */
    public function resources(): array;

    /** @return array<string, string> Role => label, lowest first */
    public function roles(): array;

    /** @return array<int|string, string> Resource id => role, only where they have one */
    public function rolesFor(User $user): array;

    /** Null removes their access to the resource. */
    public function setRole(User $user, string $resourceId, ?string $role): void;

    public function endSessions(User $user): void;
}

class ServiceRegistry
{
    /** @return Collection<string, ManagedService> Configured services by key */
    public function all(): Collection;

    /** @return Collection<string, ManagedService> Those whose permission they have, or all for admins */
    public function availableTo(User $user): Collection;
}

class ServiceRequestFailed extends RuntimeException {}  // its message is safe to show an admin
```

`resources()` and the last three methods may throw `ServiceRequestFailed`. A service with no sites returns itself as its only resource.

`FakeService` has key, permission and label `fake`/`fake`/`Fake`, resources `['1' => 'One', '2' => 'Two']`, roles `['viewer' => 'Viewer', 'editor' => 'Editor']`, and public properties `array $held` (user id => resource id => role), `array $ended` (user ids) and `?ServiceRequestFailed $failure`, which every remote method throws when set. Tests use it with `config(['access.services' => [FakeService::class]])` and `app()->instance(FakeService::class, $fake)`.

- [ ] **Step 1: Write the failing client tests**

In `beforeEach`, set `services.ludoistic.api_secret` to `test-secret` and call `Http::preventStrayRequests()`.

```php
test('it lists sites with their addresses', function () {
    Http::fake(['https://ludoistic.com/wp-json/alchemistic/v1/sites' => Http::response([
        ['id' => 1, 'name' => 'Ludoistic', 'url' => 'https://ludoistic.com/'],
        ['id' => 3, 'name' => 'Chess', 'url' => 'https://ludoistic.com/chess/'],
    ])]);

    expect(app(Ludoistic::class)->resources())
        ->toBe([1 => 'Ludoistic (ludoistic.com)', 3 => 'Chess (ludoistic.com/chess)']);
    Http::assertSent(fn (Request $request) => $request->hasHeader('X-Alchemistic-Secret', 'test-secret'));
});

test('it sends what WordPress needs to create an account', function () {
    Http::fake(['*' => Http::response(['roles' => ['3' => 'editor']])]);
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'username' => 'ada', 'email' => 'ada@example.test']);

    app(Ludoistic::class)->setRole($user, '3', 'editor');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && str_ends_with($request->url(), "/users/{$user->id}/roles")
        && $request->data() === ['site' => 3, 'role' => 'editor', 'email' => 'ada@example.test', 'username' => 'ada', 'name' => 'Ada Lovelace']);
});

test('an unverified address is never used to find or create an account', function () {
    Http::fake(['*' => Http::response(['roles' => []])]);
    $user = User::factory()->unverified()->create();

    expect(app(Ludoistic::class)->rolesFor($user))->toBe([]);
    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'email'));

    expect(fn () => app(Ludoistic::class)->setRole($user, '3', 'editor'))
        ->toThrow(ServiceRequestFailed::class, 'Their email address needs to be verified first.');
    Http::assertSentCount(1);
});

test('an answer that is not ours counts as a failure', function (Closure $response) {
    Http::fake(['*' => $response]);

    expect(fn () => app(Ludoistic::class)->rolesFor(User::factory()->create()))
        ->toThrow(ServiceRequestFailed::class, 'Could not reach Ludoistic.');
})->with([
    'a web page' => [fn () => Http::response('<html>Maintenance</html>')],
    'a server error' => [fn () => Http::response('', 500)],
    'no connection' => [fn () => throw new ConnectionException('timed out')],
]);

test('it passes on why WordPress refused', function () {
    Http::fake(['*' => Http::response(['code' => 'conflict', 'message' => 'That account belongs to someone else.'], 409)]);

    expect(fn () => app(Ludoistic::class)->setRole(User::factory()->create(), '3', 'editor'))
        ->toThrow(ServiceRequestFailed::class, 'That account belongs to someone else.');
});
```

Add tests that `rolesFor` returns `[3 => 'shop_manager']` unchanged, that `setRole` with null sends `'role' => null`, and that `endSessions` posts to `/users/{id}/logout`.

- [ ] **Step 2: Write the failing registry tests**

With `FakeService`: `availableTo` returns key `fake` for someone with the `fake` permission and for an admin, and nothing for anyone else. With `Ludoistic` and a null secret, `all()` is empty.

- [ ] **Step 3: Run them and see them fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Access`
Expected: FAIL, class not found

- [ ] **Step 4: Implement**

- `config/access.php` returns `['services' => [App\Services\Access\Ludoistic::class]]`.
- `services.ludoistic` gains `'api_url' => env('LUDOISTIC_API_URL', 'https://ludoistic.com/wp-json/alchemistic/v1')` and `'api_secret' => env('LUDOISTIC_API_SECRET')`. `isConfigured()` is true when the secret is filled.
- Cache `resources()` for 60 seconds, because the invite form asks on each update. Never cache a failure.
- A 400, 404 or 409 with a JSON `message` shows that message. Everything else, including a 200 without the expected JSON shape, is `Could not reach Ludoistic.`. Keep the original as the previous exception.

- [ ] **Step 5: Run them again**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Access`
Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services/Access config .env.example tests
git commit -m "Add a module for managing access to other services"
```

---

### Task 3: Roles on the users page

**Files:**
- Create: `resources/views/pages/admin/⚡service-access.blade.php`
- Modify: `resources/views/pages/admin/⚡users.blade.php` (replace the "Future services go here" comment)
- Test: `tests/Feature/Admin/ServiceAccessTest.php`

**Interfaces:**
- Consumes: `ServiceRegistry`, `ManagedService`, `FakeService`.
- Produces: Livewire component `pages::admin.service-access`, with locked `User $user` and `string $serviceKey`, and public `array $roles` (resource id => role, `''` for no access) and `string $error`.

- [ ] **Step 1: Write the failing tests**

`beforeEach` signs in an admin, registers a `FakeService` as `$this->service`, and creates `$this->person` with the `fake` permission.

```php
test('an admin sees and changes roles', function () {
    $this->service->held[$this->person->id] = ['1' => 'viewer'];

    Livewire::test('pages::admin.service-access', ['user' => $this->person, 'serviceKey' => 'fake'])
        ->assertSet('roles', [1 => 'viewer', 2 => ''])
        ->set('roles.2', 'editor')
        ->set('roles.1', '')
        ->assertSet('error', '');

    expect($this->service->held[$this->person->id])->toBe([2 => 'editor']);
});

test('a failed change shows why and puts the old role back', function () {
    $this->service->held[$this->person->id] = ['1' => 'viewer'];
    $page = Livewire::test('pages::admin.service-access', ['user' => $this->person, 'serviceKey' => 'fake']);
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    $page->set('roles.1', 'editor')->assertSee('Could not reach Fake.')->assertSet('roles.1', 'viewer');
});

test('roles are not shown when the service cannot be reached', function () {
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    Livewire::test('pages::admin.service-access', ['user' => $this->person, 'serviceKey' => 'fake'])
        ->assertSee('Could not reach Fake.')
        ->assertDontSee('No access');
});

test('a role we do not list is shown as it is', function () {
    $this->service->held[$this->person->id] = ['1' => 'shop_manager'];

    Livewire::test('pages::admin.service-access', ['user' => $this->person, 'serviceKey' => 'fake'])
        ->assertSeeHtml('value="shop_manager"');
});
```

Also test that:
- setting an unknown role, or a role on unknown resource `9`, returns an error and leaves `held` unchanged
- someone who stops being an admin gets a 403 from `set('roles.1', 'editor')`, with `held` unchanged
- an unknown service key gives a 404
- on `pages::admin.users`, with `Livewire::withoutLazyLoading()`, selecting someone with the `fake` permission shows `Fake`, and selecting someone without it doesn't

- [ ] **Step 2: Run them and see them fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Admin/ServiceAccessTest.php`
Expected: FAIL, component not found

- [ ] **Step 3: Implement the component**

- Load resources and roles in `mount`, and keep a locked copy of the saved roles to return to after a failure. Save in `updatedRoles(string $role, string $resourceId)`.
- Show one `flux:select` per resource, with `wire:model.live`, `No access` first and then the service's roles. If the current role isn't listed, add it as an option using its own name.
- In `⚡users.blade.php`, loop over `availableTo($user)` and show each component with `lazy` and a `wire:key` made from the service and user, so a slow service doesn't hold up the page.

- [ ] **Step 4: Run the admin tests**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Admin`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add resources/views/pages/admin tests/Feature/Admin
git commit -m "Show and set service roles on the users page"
```

---

### Task 4: Roles waiting for an account

**Files:**
- Create: `app/Models/PendingServiceRole.php`, its factory, and a `create_pending_service_roles_table` migration
- Create: `app/Actions/Access/ApplyPendingServiceRoles.php`
- Modify: `app/Models/Invitation.php`, `app/Models/User.php`, `app/Actions/Invitations/AcceptInvitation.php`, `resources/views/pages/admin/⚡service-access.blade.php`
- Test: `tests/Feature/Access/PendingServiceRoleTest.php`

**Interfaces:**
- Consumes: `ServiceRegistry::all()`, `ManagedService::setRole()`, the component from Task 3.
- Produces:
  - Table `pending_service_roles`: `id`, nullable `invitation_id` and `user_id` (both cascade on delete), strings `service`, `resource_id`, `resource_label`, `role`, and timestamps. Unique on `invitation_id, service, resource_id` and on `user_id, service, resource_id`.
  - `Invitation::pendingServiceRoles(): HasMany` and `User::pendingServiceRoles(): HasMany`.
  - `ApplyPendingServiceRoles::apply(User $user): ?ServiceRequestFailed`, which returns the last failure or null.
  - Component actions `retryPending(): void` and `discardPending(int $id): void`.

- [ ] **Step 1: Write the failing tests**

Use `$this->withoutDefer()` and a `FakeService`. Each test starts from an invitation with the `fake` permission and a waiting `editor` role on resource `1`.

| Test name | Assertions |
|---|---|
| `accepting an invitation gives the roles that came with it` | `held[$user->id]` is `[1 => 'editor']`, and the table is empty |
| `an account is still created when the service cannot be reached` | With `failure` set: the user exists, one row has their `user_id` and a null `invitation_id`, and `ServiceRequestFailed` is reported (`Exceptions::fake()`) |
| `one failed role does not stop the others` | Resource `9` fails as unknown, `1` is applied, and only the row for `9` is left |
| `an admin can try again` | The component shows `Waiting` and `One`. After clearing `failure` and calling `retryPending`, the role is held and the table is empty |
| `an admin can discard a waiting role` | `discardPending($id)` deletes it. Another person's row id gives a 404 and stays |
| `setting a role by hand replaces the waiting one` | `set('roles.1', 'viewer')` deletes the row, and a later `apply()` leaves `viewer` |
| `rescinding an invitation removes its waiting roles` | The table is empty |

Make `FakeService::setRole` throw `ServiceRequestFailed` for a resource it doesn't have.

- [ ] **Step 2: Run them and see them fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Access/PendingServiceRoleTest.php`
Expected: FAIL, class `PendingServiceRole` not found

- [ ] **Step 3: Implement**

- In `AcceptInvitation`, move the rows to the new user inside the transaction, before the invitation is deleted. Call `apply()` through `defer()` after the transaction commits, so a slow service can't hold up or undo the account.
- `apply()` deletes each row once its role is set, reports each failure and carries on. It leaves rows for services that are no longer configured.
- In the component, list waiting roles for this service above the selects, with **Try again** and **Discard**. They must still show when the service can't be reached.

- [ ] **Step 4: Run the related tests**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Access tests/Feature/Admin tests/Feature/InvitationTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app database resources tests
git commit -m "Apply service roles when an invitation is accepted"
```

---

### Task 5: Roles on invitations

**Files:**
- Modify: `resources/views/pages/admin/⚡users.blade.php`
- Test: `tests/Feature/Admin/InviteServiceRolesTest.php`

**Interfaces:**
- Consumes: `ServiceRegistry::all()`, `Invitation::pendingServiceRoles()`.
- Produces: public `array $inviteRoles` on the users page, as service key => resource id => role.

- [ ] **Step 1: Write the failing tests**

```php
test('an invitation can carry service roles', function () {
    Livewire::test('pages::admin.users')
        ->set('showInviteForm', true)
        ->assertDontSee('Two')
        ->set('inviteEmail', 'ada@example.test')
        ->set('invitePermissions', [(string) $this->permission->id])
        ->assertSee('Two')
        ->set('inviteRoles.fake.2', 'editor')
        ->call('inviteUser')
        ->assertHasNoErrors()
        ->assertSee('Two: Editor');

    $this->assertDatabaseHas('pending_service_roles', [
        'service' => 'fake', 'resource_id' => '2', 'resource_label' => 'Two', 'role' => 'editor', 'user_id' => null,
    ]);
});
```

Also test that:
- choosing a role and then unticking the permission sends the invitation with no waiting roles
- ticking only `admin` shows the service too, because admins can use every service
- role `owner`, or resource `9`, gives an error on `inviteRoles` and creates no invitation
- a role left as `''` saves nothing
- with `failure` set, the form shows `Could not reach Fake.`, and an invitation without roles can still be sent

- [ ] **Step 2: Run them and see them fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Admin/InviteServiceRolesTest.php`
Expected: FAIL, `Two` not seen

- [ ] **Step 3: Implement**

Make the permissions group `wire:model.live`. Under it, show the same role selects as Task 3 for each service the ticked permissions open. Check choices against `resources()` and `roles()`, and save them in the transaction that creates the invitation. In the pending invitations table, show each as a badge reading `{resource_label}: {role label}`. Eager load them. Reset `inviteRoles` along with the other form fields.

- [ ] **Step 4: Run the related tests**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Admin tests/Feature/InvitationTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add resources/views/pages/admin tests/Feature/Admin
git commit -m "Choose service roles when inviting someone"
```

---

### Task 6: End sessions when access is removed

**Files:**
- Create: `app/Actions/Access/EndServiceSessions.php`, `app/Observers/UserObserver.php`
- Modify: `resources/views/pages/admin/⚡users.blade.php` (`togglePermission`), `app/Providers/AppServiceProvider.php`, `docs/oauth-clients.md`
- Test: `tests/Feature/Access/EndServiceSessionsTest.php`

**Interfaces:**
- Consumes: `ServiceRegistry::availableTo()`, `ManagedService::endSessions()`.
- Produces: `EndServiceSessions::end(User $user, Collection $services): ?ServiceRequestFailed`, which reports each failure, carries on, and returns the last one or null.

- [ ] **Step 1: Write the failing tests**

| Test name | Assertions |
|---|---|
| `losing a permission signs the person out of its service` | `togglePermission` off: `ended` is `[$person->id]`, and `held` is unchanged |
| `gaining a permission signs nobody out` | `ended` is `[]` |
| `an admin who loses the permission stays signed in` | They keep `admin`: `ended` is `[]` |
| `someone who loses admin is signed out if nothing else gives access` | Without the `fake` permission: `ended` holds their id |
| `the permission is removed even if the service cannot be reached` | The permission is gone, and the page shows `They may still be signed in. Could not reach Fake.` |
| `deleting an account signs the person out` | `ended` holds their id, and the user is gone |
| `an account can be deleted when the service cannot be reached` | The user is gone, and the failure is reported |

- [ ] **Step 2: Run them and see them fail**

Run: `vendor/bin/sail artisan test --compact tests/Feature/Access/EndServiceSessionsTest.php`
Expected: FAIL, `ended` is empty

- [ ] **Step 3: Implement**

In `togglePermission`, compare `availableTo($user)` before and after the change, with the `permissions` relation reloaded in between, and end sessions for services only in the first. Show a failure in a danger callout, like `invitationError`. `UserObserver::deleting` ends sessions for every service available to them. Register it beside `SftpUserObserver`. Update the sentence in `docs/oauth-clients.md` saying a removed permission doesn't end sessions: it now does for services in `config/access.php`.

- [ ] **Step 4: Run Pint, then the whole suite once**

Run: `vendor/bin/sail bin pint --dirty --format agent`, then `vendor/bin/sail artisan test --compact`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app resources docs tests
git commit -m "Sign people out of services they can no longer use"
```

---

## Going live

Order matters only in that the secret comes last, because nothing appears in Alchemistic until it is set:

1. Copy `alchemistic-access.php` to Ludoistic's `wp-content/mu-plugins` and define `ALCHEMISTIC_API_SECRET`.
2. Release Alchemistic. The deployment runs the migration.
3. Set `LUDOISTIC_API_SECRET` in production's environment, which is managed in `aquarion/autopelago`, and restart.
