<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Medical Record #{{ $record->id }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            color: #1c2b22;
            background: white;
            padding: 0;
        }

        /* ── Header ── */
        .header {
            background: #1a7a42;
            color: white;
            padding: 28px 36px 22px;
        }
        .header-top {
            display: table;
            width: 100%;
            margin-bottom: 6px;
        }
        .header-left  { display: table-cell; vertical-align: middle; }
        .header-right { display: table-cell; vertical-align: middle; text-align: right; }

        .hospital-name {
            font-size: 20px;
            font-weight: bold;
            letter-spacing: -0.3px;
        }
        .hospital-sub {
            font-size: 10px;
            opacity: 0.75;
            margin-top: 3px;
        }
        .doc-title {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            opacity: 0.9;
        }
        .doc-id {
            font-size: 10px;
            opacity: 0.65;
            margin-top: 3px;
        }

        .header-meta {
            border-top: 1px solid rgba(255,255,255,0.25);
            padding-top: 10px;
            margin-top: 10px;
            font-size: 9.5px;
            opacity: 0.75;
            display: table;
            width: 100%;
        }
        .header-meta-left  { display: table-cell; }
        .header-meta-right { display: table-cell; text-align: right; }

        /* ── Body ── */
        .body { padding: 28px 36px; }

        /* ── Status banner ── */
        .status-banner {
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            display: inline-block;
            margin-bottom: 20px;
        }
        .status-filed    { background: #d5f5e3; color: #1a7a42; border: 1px solid #27ae60; }
        .status-reviewed { background: #eaf4fb; color: #1a5276; border: 1px solid #2980b9; }
        .status-pending  { background: #fef9e7; color: #9a7d0a; border: 1px solid #f39c12; }
        .status-paid     { background: #f2f3f4; color: #444;    border: 1px solid #aaa; }

        /* ── Section heading ── */
        .section-title {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #5a8a6e;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 1.5px solid #e0ede6;
        }

        /* ── Info grid (two-column) ── */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 22px;
        }
        .info-table td {
            padding: 5px 0;
            vertical-align: top;
            font-size: 10.5px;
        }
        .info-table .label {
            width: 38%;
            color: #5a8a6e;
            font-weight: bold;
            padding-right: 8px;
        }
        .info-table .value {
            color: #1c2b22;
        }

        /* ── Two-column layout ── */
        .two-col { display: table; width: 100%; margin-bottom: 22px; }
        .col-left  { display: table-cell; width: 50%; padding-right: 14px; vertical-align: top; }
        .col-right { display: table-cell; width: 50%; padding-left: 14px;  vertical-align: top; border-left: 1px solid #e0ede6; }

        /* ── Notes box ── */
        .notes-box {
            background: #f8fdfb;
            border: 1px solid #d4e6da;
            border-radius: 6px;
            padding: 14px 16px;
            font-size: 10.5px;
            line-height: 1.6;
            color: #1c2b22;
            min-height: 60px;
            margin-bottom: 22px;
        }

        /* ── Divider ── */
        .divider {
            border: none;
            border-top: 1px solid #e0ede6;
            margin: 18px 0;
        }

        /* ── Footer ── */
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            padding: 10px 36px;
            background: #f8fdfb;
            border-top: 1px solid #d4e6da;
            display: table;
            width: 100%;
        }
        .footer-left  { display: table-cell; font-size: 9px; color: #5a8a6e; }
        .footer-right { display: table-cell; text-align: right; font-size: 9px; color: #aaa; }

        /* ── Signature block ── */
        .sig-table { width: 100%; border-collapse: collapse; margin-top: 32px; }
        .sig-table td {
            width: 50%;
            vertical-align: bottom;
            padding: 0 10px;
            text-align: center;
            font-size: 10px;
        }
        .sig-line {
            border-top: 1px solid #1c2b22;
            margin-bottom: 5px;
            margin-top: 40px;
        }
        .sig-label { color: #5a8a6e; font-size: 9.5px; }
    </style>
</head>
<body>

{{-- ── Header ── --}}
<div class="header">
    <div class="header-top">
        <div class="header-left">
            <div class="hospital-name">
                {{ $settings->hospital_name ?? 'MediSched General Hospital' }}
            </div>
            <div class="hospital-sub">
                {{ $settings->address ?? '' }}
                @if($settings->contact_number ?? null)
                    &nbsp;|&nbsp; {{ $settings->contact_number }}
                @endif
                @if($settings->email ?? null)
                    &nbsp;|&nbsp; {{ $settings->email }}
                @endif
            </div>
        </div>
        <div class="header-right">
            <div class="doc-title">Medical Record</div>
            <div class="doc-id">Record #{{ str_pad($record->id, 6, '0', STR_PAD_LEFT) }}</div>
        </div>
    </div>
    <div class="header-meta">
        <div class="header-meta-left">
            Record Type: <strong>{{ $record->record_type }}</strong>
        </div>
        <div class="header-meta-right">
            Date Issued: <strong>{{ now()->format('F d, Y') }}</strong>
        </div>
    </div>
</div>

{{-- ── Body ── --}}
<div class="body">

    {{-- Status badge --}}
    @php $statusClass = 'status-' . strtolower($record->status); @endphp
    <span class="status-banner {{ $statusClass }}">
        Status: {{ $record->status }}
    </span>

    {{-- Patient & Doctor side by side --}}
    <div class="two-col">

        <div class="col-left">
            <div class="section-title">Patient Information</div>
            <table class="info-table">
                <tr>
                    <td class="label">Full Name</td>
                    <td class="value">{{ $record->patient->first_name }} {{ $record->patient->last_name }}</td>
                </tr>
                <tr>
                    <td class="label">Patient Code</td>
                    <td class="value">{{ $record->patient->patient_code }}</td>
                </tr>
                <tr>
                    <td class="label">Date of Birth</td>
                    <td class="value">
                        {{ \Carbon\Carbon::parse($record->patient->birth_date)->format('F d, Y') }}
                        ({{ \Carbon\Carbon::parse($record->patient->birth_date)->age }} yrs old)
                    </td>
                </tr>
                <tr>
                    <td class="label">Gender</td>
                    <td class="value">{{ $record->patient->gender }}</td>
                </tr>
                <tr>
                    <td class="label">Address</td>
                    <td class="value">{{ $record->patient->address }}</td>
                </tr>
                @if($record->patient->weight_kg)
                <tr>
                    <td class="label">Weight / Height</td>
                    <td class="value">{{ $record->patient->weight_kg }} kg / {{ $record->patient->height_cm }} cm</td>
                </tr>
                @endif
            </table>
        </div>

        <div class="col-right">
            <div class="section-title">Attending Physician</div>
            <table class="info-table">
                <tr>
                    <td class="label">Doctor</td>
                    <td class="value">Dr. {{ $record->doctor->first_name }} {{ $record->doctor->last_name }}</td>
                </tr>
                <tr>
                    <td class="label">Department</td>
                    <td class="value">{{ $record->doctor->department->name }}</td>
                </tr>
                <tr>
                    <td class="label">Experience</td>
                    <td class="value">{{ $record->doctor->experience_years }} years</td>
                </tr>
            </table>

            <div class="section-title" style="margin-top:14px;">Appointment Details</div>
            <table class="info-table">
                <tr>
                    <td class="label">Appointment #</td>
                    <td class="value">#{{ $record->appointment_id }}</td>
                </tr>
                <tr>
                    <td class="label">Date</td>
                    <td class="value">
                        {{ \Carbon\Carbon::parse($record->appointment->appointment_date)->format('F d, Y') }}
                    </td>
                </tr>
                <tr>
                    <td class="label">Type</td>
                    <td class="value">{{ $record->appointment->type }}</td>
                </tr>
                <tr>
                    <td class="label">Appt. Status</td>
                    <td class="value">{{ $record->appointment->status }}</td>
                </tr>
            </table>
        </div>

    </div>

    <hr class="divider"/>

    {{-- Record Details --}}
    <div class="section-title">Record Details</div>
    <table class="info-table" style="margin-bottom:14px;">
        <tr>
            <td class="label">Record Date</td>
            <td class="value">{{ \Carbon\Carbon::parse($record->record_date)->format('F d, Y') }}</td>
        </tr>
        <tr>
            <td class="label">Record Type</td>
            <td class="value">{{ $record->record_type }}</td>
        </tr>
        <tr>
            <td class="label">Diagnosis</td>
            <td class="value">{{ $record->diagnosis ?? '—' }}</td>
        </tr>
    </table>

    {{-- Notes --}}
    <div class="section-title">Notes / Findings</div>
    <div class="notes-box">
        {{ $record->notes ?? 'No additional notes recorded.' }}
    </div>

    {{-- Symptoms from appointment --}}
    @if($record->appointment->symptoms)
    <div class="section-title">Patient-Reported Symptoms</div>
    <div class="notes-box" style="background:#fffdf4;border-color:#f0dfa0;">
        {{ $record->appointment->symptoms }}
    </div>
    @endif

    <hr class="divider"/>

    {{-- Signature block --}}
    <table class="sig-table">
        <tr>
            <td>
                <div class="sig-line"></div>
                <div style="font-weight:bold;">Dr. {{ $record->doctor->first_name }} {{ $record->doctor->last_name }}</div>
                <div class="sig-label">Attending Physician — {{ $record->doctor->department->name }}</div>
            </td>
            <td>
                <div class="sig-line"></div>
                <div style="font-weight:bold;">Authorized Signatory</div>
                <div class="sig-label">{{ $settings->hospital_name ?? 'MediSched General Hospital' }}</div>
            </td>
        </tr>
    </table>

</div>

{{-- ── Footer ── --}}
<div class="footer">
    <div class="footer-left">
        {{ $settings->hospital_name ?? 'MediSched General Hospital' }}
        &nbsp;·&nbsp; This document is computer-generated and is valid without a physical signature unless required by law.
    </div>
    <div class="footer-right">
        Generated: {{ now()->format('M d, Y h:i A') }}
        &nbsp;·&nbsp; Record #{{ str_pad($record->id, 6, '0', STR_PAD_LEFT) }}
    </div>
</div>

</body>
</html>