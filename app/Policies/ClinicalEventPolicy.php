<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicalNoteType;
use App\Models\ClinicalNote;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ClinicalEventPolicy
{
    public function createMedicalNote(User $user, MedicalRecord $record, ?string $noteType = null): bool
    {
        $slug = $this->activeRoleSlug($user);

        if (! in_array($slug, [Role::SUPERUSER_SLUG, 'doctor'], true)) {
            return false;
        }

        if ($noteType !== null) {
            $parsed = ClinicalNoteType::tryFrom($noteType);
            if ($parsed !== null && $parsed->isNursingType() && $slug !== Role::SUPERUSER_SLUG) {
                return false;
            }
        }

        return in_array('clinical-notes.create-medical', $user->permissionSlugs(), true)
            || $slug === Role::SUPERUSER_SLUG;
    }

    public function createNursingNote(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        if (! in_array($slug, [Role::SUPERUSER_SLUG, 'enfermeria'], true)) {
            return false;
        }

        return in_array('clinical-notes.create-nursing', $user->permissionSlugs(), true)
            || $slug === Role::SUPERUSER_SLUG;
    }

    public function updateDraftNote(User $user, ClinicalNote $note): bool
    {
        if ($note->signed_at !== null) {
            return false;
        }

        $slug = $this->activeRoleSlug($user);
        if ($slug === Role::SUPERUSER_SLUG) {
            return true;
        }

        return (int) $note->author_user_id === (int) $user->id
            && in_array($slug, ['doctor', 'enfermeria'], true);
    }

    public function signNote(User $user, ClinicalNote $note): bool
    {
        if ($note->signed_at !== null) {
            return false;
        }

        $slug = $this->activeRoleSlug($user);
        if ($slug === Role::SUPERUSER_SLUG) {
            return true;
        }

        if ($note->note_type->isMedicalType()) {
            return $slug === 'doctor';
        }

        return $slug === 'enfermeria' && (int) $note->author_user_id === (int) $user->id;
    }

    public function recordVitals(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria'], true);
    }

    public function createPrescription(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor'], true);
    }

    public function orderDiagnostic(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor'], true);
    }

    public function updateDiagnostic(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria'], true);
    }

    public function validatePatientStudy(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor'], true);
    }

    public function releaseDiagnostic(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor'], true);
    }

    public function uploadPatientStudy(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        if ($slug !== 'paciente') {
            return false;
        }

        return (new MedicalRecordPolicy)->view($user, $record);
    }

    public function manageHistory(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor'], true);
    }

    public function manageAlerts(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria'], true);
    }

    public function createAdmissionOrProcedure(User $user, MedicalRecord $record): bool
    {
        $slug = $this->activeRoleSlug($user);

        return in_array($slug, [Role::SUPERUSER_SLUG, 'doctor'], true);
    }

    public function createAddendum(User $user, MedicalRecord $record, ?Model $amendable = null): bool
    {
        $slug = $this->activeRoleSlug($user);

        if (! in_array($slug, [Role::SUPERUSER_SLUG, 'doctor', 'enfermeria'], true)) {
            return false;
        }

        if ($amendable !== null) {
            if ($amendable->getAttribute('signed_at') === null) {
                return false;
            }

            if ($slug === 'enfermeria') {
                $authorRole = (string) ($amendable->getAttribute('author_role_slug') ?? '');
                $authorId = (int) ($amendable->getAttribute('author_user_id') ?? 0);

                return $authorRole === 'enfermeria' || $authorId === (int) $user->id;
            }
        }

        return true;
    }

    private function activeRoleSlug(User $user): ?string
    {
        $user->loadMissing('activeRole');

        return ($user->activeRole ?? $user->primaryRole())?->slug;
    }
}
