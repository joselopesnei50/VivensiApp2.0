<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AiLowBalanceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $heading, public string $body, public string $amount, public bool $empty)
    {
    }

    public function build()
    {
        return $this->subject($this->empty ? 'O saldo da IA acabou: recarregue a DeepSeek' : "Saldo da IA baixo: restam {$this->amount}")
            ->view('emails.ai_low_balance');
    }
}
