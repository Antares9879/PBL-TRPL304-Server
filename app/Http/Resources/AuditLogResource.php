<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Item audit log. `actor` null untuk aksi sistem (actor_user_id NULL) atau login gagal tanpa akun.
 * `detail` sudah disanitasi AuditLogger (tanpa password/hash/token).
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $this->actor;

        return [
            'id' => $this->id,
            'timestamp' => $this->timestamp?->toIso8601String(),
            'event_type' => $this->event_type,
            'action' => $this->action,
            'object_table' => $this->object_table,
            'object_id' => $this->object_id,
            'result' => $this->result,
            'status_code' => $this->status_code,
            'actor_user_id' => $this->actor_user_id,
            'actor' => $actor === null ? null : [
                'id' => $actor->id,
                'nama' => $actor->nama,
                'email' => $actor->email,
            ],
            'route' => $this->route,
            'method' => $this->method,
            'ip_address' => $this->ip_address,
            'request_id' => $this->request_id,
            'detail' => $this->detail,
        ];
    }
}
