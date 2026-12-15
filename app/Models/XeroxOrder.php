<?php

namespace App\Models;

use Database\Factories\XeroxOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['user_id', 'requester_email', 'submission_key', 'lines', 'sent_at'])]
class XeroxOrder extends Model
{
    /** @use HasFactory<XeroxOrderFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
