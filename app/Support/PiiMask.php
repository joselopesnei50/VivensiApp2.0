<?php

namespace App\Support;

/**
 * Esconde dados pessoais em textos técnicos mostrados no painel admin (erros
 * de fila, por exemplo): e-mails, CPF, CNPJ e telefones. Os dados das
 * organizações são delas; o admin precisa do erro, não do dado.
 */
class PiiMask
{
    public static function apply(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        // E-mail: mantém só o domínio (ajuda a diagnosticar provedor)
        $text = preg_replace('/[A-Za-z0-9._%+\-]+@([A-Za-z0-9.\-]+\.[A-Za-z]{2,})/u', '***@$1', $text);
        // CNPJ e CPF, com ou sem pontuação
        $text = preg_replace('/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/', '[CNPJ]', $text);
        $text = preg_replace('/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/', '[CPF]', $text);
        // Telefone BR: +55, DDD e 8/9 dígitos, com ou sem separadores
        $text = preg_replace('/(?<!\d)(?:\+?55[\s\-]?)?\(?\d{2}\)?[\s\-]?9?\d{4}[\s\-]?\d{4}(?!\d)/', '[TELEFONE]', $text);

        return $text;
    }
}
