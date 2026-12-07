<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Ata da reunião da Sala de Estratégia: resumo no corpo e a ata completa
 * em PDF anexo.
 */
class StrategyMinutesMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public array $ata,
        public string $pdf,
        public string $filename,
    ) {}

    public function build(): self
    {
        $assunto = $this->ata['pauta']
            ? 'Ata da reunião de estratégia: ' . \Illuminate\Support\Str::limit($this->ata['pauta'], 70)
            : 'Ata da reunião de estratégia nº ' . $this->ata['numero'];

        return $this->subject($assunto)
            ->view('emails.strategy_minutes')
            ->attachData($this->pdf, $this->filename, ['mime' => 'application/pdf']);
    }
}
