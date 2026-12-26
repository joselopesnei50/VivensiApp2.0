<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Services\Push\PushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Leva um aviso do sininho para o celular de quem o recebeu. */
class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $notificationId) {}

    public function handle(PushService $push): void
    {
        $n = Notification::withoutGlobalScopes()->find($this->notificationId);
        if (! $n || ! $n->user_id || $n->read_at) {
            return;
        }
        $push->sendToUser((int) $n->user_id, [
            'title' => (string) $n->title,
            'body' => (string) $n->message,
            'url' => $n->link,
            'tag' => 'n'.$n->id,
        ]);
    }
}
