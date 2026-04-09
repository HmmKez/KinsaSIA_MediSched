<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Patient;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Services\AirtableService;

class AppointmentController extends Controller
{
    protected AirtableService $airtable;

    public function __construct(AirtableService $airtable)
    {
        $this->airtable = $airtable;
    }

    public function book()
    {
        $departments = Department::all();
        $doctors     = Doctor::with('department')
                        ->where('availability_status', '!=', 'Day Off')
                        ->orderBy('last_name')
                        ->get();

        $patient = Auth::check() ? Auth::user()->patient : null;
        $minDate = Carbon::today()->addDays(2)->format('Y-m-d');

        return view('appointments.book', compact('departments', 'doctors', 'patient', 'minDate'));
    }

    public function availability(Request $request)
    {
        $request->validate([
            'doctor_id' => 'required|exists:doctors,id',
            'date'      => 'required|date',
        ]);

        $doctor = Doctor::findOrFail($request->doctor_id);
        $booked = $doctor->bookedCountOn($request->date);
        $limit  = $doctor->daily_patient_limit;

        return response()->json([
            'booked'       => $booked,
            'limit'        => $limit,
            'available'    => max(0, $limit - $booked),
            'fully_booked' => $booked >= $limit,
        ]);
    }

    public function store(Request $request)
    {
        $minDate = Carbon::today()->addDays(2)->format('Y-m-d');

        $request->validate([
            'first_name'       => 'required|string|max:100',
            'last_name'        => 'required|string|max:100',
            'birth_date'       => 'required|date',
            'gender'           => 'required|in:Male,Female,Other',
            'address'          => 'required|string',
            'weight_kg'        => 'nullable|numeric|min:1|max:500',
            'height_cm'        => 'nullable|numeric|min:1|max:300',
            'department_id'    => 'required|exists:departments,id',
            'doctor_id'        => 'required|exists:doctors,id',
            'appointment_date' => 'required|date|after_or_equal:' . $minDate,
            'type'             => 'required|in:Online,Walk-in',
            'symptoms'         => 'required|string',
        ], [
            'appointment_date.after_or_equal' => 'Appointments must be booked at least 2 days in advance. The earliest available date is ' . Carbon::parse($minDate)->format('F d, Y') . '.',
        ]);

        $doctor = Doctor::findOrFail($request->doctor_id);

        if ($doctor->isFullyBookedOn($request->appointment_date)) {
            return back()->withInput()->withErrors([
                'doctor_id' => "Dr. {$doctor->first_name} {$doctor->last_name} is fully booked on " .
                               Carbon::parse($request->appointment_date)->format('F d, Y') .
                               " ({$doctor->daily_patient_limit}/{$doctor->daily_patient_limit} slots taken). Please choose a different date or doctor.",
            ]);
        }

        $user    = Auth::user();
        $patient = $user->patient;

        if (!$patient) {
            $patient = Patient::create([
                'user_id'      => $user->id,
                'patient_code' => 'PT-' . str_pad(Patient::count() + 1, 5, '0', STR_PAD_LEFT),
                'first_name'   => $request->first_name,
                'last_name'    => $request->last_name,
                'birth_date'   => $request->birth_date,
                'gender'       => $request->gender,
                'address'      => $request->address,
                'weight_kg'    => $request->weight_kg,
                'height_cm'    => $request->height_cm,
                'status'       => 'Pending',
            ]);
        } else {
            $patient->update([
                'first_name' => $request->first_name,
                'last_name'  => $request->last_name,
                'birth_date' => $request->birth_date,
                'gender'     => $request->gender,
                'address'    => $request->address,
                'weight_kg'  => $request->weight_kg ?? $patient->weight_kg,
                'height_cm'  => $request->height_cm ?? $patient->height_cm,
            ]);
        }

        $appointment = Appointment::create([
            'patient_id'       => $patient->id,
            'doctor_id'        => $request->doctor_id,
            'department_id'    => $request->department_id,
            'appointment_date' => $request->appointment_date,
            'appointment_time' => null,
            'type'             => $request->type,
            'symptoms'         => $request->symptoms,
            'status'           => 'Pending',
        ]);

        // ---- Send to Airtable ----
        $department = Department::findOrFail($request->department_id);

        $airtableResponse = $this->airtable->createRecord('User details', [
            'Patient_Id'       => $patient->patient_code,
            'First_Name'       => $patient->first_name,
            'Last_Name'        => $patient->last_name,
            'Gender'           => $patient->gender,
            'Weight'           => (float) ($patient->weight_kg ?? 0),
            'Height'           => (float) ($patient->height_cm ?? 0),
            'BirthDate'        => $patient->birth_date,
            'Department'       => $department->name,
            'Doctor'           => "Dr. {$doctor->first_name} {$doctor->last_name}",
            'Preferred_Date'   => $request->appointment_date,
            'Appointment_Type' => $request->type,
            'Symptoms'         => $request->symptoms,
            'Email'            => $user->email,
            'Status'           => 'Pending', // ← added
        ]);

        if (isset($airtableResponse['id'])) {
            $appointment->update(['airtable_record_id' => $airtableResponse['id']]); // ← save record ID
            session()->flash('airtable_success', 'Appointment data successfully synced to Airtable.');
        } else {
            session()->flash('airtable_error', 'Appointment saved locally but failed to sync to Airtable.');
        }
        // ---- End Airtable ----

        ActivityLogger::log(
            'Booked Appointment',
            "{$user->name} booked an appointment with Dr. {$doctor->first_name} {$doctor->last_name} on " .
            Carbon::parse($request->appointment_date)->format('F d, Y') . ".",
            'Appointment',
            $appointment->id
        );

        return redirect()->route('appointments.confirmation', $appointment);
    }

