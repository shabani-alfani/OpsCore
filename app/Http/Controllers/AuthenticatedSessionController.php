<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /** Show the Crypto-template sign-in page. */
    public function create(): View
    {
        return view('auth.login');
    }

    /** Authenticate a user and start a protected session. */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'The provided credentials do not match our records.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()
            ->intended(route('dashboard', absolute: false))
            ->with('swal', [
                'icon' => 'success',
                'title' => 'Welcome back',
                'text' => 'You have signed in successfully.',
            ]);
    }

    /** End the authenticated session. */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('swal', [
            'icon' => 'success',
            'title' => 'Signed out',
            'text' => 'You have been signed out successfully.',
        ]);
    }
}
