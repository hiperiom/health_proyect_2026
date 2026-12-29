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
     * @return array{user: User, passwordSetupSent: bool}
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
    public function storePhoto(User $user, UploadedFile $photo, ?User $actor = null): array;

    /**
     * @return array{error: string|null}
     */
    public function destroyPhoto(User $user, ?User $actor = null): array;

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
     * @return array{error: string|null}
     */
    public function assignPermissions(User $user, array $permissionIds, ?User $actor = null): array;

    /**
     * @param  array<int, int|string>  $roleIds
     * @return array{error: string|null}
     */
    public function assignRoles(User $target, array $roleIds, ?User $actor): array;
}
