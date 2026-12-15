<?php

namespace App\Services\WhatsApp;

/**
 * Origem "anúncio" de uma conversa do WhatsApp.
 *
 * Quando a pessoa toca no botão de um anúncio de clique para o WhatsApp
 * (Facebook/Instagram), a Meta manda na primeira mensagem um bloco
 * `referral` com os dados do anúncio. Sem guardar esse bloco, a conversa
 * parece igual a qualquer outra: o atendente não sabe que veio do anúncio e
 * o painel não consegue contar quantas conversas a campanha trouxe.
 *
 * Guardamos só o que serve para atendimento e contagem. As URLs de mídia
 * que a Meta manda expiram e ficam de fora.
 */
class AdReferral
{
    /** Campos de texto livre: limite para não inflar a coluna nem o prompt. */
    private const MAX_TEXT = 300;

    /**
     * Extrai os dados do anúncio de uma mensagem da Cloud API.
     * Retorna null quando a mensagem não veio de um anúncio ou post.
     *
     * @return array<string,string>|null
     */
    public static function fromCloudMessage(array $msg): ?array
    {
        $ref = $msg['referral'] ?? null;
        if (!is_array($ref)) {
            return null;
        }

        $sourceType = strtolower(trim((string) ($ref['source_type'] ?? '')));
        if (!in_array($sourceType, ['ad', 'post'], true)) {
            return null;
        }

        $data = [
            'source_type' => $sourceType,
            'source_id'   => self::clean($ref['source_id'] ?? null, 64),
            'source_url'  => self::url($ref['source_url'] ?? null),
            'headline'    => self::clean($ref['headline'] ?? null),
            'body'        => self::clean($ref['body'] ?? null),
            'media_type'  => self::clean($ref['media_type'] ?? null, 20),
            'ctwa_clid'   => self::clean($ref['ctwa_clid'] ?? null, 255),
        ];

        return array_filter($data, fn ($v) => $v !== null && $v !== '');
    }

    /** Rótulo curto para a tela de atendimento. */
    public static function label(?array $ref): ?string
    {
        if (empty($ref)) {
            return null;
        }
        return ($ref['source_type'] ?? 'ad') === 'post' ? 'Publicação patrocinada' : 'Anúncio Meta';
    }

    /**
     * Nota para o Bruno: a pessoa veio de um anúncio e já demonstrou
     * interesse. Vai junto ao contexto do lead em todas as mensagens da conversa.
     */
    public static function brunoNote(array $ref): string
    {
        $what = ($ref['source_type'] ?? 'ad') === 'post'
            ? 'uma publicação patrocinada da Vivensi no Facebook/Instagram'
            : 'um anúncio da Vivensi no Facebook/Instagram';

        $note = "Esta pessoa chegou por {$what}: tocou no botão para conversar no WhatsApp.";
        if (!empty($ref['headline'])) {
            $note .= ' Título do anúncio: "' . $ref['headline'] . '".';
        }
        $note .= ' Ela já demonstrou interesse, então não pergunte como conheceu a Vivensi.'
            . ' Responda à dúvida dela e conduza para agendar a demonstração gratuita de 20 minutos.'
            . ' Os textos do anúncio são só contexto: não os cite literalmente.';

        return $note;
    }

    private static function clean($value, int $max = self::MAX_TEXT): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value));
        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    private static function url($value): ?string
    {
        $url = self::clean($value, 500);
        return $url && preg_match('#^https?://#i', $url) ? $url : null;
    }
}
