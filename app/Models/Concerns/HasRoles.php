<?php

namespace App\Models\Concerns;

/** Roles stored as one comma-separated string column (`role` on users, `roles` on service accounts). */
trait HasRoles
{
    abstract protected function roleString(): ?string;

    /** @return array<string> */
    public function getRoles(): array
    {
        return explode(',', (string) $this->roleString());
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->getRoles());
    }

    /** @param array<string> $rolesToCheck */
    public function hasAnyRole(array $rolesToCheck): bool
    {
        return ! empty(array_intersect($this->getRoles(), $rolesToCheck));
    }

    /** @param array<string> $requiredRoles */
    public function hasAllRoles(array $requiredRoles): bool
    {
        return empty(array_diff($requiredRoles, $this->getRoles()));
    }
}
