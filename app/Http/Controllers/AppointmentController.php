<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Patient;
use App\Services\ActivityLogger;
use App\Services\AirtableService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * AppointmentController
 *
 * Requires: composer require setasign/fpdf
 *
 * PDF upload flow:
 *   1. Generate visit slip PDF via FPDF → clean binary via Output('S') + ob buffer
 *   2. Create Airtable record with all text fields → get record ID
 *   3. Upload PDF to Airtable attachment field via content.airtable.com
 *      using a raw JSON body with base64-encoded file content
 */
class AppointmentController extends Controller
{
    public function __construct(protected AirtableService $airtable) {}

    // =========================================================================
    // VIEWS
    // =========================================================================

    public function book()
    {
        $departments = Department::all();

        $doctors = Doctor::with('department')
            ->where('availability_status', '!=', 'Day Off')
            ->orderBy('last_name')
            ->get();

        $patient = Auth::check() ? Auth::user()->patient : null;
        $minDate = Carbon::today()->addDays(2)->format('Y-m-d');

        return view('appointments.book', compact('departments', 'doctors', 'patient', 'minDate'));
    }

    public function confirmation(Appointment $appointment)
    {
        $patient = Auth::user()->patient;

        if (! $patient || $appointment->patient_id !== $patient->id) {
            abort(403);
        }

        $appointment->load('patient', 'doctor.department', 'department');

        return view('appointments.confirmation', compact('appointment'));
    }

    public function my()
    {
        $patient = Auth::user()->patient;

        if (! $patient) {
            return redirect()->route('appointments.book');
        }

        $appointments = $patient->appointments()
            ->with('doctor', 'department')
            ->latest()
            ->get();

        return view('appointments.my', compact('appointments'));
    }

    // =========================================================================
    // API
    // =========================================================================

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

