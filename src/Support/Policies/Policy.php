<?php

declare(strict_types=1);

namespace RefactorCircus\Heckler\Support\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use RefactorCircus\Heckler\Support\Authorization\HecklerAbilities;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Policies\Policy as KeystonePolicy;

/**
 * Shared checks of Heckler's bundled policies: each asks a Heckler ability
 * (by the name in `heckler.abilities`) of the bound `Permissions`, and
 * every signed-in user holds every ability while
 * `heckler.authorization.enabled` is off.
 */
abstract class Policy extends KeystonePolicy
{
    /**
     * Whether the user holds the ability configured under
     * `heckler.abilities.{key}`. A user model that is not `Authenticatable`
     * holds none.
     */
    protected function holds(Model $user, string $key): bool
    {
        if (! $user instanceof Authenticatable) {
            return false;
        }

        return ! $this->authorizes() || $this->allowsAbility($user, HecklerAbilities::name($key));
    }

    /**
     * Whether `heckler.authorization.enabled` is on.
     */
    protected function authorizes(): bool
    {
        return app(PackageRegistry::class)->get('heckler')->authorizes();
    }
}
