<?php

namespace App\Services\Sdr;

use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\Sdr\SdrTarget;

/**
 * Escreve a abordagem de cada organização: começa pelo que interessa a ela
 * (a dor, os editais encontrados), não pela Vivensi; um convite leve no fim.
 */
class SdrWriter
{
    public function __construct(private SdrAi $ai) {}

    public function write(SdrTarget $t, ?SdrPlan $plan = null): SdrTarget
    {
        $pitch = config('sdr.pitch');
        $arg = (string) (($plan?->content['argumentos'] ?? [])[$t->kind] ?? '');
        $canalPadrao = $t->kind === 'lead' ? 'whatsapp' : ($t->email ? 'email' : ($t->phone ? 'ligacao' : 'email'));

        $guia = match ($t->kind) {
            'ong' => "É uma ONG/OSC. Abra com o presente: os editais abertos encontrados (cite 1 ou 2 pelo nome e prazo, se houver). Ligue à dor real: para disputar e prestar contas é preciso comprovar atendimentos, metas e resultados. Mostre em uma frase como a Vivensi ajuda nisso, com um dos casos. Convite leve: 'posso te mostrar em 15 minutos' ou responder a mensagem.",
            'orgao' => "É um órgão público ou conselho. Fale de acompanhar as OSCs parceiras (metas, atendimentos, prestação de contas, MROSC) num só lugar. Tom institucional e respeitoso. Proponha uma conversa curta de apresentação.",
            default => "É alguém que JÁ entrou em contato com a Vivensi (anúncio, site ou WhatsApp). Não comece vendendo nem marcando reunião. Agradeça, pergunte como a organização trabalha hoje e qual é a maior dificuldade (beneficiários, prestação de contas, editais), e ofereça ajuda concreta. A reunião só se a pessoa quiser.",
        };

        $dados = array_filter([
            'nome' => $t->name, 'cidade' => trim($t->city . ($t->uf ? ' - ' . $t->uf : '')), 'site' => $t->website,
            'sobre (texto público encontrado)' => $t->snippet, 'areas' => $t->areas,
            'editais_abertos_que_combinam' => $t->diagnosis ?: null,
        ]);

        $system = <<<TXT
Você é o SDR da Vivensi e escreve como José Lopes Nei, fundador, que conhece o terceiro setor por dentro.
Escreva uma primeira mensagem curta (até 120 palavras), humana, em português do Brasil, sem jargão de marketing,
sem exclamações em excesso, sem emojis. Use SOMENTE os fatos dados: não invente nada sobre a organização
(nem projetos, nem números, nem nomes de pessoas) e não prometa resultados.
TXT;
        $user = "ORGANIZAÇÃO\n" . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . "\n\nSOBRE A VIVENSI\n" . json_encode($pitch, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . ($arg !== '' ? "\n\nARGUMENTO DA SEMANA PARA ESTE PÚBLICO\n" . $arg : '')
            . "\n\nCOMO ABORDAR\n" . $guia
            . "\n\nCanal sugerido: {$canalPadrao}. Para e-mail, inclua um assunto curto e específico (sem 'oportunidade imperdível')."
            . "\nJSON: {\"canal\": \"email|whatsapp|ligacao\", \"assunto\": \"...\", \"mensagem\": \"texto sem assinatura\"}";

        $r = $this->ai->json($system, $user);
        $canal = in_array($r['canal'] ?? '', ['email', 'whatsapp', 'ligacao'], true) ? $r['canal'] : $canalPadrao;
        $msg = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', is_string($r['mensagem'] ?? null) ? strip_tags($r['mensagem']) : '')));
        if (mb_strlen($msg) < 40) {
            throw new \RuntimeException('A IA não escreveu a mensagem.');
        }
        $msg = mb_substr($msg, 0, 1800);
        $body = $msg . "\n\n" . config('sdr.signature');
        if ($t->kind !== 'lead') {
            $body .= "\n\nConheça e converse com a gente: " . config('sdr.cta_url')
                . "\nSe preferir não receber mais mensagens, é só responder \"sair\".";
        }
        $t->update([
            'approach_channel' => $canal,
            'approach_subject' => SdrAi::s($r['assunto'] ?? '', 150) ?: 'Uma ideia para a ' . mb_substr($t->name, 0, 80),
            'approach_body'    => $body,
            'status'           => 'preparado',
        ]);
        SdrAction::log('abordagem', "Abordagem preparada para {$t->name} ({$canal}).", $t->id);
        return $t;
    }

    /**
     * Retorno para quem não respondeu: curto, traz um valor novo (outro
     * edital, uma pergunta sobre a rotina deles) e não cobra resposta.
     */
    public function followUp(SdrTarget $t): SdrTarget
    {
        $n = (int) $t->followups + 1;
        $ultimo = $n >= (int) config('sdr.max_followups');
        $anterior = trim(preg_replace('/\n\n' . preg_quote((string) config('sdr.signature'), '/') . '.*$/s', '', (string) $t->approach_body));
        $dados = array_filter([
            'nome' => $t->name, 'cidade' => trim($t->city . ($t->uf ? ' - ' . $t->uf : '')),
            'areas' => $t->areas, 'editais_abertos_que_combinam' => $t->diagnosis ?: null,
        ]);
        $system = <<<TXT
Você é o SDR da Vivensi e escreve como José Lopes Nei, fundador. Escreva um RETORNO curto (até 70 palavras)
para quem não respondeu a mensagem anterior. Traga algo novo e útil (outro edital, um prazo que está chegando,
uma pergunta simples sobre como eles fazem hoje), sem cobrar resposta, sem culpa, sem "só passando para lembrar".
Use SOMENTE os fatos dados. Sem emojis.
TXT;
        $user = "ORGANIZAÇÃO\n" . json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . "\n\nMENSAGEM ANTERIOR\n" . mb_substr($anterior, 0, 1200)
            . ($ultimo ? "\n\nEste é o último retorno: deixe a porta aberta de forma gentil, dizendo que não vai insistir." : '')
            . "\n\nJSON: {\"mensagem\": \"texto sem assinatura\"}";
        $r = $this->ai->json($system, $user);
        $msg = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', is_string($r['mensagem'] ?? null) ? strip_tags($r['mensagem']) : '')));
        if (mb_strlen($msg) < 30) {
            throw new \RuntimeException('A IA não escreveu o retorno.');
        }
        $body = mb_substr($msg, 0, 1200) . "\n\n" . config('sdr.signature');
        if ($t->kind !== 'lead') {
            $body .= "\n\nSe preferir não receber mais mensagens, é só responder \"sair\".";
        }
        $subject = (string) $t->approach_subject;
        $t->update([
            'approach_subject' => str_starts_with($subject, 'Re: ') ? $subject : mb_substr('Re: ' . $subject, 0, 150),
            'approach_body'    => $body,
            'status'           => 'preparado',
            'followups'        => $n,
            'last_followup_at' => now(),
        ]);
        SdrAction::log('abordagem', "Retorno {$n} preparado para {$t->name}, que ainda não respondeu.", $t->id);
        return $t;
    }
}