    // =========================================================================
    // ACTIONS
    // =========================================================================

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
            'appointment_date.after_or_equal' =>
                'Appointments must be booked at least 2 days in advance. ' .
                'The earliest available date is ' . Carbon::parse($minDate)->format('F d, Y') . '.',
        ]);

        // ----- Doctor slot check -----
        $doctor = Doctor::findOrFail($request->doctor_id);

        if ($doctor->isFullyBookedOn($request->appointment_date)) {
            return back()->withInput()->withErrors([
                'doctor_id' =>
                    "Dr. {$doctor->first_name} {$doctor->last_name} is fully booked on " .
                    Carbon::parse($request->appointment_date)->format('F d, Y') .
                    " ({$doctor->daily_patient_limit}/{$doctor->daily_patient_limit} slots taken). " .
                    'Please choose a different date or doctor.',
            ]);
        }

        // ----- Patient upsert -----
        $user    = Auth::user();
        $patient = $this->upsertPatient($user, $request);

        // ----- Create appointment record -----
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

        // ----- Build names used in both PDF and Airtable -----
        $department     = Department::findOrFail($request->department_id);
        $doctorFullName = "Dr. {$doctor->first_name} {$doctor->last_name}";
        $patientName    = "{$patient->first_name} {$patient->last_name}";

        // ----- Generate PDF -----
        $pdfBinary = $this->generateVisitSlipPdf(
            patientCode:     $patient->patient_code,
            patientName:     $patientName,
            doctorName:      $doctorFullName,
            appointmentDate: $request->appointment_date,
            symptoms:        $request->symptoms,
        );

        // Validate the binary looks like a real PDF (%PDF magic bytes)
        if (empty($pdfBinary) || substr($pdfBinary, 0, 4) !== '%PDF') {
            Log::error('Visit slip PDF generation failed or returned corrupt binary', [
                'patient_code' => $patient->patient_code,
                'length'       => strlen($pdfBinary ?? ''),
                'starts_with'  => bin2hex(substr($pdfBinary ?? '', 0, 4)),
            ]);
            session()->flash('airtable_error', 'Appointment saved but PDF generation failed.');
            ActivityLogger::log('Booked Appointment', "{$user->name} booked with {$doctorFullName}.", 'Appointment', $appointment->id);
            return redirect()->route('appointments.confirmation', $appointment);
        }

        // ----- Push to Airtable (text fields + PDF attachment) -----
        $this->syncToAirtable(
            appointment:    $appointment,
            patient:        $patient,
            doctorFullName: $doctorFullName,
            department:     $department,
            userEmail:      $user->email,
            pdfBinary:      $pdfBinary,
            request:        $request,
        );

        // ----- Activity log -----
        ActivityLogger::log(
            'Booked Appointment',
            "{$user->name} booked an appointment with {$doctorFullName} on " .
            Carbon::parse($request->appointment_date)->format('F d, Y') . '.',
            'Appointment',
            $appointment->id,
        );

        return redirect()->route('appointments.confirmation', $appointment);
    }

    public function cancel(Appointment $appointment)
    {
        $patient = Auth::user()->patient;

        if (! $patient || $appointment->patient_id !== $patient->id) {
            abort(403);
        }

        if (in_array($appointment->status, ['Completed', 'Cancelled'])) {
            return back()->with('error', 'This appointment cannot be cancelled.');
        }

        $daysUntil = Carbon::today()->diffInDays(
            Carbon::parse($appointment->appointment_date),
            false
        );

        if ($appointment->status === 'Confirmed' && $daysUntil <= 3) {
            return back()->with(
                'error',
                'This appointment can no longer be cancelled. It has been confirmed by your doctor ' .
                'and is within 3 days of your scheduled date.'
            );
        }

        $appointment->load('doctor');
        $appointment->update(['status' => 'Cancelled']);

        if ($appointment->airtable_record_id) {
            $this->airtable->updateRecord('User details', $appointment->airtable_record_id, [
                'Status' => 'Cancelled',
            ]);
        }

        ActivityLogger::log(
            'Cancelled Appointment',
            Auth::user()->name .
            " cancelled their appointment with Dr. {$appointment->doctor->first_name} " .
            "{$appointment->doctor->last_name} on " .
            Carbon::parse($appointment->appointment_date)->format('F d, Y') . '.',
            'Appointment',
            $appointment->id,
        );

        return back()->with('success', 'Appointment cancelled successfully.');
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Create or update the patient record for the authenticated user.
     *
     * patient_code uses a DB transaction + lockForUpdate to prevent race
     * conditions when two requests arrive simultaneously and both hit the
     * "no patient yet" branch.
     */
    private function upsertPatient($user, Request $request): Patient
    {
        $patient = $user->patient;

        if (! $patient) {
            return DB::transaction(function () use ($user, $request) {
                // Lock the table so concurrent requests can't grab the same count
                $nextNumber = Patient::lockForUpdate()->count() + 1;

                return Patient::create([
                    'user_id'      => $user->id,
                    'patient_code' => 'PT-' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT),
                    'first_name'   => $request->first_name,
                    'last_name'    => $request->last_name,
                    'birth_date'   => $request->birth_date,
                    'gender'       => $request->gender,
                    'address'      => $request->address,
                    'weight_kg'    => $request->weight_kg,
                    'height_cm'    => $request->height_cm,
                    'status'       => 'Pending',
                ]);
            });
        }

        // Only update vitals if the new request actually provides them —
        // never silently zero-out existing values.
        $patient->update([
            'first_name' => $request->first_name,
            'last_name'  => $request->last_name,
            'birth_date' => $request->birth_date,
            'gender'     => $request->gender,
            'address'    => $request->address,
            'weight_kg'  => $request->filled('weight_kg') ? $request->weight_kg : $patient->weight_kg,
            'height_cm'  => $request->filled('height_cm') ? $request->height_cm : $patient->height_cm,
        ]);

        return $patient->fresh();
    }

    /**
     * Push everything to Airtable in two steps:
     *
     *   Step 1 — create the record with all text fields → get record ID
     *   Step 2 — upload the PDF binary to the Qr_Code attachment field
     *
     * Returns true if both steps succeeded, false otherwise.
     * The flash message reflects the actual outcome.
     */
    private function syncToAirtable(
        Appointment $appointment,
        Patient     $patient,
        string      $doctorFullName,
        Department  $department,
        string      $userEmail,
        string      $pdfBinary,
        Request     $request,
    ): bool {
        // ------------------------------------------------------------------
        // Step 1: Create the text record
        // ------------------------------------------------------------------
        $airtableResponse = $this->airtable->createRecord('User details', [
            'Patient_Id'       => $patient->patient_code,
            'First_Name'       => $patient->first_name,
            'Last_Name'        => $patient->last_name,
            'Gender'           => $patient->gender,
            'Weight'           => (float) ($patient->weight_kg ?? 0),
            'Height'           => (float) ($patient->height_cm ?? 0),
            'BirthDate'        => $patient->birth_date,
            'Department'       => $department->name,
            'Doctor'           => $doctorFullName,
            'Preferred_Date'   => $request->appointment_date,
            'Appointment_Type' => $request->type,
            'Symptoms'         => $request->symptoms,
            'Email'            => $userEmail,
            'Status'           => 'Pending',
        ]);

        if (! isset($airtableResponse['id'])) {
            Log::error('Airtable record creation failed', ['response' => $airtableResponse]);
            session()->flash('airtable_error', 'Appointment saved locally but failed to sync to Airtable.');
            return false;
        }

        $recordId = $airtableResponse['id'];
        $appointment->update(['airtable_record_id' => $recordId]);

        Log::info('Airtable record created', ['record_id' => $recordId]);

        // ------------------------------------------------------------------
        // Step 2: Upload the PDF to the attachment field
        // ------------------------------------------------------------------
        $uploaded = $this->uploadPdfToAirtable(
            recordId:  $recordId,
            fieldName: 'Qr_Code',
            pdfBinary: $pdfBinary,
            filename:  "Visit-Slip-{$patient->patient_code}.pdf",
        );

        if ($uploaded) {
            session()->flash('airtable_success', 'Appointment and visit slip synced to Airtable.');
        } else {
            // Record exists in Airtable but the PDF attachment is missing
            session()->flash('airtable_error', 'Appointment synced to Airtable but visit slip upload failed. Please contact support.');
        }

        return $uploaded;
    }

    /**
     * Upload a PDF binary to an Airtable Attachment field.
     *
     * Endpoint:
     *   POST https://content.airtable.com/v0/{baseId}/{recordId}/{fieldName}/uploadAttachment
     *
     * The body must be a JSON object with:
     *   - contentType  → MIME type string
     *   - filename     → desired filename in Airtable
     *   - file         → base64-encoded file content
     *
     * IMPORTANT: ->withBody(json_encode(...), 'application/json') is required.
     * Passing an array to ->post() sends multipart/form-data which Airtable
     * silently ignores, making the upload appear to succeed with no attachment.
     *
     * IMPORTANT: rawurlencode() the field name in the URL — Airtable field
     * names are case-sensitive and spaces/special chars must be encoded.
     *
     * Returns true on success, false on any failure.
     */
    private function uploadPdfToAirtable(
        string $recordId,
        string $fieldName,
        string $pdfBinary,
        string $filename,
    ): bool {
        $baseId = config('services.airtable.base_id');
        $apiKey = config('services.airtable.api_key');

        if (empty($baseId) || empty($apiKey)) {
            Log::error('Airtable config missing — check AIRTABLE_BASE_ID and AIRTABLE_API_KEY in .env');
            return false;
        }

        // Guard: confirm we actually have a PDF before encoding
        if (empty($pdfBinary) || substr($pdfBinary, 0, 4) !== '%PDF') {
            Log::error('uploadPdfToAirtable received invalid PDF binary', [
                'length'      => strlen($pdfBinary),
                'starts_with' => bin2hex(substr($pdfBinary, 0, 4)),
            ]);
            return false;
        }

        $base64Pdf = base64_encode($pdfBinary);
        $encodedKb = mb_strlen($base64Pdf, '8bit') / 1024;

        if ($encodedKb > 4096) {
            Log::warning('PDF base64 payload is very large — may exceed Airtable 5 MB limit', [
                'encoded_kb' => round($encodedKb, 1),
            ]);
        }

        // rawurlencode field name so spaces and special chars don't break the URL
        $url = sprintf(
            'https://content.airtable.com/v0/%s/%s/%s/uploadAttachment',
            $baseId,
            $recordId,
            rawurlencode($fieldName),
        );

        $payload = json_encode([
            'contentType' => 'application/pdf',
            'filename'    => $filename,
            'file'        => $base64Pdf,
        ]);

        Log::info('Attempting Airtable PDF upload', [
            'url'      => $url,
            'filename' => $filename,
            'size_kb'  => round(mb_strlen($pdfBinary, '8bit') / 1024, 1),
        ]);

        try {
            $response = Http::withToken($apiKey)
                ->when(app()->isLocal(), fn ($http) => $http->withoutVerifying())
                ->withBody($payload, 'application/json')
                ->post($url);

            if ($response->failed()) {
                Log::error('Airtable PDF upload failed', [
                    'http_status' => $response->status(),
                    'body'        => $response->body(),
                    'record_id'   => $recordId,
                    'field'       => $fieldName,
                    'filename'    => $filename,
                ]);
                return false;
            }

            Log::info('Airtable PDF upload succeeded', [
                'record_id' => $recordId,
                'field'     => $fieldName,
                'filename'  => $filename,
                'size_kb'   => round(mb_strlen($pdfBinary, '8bit') / 1024, 1),
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Airtable PDF upload threw an exception', [
                'message'   => $e->getMessage(),
                'record_id' => $recordId,
                'field'     => $fieldName,
            ]);
            return false;
        }
    }

    /**
     * Generate the visit slip PDF using FPDF.
     *
     * Key fix: ob_start() is opened before FPDF is instantiated, then
     * Output('S') is captured into $binary BEFORE ob_end_clean() discards
     * any stray echo output. The old code called ob_end_clean() first and
     * then Output('S'), which could produce a corrupted or empty string.
     *
     * Returns the raw PDF binary string, or an empty string on failure.
     *
     * Install: composer require setasign/fpdf
     */
    private function generateVisitSlipPdf(
        string $patientCode,
        string $patientName,
        string $doctorName,
        string $appointmentDate,
        string $symptoms,
    ): string {
        $formattedDate = Carbon::parse($appointmentDate)->format('F d, Y');
        $generatedAt   = Carbon::now()->format('F d, Y h:i A');

        // FPDF only handles ISO-8859-1 — convert UTF-8 to avoid garbled chars
        $enc = fn(string $s): string => mb_convert_encoding($s, 'ISO-8859-1', 'UTF-8');

        // Open buffer BEFORE constructing FPDF so any stray echo is captured
        ob_start();

        try {
            $pdf = new \FPDF('P', 'mm', 'A4');
            $pdf->SetAutoPageBreak(true, 20);
            $pdf->SetMargins(20, 20, 20);
            $pdf->AddPage();

            // --------------------------------------------------------------
            // Header
            // --------------------------------------------------------------
           $pdf->SetFont('Helvetica', 'B', 18);
$pdf->SetTextColor(16, 185, 129);
$pdf->Cell(0, 10, 'CLINIC VISIT SLIP', 0, 1, 'C');

$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(107, 114, 128);
$pdf->Cell(0, 5, 'Generated: ' . $enc($generatedAt), 0, 1, 'C');

$pdf->SetDrawColor(16, 185, 129);
$pdf->SetLineWidth(0.8);
$pdf->Line(20, $pdf->GetY() + 3, 190, $pdf->GetY() + 3);
$pdf->Ln(9);

// --------------------------------------------------------------
// Patient badge
// --------------------------------------------------------------
$pdf->SetFont('Helvetica', 'B', 10);
$pdf->SetTextColor(5, 150, 105);
$pdf->SetFillColor(236, 253, 245);
$pdf->SetDrawColor(167, 243, 208);
$pdf->SetLineWidth(0.3);
$pdf->Cell(0, 9, '  ' . $enc($patientName) . '   |   ID: ' . $enc($patientCode), 1, 1, 'L', true);
$pdf->Ln(6);

// --------------------------------------------------------------
// Row helper
// --------------------------------------------------------------
$row = function (string $label, string $value) use ($pdf, $enc): void {
    $pdf->SetDrawColor(229, 231, 235);
    $pdf->SetLineWidth(0.2);

    // Label
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->SetTextColor(75, 85, 99);
    $pdf->SetFillColor(243, 244, 246);
    $pdf->Cell(50, 8, $enc($label), 1, 0, 'L', true);

    // Value
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(17, 24, 39);
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Cell(120, 8, $enc($value), 1, 1, 'L', true);
};

// --------------------------------------------------------------
// Section helper
// --------------------------------------------------------------
$section = function (string $title) use ($pdf, $enc): void {
    $pdf->SetFont('Helvetica', 'B', 8);
    $pdf->SetTextColor(107, 114, 128);
    $pdf->Cell(0, 5, strtoupper($enc($title)), 0, 1, 'L');

    $pdf->SetDrawColor(229, 231, 235);
    $pdf->SetLineWidth(0.2);
    $pdf->Line(20, $pdf->GetY(), 190, $pdf->GetY());
    $pdf->Ln(2);
};

// --------------------------------------------------------------
// Appointment details
// --------------------------------------------------------------
$section('Appointment Details');
$row('Doctor', $doctorName);
$row('Preferred Date', $formattedDate);
$pdf->Ln(6);

// --------------------------------------------------------------
// Symptoms
// --------------------------------------------------------------
$section('Reported Symptoms');
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(17, 24, 39);
$pdf->SetFillColor(236, 253, 245);
$pdf->SetDrawColor(167, 243, 208);
$pdf->MultiCell(170, 6, $enc($symptoms), 1, 'L', true);
$pdf->Ln(8);

// --------------------------------------------------------------
// Green notice banner
// --------------------------------------------------------------
$pdf->SetFont('Helvetica', 'B', 11);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFillColor(16, 185, 129);
$pdf->SetDrawColor(16, 185, 129);
$pdf->MultiCell(170, 9, 'PLEASE PRESENT THIS SLIP WHEN VISITING THE CLINIC', 0, 'C', true);
$pdf->Ln(3);

// Sub notice (green style instead of yellow)
$pdf->SetFont('Helvetica', '', 9);
$pdf->SetTextColor(6, 78, 59);
$pdf->SetFillColor(236, 253, 245);
$pdf->SetDrawColor(167, 243, 208);
$pdf->MultiCell(
    170,
    6,
    "This document serves as your official appointment reference.\n" .
    "Show it to the clinic staff upon arrival to confirm your booking.",
    1,
    'C',
    true
);
$pdf->Ln(8);

// --------------------------------------------------------------
// Footer
// --------------------------------------------------------------
$pdf->SetDrawColor(229, 231, 235);
$pdf->SetLineWidth(0.2);
$pdf->Line(20, $pdf->GetY(), 190, $pdf->GetY());

$pdf->Ln(2);
$pdf->SetFont('Helvetica', '', 8);
$pdf->SetTextColor(107, 114, 128);
$pdf->Cell(0, 5, 'System-generated  —  no signature required  —  Status: Pending', 0, 1, 'C');

            // --------------------------------------------------------------
            // FIX: capture Output('S') BEFORE discarding the buffer.
            // The old code called ob_end_clean() first, which could corrupt
            // or lose the binary in certain FPDF/PHP version combinations.
            // --------------------------------------------------------------
            $binary = $pdf->Output('S');

        } catch (\Throwable $e) {
            Log::error('FPDF threw an exception during PDF generation', [
                'message' => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);
            $binary = '';
        } finally {
            // Always clean the buffer, even if FPDF threw
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
        }

        return $binary;
    }
}
