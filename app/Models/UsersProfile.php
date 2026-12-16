<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Exceptions\InvalidUserProfileUserException;
use App\Support\AvatarCatalog;
use Carbon\CarbonInterface;
use Database\Factories\UsersProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property Nacionality|null $nacionality
 * @property string|null $dni
 * @property CarbonInterface|null $birth_date
 * @property Gender|null $gender
 * @property string|null $phone_mobile
 * @property int $user_id
 * @property-read User|null $user
 */
#[Fillable([
    'photo_path',
    'first_name',
    'last_name',
    'nacionality',
    'dni',
    'birth_date',
    'gender',
    'phone_mobile',
    'phone_landline',
    'state_id',
    'municipality_id',
    'parish_id',
    'address',
    'created_by_user_id',
    'user_id',
])]
class UsersProfile extends Model
{
    /** @use HasFactory<UsersProfileFactory> */
    use HasFactory;

    protected $table = 'users_profiles';

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'nacionality' => Nacionality::class,
            'gender' => Gender::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $usersProfile): void {
            if (empty($usersProfile->user_id)) {
                throw new InvalidUserProfileUserException('A user profile must be linked to a user.');
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<State, $this> */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /** @return BelongsTo<Municipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /** @return BelongsTo<Parish, $this> */
    public function parish(): BelongsTo
    {
        return $this->belongsTo(Parish::class);
    }

    /** @return Attribute<string|null, string|null> */
    protected function photoUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->photo_path) {
                return null;
            }

            if (AvatarCatalog::isPresetPath($this->photo_path)) {
                return '/'.ltrim($this->photo_path, '/');
            }

            return Storage::url($this->photo_path);
        });
    }
}