    public function confirmation(Appointment $appointment)
    {
        $patient = Auth::user()->patient;

        if (!$patient || $appointment->patient_id !== $patient->id) {
            abort(403);
        }

        $appointment->load('patient', 'doctor.department', 'department');

        return view('appointments.confirmation', compact('appointment'));
    }

    public function my()
    {
        $patient = Auth::user()->patient;

        if (!$patient) {
            return redirect()->route('appointments.book');
        }

        $appointments = $patient->appointments()
            ->with('doctor', 'department')
            ->latest()
            ->get();

        return view('appointments.my', compact('appointments'));
    }

    public function cancel(Appointment $appointment)
    {
        $patient = Auth::user()->patient;

        if (!$patient || $appointment->patient_id !== $patient->id) {
            abort(403);
        }

        if (in_array($appointment->status, ['Completed', 'Cancelled'])) {
            return back()->with('error', 'This appointment cannot be cancelled.');
        }

        $isAccepted    = $appointment->status === 'Confirmed';
        $daysUntil     = Carbon::today()->diffInDays(Carbon::parse($appointment->appointment_date), false);
        $isWithin3Days = $daysUntil <= 3;

        if ($isAccepted && $isWithin3Days) {
            return back()->with('error', 'This appointment can no longer be cancelled. It has been accepted by your doctor and is within 3 days of your scheduled date.');
        }

        $appointment->load('doctor');
        $appointment->update(['status' => 'Cancelled']);

        // ---- Update Airtable status ----
        if ($appointment->airtable_record_id) {
            $this->airtable->updateRecord('User details', $appointment->airtable_record_id, [
                'Status' => 'Cancelled',
            ]);
        }
        // ---- End Airtable ----

        ActivityLogger::log(
            'Cancelled Appointment',
            Auth::user()->name . " cancelled their appointment with Dr. {$appointment->doctor->first_name} {$appointment->doctor->last_name} on " .
            Carbon::parse($appointment->appointment_date)->format('F d, Y') . ".",
            'Appointment',
            $appointment->id
        );

        return back()->with('success', 'Appointment cancelled successfully.');
    }
}
