<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SuggestBlogPautaJob;
use App\Models\BlogPauta;
use App\Services\Blog\BlogAutoConfig;
use App\Services\Blog\BlogPautaPlanner;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Pauta do blog (Super Admin): temas, datas, aprovação e publicação na data. */
class BlogPautaController extends Controller
{
    private const MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    public function index(Request $request, BlogPautaPlanner $planner)
    {
        $planner->syncWithPosts();
        $cfg = BlogAutoConfig::get();
        $pautas = BlogPauta::with('post:id,title,slug,is_published')
            ->where('status', '!=', BlogPauta::DESCARTADA)
            ->where('scheduled_for', '>=', now()->subDays(60)->startOfDay())
            ->orderBy('scheduled_for')->get();

        $groupCounts = $pautas->groupBy(fn ($p) => $p->group())->map->count();
        $empty = $planner->emptySlots($cfg, now());
        $suggesting = Cache::has(SuggestBlogPautaJob::CACHE_KEY);
        $lastSuggest = Cache::get(SuggestBlogPautaJob::CACHE_KEY.':result');
        $attention = $pautas->filter(fn ($p) => $p->status === BlogPauta::ERRO || $p->isLate())->count();

        // abre na primeira aba com trabalho para você
        $tab = $request->query('aba');
        if (! in_array($tab, ['aprovar', 'revisar', 'producao', 'agendados', 'publicados', 'todos', 'calendario'], true)) {
            $tab = collect(['aprovar', 'revisar', 'producao'])->first(fn ($g) => ($groupCounts[$g] ?? 0) > 0) ?? 'todos';
        }

        $calendar = $this->calendar($pautas, $empty, $cfg);

        return view('admin.blog.pauta', [
            'cfg' => $cfg, 'pautas' => $pautas, 'groupCounts' => $groupCounts, 'emptySlots' => count($empty),
            'suggesting' => $suggesting, 'lastSuggest' => $lastSuggest, 'attention' => $attention,
            'tab' => $tab, 'calendar' => $calendar,
        ]);
    }

    /** Prévia do texto, do jeito que vai aparecer no blog, com o que a IA pediu para conferir. */
    public function preview(BlogPauta $pauta)
    {
        abort_unless($pauta->post, 404);

        return view('admin.blog.pauta-preview', ['pauta' => $pauta, 'post' => $pauta->post]);
    }

    /** Meses do calendário: do mês atual até o fim do horizonte (ou do último tema). */
    private function calendar($pautas, array $empty, array $cfg): array
    {
        $byDay = $pautas->groupBy(fn ($p) => $p->scheduled_for->format('Y-m-d'));
        $free = collect($empty)->groupBy(fn ($d) => $d->format('Y-m-d'));
        $last = collect([now()->addDays((int) $cfg['horizon']), $pautas->max('scheduled_for')])->filter()->max();
        $months = [];
        for ($m = now()->startOfMonth(); $m <= $last; $m = $m->copy()->addMonth()) {
            $start = $m->copy()->startOfWeek(Carbon::MONDAY);
            $end = $m->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
            $days = [];
            for ($d = $start->copy(); $d <= $end; $d->addDay()) {
                $k = $d->format('Y-m-d');
                $days[] = [
                    'date' => $d->copy(), 'in' => $d->month === $m->month, 'today' => $d->isToday(),
                    'items' => $byDay[$k] ?? collect(), 'free' => $free[$k] ?? collect(),
                ];
            }
            $months[] = ['label' => self::MESES[$m->month - 1].' de '.$m->year, 'key' => $m->format('Y-m'), 'days' => $days];
        }

        return $months;
    }

