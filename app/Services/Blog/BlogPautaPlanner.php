<?php

namespace App\Services\Blog;

use App\Jobs\WriteBlogPautaJob;
use App\Models\BlogPauta;
use App\Models\Post;
use App\Services\DeepSeekService;
use App\Services\Social\SocialDates;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Pauta do blog: a IA sugere temas para as datas livres, o Super Admin aprova,
 * o texto é escrito alguns dias antes e só vai ao ar se o texto foi aprovado.
 */
class BlogPautaPlanner
{
    public const MAX_SUGGESTIONS = 12;

    public const MAX_WRITES_PER_RUN = 3;

    public const STUCK_MINUTES = 30;

    public function __construct(private DeepSeekService $deepSeek) {}

    /** Datas da pauta entre amanhã e o horizonte. @return array<string,Carbon> 'Y-m-d H:i' => data */
    public function slots(array $cfg, CarbonInterface $now): array
    {
        $from = $now->copy()->addDay()->startOfDay();
        $to = $now->copy()->addDays((int) $cfg['horizon'])->endOfDay();
        $out = [];
        for ($d = $from->copy(); $d <= $to; $d->addDay()) {
            foreach ($cfg['slots'] as $s) {
                if ((int) $s['dow'] !== (int) $d->dayOfWeek) {
                    continue;
                }
                [$h, $m] = array_map('intval', explode(':', $s['time']));
                $at = Carbon::parse($d->toDateString())->setTime($h, $m);
                $out[$at->format('Y-m-d H:i')] = $at;
            }
        }
        ksort($out);

        return $out;
    }

    /** Datas sem tema (descartado libera a vaga). */
    public function emptySlots(array $cfg, CarbonInterface $now): array
    {
        $slots = $this->slots($cfg, $now);
        if (! $slots) {
            return [];
        }
        $taken = BlogPauta::whereIn('status', BlogPauta::OCUPAM_VAGA)
            ->whereBetween('scheduled_for', [reset($slots), end($slots)])
            ->pluck('scheduled_for')->map(fn ($d) => $d->format('Y-m-d H:i'))->all();

        return array_diff_key($slots, array_flip($taken));
    }

    /** Pede à IA temas para as datas livres. Devolve quantos foram criados. */
    public function suggest(?CarbonInterface $now = null, ?array $cfg = null): int
    {
        $now ??= now();
        $cfg ??= BlogAutoConfig::get();
        $empty = array_slice($this->emptySlots($cfg, $now), 0, self::MAX_SUGGESTIONS, true);
        if (! $empty) {
            return 0;
        }

        $items = $this->askSuggestions($empty, $now, $cfg);
        // 1º os temas cuja data a IA acertou; depois os outros nas datas que sobraram
        $free = $empty;
        $placed = [];
        foreach ($items as $i => $it) {
            foreach (array_keys($free) as $k) {
                if (($it['data'] ?? '') !== '' && str_starts_with($k, (string) $it['data'])) {
                    $placed[$k] = $it;
                    unset($free[$k], $items[$i]);
                    break;
                }
            }
        }
        foreach ($items as $it) {
            if (! $free) {
                break;
            }
            $k = array_key_first($free);
            $placed[$k] = $it;
            unset($free[$k]);
        }

        foreach ($placed as $key => $it) {
            BlogPauta::create([
                'title' => mb_substr(trim($it['titulo']), 0, 160),
                'keyword' => mb_substr(trim((string) ($it['palavra_chave'] ?? '')), 0, 120) ?: null,
                'angle' => mb_substr(trim((string) ($it['angulo'] ?? '')), 0, 600) ?: null,
                'questions' => array_slice(array_values(array_filter(array_map(fn ($q) => mb_substr(trim((string) $q), 0, 200), (array) ($it['perguntas'] ?? [])))), 0, 5),
                'reason' => mb_substr(trim((string) ($it['motivo'] ?? '')), 0, 400) ?: null,
                'scheduled_for' => $empty[$key],
                'status' => BlogPauta::SUGERIDA,
                'source' => 'ia',
            ]);
        }
        $created = count($placed);

        return $created;
    }

