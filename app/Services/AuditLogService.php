<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogService
{
    public function record(
        ?User $actor,
        string $action,
        ?Model $subject = null,
        array $properties = [],
        ?Request $request = null,
    ): AuditLog {
        $safeProperties = $this->redact($properties);

        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'actor_role' => $actor?->getRoleNames()->first(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'properties' => $safeProperties,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function redact(array $properties): array
    {
        foreach (['password', 'password_confirmation', 'token', 'api_key', 'secret'] as $key) {
            if (array_key_exists($key, $properties)) {
                $properties[$key] = '[redacted]';
            }
        }

        return $properties;
    }
}
