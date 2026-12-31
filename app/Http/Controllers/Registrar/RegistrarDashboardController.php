<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Services\RegistrarDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RegistrarDashboardController extends Controller
{
    public function view(Request $request, RegistrarDashboard $dashboard)
    {
        // This was the address of the statistics, so the others' old bookmarks still work.
        if ($request->user()->user_role !== 'registrar') {
            return redirect()->route('enrollment.statistics', $request->query());
        }

        return Inertia::render('RegistrarDashboard/Dashboard', [
            'dashboard' => fn () => $dashboard->build(),
        ]);
    }

    public function classesWithoutTeacher(RegistrarDashboard $dashboard)
    {
        return response()->json($dashboard->classesWithoutTeacher());
    }

    public function unfinishedClasses(RegistrarDashboard $dashboard)
    {
        return response()->json($dashboard->unfinishedClasses());
    }
}
