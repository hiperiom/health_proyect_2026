<?php

namespace App\Policies;

use App\Models\PatientDocument;
use App\Models\User;

class PatientDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('patient-dashboard.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, PatientDocument $document): bool
    {
        return $this->viewAny($user) && $document->patient_user_id === $user->id;
    }

    public function update(User $user, PatientDocument $document): bool
    {
        return $this->view($user, $document);
    }

    public function delete(User $user, PatientDocument $document): bool
    {
        return $this->view($user, $document);
    }
}
