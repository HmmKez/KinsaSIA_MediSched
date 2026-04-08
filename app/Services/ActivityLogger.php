<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class ActivityLogger
{
    /**
     * Write an activity log entry.
     *
     * @param  string       $action       Short label, e.g. "Booked Appointment"
     * @param  string|null  $description  Human-readable detail sentence
     * @param  string|null  $subjectType  Model class name, e.g. "Appointment"
     * @param  int|null     $subjectId    Model primary key
     */
    public static function log(
        string  $action,
        ?string $description  = null,
        ?string $subjectType  = null,
        ?int    $subjectId    = null
    ): void {
        $user = Auth::user();

        ActivityLog::create([
            'user_id'      => $user?->id,
            'user_name'    => $user?->name ?? 'Guest',
            'user_role'    => $user?->role ?? 'guest',
            'action'       => $action,
            'description'  => $description,
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'ip_address'   => Request::ip(),
        ]);
    }
}