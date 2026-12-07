<?php

namespace App\Http\Controllers;

use App\Services\StudentTodo;
use Illuminate\Http\Request;

class StudentTodoController extends Controller
{
    /** The signed-in student's unfinished classwork in one school year. */
    public function index(Request $request, StudentTodo $todo)
    {
        $data = $request->validate([
            'schoolYearId' => ['required', 'integer'],
        ]);

        return response()->json([
            'items' => $todo->forStudent((int) $request->user()->id, (int) $data['schoolYearId']),
        ]);
    }
}
