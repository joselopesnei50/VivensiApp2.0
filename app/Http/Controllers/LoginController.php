<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Support\LoginLockout;

class LoginController extends Controller
{
    // Limites de tentativa (conta+IP e só conta): ver App\Support\LoginLockout.

    // Processa o Login
    public function authenticate(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $email = (string) $request->input('email');

        if ($seconds = LoginLockout::lockedFor($email, $request->ip())) {
            $minutes = (int) ceil($seconds / 60);

            return back()->with(
                'error',
                "Muitas tentativas de login. Tente novamente em {$minutes} minuto(s) ou redefina sua senha em \"Esqueceu?\"."
            )->withInput($request->only('email'));
        }

        // "Manter-me conectado" (antes a caixinha era ignorada e a sessão caía em 2h)
        if (Auth::attempt(['email' => $request->email, 'password' => $request->password], $request->boolean('remember'))) {
            LoginLockout::succeeded($email, $request->ip());

            // Membro suspenso pelo administrador não entra (antes entrava normalmente).
            if (Auth::user()->status === 'suspended') {
                Auth::logout();
                return back()->with('error', 'Seu acesso foi suspenso pelo administrador da organização.')
                             ->withInput($request->only('email'));
            }

            $request->session()->regenerate();

            $user = Auth::user();
            $user->update(['last_login_at' => now()]);
            // convite de um toque para entrar com a digital da próxima vez
            $request->session()->put('convite_digital', true);   // o convite lê e apaga (depois do código de 2 etapas, se houver)

            return redirect(self::homeFor($user));
        }

        LoginLockout::failed($email, $request->ip());

        return back()->with('error', 'As credenciais fornecidas estão incorretas.')
                     ->withInput($request->only('email'));
    }

    /** Para onde vai quem acabou de entrar (senha ou digital). */
    public static function homeFor(\App\Models\User $user): string
    {
        if ($user->isSuperAdmin() || $user->is_platform_team) {
            return '/admin';
        }

        // Credenciado nao tem acesso ao dashboard nem a nenhum outro painel;
        // vai direto pro painel proprio /credenciado (que auto-redireciona
        // ao workspace se so ha 1 projeto vinculado).
        if ($user->isCredenciado()) {
            return '/credenciado';
        }

        return '/dashboard';
    }

    public function logout(Request $request)
    {
        Auth::logout();
 
        $request->session()->invalidate();
     
        $request->session()->regenerateToken();
     
        return redirect('/login');
    }
}
