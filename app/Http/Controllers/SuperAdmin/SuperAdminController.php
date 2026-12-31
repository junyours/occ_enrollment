<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Mail\StudentCredentialsMail;
use App\Mail\StudentResetCredentialsMail;
use App\Models\User;
use App\Services\AccountPasswordChange;
use App\Services\HomePage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redirect;

class SuperAdminController extends Controller
{
    public function view(Request $request)
    {
        $users = User::query()
            ->select(
                'users.id',
                'users.user_id_no',
                'users.user_role',
                'user_information.first_name',
                'user_information.last_name',
                'user_information.middle_name',
                'user_information.gender',
                'user_information.birthday',
                'user_information.civil_status',
                'user_information.contact_number',
                'user_information.email_address as email',
                'user_information.present_address',
                'user_information.zip_code'
            )
            ->leftJoin('user_information', 'users.id', '=', 'user_information.user_id')
            ->when($request->role && $request->role !== 'all', function ($query, $role) use ($request) {
                $query->where('users.user_role', $request->role);
            })
            ->when($request->search, function ($query, $search) use ($request) {
                $searchField = $request->searchField ?? 'all';

                if ($searchField === 'all') {
                    $query->where(function ($q) use ($search) {
                        $q->where('users.user_id_no', 'like', '%' . $search . '%')
                            ->orWhere('user_information.first_name', 'like', '%' . $search . '%')
                            ->orWhere('user_information.last_name', 'like', '%' . $search . '%')
                            ->orWhere('user_information.middle_name', 'like', '%' . $search . '%')
                            ->orWhere('user_information.email_address', 'like', '%' . $search . '%')
                            ->orWhere('users.user_role', 'like', '%' . $search . '%')
                            ->orWhere('user_information.contact_number', 'like', '%' . $search . '%');
                    });
                } else {
                    // Map field names to their table columns
                    $fieldMap = [
                        'user_id_no' => 'users.user_id_no',
                        'first_name' => 'user_information.first_name',
                        'last_name' => 'user_information.last_name',
                        'email' => 'user_information.email_address',
                        'user_role' => 'users.user_role',
                        'contact_number' => 'user_information.contact_number',
                    ];

                    if (isset($fieldMap[$searchField])) {
                        $query->where($fieldMap[$searchField], 'like', '%' . $search . '%');
                    }
                }
            })
            ->orderByRaw("CASE
                WHEN user_role = 'super_admin' THEN 1
                WHEN user_role = 'president' THEN 2
                WHEN user_role = 'program_head' THEN 3
                WHEN user_role = 'registrar' THEN 4
                WHEN user_role = 'evaluator' THEN 5
                WHEN user_role = 'mis' THEN 6
                WHEN user_role = 'guidance' THEN 7
                WHEN user_role = 'announcement_admin' THEN 8
                WHEN user_role = 'faculty' THEN 9
                WHEN user_role = 'student' THEN 10
                ELSE 11
                END")
            ->orderByRaw('COALESCE(user_information.last_name, users.user_id_no)')
            ->paginate(10);

        $users->appends($request->query());

        return Inertia::render('SuperAdmin/Users/Index', [
            'users' => $users,
            'filters' => $request->only(['search', 'searchField', 'role'])
        ]);
    }

    public function impersonate($id, HomePage $homePage)
    {
        // Ensure you're getting a single user, not a collection
        $userToImpersonate = User::findOrFail($id); // ✅ returns a single model

        if (Auth::id() === $userToImpersonate->id) {
            return back()->with('error', 'You cannot impersonate yourself.');
        }

        Session::put('impersonator_id', Auth::id());

        Auth::login($userToImpersonate); // ✅ This expects a single Authenticatable model

        return redirect()->intended($homePage->addressFor($userToImpersonate));
    }

    public function stopImpersonate()
    {
        if (Session::has('impersonator_id')) {
            $originalId = Session::pull('impersonator_id');
            Auth::loginUsingId($originalId);
        }
    }

    public function viewResetPassword()
    {
        return Inertia::render('SuperAdmin/ResetCredentials');
    }

    public function searchUser(Request $request)
    {
        $request->validate([
            'user_id_no' => 'required|string',
        ]);

        $user = User::where('user_id_no', $request->user_id_no)
            ->with('information:id,user_id,first_name,last_name,middle_name')
            ->first();

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        return response()->json([
            'user' => [
                'id' => $user->id,
                'user_id_no' => $user->user_id_no,
                'email' => $user->email,
                'first_login_at' => $user->first_login_at,
                'first_name' => $user->information->first_name ?? '',
                'middle_name' => $user->information->middle_name ?? '',
                'last_name' => $user->information->last_name ?? '',
            ]
        ]);
    }

    public function resetUserCredentials(Request $request, AccountPasswordChange $passwords)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        $password = $this->generateRandomPassword(); // Make sure this returns a plain string

        $user = User::findOrFail($request->user_id);
        $passwords->change($request, $user, $password, ['first_login_at' => null, 'password_change' => false]);

        $student = User::select('users.id', 'user_id_no', 'first_name', 'last_name', 'email_address')
            ->where('users.id', $user->id)
            ->join('user_information', 'users.id', '=', 'user_information.user_id')
            ->first();

        if ($request->email_address) {
            Mail::to($request->email_address)->send(new StudentResetCredentialsMail($student, $password));
        }

        Mail::to($request->email_address)->send(new StudentCredentialsMail($student, $password));

        return Redirect::back()->with('success', 'Credentials successfully reset and emailed.');
    }

    public function changePassword(Request $request, AccountPasswordChange $passwords)
    {
        // The same rule as the page.
        $request->validate(['password' => 'required|string|min:8']);

        $passwords->change($request, User::findOrFail($request->user_id), $request->password);
    }

    private function generateRandomPassword()
    {
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $numbers = '0123456789';

        $password = $uppercase[random_int(0, strlen($uppercase) - 1)] .
            $lowercase[random_int(0, strlen($lowercase) - 1)] .
            $numbers[random_int(0, strlen($numbers) - 1)];

        $allCharacters = $uppercase . $lowercase . $numbers;
        for ($i = 3; $i < 8; $i++) {
            $password .= $allCharacters[random_int(0, strlen($allCharacters) - 1)];
        }

        return str_shuffle($password);
    }
}
