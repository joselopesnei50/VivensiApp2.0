<?php

// ── Login / Logout ────────────────────────────────────────────────────────────
Route::get('/login', function () {
    return response()
        ->view('auth.login')
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache')
        ->header('Expires', '0');
})->name('login');

Route::post('/login',  [App\Http\Controllers\LoginController::class, 'authenticate'])->middleware('throttle:10,1');
Route::post('/logout', [App\Http\Controllers\LoginController::class, 'logout'])->name('logout');

// ── Entrar com digital ou rosto (WebAuthn) ───────────────────────────────────
// (sem 'guest': quem já está logado recebe o endereço do painel em JSON, não um redirecionamento)
Route::post('/login/biometria/opcoes', [App\Http\Controllers\PasskeyController::class, 'loginOptions'])->name('passkey.login.options')->middleware('throttle:20,1');
Route::post('/login/biometria',        [App\Http\Controllers\PasskeyController::class, 'login'])->name('passkey.login')->middleware('throttle:10,1');

// ── 2FA Challenge ─────────────────────────────────────────────────────────────
Route::middleware('auth')->group(function () {
    Route::get('/2fa/challenge',  [App\Http\Controllers\TwoFactorChallengeController::class, 'show'])->name('2fa.challenge');
    Route::post('/2fa/challenge', [App\Http\Controllers\TwoFactorChallengeController::class, 'verify'])->name('2fa.verify')->middleware('throttle:10,1');
});

// ── Recuperação de senha ──────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password',       [App\Http\Controllers\Auth\ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password',      [App\Http\Controllers\Auth\ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [App\Http\Controllers\Auth\ResetPasswordController::class, 'showResetForm'])->middleware('no.referrer')->name('password.reset');
    Route::post('/reset-password',       [App\Http\Controllers\Auth\ResetPasswordController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');
});

// ── Registro ──────────────────────────────────────────────────────────────────
Route::get('/register',             [App\Http\Controllers\RegisterController::class, 'showRegistrationForm'])->name('register');
Route::post('/register',            [App\Http\Controllers\RegisterController::class, 'register'])->middleware('throttle:10,1');

// ── Contrato de Adesao (post-registro, pre-pagamento) ────────────────────────
// Middleware 'subscription' NAO se aplica aqui (bypass explicito no CheckSubscription).
Route::middleware(['auth'])->group(function () {
    Route::get('/register/contrato',                         [App\Http\Controllers\AdesaoController::class, 'show'])->name('adesao.show');
    Route::post('/register/contrato/dados',                  [App\Http\Controllers\AdesaoController::class, 'storeData'])->middleware('throttle:10,1')->name('adesao.store-data');
    Route::get('/register/contrato/{contract}/revisar',      [App\Http\Controllers\AdesaoController::class, 'review'])->name('adesao.review');
    Route::post('/register/contrato/{contract}/assinar',     [App\Http\Controllers\AdesaoController::class, 'sign'])->middleware('throttle:10,1')->name('adesao.sign');
    Route::get('/register/contrato/{contract}/download',     [App\Http\Controllers\AdesaoController::class, 'download'])->name('adesao.download');
});
