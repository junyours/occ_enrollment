<?php

namespace App\Http\Controllers\Mis;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserInformation;
use App\Models\UserLog;
use App\Services\AccountPasswordChange;
use App\Services\SignInSwitch;
use App\Services\TemporaryPassword;
use App\Support\PersonName;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class MisController extends Controller
{
    /** Accounts the MIS users page never lists or changes. */
    private const HIDDEN_ROLES = ['super_admin', 'mis'];

    /** Roles that MIS can give a new account: the ones the Add User form offers. */
    private const NEW_ACCOUNT_ROLES = [
        'academic_dean', 'announcement_admin', 'billing', 'cashier', 'evaluator', 'faculty',
        'gened_coordinator', 'guidance', 'librarian', 'nstp_director', 'ojt_coordinator', 'president',
        'program_head', 'registrar', 'research_coordinator', 'student', 'vpaa',
    ];

    private const PROFILE_FIELDS = [
        'first_name', 'last_name', 'middle_name', 'post_nominals', 'gender', 'birthday',
        'civil_status', 'contact_number', 'present_address', 'zip_code',
    ];

    public  function misFacultyList()
    {
        return Inertia::render('Mis/Faculties');
    }

    public function misStudentList()
    {
        return Inertia::render('Mis/Students');
    }

    public function recycleBin()
    {
        return Inertia::render('Mis/RecycleBin');
    }

    public function users(Request $request)
    {
        $users = User::query()
            ->select(
                'users.id',
                'users.user_id_no',
                'users.user_role',
                'user_information.first_name',
                'user_information.last_name',
                'user_information.middle_name',
                'user_information.post_nominals',
                'user_information.gender',
                'user_information.birthday',
                'user_information.civil_status',
                'user_information.contact_number',
                // The email they sign in with and get password codes at; the profile keeps its own copy.
                'users.email',
                'user_information.email_address as profile_email',
                'user_information.present_address',
                'user_information.zip_code',
                'users.active',
                'users.password_change',
                'users.temporary_password_at',
                'users.first_login_at',
                'users.created_at'
            )
            ->withCasts(['first_login_at' => 'datetime'])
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
                            ->orWhere('users.email', 'like', '%' . $search . '%')
                            ->orWhere('users.user_role', 'like', '%' . $search . '%')
                            ->orWhere('user_information.contact_number', 'like', '%' . $search . '%');
                    });
                } else {
                    // Map field names to their table columns
                    $fieldMap = [
                        'user_id_no' => 'users.user_id_no',
                        'first_name' => 'user_information.first_name',
                        'last_name' => 'user_information.last_name',
                        'email' => 'users.email',
                        'user_role' => 'users.user_role',
                        'contact_number' => 'user_information.contact_number',
                    ];

                    if (isset($fieldMap[$searchField])) {
                        $query->where($fieldMap[$searchField], 'like', '%' . $search . '%');
                    }
                }
            })
            ->orderByRaw("CASE
                                WHEN user_role = 'student' THEN 1
                                WHEN user_role = 'librarian' THEN 3

                                WHEN user_role = 'president' THEN 10
                                WHEN user_role = 'program_head' THEN 11
                                WHEN user_role = 'registrar' THEN 12
                                WHEN user_role = 'nstp_director' THEN 13
                                WHEN user_role = 'gened_coordinator' THEN 14
                                WHEN user_role = 'vpaa' THEN 15
                                WHEN user_role = 'evaluator' THEN 16
                                WHEN user_role = 'mis' THEN 17
                                WHEN user_role = 'guidance' THEN 18
                                WHEN user_role = 'announcement_admin' THEN 19
                                WHEN user_role = 'faculty' THEN 20
                                ELSE 20
                            END")
            ->orderByRaw('COALESCE(user_information.last_name, users.user_id_no)')
            ->orderBy('users.created_at', 'desc')
            ->whereNotIn('users.user_role', self::HIDDEN_ROLES)
            ->paginate(10);

        // Only for the people on this page: as part of the list it was looked up for everybody first.
        // And by their highest ID, because asking for the newest date would read all of their rows.
        $lastSeen = UserLog::whereIn('id', UserLog::selectRaw('max(id)')->whereIn('user_id', $users->modelKeys())->groupBy('user_id')->pluck('max(id)'))
            ->pluck('created_at', 'user_id');

        $users->through(fn (User $user) => [
            ...Arr::except($user->toArray(), ['active', 'password_change']),
            'can_sign_in' => ! SignInSwitch::isOff($user),
            'must_change_password' => $user->requiresPasswordChange(),
            'last_seen_at' => $lastSeen[$user->id] ?? null,
        ]);

        $users->appends($request->query());

        return Inertia::render('Mis/Users/Index', [
            'users' => $users,
            'filters' => $request->only(['search', 'searchField', 'role'])
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id_no' => ['required', 'string', 'max:255', 'unique:users,user_id_no'],
            'user_role' => ['required', Rule::in(self::NEW_ACCOUNT_ROLES)],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'user_id_no.required' => 'User ID number is required.',
            'user_id_no.unique' => 'This user ID number already exists.',
            'user_role.required' => 'User role is required.',
            'user_role.in' => 'Invalid user role selected.',
            'password.required' => 'Password is required.',
            'password.min' => 'Password must be at least 8 characters.',
            'password.confirmed' => 'Password confirmation does not match.',
        ]);

        User::create([
            'user_id_no' => strtoupper($validated['user_id_no']),
            'user_role' => $validated['user_role'],
            'password' => Hash::make($validated['password']),
        ]);

        return redirect()->back(fallback: route('mis-users'))->with('success', 'User created successfully.');
    }

    public function update(Request $request, $id)
    {
        $user = $this->account($id);

        // A profile cannot be stored without a name. An account that has no profile yet can still
        // get its ID number or email fixed.
        $savesProfile = $user->information
            || collect(self::PROFILE_FIELDS)->contains(fn ($field) => $request->filled($field));

        // The role is not read here: this page only shows it.
        $validated = $request->validate([
            'user_id_no' => ['required', 'string', 'max:255', Rule::unique('users', 'user_id_no')->ignore($user->id)],
            'first_name' => [Rule::requiredIf($savesProfile), 'nullable', 'string', 'max:255'],
            'last_name' => [Rule::requiredIf($savesProfile), 'nullable', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'post_nominals' => ['nullable', 'string', 'max:100'],
            'gender' => ['nullable', 'in:Male,Female'],
            'birthday' => ['nullable', 'date'],
            'civil_status' => ['nullable', 'string', 'max:50'],
            'contact_number' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'present_address' => ['nullable', 'string', 'max:255'],
            'zip_code' => ['nullable', 'string', 'max:10'],
        ], [
            'user_id_no.required' => 'User ID number is required.',
            'user_id_no.unique' => 'This user ID number already exists.',
            'first_name.required' => 'First name is required.',
            'last_name.required' => 'Last name is required.',
        ]);

        $account = ['user_id_no' => strtoupper($validated['user_id_no'])];
        $profile = Arr::only($validated, self::PROFILE_FIELDS);
        if (array_key_exists('post_nominals', $profile)) {
            $profile['post_nominals'] = PersonName::postNominals($profile['post_nominals']);
        }

        // The login email and the profile email can differ, because people who change their own
        // email only change the login one. Leave both alone unless this save changes the email.
        $emailChanged = array_key_exists('email', $validated) && $validated['email'] !== $user->email;

        if ($emailChanged) {
            if ($validated['email'] !== null
                && User::where('email', $validated['email'])->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'Another account already uses this email.']);
            }

            $account['email'] = $validated['email'];
            $profile['email_address'] = $validated['email'];
        }

        DB::transaction(function () use ($user, $account, $profile, $savesProfile) {
            $user->update($account);

            if ($savesProfile) {
                UserInformation::updateOrCreate(['user_id' => $user->id], $profile);
            }
        });

        // Back to the same page of the list, with the same search.
        return redirect()
            ->back(fallback: route('mis-users'))
            ->with('success', 'User updated successfully.');
    }

    /** Gives a temporary password, in the answer only, and signs the person out everywhere. */
    public function temporaryPassword(Request $request, AccountPasswordChange $passwords, $id)
    {
        $user = $this->account($id);
        $password = TemporaryPassword::make();
        $passwords->change($request, $user, $password, ['password_change' => false, 'temporary_password_at' => now()]);

        return response()
            ->json(['password' => $password, 'temporary_password_at' => $user->temporary_password_at->toISOString()])
            ->header('Cache-Control', 'no-store');
    }

    public function signIn(Request $request, $id)
    {
        $validated = $request->validate(['can_sign_in' => ['required', 'boolean']]);
        $user = $this->account($id);
        SignInSwitch::turn($user, (bool) $validated['can_sign_in']);

        return response()->json(['can_sign_in' => ! SignInSwitch::isOff($user)]);
    }

    /** Accounts the list hides cannot be changed by calling these addresses directly either. */
    private function account($id): User
    {
        $user = User::with('information')->whereNotIn('user_role', self::HIDDEN_ROLES)->find($id);
        abort_unless($user, 404, 'User not found.');

        return $user;
    }
}