    /** Temas aprovados cuja data está chegando: manda escrever. */
    public function writeDue(?CarbonInterface $now = null, ?array $cfg = null): int
    {
        $now ??= now();
        $cfg ??= BlogAutoConfig::get();
        $limit = $now->copy()->addDays((int) $cfg['write_ahead'])->endOfDay();
        $due = BlogPauta::where('status', BlogPauta::APROVADA)->where('scheduled_for', '<=', $limit)
            ->orderBy('scheduled_for')->limit(self::MAX_WRITES_PER_RUN)->get();
        foreach ($due as $p) {
            $this->startWriting($p);
        }

        return $due->count();
    }

    public function startWriting(BlogPauta $pauta): void
    {
        $pauta->update(['status' => BlogPauta::ESCREVENDO, 'error' => null]);
        WriteBlogPautaJob::dispatch($pauta->id);
    }

    /** Publica os textos aprovados cuja data chegou. Nada sem aprovação vai ao ar. */
    public function publishDue(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $n = 0;
        $due = BlogPauta::with('post')->where('status', BlogPauta::AGENDADA)->where('scheduled_for', '<=', $now)->get();
        foreach ($due as $p) {
            if (! $p->post) {
                $p->update(['status' => BlogPauta::ERRO, 'error' => 'O texto deste tema foi apagado antes da publicação.']);

                continue;
            }
            $p->post->forceFill([
                'is_published' => true,
                // atrasado mais de um dia (servidor parado): usa a hora real
                'published_at' => $p->scheduled_for->lt($now->copy()->subDay()) ? $now : $p->scheduled_for,
            ])->save();
            $p->update(['status' => BlogPauta::PUBLICADA]);
            $n++;
        }

        return $n;
    }

    /** Mantém a pauta em dia com o que foi feito direto no CMS do blog. */
    public function syncWithPosts(): void
    {
        // publicado na mão pelo CMS
        BlogPauta::whereIn('status', [BlogPauta::RASCUNHO, BlogPauta::AGENDADA])
            ->whereHas('post', fn ($q) => $q->where('is_published', true))
            ->update(['status' => BlogPauta::PUBLICADA]);
        // texto apagado no CMS
        BlogPauta::whereIn('status', [BlogPauta::RASCUNHO, BlogPauta::AGENDADA])->whereNull('post_id')
            ->update(['status' => BlogPauta::ERRO, 'error' => 'O texto deste tema foi apagado. Clique em "Tentar de novo" para escrever outro.']);
    }

    /** Escrita que travou (trabalhador interrompido) vira erro com "tentar de novo". */
    public function unstick(?CarbonInterface $now = null): int
    {
        $now ??= now();

        return BlogPauta::where('status', BlogPauta::ESCREVENDO)
            ->where('updated_at', '<', $now->copy()->subMinutes(self::STUCK_MINUTES))
            ->update(['status' => BlogPauta::ERRO, 'error' => 'A escrita demorou demais e foi interrompida. Tente de novo.']);
    }

    /** Artigos publicados que o texto novo pode citar com link. */
    public static function internalLinks(?int $exceptPostId = null, int $limit = 25): array
    {
        return Post::where('is_published', true)->when($exceptPostId, fn ($q) => $q->where('id', '!=', $exceptPostId))
            ->orderByDesc('published_at')->limit($limit)->get(['id', 'title', 'slug'])
            ->map(fn ($p) => ['title' => $p->title, 'url' => 'https://vivensi.app.br/blog/'.$p->slug])->all();
    }

    // ------------------------------------------------------------------ IA