    public function saveConfig(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'slots' => 'nullable|array|max:'.BlogAutoConfig::MAX_SLOTS,
            'slots.*.dow' => 'nullable',
            'slots.*.time' => 'nullable|string',
            'write_ahead' => 'required|integer|min:2|max:14',
            'horizon' => 'required|integer|min:7|max:60',
        ]);
        $slots = BlogAutoConfig::cleanSlots($data['slots'] ?? []);
        if (! $slots) {
            return back()->withErrors(['slots' => 'Escolha pelo menos um dia e horário de publicação.'])->withInput();
        }
        BlogAutoConfig::save([
            'enabled' => $request->boolean('enabled'),
            'slots' => $slots,
            'write_ahead' => (int) $data['write_ahead'],
            'horizon' => (int) $data['horizon'],
        ]);

        return back()->with('success', 'Configuração da pauta salva.');
    }

    public function suggest()
    {
        if (Cache::has(SuggestBlogPautaJob::CACHE_KEY)) {
            return back()->with('success', 'A IA já está montando a pauta. Atualize a página em 1 ou 2 minutos.');
        }
        Cache::put(SuggestBlogPautaJob::CACHE_KEY, true, now()->addMinutes(10));
        Cache::forget(SuggestBlogPautaJob::CACHE_KEY.':result');
        SuggestBlogPautaJob::dispatch();

        return back()->with('success', 'A IA está montando a pauta das datas livres. Atualize a página em 1 ou 2 minutos.');
    }

    public function approveAll()
    {
        $n = BlogPauta::where('status', BlogPauta::SUGERIDA)->update(['status' => BlogPauta::APROVADA, 'approved_at' => now()]);

        return back()->with('success', $n ? "{$n} tema(s) aprovado(s). Os textos serão escritos alguns dias antes de cada data." : 'Não há sugestões para aprovar.');
    }

    public function store(Request $request)
    {
        $data = $this->validatePauta($request);
        BlogPauta::create($data + ['status' => BlogPauta::APROVADA, 'source' => 'manual', 'approved_at' => now()]);

        return back()->with('success', 'Tema incluído na pauta e aprovado.');
    }

    public function update(Request $request, BlogPauta $pauta)
    {
        if (! in_array($pauta->status, [BlogPauta::SUGERIDA, BlogPauta::APROVADA, BlogPauta::ERRO, BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true)) {
            return back()->with('error', 'Este tema não pode mais ser editado.');
        }
        $data = $this->validatePauta($request);
        // depois do texto escrito, só a data muda aqui (o texto se edita no post)
        if (in_array($pauta->status, [BlogPauta::RASCUNHO, BlogPauta::AGENDADA], true)) {
            $data = ['scheduled_for' => $data['scheduled_for']];
        }
        $pauta->update($data);

        return back()->with('success', 'Tema atualizado.');
    }

    public function approve(BlogPauta $pauta)
    {
        if ($pauta->status !== BlogPauta::SUGERIDA) {
            return back()->with('error', 'Este tema já foi aprovado ou não está mais na pauta.');
        }
        $pauta->update(['status' => BlogPauta::APROVADA, 'approved_at' => now()]);

        return back()->with('success', 'Tema aprovado. O texto será escrito alguns dias antes da data.');
    }

    public function discard(BlogPauta $pauta)
    {
        if (in_array($pauta->status, [BlogPauta::PUBLICADA, BlogPauta::ESCREVENDO], true)) {
            return back()->with('error', 'Este tema não pode ser descartado agora.');
        }
        $pauta->update(['status' => BlogPauta::DESCARTADA]);

        return back()->with('success', 'Tema descartado. A data ficou livre para uma nova sugestão.');
    }

    public function write(BlogPauta $pauta, BlogPautaPlanner $planner)
    {
        if (! in_array($pauta->status, [BlogPauta::APROVADA, BlogPauta::ERRO, BlogPauta::RASCUNHO], true)) {
            return back()->with('error', 'Aprove o tema antes de pedir o texto.');
        }
        $planner->startWriting($pauta);

        return back()->with('success', 'A IA está escrevendo o texto. Leva de 2 a 4 minutos.');
    }

    public function approveText(BlogPauta $pauta, BlogPautaPlanner $planner)
    {
        if ($pauta->status !== BlogPauta::RASCUNHO || ! $pauta->post) {
            return back()->with('error', 'Não há texto pronto para aprovar neste tema.');
        }
        $pauta->update(['status' => BlogPauta::AGENDADA, 'text_approved_at' => now()]);
        if ($pauta->scheduled_for->isPast()) {
            $planner->publishDue();

            return back()->with('success', 'Texto aprovado e publicado agora (a data já tinha passado).');
        }

        return back()->with('success', 'Texto aprovado. Ele vai ao ar sozinho em '.$pauta->scheduled_for->format('d/m \à\s H:i').'.');
    }

    public function unschedule(BlogPauta $pauta)
    {
        if ($pauta->status !== BlogPauta::AGENDADA) {
            return back()->with('error', 'Este texto não está agendado.');
        }
        $pauta->update(['status' => BlogPauta::RASCUNHO, 'text_approved_at' => null]);

        return back()->with('success', 'Agendamento cancelado. O texto voltou para revisão.');
    }

    private function validatePauta(Request $request): array
    {
        $d = $request->validate([
            'title' => 'required|string|min:5|max:160',
            'keyword' => 'nullable|string|max:120',
            'angle' => 'nullable|string|max:600',
            'questions' => 'nullable|string|max:1500',
            'date' => 'required|date_format:Y-m-d',
            'time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
        ], [], ['title' => 'tema', 'keyword' => 'palavra-chave', 'date' => 'data', 'time' => 'horário']);

        $qs = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['questions'] ?? '')))));

        return [
            'title' => trim($d['title']),
            'keyword' => trim((string) ($d['keyword'] ?? '')) ?: null,
            'angle' => trim((string) ($d['angle'] ?? '')) ?: null,
            'questions' => array_slice($qs, 0, 5),
            'scheduled_for' => Carbon::parse($d['date'].' '.$d['time']),
        ];
    }
}
