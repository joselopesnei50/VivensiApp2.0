<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\Push\PushService;
use Illuminate\Http\Request;

/** Liga e desliga os avisos no celular deste aparelho. */
class PushSubscriptionController extends Controller
{
    public const SESSION_KEY = 'push_endpoint_hash';

    /** Liga (ou confirma) os avisos neste aparelho para quem está logado. */
    public function store(Request $request)
    {
        abort_unless(PushService::configured(), 503, 'Avisos no celular ainda não configurados.');

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', 'url', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aesgcm,aes128gcm'],
        ]);

        $user = $request->user();
        $hash = PushSubscription::hashEndpoint($data['endpoint']);

        // um aparelho é de uma pessoa só: se outra pessoa entrar nele, passa a ser dela
        PushSubscription::updateOrCreate(['endpoint_hash' => $hash], [
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'],
            'auth_token' => $data['keys']['auth'],
            'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm',
            'device' => mb_substr(self::deviceName((string) $request->userAgent()), 0, 120),
        ]);
        $request->session()->put(self::SESSION_KEY, $hash);

        return response()->json(['ok' => true]);
    }

    /** Desliga os avisos neste aparelho. */
    public function destroy(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        PushSubscription::where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->where('user_id', $request->user()->id)->delete();
        $request->session()->forget(self::SESSION_KEY);

        return response()->json(['ok' => true]);
    }

    /** Aviso de teste para a própria pessoa. */
    public function test(Request $request, PushService $push)
    {
        $n = $push->sendToUser($request->user()->id, [
            'title' => 'Avisos ligados',
            'body' => 'Pronto! A Vivensi vai te avisar por aqui.',
            'url' => '/dashboard',
            'tag' => 'teste',
        ]);

        return response()->json(['ok' => $n > 0, 'sent' => $n]);
    }

    public static function deviceName(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Aparelho',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari',
            default => '',
        };

        return trim("$os $browser");
    }
}
