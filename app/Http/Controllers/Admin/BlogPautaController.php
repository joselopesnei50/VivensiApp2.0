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
    public function index(BlogPautaPlanner $planner)
    {
        $planner->syncWithPosts();
        $cfg = BlogAutoConfig::get();
        $pautas = BlogPauta::with('post:id,title,slug,is_published')
            ->where('status', '!=', BlogPauta::DESCARTADA)
            ->where('scheduled_for', '>=', now()->subDays(21)->startOfDay())
            ->orderBy('scheduled_for')->get();

        $counts = $pautas->countBy('status');
        $emptySlots = count($planner->emptySlots($cfg, now()));
        $suggesting = Cache::has(SuggestBlogPautaJob::CACHE_KEY);
        $lastSuggest = Cache::get(SuggestBlogPautaJob::CACHE_KEY.':result');

        return view('admin.blog.pauta', compact('cfg', 'pautas', 'counts', 'emptySlots', 'suggesting', 'lastSuggest'));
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
