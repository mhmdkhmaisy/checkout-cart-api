<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The Discord messages an update was posted as on one live webhook (latest post only).
 */
class UpdateDiscordPost extends Model
{
    protected $fillable = [
        'update_id',
        'webhook_id',
        'message_ids',
        'last_action',
        'first_sent_at',
        'last_sent_at',
    ];

    protected $casts = [
        'message_ids' => 'array',
        'first_sent_at' => 'datetime',
        'last_sent_at' => 'datetime',
    ];

    /** The update (not named update(), which is Eloquent's save method). */
    public function newsUpdate()
    {
        return $this->belongsTo(Update::class, 'update_id');
    }

    public function webhook()
    {
        return $this->belongsTo(Webhook::class);
    }
}
