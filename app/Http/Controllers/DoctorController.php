<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Services\ActivityLogger;
use App\Services\AirtableService; // ← add this
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class DoctorController extends Controller
{
    protected AirtableService $airtable; // ← add this

    public function __construct(AirtableService $airtable) // ← add this
    {
        $this->airtable = $airtable;
    }

    public function queue()
    {
        $doctor = Auth::user()->doctor;
        if (!$doctor) abort(403);

        $appointments = $doctor->appointments()
            ->with('patient', 'department')
            ->where('status', 'Pending')
            ->orderBy('appointment_date')
            ->get();

        return view('doctor.queue', compact('appointments', 'doctor'));
    }

    public function accepted()
    {
        $doctor = Auth::user()->doctor;
        if (!$doctor) abort(403);

        $appointments = $doctor->appointments()
            ->with('patient', 'department')
            ->whereIn('status', ['Confirmed', 'In Progress', 'Completed'])
            ->orderByRaw("CASE status
                WHEN 'In Progress' THEN 1
                WHEN 'Confirmed'   THEN 2
                WHEN 'Completed'   THEN 3
                ELSE 4 END")
            ->orderBy('appointment_date')
            ->get();

        return view('doctor.accepted', compact('appointments', 'doctor'));
    }

    public function settings(Request $request)
    {
        $doctor = Auth::user()->doctor;
        if (!$doctor) abort(403);

        $query = $doctor->appointments()
            ->selectRaw('appointment_date, COUNT(*) as booked_count')
            ->whereNotIn('status', ['Cancelled'])
            ->groupBy('appointment_date');

        $filter = $request->get('filter', 'upcoming');
        $today  = Carbon::today()->format('Y-m-d');

        if ($filter === 'upcoming') {
            $query->whereDate('appointment_date', '>=', $today);
        } elseif ($filter === 'past') {
            $query->whereDate('appointment_date', '<', $today);
        }

        $sort = $request->get('sort', 'asc');
        $query->orderBy('appointment_date', $sort === 'desc' ? 'desc' : 'asc');

        $bookingDays = $query->get();

        return view('doctor.settings', compact('doctor', 'bookingDays', 'filter', 'sort'));
    }

    public function updateSettings(Request $request)
    {
        $doctor = Auth::user()->doctor;
        if (!$doctor) abort(403);

        $request->validate([
            'daily_patient_limit' => 'required|integer|min:1|max:50',
        ]);

        $old = $doctor->daily_patient_limit;
        $doctor->update(['daily_patient_limit' => $request->daily_patient_limit]);

        ActivityLogger::log(
            'Updated Daily Limit',
            "Dr. {$doctor->first_name} {$doctor->last_name} changed their daily patient limit from {$old} to {$request->daily_patient_limit}.",
            'Doctor',
            $doctor->id
        );

        return back()->with('success', 'Daily patient limit updated.');
    }

    public function accept(Appointment $appointment)
    {
        $this->authorizeDoctor($appointment);

        if ($appointment->status !== 'Pending') {
            return back()->with('error', 'This appointment is no longer pending.');
        }

        $appointment->load('patient');
        $appointment->update(['status' => 'Confirmed']);

        // ---- Update Airtable ----
        if ($appointment->airtable_record_id) {
            $this->airtable->updateRecord('User details', $appointment->airtable_record_id, [
                'Status' => 'Confirmed',
            ]);
        }
        // ---- End Airtable ----

        $doctor = Auth::user()->doctor;
        ActivityLogger::log(
            'Accepted Appointment',
            "Dr. {$doctor->first_name} {$doctor->last_name} accepted the appointment of {$appointment->patient->first_name} {$appointment->patient->last_name} on " .
            Carbon::parse($appointment->appointment_date)->format('F d, Y') . ".",
            'Appointment',
            $appointment->id
        );

        return back()->with('success', 'Appointment accepted.');
    }

    public function decline(Appointment $appointment)
    {
        $this->authorizeDoctor($appointment);

        if (!in_array($appointment->status, ['Pending', 'Confirmed'])) {
            return back()->with('error', 'This appointment cannot be declined.');
        }

        $appointment->load('patient');
        $appointment->update(['status' => 'Cancelled']);

        // ---- Update Airtable ----
        if ($appointment->airtable_record_id) {
            $this->airtable->updateRecord('User details', $appointment->airtable_record_id, [
                'Status' => 'Cancelled',
            ]);
        }
        // ---- End Airtable ----

        $doctor = Auth::user()->doctor;
        ActivityLogger::log(
            'Declined Appointment',
            "Dr. {$doctor->first_name} {$doctor->last_name} declined the appointment of {$appointment->patient->first_name} {$appointment->patient->last_name} on " .
            Carbon::parse($appointment->appointment_date)->format('F d, Y') . ".",
            'Appointment',
            $appointment->id
        );

        return back()->with('success', 'Appointment declined.');
    }

    public function advance(Appointment $appointment)
    {
        $this->authorizeDoctor($appointment);

        $next = [
            'Confirmed'   => 'In Progress',
            'In Progress' => 'Completed',
        ];

        $newStatus = $next[$appointment->status] ?? null;

        if (!$newStatus) {
            return back()->with('error', 'Cannot advance this appointment.');
        }

        $appointment->load('patient');
        $appointment->update(['status' => $newStatus]);

        // ---- Update Airtable ----
        if ($appointment->airtable_record_id) {
            $this->airtable->updateRecord('User details', $appointment->airtable_record_id, [
                'Status' => $newStatus,
            ]);
        }
        // ---- End Airtable ----

        $doctor = Auth::user()->doctor;
        ActivityLogger::log(
            'Appointment ' . $newStatus,
            "Dr. {$doctor->first_name} {$doctor->last_name} marked {$appointment->patient->first_name} {$appointment->patient->last_name}'s appointment as {$newStatus}.",
            'Appointment',
            $appointment->id
        );

        return back()->with('success', "Appointment marked as {$newStatus}.");
    }

    private function authorizeDoctor(Appointment $appointment): void
    {
        $doctor = Auth::user()->doctor;
        if (!$doctor || $appointment->doctor_id !== $doctor->id) abort(403);
    }
}
