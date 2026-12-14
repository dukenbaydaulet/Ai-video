<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AccountController
{
    private function credentials(Request $request, ?User $account = null): array
    {
        $phone = $request->input('phone');
        if (is_string($phone)) {
            $request->merge(['phone' => preg_replace('/[+()\s-]/', '', $phone)]);
        }
        $rules = ['required', 'string', 'regex:/^7[0-9]{10}$/D'];
        if ($account !== null) {
            $unique = Rule::unique('users', 'phone');
            $rules[] = $account->exists ? $unique->ignore($account) : $unique;
        }
        return $request->validate([
            'phone' => $rules,
            'password' => [$account?->exists ? 'nullable' : 'required', 'string', 'min:4', 'max:72', function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('Құпиясөз 72 байттан аспауы керек.');
                }
            }],
        ], [
            'phone.required' => 'Телефон нөмірін енгізіңіз.',
            'phone.regex' => 'Телефон нөмірін толық енгізіңіз.',
            'phone.unique' => 'Бұл нөмір тіркелген.',
            'password.required' => 'Құпиясөзді енгізіңіз.',
            'password.min' => 'Құпиясөз кемінде 4 таңбадан тұруы керек.',
        ]);
    }

    public function login(Request $request)
    {
        if (!Auth::attempt($this->credentials($request))) {
            throw ValidationException::withMessages(['phone' => 'Телефон нөмірі немесе құпиясөз қате.']);
        }
        $request->session()->regenerate();
        return redirect()->intended('/');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function users()
    {
        return Inertia::render('Admin', ['users' => User::orderByDesc('id')->get(['id', 'name', 'phone', 'is_admin'])]);
    }

    public function store(Request $request)
    {
        return $this->saveAccount($request, new User());
    }

    public function edit(User $user)
    {
        return Inertia::render('AdminAccount', ['account' => $user->only('id', 'name', 'phone', 'is_admin')]);
    }

    public function update(Request $request, User $user)
    {
        return $this->saveAccount($request, $user);
    }

    private function saveAccount(Request $request, User $user)
    {
        $credentials = $this->credentials($request, $user);
        $profile = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'in:user,admin'],
        ], ['name.required' => 'Аты-жөнін енгізіңіз.']);
        if (empty($credentials['password']) && !$request->filled('password')) {
            unset($credentials['password']);
        }
        $user->fill($credentials);
        $user->name = $profile['name'];
        $user->is_admin = $profile['role'] === 'admin';
        $user->save();
        if ($request->user()->is($user) && !$user->is_admin) {
            return redirect()->route('projects.index');
        }
        return redirect()->route('admin.users')->with('success', 'Аккаунт сақталды.');
    }
}
