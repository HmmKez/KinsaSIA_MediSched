@extends('layouts.admin')
@section('page-title', 'Activity Logs')

@section('content')

<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;flex-wrap:wrap;gap:12px;">
    <div class="page-header" style="margin-bottom:0;">
        <h1>Activity Logs</h1>
        <p>A live record of every action performed across the system.</p>
    </div>
    <form method="POST" action="{{ route('admin.logs.clear') }}"
          onsubmit="return confirm('Clear ALL activity logs? This cannot be undone.')">
        @csrf @method('DELETE')
        <button type="submit" class="btn btn-red btn-sm">🗑 Clear All Logs</button>
    </form>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.logs') }}">
    <div class="filter-bar" style="margin-bottom:20px;">
        <input type="text" name="search" value="{{ request('search') }}"
               placeholder="Search name, action, or description…"
               style="flex:1;min-width:200px;"/>

        <select name="role">
            <option value="">All Roles</option>
            @foreach(['patient','doctor','admin'] as $r)
                <option value="{{ $r }}" {{ request('role') == $r ? 'selected' : '' }}>
                    {{ ucfirst($r) }}
                </option>
            @endforeach
        </select>

        <select name="action">
            <option value="">All Actions</option>
            @foreach($actions as $a)
                <option value="{{ $a }}" {{ request('action') == $a ? 'selected' : '' }}>{{ $a }}</option>
            @endforeach
        </select>

        <button type="submit" class="btn btn-green btn-sm">Filter</button>
        <a href="{{ route('admin.logs') }}" class="btn btn-outline btn-sm">Reset</a>
    </div>
</form>

@if($logs->isEmpty())
    <div class="card empty-state">
        <div class="empty-icon">📭</div>
        <p>No activity logs found.</p>
    </div>
@else
    <div class="card" style="padding:0;overflow:hidden;">
        <table>
            <thead>
                <tr>
                    <th style="width:160px;">Time</th>
                    <th style="width:140px;">User</th>
                    <th style="width:80px;">Role</th>
                    <th style="width:180px;">Action</th>
                    <th>Description</th>
                    <th style="width:100px;">Subject</th>
                    <th style="width:110px;">IP Address</th>
                </tr>
            </thead>
            <tbody>
                @foreach($logs as $log)
                @php
                    $roleColor = match($log->user_role) {
                        'admin'   => '#8e44ad',
                        'doctor'  => '#2980b9',
                        'patient' => '#27ae60',
                        default   => '#888',
                    };
                    $actionColor = match(true) {
                        str_contains($log->action, 'Delete') || str_contains($log->action, 'Declined') || str_contains($log->action, 'Cancelled') => '#e74c3c',
                        str_contains($log->action, 'Booked') || str_contains($log->action, 'Registered') || str_contains($log->action, 'Accepted') || str_contains($log->action, 'Created') => '#27ae60',
                        str_contains($log->action, 'Updated') || str_contains($log->action, 'Completed') || str_contains($log->action, 'Progress') => '#2980b9',
                        str_contains($log->action, 'Logged') => '#888',
                        default => '#1c2b22',
                    };
                @endphp
                <tr>
                    <td style="font-size:0.82rem;color:#5a8a6e;white-space:nowrap;">
                        <div>{{ $log->created_at->format('M d, Y') }}</div>
                        <div style="font-size:0.76rem;">{{ $log->created_at->format('h:i:s A') }}</div>
                        <div style="font-size:0.72rem;color:#aaa;">{{ $log->created_at->diffForHumans() }}</div>
                    </td>
                    <td>
                        <div style="font-weight:600;font-size:0.88rem;">{{ $log->user_name }}</div>
                        @if($log->user_id)
                            <div style="font-size:0.76rem;color:#aaa;">ID #{{ $log->user_id }}</div>
                        @endif
                    </td>
                    <td>
                        <span style="background:{{ $roleColor }}22;color:{{ $roleColor }};font-size:0.75rem;font-weight:700;padding:3px 10px;border-radius:99px;text-transform:uppercase;">
                            {{ $log->user_role }}
                        </span>
                    </td>
                    <td>
                        <span style="font-weight:700;font-size:0.88rem;color:{{ $actionColor }};">
                            {{ $log->action }}
                        </span>
                    </td>
                    <td style="font-size:0.87rem;color:#3a5a48;max-width:320px;">
                        {{ $log->description ?? '—' }}
                    </td>
                    <td style="font-size:0.82rem;color:#5a8a6e;">
                        @if($log->subject_type && $log->subject_id)
                            <span style="font-family:monospace;">{{ $log->subject_type }} #{{ $log->subject_id }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td style="font-size:0.82rem;color:#aaa;font-family:monospace;">
                        {{ $log->ip_address ?? '—' }}
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="pagination">{{ $logs->links() }}</div>
@endif

@endsection