<?php

namespace App\Http\Controllers;

use App\Services\StudentDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StudentDashboardController extends Controller
{
    /** The student's home page; students land here after signing in. */
    public function view(Request $request, StudentDashboard $dashboard)
    {
        return Inertia::render('StudentDashboard/Dashboard', [
            'dashboard' => fn() => $dashboard->build((int) $request->user()->id),
        ]);
    }
}
