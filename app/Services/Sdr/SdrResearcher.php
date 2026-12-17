<?php

namespace App\Services\Sdr;

use App\Models\Sdr\SdrAction;
use App\Models\Sdr\SdrPlan;
use App\Models\Sdr\SdrTarget;
use App\Models\SystemSetting;
use App\Services\LeadSearchService;
use App\Services\ProspectEmailScraperService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * O pesquisador: roda as buscas do plano aprovado, junta as organizações
 * novas, procura o e-mail no site, pede à IA para qualificar (é mesmo uma
 * organização? de que tipo? combina com a Vivensi?) e, para as boas, prepara
 * o diagnóstico e a abordagem.
 */
class SdrResearcher
{
    private const SKIP_HOSTS = [
        'facebook.com', 'instagram.com', 'youtube.com', 'wikipedia.org', 'linkedin.com', 'twitter.com', 'x.com', 'tiktok.com',
        'cnpj.biz', 'casadosdados.com.br', 'cnpja.com', 'econodata.com.br', 'solutudo.com.br', 'guiamais.com.br', 'apontador.com.br',
        'jusbrasil.com.br', 'mapaosc.ipea.gov.br', 'google.com', 'gov.br/pt-br', 'reclameaqui.com.br', 'vivensi.app.br',
    ];

    public function __construct(
        private SdrAi $ai,
        private SdrDiagnosis $diagnosis,
        private SdrWriter $writer,
        private ProspectEmailScraperService $scraper,
    ) {}

    /** @return array{buscas:int, encontradas:int, qualificadas:int, preparadas:int} */
    public function run(SdrPlan $plan): array
    {
        $buscas = $this->todaysSearches($plan);
        $limit = max(1, (int) config('sdr.daily_new_targets'));
        $cands = [];
        $seen = [];
        foreach ($buscas as $b) {
            if (count($cands) >= $limit) break;
            $q = trim($b['termo'] . ' ' . $b['local']);
            try {
                $results = $this->serper($q);
            } catch (RuntimeException $e) {
                SdrAction::log('erro', "Busca \"{$q}\" falhou: " . $e->getMessage());
                continue;
            }
            foreach ($results as $r) {
                if (count($cands) >= $limit) break;
                $link = LeadSearchService::sanitizeExternalUrl($r['link'] ?? null);
                if (!$link || empty($r['title']) || $this->skipHost($link)) continue;
                $key = SdrTarget::keyFor($link, null, (string) $r['title']);
                if (isset($seen[$key]) || SdrTarget::where('dedupe_key', $key)->exists()) continue;
                $seen[$key] = true;
                $snippet = SdrAi::s($r['snippet'] ?? '', 600);
                $cands[] = ['tipo' => $b['tipo'], 'titulo' => SdrAi::s($r['title'], 200), 'site' => $link, 'snippet' => $snippet,
                    'local' => $b['local'], 'key' => $key, 'cnpj' => $this->cnpj($snippet), 'telefone' => $this->phone($snippet)];
            }
        }
        SdrAction::log('pesquisa', count($buscas) . ' busca(s) feitas; ' . count($cands) . ' organização(ões) nova(s) encontrada(s).', null,
            ['buscas' => array_map(fn ($b) => trim($b['termo'] . ' ' . $b['local']), $buscas)]);

        $stats = ['buscas' => count($buscas), 'encontradas' => count($cands), 'qualificadas' => 0, 'preparadas' => 0];
        if (!$cands) return $stats;

        foreach ($cands as &$c) {
            try {
                $c['emails'] = array_slice($this->scraper->scrape($c['site']), 0, 2);
            } catch (\Throwable $e) {
                $c['emails'] = [];
            }
        }
        unset($c);

        foreach (array_chunk($cands, 8) as $chunk) {
            try {
                $q = $this->qualify($chunk, $plan);
            } catch (RuntimeException $e) {
                SdrAction::log('erro', 'Qualificação falhou: ' . $e->getMessage());
                continue;
            }
            foreach ($chunk as $i => $c) {
                $res = $q[$i] ?? null;
                $t = $this->store($c, $res, $plan);
                if ($t->status !== 'novo') continue;
                $stats['qualificadas']++;
                if ($this->prepare($t, $plan)) $stats['preparadas']++;
            }
        }
        return $stats;
    }

    /** Diagnóstico (ONG) + abordagem. */
    public function prepare(SdrTarget $t, ?SdrPlan $plan): bool
    {
        try {
            if ($t->kind === 'ong') {
                $diag = $this->diagnosis->forTarget($t);
                $t->update(['diagnosis' => $diag ?: null]);
                if ($diag) SdrAction::log('diagnostico', count($diag) . " edital(is) aberto(s) combinam com {$t->name}.", $t->id);
            }
            $this->writer->write($t, $plan);
            return true;
        } catch (\Throwable $e) {
            SdrAction::log('erro', "Não preparou a abordagem de {$t->name}: " . $e->getMessage(), $t->id);
            return false;
        }
    }

    public function todaysSearches(SdrPlan $plan): array
    {
        $all = array_values((array) ($plan->content['buscas'] ?? []));
        $n = count($all);
        if (!$n) return [];
        $k = min(max(1, (int) config('sdr.daily_searches')), $n);
        $offset = (now()->dayOfYear * $k) % $n;
        $out = [];
        for ($i = 0; $i < $k; $i++) $out[] = $all[($offset + $i) % $n];
        return $out;
    }

