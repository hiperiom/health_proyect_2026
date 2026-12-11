<?php

namespace App\Models;

use Database\Factories\HomeCareMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $home_care_conversation_id
 * @property int $sender_user_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property-read HomeCareConversation $conversation
 * @property-read User $sender
 */
#[Fillable(['home_care_conversation_id', 'sender_user_id', 'body'])]
class HomeCareMessage extends Model
{
    /** @use HasFactory<HomeCareMessageFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<HomeCareConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(HomeCareConversation::class, 'home_care_conversation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }
}
