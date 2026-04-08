<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;

class ActivityLogsController extends Controller
{
    public function index(Request $request)
    {
        $query = ActivityLog::with('user')->latest();

        if ($request->filled('role')) {
            $query->where('user_role', $request->role);
        }

        if ($request->filled('action')) {
            $query->where('action', 'like', "%{$request->action}%");
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(fn($q) =>
                $q->where('user_name',   'like', "%{$search}%")
                  ->orWhere('action',      'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
            );
        }

        $logs = $query->paginate(30)->withQueryString();

        // Distinct actions for filter dropdown
        $actions = ActivityLog::select('action')->distinct()->orderBy('action')->pluck('action');

        return view('admin.logs', compact('logs', 'actions'));
    }

    public function clear()
    {
        ActivityLog::truncate();

        \App\Services\ActivityLogger::log(
            'Cleared Activity Logs',
            Auth()->user()->name . ' cleared all activity logs.'
        );

        return back()->with('success', 'All activity logs cleared.');
    }
}