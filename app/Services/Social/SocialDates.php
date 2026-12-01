<?php

namespace App\Services\Social;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Datas do terceiro setor usadas pelos posts automáticos.
 * Só datas fixas e consagradas (leis, ONU), mais o Dia de Doar, que muda de
 * data todo ano (terça-feira depois do Dia de Ação de Graças dos EUA).
 */
class SocialDates
{
    /** 'mm-dd' => [nome, ícone, gancho para o texto] */
    public const FIXED = [
        '03-08' => ['Dia Internacional da Mulher', 'pessoas', 'mulheres que lideram e sustentam organizações sociais'],
        '04-07' => ['Dia Mundial da Saúde', 'coracao', 'saúde como direito e o trabalho das organizações de saúde'],
        '05-18' => ['Dia Nacional de Combate ao Abuso e à Exploração Sexual de Crianças e Adolescentes', 'pessoas', 'proteção de crianças e adolescentes e o papel da rede de proteção'],
        '06-05' => ['Dia Mundial do Meio Ambiente', 'grafico', 'organizações ambientais e projetos de sustentabilidade'],
        '06-12' => ['Dia Mundial contra o Trabalho Infantil', 'pessoas', 'proteção da infância e projetos de contraturno'],
        '07-13' => ['Aniversário do ECA', 'documento', 'Estatuto da Criança e do Adolescente (Lei 8.069/1990) e a proteção integral'],
        '07-31' => ['Aniversário do MROSC', 'documento', 'Marco Regulatório das Organizações da Sociedade Civil (Lei 13.019/2014) e as parcerias com o poder público'],
        '08-28' => ['Dia Nacional do Voluntariado', 'pessoas', 'voluntários e como engajá-los'],
        '09-21' => ['Dia Nacional de Luta da Pessoa com Deficiência', 'pessoas', 'inclusão e acessibilidade nos projetos'],
        '10-01' => ['Dia Internacional da Pessoa Idosa', 'coracao', 'organizações que atendem pessoas idosas'],
        '10-12' => ['Dia das Crianças', 'coracao', 'projetos que cuidam da infância'],
        '10-16' => ['Dia Mundial da Alimentação', 'coracao', 'segurança alimentar e bancos de alimentos'],
        '11-20' => ['Dia da Consciência Negra', 'pessoas', 'equidade racial e organizações do movimento negro'],
        '11-25' => ['Dia Internacional pela Eliminação da Violência contra a Mulher', 'pessoas', 'enfrentamento à violência contra a mulher'],
        '12-03' => ['Dia Internacional da Pessoa com Deficiência', 'pessoas', 'inclusão de pessoas com deficiência'],
        '12-05' => ['Dia Internacional do Voluntário', 'pessoas', 'agradecer e reconhecer os voluntários'],
        '12-10' => ['Dia Internacional dos Direitos Humanos', 'documento', 'direitos humanos no dia a dia das organizações'],
    ];

    /** Dia de Doar: terça-feira seguinte à 4ª quinta-feira de novembro. */
    public static function diaDeDoar(int $year): Carbon
    {
        $thanksgiving = Carbon::create($year, 11, 1)->nthOfMonth(4, CarbonInterface::THURSDAY);
        return $thanksgiving->copy()->addDays(5)->startOfDay();
    }

    /**
     * Datas entre $from e $to (inclusive).
     *
     * @return array<string, array{date:Carbon,nome:string,icone:string,gancho:string}>  chave Y-m-d
     */
    public static function between(CarbonInterface $from, CarbonInterface $to): array
    {
        $out = [];
        for ($y = (int) $from->year; $y <= (int) $to->year; $y++) {
            foreach (self::FIXED as $md => [$nome, $icone, $gancho]) {
                $d = Carbon::createFromFormat('Y-m-d', "{$y}-{$md}")->startOfDay();
                if ($d->betweenIncluded($from->copy()->startOfDay(), $to->copy()->endOfDay())) {
                    $out[$d->toDateString()] = ['date' => $d, 'nome' => $nome, 'icone' => $icone, 'gancho' => $gancho];
                }
            }
            $dd = self::diaDeDoar($y);
            if ($dd->betweenIncluded($from->copy()->startOfDay(), $to->copy()->endOfDay())) {
                $out[$dd->toDateString()] = ['date' => $dd, 'nome' => 'Dia de Doar', 'icone' => 'coracao',
                    'gancho' => 'movimento mundial de generosidade (Giving Tuesday) e campanhas de doação das organizações'];
            }
        }
        ksort($out);
        return $out;
    }

    public static function monthName(int $m): string
    {
        return ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto',
            'setembro', 'outubro', 'novembro', 'dezembro'][$m - 1];
    }
}
