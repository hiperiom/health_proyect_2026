<?php

namespace App\Actions\Fortify;

use App\Concerns\ProfileValidationRules;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->registrationPasswordRules(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $patientRole = Role::query()->firstOrCreate(
                ['slug' => 'paciente'],
                ['name' => 'Paciente']
            );

            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
                'status' => UserStatus::Active,
                'password_updated' => true,
                'active_role_id' => $patientRole->id,
                'requires_profile_completion' => true,
            ]);

            $user->roles()->syncWithoutDetaching([$patientRole->id]);

            return $user;
        });
    }

    /**
     * Get the validation rules used for self-registration passwords.
     *
     * @return array<int, Password|ValidationRule|array<mixed>|string>
     */
    private function registrationPasswordRules(): array
    {
        $rule = Password::min(8)
            ->mixedCase()
            ->numbers()
            ->symbols();

        if (app()->isProduction()) {
            $rule->uncompromised();
        }

        return ['required', 'string', $rule, 'confirmed'];
    }
}
