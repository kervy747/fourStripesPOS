<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserController extends Controller
{
    // SHOW USER LIST
    public function index(Request $request)
    {
        $query = User::query();

        // SEARCH BY NAME OR EMAIL
        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // FILTER BY ROLE
        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        // PAGINATED RESULTS
        $users = $query->orderBy('first_name')->paginate(10)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    // SHOW ADD USER FORM
    public function create()
    {
        return view('admin.users.create');
    }

    // STORE NEW USER
    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name'   => ['required', 'string', 'max:255'],
            'last_name'    => ['required', 'string', 'max:255'],
            'email'        => ['required', 'email', 'unique:users,email'],
            'phone_number' => ['required', 'regex:/^0\d{10}$/', 'unique:users,phone_number'],
            'password'     => ['required', 'string', 'min:8', 'confirmed'],
            'role'         => ['required', 'in:admin,staff'],
        ], [
            'phone_number.regex' => 'Phone number must be 11 digits and start with 0.',
        ]);

        $newUser = User::create($validated);

        AuditLog::record(
            action: 'user_management',
            description: 'Created new ' . $newUser->role . ' account for ' . $newUser->first_name . ' ' . $newUser->last_name . '.',
            subjectType: 'User',
            subjectId: $newUser->id,
        );

        return redirect()->route('users.index')->with('success', 'User added successfully.');
    }

    // SHOW EDIT USER FORM
    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    // UPDATE USER
    public function update(Request $request, User $user)
    {
        // PRE-CHECK PASSWORD MATCH
        if ($request->filled('password') && $request->password !== $request->password_confirmation) {
            return back()
                ->withInput()
                ->withErrors(['password' => 'The passwords do not match.'])
                ->with('saved_password', $request->password)
                ->with('saved_password_confirmation', $request->password_confirmation);
        }

        $validated = $request->validate([
            'first_name'   => ['required', 'string', 'max:255'],
            'last_name'    => ['required', 'string', 'max:255'],
            'email'        => ['required', 'email', 'unique:users,email,' . $user->id],
            'phone_number' => ['required', 'regex:/^0\d{10}$/', 'unique:users,phone_number,' . $user->id],
            'password'     => ['nullable', 'string', 'min:8'],
            'role'         => ['required', 'in:admin,staff'],
        ], [
            'phone_number.regex' => 'Phone number must be 11 digits and start with 0.',
        ]);

        // ADMIN CANNOT CHANGE OWN ROLE
        if ($user->id === auth()->id() && $validated['role'] !== $user->role) {
            return back()->withErrors(['role' => 'You cannot change your own role.'])->withInput();
        }

        // BLANK PASSWORD KEEPS THE CURRENT ONE
        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $user->update($validated);

        AuditLog::record(
            action: 'user_management',
            description: 'Updated account for ' . $user->first_name . ' ' . $user->last_name . ' (' . $user->role . ').',
            subjectType: 'User',
            subjectId: $user->id,
        );

        return redirect()->route('users.index')->with('success', 'User updated successfully.');
    }

    // ACTIVATE OR DEACTIVATE USER
    public function toggleStatus(User $user)
    {
        // ADMIN CANNOT DEACTIVATE OWN ACCOUNT
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        $user->is_active = ! $user->is_active;
        $user->save();

        // LOG OUT DEACTIVATED USER
        if (! $user->is_active) {
            DB::table('sessions')->where('user_id', $user->id)->delete();

            $user->setRememberToken(Str::random(60));
            $user->save();
        }

        $status  = $user->is_active ? 'activated' : 'deactivated';
        $message = $user->is_active ? 'User activated successfully.' : 'User deactivated successfully.';

        AuditLog::record(
            action: 'user_management',
            description: ucfirst($status) . ' account for ' . $user->first_name . ' ' . $user->last_name . ' (' . $user->role . ').',
            subjectType: 'User',
            subjectId: $user->id,
        );

        return redirect()->route('users.index')->with('success', $message);
    }
}