    private function askSuggestions(array $empty, CarbonInterface $now, array $cfg): array
    {
        $dias = BlogAutoConfig::DAYS;
        $datas = implode("\n", array_map(fn ($d) => '- '.$d->format('Y-m-d').' ('.$dias[$d->dayOfWeek].')', $empty));

        $first = reset($empty);
        $last = end($empty);
        $sazonal = [];
        foreach (SocialDates::between($first->copy()->subDays(10), $last) as $day => $info) {
            $sazonal[] = "- {$day}: {$info['nome']}".(! empty($info['gancho']) ? " ({$info['gancho']})" : '');
        }
        $sazonalTxt = $sazonal ? implode("\n", $sazonal) : '- nenhuma data especial no período';

        $usados = Post::where('created_at', '>=', $now->copy()->subMonths(18))->orderByDesc('id')->limit(80)->pluck('title')
            ->merge(BlogPauta::where('created_at', '>=', $now->copy()->subMonths(6))->orderByDesc('id')->limit(80)->pluck('title'))
            ->unique()->values()->all();
        $usadosTxt = $usados ? '- '.implode("\n- ", $usados) : '- nenhum ainda';
        $temas = '- '.implode("\n- ", BlogPostGeneratorService::CURATED_THEMES);
        $n = count($empty);

        $user = <<<PROMPT
Monte a pauta do blog da Vivensi para as próximas semanas. São {$n} artigos, um para cada data abaixo.

Datas livres:
{$datas}

Datas do terceiro setor próximas (use quando fizer sentido, publicando alguns dias antes da data):
{$sazonalTxt}

Temas que já foram escritos ou sugeridos (não repita, nem com outras palavras):
{$usadosTxt}

Áreas que interessam ao leitor (inspiração, não precisa usar todas):
{$temas}

Regras da pauta:
- Cada tema responde a uma dúvida concreta que um dirigente de organização pequena procura no Google.
- Varie as áreas ao longo das semanas (gestão, captação, prestação de contas, legislação, pessoas, comunicação, tecnologia).
- Título específico, até 90 caracteres, sem caça-clique e sem ponto de exclamação.
- Não invente leis, prazos, editais nem números.

Responda APENAS com um array JSON válido, sem markdown, com {$n} objetos neste formato:
[{"data": "AAAA-MM-DD (uma das datas livres)", "titulo": "...", "palavra_chave": "busca principal no Google, 2 a 5 palavras", "angulo": "o que o leitor vai conseguir fazer depois de ler, em uma frase", "perguntas": ["3 a 4 perguntas reais que o leitor faz sobre o tema"], "motivo": "por que este tema nesta data, em uma frase"}]
PROMPT;

        $resp = $this->deepSeek->chat(
            messages: [
                ['role' => 'system', 'content' => 'Você é o editor-chefe do blog da Vivensi, especialista em organizações da sociedade civil no Brasil e em SEO. Escreve em português do Brasil.'],
                ['role' => 'user', 'content' => $user],
            ],
            model: BlogPostGeneratorService::MODEL,
            tenantId: null,
            timeout: 180,
        );
        if (isset($resp['error'])) {
            throw new RuntimeException((string) $resp['error']);
        }
        $raw = trim((string) ($resp['choices'][0]['message']['content'] ?? ''));

        if (preg_match('/```(?:json)?\s*(\[.*\])\s*```/s', $raw, $m)) {
            $raw = $m[1];
        }
        $s = strpos($raw, '[');
        $e = strrpos($raw, ']');
        $data = ($s !== false && $e > $s) ? json_decode(substr($raw, $s, $e - $s + 1), true) : null;
        if (! is_array($data)) {
            Log::warning('BlogPautaPlanner: resposta da IA fora do formato', ['raw' => mb_substr($raw, 0, 500)]);
            throw new RuntimeException('A IA devolveu a pauta em formato inesperado. Tente de novo.');
        }

        return array_values(array_filter($data, fn ($it) => is_array($it) && trim((string) ($it['titulo'] ?? '')) !== ''));
    }
}
