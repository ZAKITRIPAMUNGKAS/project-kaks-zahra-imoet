<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $users = User::orderBy('id')->get();

        return view('users.index', ['users' => $users]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/\A[^\x00]+\z/u'],
            'npp' => ['required', 'string', User::NPP_VALIDATION_PATTERN, 'unique:users,npp'],
            'password' => ['required', 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/'],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_OPERATOR, User::ROLE_READER])],
        ]);

        try {
            User::create([
                'name' => $validated['name'],
                'npp' => $validated['npp'],
                'password' => $validated['password'],
                'role' => $validated['role'],
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['npp' => 'NPP ini sudah digunakan.']);
        }

        return redirect()->route('users.index')->with('status', 'Akun pengguna baru berhasil dibuat.');
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $user->is_active = ! $user->is_active;
        if (! $user->is_active) {
            $user->setRememberToken(null);
        }
        $user->save();

        return redirect()->route('users.index')->with('status', "Status akun {$user->name} diperbarui.");
    }
}
