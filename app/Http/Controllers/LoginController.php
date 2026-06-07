<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        // Use config() so login works when config is cached (env() returns null after config:cache)
        $envUsername = config('log-viewer.username', '');
        $envPassword = config('log-viewer.password', '');

        // Check if env variables are set and not empty
        if ($envUsername === '' || $envPassword === '') {
            throw ValidationException::withMessages([
                'username' => ['Log viewer authentication is not configured. Please set LOG_VIEWER_USERNAME and LOG_VIEWER_PASSWORD in your .env file.'],
            ]);
        }

        // Trim values for comparison
        $envUsername = trim($envUsername);
        $envPassword = trim($envPassword);

        // Compare trimmed values
        $inputUsername = trim($request->username);
        $inputPassword = trim($request->password);

        if ($inputUsername === $envUsername && $inputPassword === $envPassword) {
            $request->session()->put('log_viewer_authenticated', true);
            $request->session()->put('log_viewer_username', $request->username);

            return redirect()->intended('/log-viewer');
        }

        throw ValidationException::withMessages([
            'username' => ['These credentials do not match our records.'],
        ]);
    }

    public function logout(Request $request)
    {
        $request->session()->forget('log_viewer_authenticated');
        $request->session()->forget('log_viewer_username');

        return redirect('/login')->with('message', 'You have been logged out.');
    }
}
