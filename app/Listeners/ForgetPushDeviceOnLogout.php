<?php

namespace App\Listeners;

use App\Http\Controllers\PushSubscriptionController;
use App\Models\PushSubscription;
use Illuminate\Auth\Events\Logout;

/**
 * Ao sair do sistema, este aparelho para de receber avisos dessa pessoa
 * (importante em celular ou computador compartilhado na organização).
 */
class ForgetPushDeviceOnLogout
{
    public function handle(Logout $event): void
    {
        if (! $event->user || ! app()->bound('session')) {
            return;
        }
        $hash = session(PushSubscriptionController::SESSION_KEY);
        if ($hash) {
            PushSubscription::where('endpoint_hash', $hash)->where('user_id', $event->user->getAuthIdentifier())->delete();
        }
    }
}
