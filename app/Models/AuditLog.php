<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use AppendOnly;

    protected $table = 'audit_log';

    public $timestamps = false;

    /** Kolom `timestamp` diisi DEFAULT CURRENT_TIMESTAMP oleh database. */
    protected $fillable = [
        'actor_user_id',
        'action',
        'object_table',
        'object_id',
        'result',
        'detail',
    ];

    protected function casts(): array
    {
        return [
            'timestamp' => 'datetime',
            'detail'    => 'array',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
