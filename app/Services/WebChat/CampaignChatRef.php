<?php

namespace App\Services\WebChat;

use App\Models\EmailCampaign;
use App\Models\EmailCampaignRecipient;
use App\Models\User;
use App\Services\CampaignMail\CampaignRenderer;
use Illuminate\Support\Str;

/**
 * Código curto e assinado de um destinatário de campanha de e-mail.
 *
 * Vai no link do chat (/conversar?ref=K3F-7QX2A) e na mensagem pronta do
 * WhatsApp ("código K3F-7QX2A"). Com ele, o Bruno sabe de qual campanha e
 * de qual contato a pessoa veio, sem expor o e-mail na URL.
 *
 * Formato: id do destinatário em base 36 + "-" + 5 caracteres de HMAC.
 * Sem o APP_KEY não dá para forjar o código de outro destinatário.
 * Só vale para campanhas criadas por super admin (prospecção da Vivensi):
 * campanhas das organizações clientes nunca abrem o chat comercial.
 */
class CampaignChatRef
{
    public const PATTERN = '/\b([0-9A-Z]{1,10}-[0-9A-Z]{5})\b/';

    /** Origens conhecidas do link /conversar?origem=... */
    public const ORIGIN_LABELS = [
        'email'      => 'E-mail',
        'instagram'  => 'Instagram',
        'facebook'   => 'Facebook',
        'whatsapp'   => 'WhatsApp',
        'proposta'   => 'Proposta',
        'assinatura' => 'Assinatura de e-mail',
        'qr'         => 'QR code',
        'site'       => 'Site',
        'academy'    => 'Vivensi Academy',
    ];

    public static function make(int $recipientId): string
    {
        return strtoupper(base_convert((string) $recipientId, 10, 36)) . '-' . self::mac($recipientId);
    }

    /** Id do destinatário, se o código for válido. */
    public static function parse(?string $code): ?int
    {
        $code = strtoupper(trim((string) $code));
        if (!preg_match('/^([0-9A-Z]{1,10})-([0-9A-Z]{5})$/', $code, $m)) {
            return null;
        }
        $id = (int) base_convert(strtolower($m[1]), 36, 10);
        return $id > 0 && hash_equals(self::mac($id), $m[2]) ? $id : null;
    }

    /** Destinatário de uma campanha do Super Admin, a partir do código. */
    public static function resolve(?string $code): ?EmailCampaignRecipient
    {
        $id = self::parse($code);
        if (!$id) return null;
        $recipient = EmailCampaignRecipient::with('campaign')->find($id);
        if (!$recipient || !$recipient->campaign) {
            return null;
        }
        return self::isVivensiCampaign($recipient->campaign) ? $recipient : null;
    }

    /** Campanha de prospecção da Vivensi (criada por super admin)? */
    public static function isVivensiCampaign(EmailCampaign $campaign): bool
    {
        $role = User::withoutGlobalScopes()->whereKey($campaign->created_by)->value('role');
        return $role === 'super_admin';
    }

    /** Marca que o destinatário respondeu (1ª vez vale; o canal fica o primeiro). */
    public static function markEngaged(EmailCampaignRecipient $r, string $channel): void
    {
        EmailCampaignRecipient::whereKey($r->id)->whereNull('engaged_at')
            ->update(['engaged_at' => now(), 'engaged_channel' => $channel]);
    }

    /**
     * Funil da campanha depois do clique: quem conversou (chat ou WhatsApp)
     * e quantas reuniões saíram (agendadas no chat da campanha ou com o
     * e-mail de um destinatário, depois do envio).
     *
     * @return array{conversations:int, chat:int, whatsapp:int, meetings:int}
     */
    public static function funnel(EmailCampaign $campaign): array
    {
        $engaged = EmailCampaignRecipient::where('email_campaign_id', $campaign->id)->whereNotNull('engaged_at')
            ->selectRaw('engaged_channel, COUNT(*) as n')->groupBy('engaged_channel')->pluck('n', 'engaged_channel');

        $fromChat = \App\Models\WebChatConversation::where('email_campaign_id', $campaign->id)
            ->whereNotNull('meeting_booking_id')->pluck('meeting_booking_id');
        $since  = $campaign->sent_at ?? $campaign->created_at;
        $emails = EmailCampaignRecipient::where('email_campaign_id', $campaign->id)->pluck('email')->map(fn ($e) => strtolower($e));
        $byEmail = $emails->isEmpty() ? collect() : \App\Models\MeetingBooking::query()
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->whereIn(\DB::raw('LOWER(email)'), $emails->all())->pluck('id');

        return [
            'conversations' => (int) $engaged->sum(),
            'chat'          => (int) ($engaged['chat'] ?? 0),
            'whatsapp'      => (int) ($engaged['whatsapp'] ?? 0),
            'meetings'      => $fromChat->merge($byEmail)->unique()->count(),
        ];
    }

