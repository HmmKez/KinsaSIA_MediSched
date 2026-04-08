@extends('layouts.app')

@section('content')

<div class="page-header">
    <h1>My Settings</h1>
    <p>Dr. {{ $doctor->first_name }} {{ $doctor->last_name }} &middot; {{ $doctor->department->name }}</p>
</div>

<div style="display:grid;grid-template-columns:340px 1fr;gap:24px;align-items:start;">

    {{-- Left: limit form --}}
    <div class="card">
        <h3 style="font-size:1rem;font-weight:800;margin-bottom:18px;">Daily Patient Limit</h3>

        <form method="POST" action="{{ route('doctor.settings.update') }}">
            @csrf @method('PATCH')

            <div class="form-group">
                <label>Max Patients Per Day *</label>
                <input type="number" name="daily_patient_limit"
                       value="{{ old('daily_patient_limit', $doctor->daily_patient_limit) }}"
                       min="1" max="50" required
                       style="font-size:1.2rem;font-weight:800;text-align:center;"/>
                @error('daily_patient_limit') <div class="error-msg">{{ $message }}</div> @enderror
                <div style="font-size:0.82rem;color:#5a8a6e;margin-top:6px;">
                    Set how many patients you handle per day (1–50). Patients cannot book you once this is reached for a given day.
                </div>
            </div>

            <button type="submit" class="btn btn-green" style="width:100%;padding:11px;">
                Save Limit
            </button>
        </form>
    </div>

    {{-- Right: per-day breakdown --}}
    <div>
        <div class="card" style="margin-bottom:0;">
            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
                <h3 style="font-size:1rem;font-weight:800;">Booking Schedule</h3>

                {{-- Filters --}}
                <form method="GET" action="{{ route('doctor.settings') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <select name="filter" onchange="this.form.submit()"
                            style="padding:7px 12px;border:1.5px solid #c8e6d4;border-radius:8px;font-size:0.88rem;outline:none;background:white;">
                        <option value="upcoming" {{ $filter === 'upcoming' ? 'selected' : '' }}>Upcoming only</option>
                        <option value="all"      {{ $filter === 'all'      ? 'selected' : '' }}>All dates</option>
                        <option value="past"     {{ $filter === 'past'     ? 'selected' : '' }}>Past only</option>
                    </select>
                    <select name="sort" onchange="this.form.submit()"
                            style="padding:7px 12px;border:1.5px solid #c8e6d4;border-radius:8px;font-size:0.88rem;outline:none;background:white;">
                        <option value="asc"  {{ $sort === 'asc'  ? 'selected' : '' }}>Nearest first</option>
                        <option value="desc" {{ $sort === 'desc' ? 'selected' : '' }}>Latest first</option>
                    </select>
                </form>
            </div>

            @if($bookingDays->isEmpty())
                <div style="text-align:center;padding:40px 20px;color:#5a8a6e;">
                    @if($filter === 'upcoming')
                        No upcoming bookings found.
                    @elseif($filter === 'past')
                        No past bookings found.
                    @else
                        No bookings on record.
                    @endif
                </div>
            @else
                <div style="display:flex;flex-direction:column;gap:10px;">
                    @foreach($bookingDays as $day)
                    @php
                        $date      = \Carbon\Carbon::parse($day->appointment_date);
                        $booked    = $day->booked_count;
                        $limit     = $doctor->daily_patient_limit;
                        $available = max(0, $limit - $booked);
                        $pct       = $limit > 0 ? min(100, round(($booked / $limit) * 100)) : 0;
                        $isToday   = $date->isToday();
                        $isPast    = $date->isPast() && !$isToday;
                        $isFull    = $booked >= $limit;

                        $barColor = $isFull ? '#e74c3c' : ($pct >= 70 ? '#f39c12' : '#27ae60');
                        $cardBg   = $isToday ? '#f0faf5' : 'white';
                        $border   = $isToday ? '2px solid #27ae60' : '1.5px solid #eef4f0';
                    @endphp
                    <div style="background:{{ $cardBg }};border:{{ $border }};border-radius:10px;padding:14px 18px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <div>
                                <span style="font-weight:700;font-size:0.95rem;">
                                    {{ $date->format('l, F d, Y') }}
                                </span>
                                @if($isToday)
                                    <span style="background:#27ae60;color:white;font-size:0.7rem;font-weight:700;padding:2px 8px;border-radius:99px;margin-left:8px;text-transform:uppercase;">Today</span>
                                @elseif($isPast)
                                    <span style="background:#f2f3f4;color:#888;font-size:0.7rem;font-weight:700;padding:2px 8px;border-radius:99px;margin-left:8px;text-transform:uppercase;">Past</span>
                                @else
                                    <span style="background:#eaf4fb;color:#1a5276;font-size:0.7rem;font-weight:700;padding:2px 8px;border-radius:99px;margin-left:8px;text-transform:uppercase;">
                                        in {{ \Carbon\Carbon::today()->diffInDays($date) }} day{{ \Carbon\Carbon::today()->diffInDays($date) === 1 ? '' : 's' }}
                                    </span>
                                @endif
                            </div>
                            <div style="font-weight:800;font-size:1rem;color:{{ $barColor }};">
                                {{ $booked }} / {{ $limit }}
                            </div>
                        </div>

                        {{-- Progress bar --}}
                        <div style="background:#e0ede6;border-radius:99px;height:8px;overflow:hidden;margin-bottom:6px;">
                            <div style="width:{{ $pct }}%;background:{{ $barColor }};height:100%;border-radius:99px;transition:width 0.3s;"></div>
                        </div>

                        <div style="font-size:0.8rem;color:#5a8a6e;">
                            @if($isFull)
                                <span style="color:#e74c3c;font-weight:600;">Fully booked</span> — no more slots on this day.
                            @else
                                <span style="color:#27ae60;font-weight:600;">{{ $available }} slot{{ $available === 1 ? '' : 's' }} remaining</span>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

</div>

@endsection