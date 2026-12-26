<?php

namespace App\Services\Push;

use App\Models\User;

/**
 * Tipos de aviso que a pessoa escolhe receber no celular.
 * O sininho continua mostrando tudo; a escolha vale só para o celular.
 */
class PushCategories
{
    public const OUTROS = 'outros';

    /** @return array<string, array{0:string,1:string}> chave => [nome, explicação] */
    public static function forUser(User $user): array
    {
        if ($user->role === 'super_admin') {
            return [
                'suporte' => ['Suporte', 'Mensagens das organizações nos chamados'],
                'avaliacoes' => ['Avaliações baixas', 'Nota 1 ou 2 num chamado encerrado'],
                'blog' => ['Blog', 'Texto da pauta pronto para revisar e comentários novos'],
                self::OUTROS => ['Outros avisos', 'Agendamentos, contratos e demais avisos do sininho'],
            ];
        }
        $gestor = in_array($user->role, ['ngo', 'manager'], true);

        return array_filter([
            'suporte' => ['Suporte', 'Respostas e encerramento dos seus chamados'],
            'faturas' => ['Faturas e pagamentos', 'Fatura disponível, vencimento e pagamento recebido'],
            'prazos' => ['Prazos', 'Documentos vencendo, editais e etapas de projeto atrasadas'],
            'despesas' => $gestor ? ['Despesas para aprovar', 'Quando alguém da equipe lança uma despesa'] : null,
            'beneficiarios' => $gestor ? ['Beneficiários', 'Resumo dos casos que precisam de atenção, sem nomes'] : null,
            self::OUTROS => ['Outros avisos do painel', 'Atendimentos, agendamentos, contratos e demais avisos do sininho'],
        ]);
    }

    /** Ligado por padrão; só não vai se a pessoa desligou aquele tipo. */
    public static function allowed(User $user, ?string $category): bool
    {
        $cat = $category && array_key_exists($category, self::forUser($user)) ? $category : self::OUTROS;

        return ($user->push_prefs[$cat] ?? true) !== false;
    }
}