    private function qualify(array $chunk, SdrPlan $plan): array
    {
        $lista = [];
        foreach (array_values($chunk) as $i => $c) {
            $lista[] = ['i' => $i, 'buscado_como' => $c['tipo'], 'titulo' => $c['titulo'], 'site' => $c['site'], 'texto' => $c['snippet'], 'emails' => $c['emails'], 'local_da_busca' => $c['local']];
        }
        $system = 'Você qualifica resultados de busca para a prospecção da Vivensi (gestão para o terceiro setor). '
            . 'Diga se cada resultado é o site de UMA organização real (não um portal, lista, notícia, diretório ou empresa comum). '
            . 'Tipos: "ong" (ONG, OSC, associação, instituto, fundação, coletivo), "orgao" (prefeitura, secretaria, conselho municipal como CMDCA/CMAS), "outro". '
            . 'Nota de 0 a 100: quanto essa organização tem a ganhar com a Vivensi e chance de resposta (atende pessoas, tem projetos, tem contato). '
            . 'Use só o que está no texto. Não invente.';
        $user = "PÚBLICOS DO PLANO\n" . json_encode($plan->content['publicos'] ?? [], JSON_UNESCAPED_UNICODE)
            . "\n\nRESULTADOS\n" . json_encode($lista, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            . "\n\nJSON: {\"itens\": [{\"i\": 0, \"organizacao\": true, \"tipo\": \"ong|orgao|outro\", \"nome\": \"nome da organização\", \"cidade\": \"\", \"uf\": \"SP\", \"areas\": [\"até 4 áreas de atuação\"], \"nota\": 0, \"motivos\": [\"até 3 motivos curtos\"]}]}";
        $r = $this->ai->json($system, $user);
        $out = [];
        foreach ((array) ($r['itens'] ?? []) as $it) {
            if (is_array($it) && isset($it['i']) && is_numeric($it['i'])) $out[(int) $it['i']] = $it;
        }
        return $out;
    }

    private function store(array $c, ?array $q, SdrPlan $plan): SdrTarget
    {
        $isOrg = $q && !empty($q['organizacao']) && in_array($q['tipo'] ?? '', ['ong', 'orgao'], true);
        $score = $q ? max(0, min(100, (int) ($q['nota'] ?? 0))) : 0;
        $min = (int) config('sdr.min_score');
        $reason = !$q ? 'Sem qualificação' : (!$isOrg ? 'Não é uma organização' : ($score < $min ? "Nota {$score} abaixo de {$min}" : null));
        if (!$reason && !$c['emails'] && !$c['telefone']) $reason = 'Sem e-mail nem telefone no site';
        $uf = strtoupper(SdrAi::s($q['uf'] ?? '', 2));

        $t = SdrTarget::create([
            'plan_id' => $plan->id,
            'kind' => $isOrg ? $q['tipo'] : $c['tipo'],
            'name' => SdrAi::s(($q['nome'] ?? '') ?: $c['titulo'], 200),
            'dedupe_key' => $c['key'],
            'cnpj' => $c['cnpj'],
            'city' => SdrAi::s($q['cidade'] ?? '', 120) ?: null,
            'uf' => preg_match('/^[A-Z]{2}$/', $uf) ? $uf : null,
            'website' => $c['site'],
            'email' => $c['emails'][0] ?? null,
            'phone' => $c['telefone'],
            'snippet' => $c['snippet'],
            'areas' => array_values(array_filter(array_map(fn ($a) => SdrAi::s($a, 60), array_slice((array) ($q['areas'] ?? []), 0, 4)))),
            'score' => $score,
            'score_reasons' => array_values(array_filter(array_map(fn ($m) => SdrAi::s($m, 160), array_slice((array) ($q['motivos'] ?? []), 0, 3)))),
            'status' => $reason ? 'descartado' : 'novo',
            'discard_reason' => $reason,
            'source' => 'web',
        ]);
        SdrAction::log('qualificacao', $reason ? "{$t->name}: descartada ({$reason})." : "{$t->name}: qualificada com nota {$score}.", $t->id);
        return $t;
    }

    private function serper(string $q): array
    {
        $key = SystemSetting::getValue('serper_api_key');
        if (!$key) throw new RuntimeException('chave da Serper não configurada (Super Admin › Configurações de API).');
        try {
            $res = Http::withHeaders(['X-API-KEY' => $key])->timeout(20)->post('https://google.serper.dev/search', [
                'q' => $q, 'gl' => 'br', 'hl' => 'pt-br', 'num' => max(5, min(20, (int) config('sdr.results_per_search'))),
            ]);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new RuntimeException('a Serper não respondeu.');
        }
        if ($res->failed()) {
            Log::warning('SDR Serper falhou', ['status' => $res->status()]);
            throw new RuntimeException('a Serper respondeu ' . $res->status() . '.');
        }
        return (array) ($res->json('organic') ?? []);
    }

    private function skipHost(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $full = $host . (string) parse_url($url, PHP_URL_PATH);
        foreach (self::SKIP_HOSTS as $h) {
            if ($host === $h || str_ends_with($host, '.' . $h) || str_starts_with($full, $h)) return true;
        }
        return false;
    }

    private function cnpj(string $s): ?string
    {
        return preg_match('/\b(\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2})\b/', $s, $m) ? preg_replace('/\D/', '', $m[1]) : null;
    }

    private function phone(string $s): ?string
    {
        return preg_match('/\(?\b(\d{2})\)?\s?(9?\d{4})[-\s]?(\d{4})\b/', $s, $m) ? "({$m[1]}) {$m[2]}-{$m[3]}" : null;
    }
}
