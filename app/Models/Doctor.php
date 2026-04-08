<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Doctor extends Model
{
    protected $fillable = [
        'user_id',
        'department_id',
        'first_name',
        'last_name',
        'experience_years',
        'rating',
        'schedule_start',
        'schedule_end',
        'availability_status',
        'daily_patient_limit',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }

    public function medicalRecords()
    {
        return $this->hasMany(MedicalRecord::class);
    }

    /**
     * How many non-cancelled appointments this doctor has on a given date.
     */
    public function bookedCountOn(string $date): int
    {
        return $this->appointments()
            ->whereDate('appointment_date', $date)
            ->whereNotIn('status', ['Cancelled'])
            ->count();
    }

    /**
     * Whether this doctor is fully booked on a given date.
     */
    public function isFullyBookedOn(string $date): bool
    {
        return $this->bookedCountOn($date) >= $this->daily_patient_limit;
    }
}