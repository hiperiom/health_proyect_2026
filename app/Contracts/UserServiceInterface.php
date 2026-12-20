<?php

namespace App\Contracts;

use App\Models\User;
use Illuminate\Http\UploadedFile;

interface UserServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function editData(User $user, array $filters): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, temporaryPassword: string}
     */
    public function store(array $data, ?int $actorId): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array{error: string|null}
     */
    public function update(User $target, array $data, ?User $actor): array;

    public function emailExists(string $email, ?int $ignoreUserId = null): bool;

    public function dniExists(string $dni, ?int $ignoreUserId = null): bool;

    /**
     * @return array{error: string|null, photoUrl: string|null}
     */
    public function storePhoto(User $user, UploadedFile $photo): array;

    /**
     * @return array{error: string|null}
     */
    public function destroyPhoto(User $user): array;

    /**
     * @return array{error: string|null}
     */
    public function resetPassword(User $target, ?User $actor): array;

    /**
     * @return array{error: string|null}
     */
    public function destroy(User $target, ?User $actor): array;

    /**
     * @param  list<int>  $permissionIds
     */
    public function assignPermissions(User $user, array $permissionIds): void;

    /**
     * @param  array<int, int|string>  $roleIds
     * @return array{error: string|null}
     */
    public function assignRoles(User $target, array $roleIds, ?User $actor): array;
}