    /** Primeiro código válido dentro de um texto (mensagem de WhatsApp). */
    public static function findInText(string $text): ?EmailCampaignRecipient
    {
        if (!preg_match_all(self::PATTERN, strtoupper($text), $m)) return null;
        foreach ($m[1] as $code) {
            if ($r = self::resolve($code)) return $r;
        }
        return null;
    }

    /** Origem do link (?origem=instagram), limpa. */
    public static function cleanOrigin(?string $origin): ?string
    {
        $o = Str::slug(mb_substr((string) $origin, 0, 30));
        return $o === '' ? null : mb_substr($o, 0, 30);
    }

    /** O link aponta para a página do chat (/conversar) deste sistema? */
    public static function isChatLink(string $url): bool
    {
        $p = parse_url($url);
        if (!$p || empty($p['host']) || rtrim($p['path'] ?? '', '/') !== '/conversar') {
            return false;
        }
        $host = strtolower(preg_replace('/^www\./', '', $p['host']));
        $own = strtolower(preg_replace('/^www\./', '', (string) parse_url((string) config('app.url'), PHP_URL_HOST)));
        return in_array($host, array_filter([$own, 'vivensi.app.br']), true);
    }

    /** Acrescenta ref (e origem=email) a um link /conversar. */
    public static function withRef(string $url, string $code): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        if (!empty($q['ref'])) return $url;
        $add = ['ref' => $code] + (empty($q['origem']) ? ['origem' => 'email'] : []);
        $frag = parse_url($url, PHP_URL_FRAGMENT);
        $base = preg_replace('/#.*$/', '', $url);
        return $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($add) . ($frag ? '#' . $frag : '');
    }

    /** Nome do contato na lista (a organização), se não for só o e-mail. */
    public static function contactName(EmailCampaignRecipient $r): ?string
    {
        $n = trim((string) $r->name);
        return $n !== '' && !str_contains($n, '@') ? $n : null;
    }

    /** Saudação do chat para quem veio do e-mail. */
    public static function greeting(EmailCampaignRecipient $r): string
    {
        $org = self::contactName($r);
        return 'Olá! Que bom que você veio pelo nosso e-mail 😊 Aqui é o Bruno, da Vivensi. '
            . ($org ? "O e-mail foi para {$org} — é você mesmo? " : 'Com quem eu falo? ')
            . 'Posso tirar suas dúvidas agora ou já marcar a demonstração de 20 minutos.';
    }

    /** O que o Bruno precisa saber sobre a campanha (vai na nota do lead). */
    public static function brunoNote(EmailCampaignRecipient $r): string
    {
        $c = $r->campaign;
        $org = self::contactName($r);
        $texto = mb_substr(preg_replace('/\s+/u', ' ', CampaignRenderer::htmlToText((string) $c->html_content)), 0, 600);
        return ' CAMPANHA DE E-MAIL: o lead clicou no e-mail "' . $c->subject . '"'
            . ($r->sent_at ? ' (enviado em ' . $r->sent_at->format('d/m') . ')' : '') . ', mandado para ' . $r->email
            . ($org ? ', contato da organização ' . $org : '') . '. '
            . 'Trate como continuação do e-mail, sem abertura genérica de primeiro contato. '
            . 'O e-mail pode ter sido repassado: confirme de forma leve se fala com alguém dessa organização antes de tratar como certo. '
            . 'Ao agendar, sugira usar o e-mail ' . $r->email . ' e confirme se está certo. '
            . 'Resumo do e-mail que ele recebeu: "' . $texto . '"';
    }

    private static function mac(int $id): string
    {
        $h = hash_hmac('sha256', 'vivensi-chat-ref|' . $id, (string) config('app.key'));
        return strtoupper(substr(str_pad(base_convert(substr($h, 0, 12), 16, 36), 5, '0', STR_PAD_LEFT), 0, 5));
    }
}
