<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\BeneficiaryCaseReview;
use App\Services\Beneficiaries\CaseAlertService;
use App\Services\Beneficiaries\CaseReviewService;
use Illuminate\Http\Request;

/**
 * Acompanhamento caso a caso (etapa 3 da Noêmia).
 *
 * Fica dentro do módulo de beneficiários, com o mesmo acesso dele
 * (administração, coordenação e equipe técnica). Aqui o nome aparece,
 * porque é a própria organização vendo os seus casos; para a IA vai só o
 * código e dados estruturados (CaseReviewService).
 */
class BeneficiaryCaseController extends Controller
{
    public function __construct(private CaseAlertService $alerts) {}

    /** Lista "Casos para acompanhar". */
    public function index()
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $grupos   = $this->alerts->all($tenantId);

        $ids = collect($grupos)->flatten(1)->pluck('beneficiary_id')->unique()->all();
        $nomes = $ids
            ? Beneficiary::where('tenant_id', $tenantId)->whereIn('id', $ids)->pluck('name', 'id')
            : collect();

        $total = collect($grupos)->sum(fn ($g) => $g->count());

        return view('ngo.beneficiaries.acompanhamento', compact('grupos', 'nomes', 'total'));
    }

    /** Abre o cadastro pelo código (B-00042), dentro da organização. */
    public function byCode(string $codigo)
    {
        $seq = Beneficiary::parseCodigo($codigo);
        abort_unless($seq, 404);

        $b = Beneficiary::where('tenant_id', (int) auth()->user()->tenant_id)
            ->where('codigo_seq', $seq)
            ->firstOrFail();

        return redirect()->to(url('/ngo/beneficiaries/' . $b->id));
    }

    /** Pede à Noêmia uma orientação para este caso (só dados estruturados vão à IA). */
    public function review(Request $request, $id, CaseReviewService $reviews)
    {
        $tenantId = (int) auth()->user()->tenant_id;
        $b = Beneficiary::where('tenant_id', $tenantId)->where('id', $id)->firstOrFail();

        $limite = (int) config('strategy_room.case_review_daily_quota', 40);
        if ($limite > 0 && BeneficiaryCaseReview::where('tenant_id', $tenantId)->whereDate('created_at', today())->count() >= $limite) {
            return back()->with('error', "A organização já pediu {$limite} orientações hoje. Tente de novo amanhã.");
        }

        $r = $reviews->review($b, $request->user());
        if (isset($r['error'])) {
            return back()->with('error', 'A Noêmia não conseguiu responder agora. Tente de novo em alguns minutos.');
        }

        return redirect()->to(url('/ngo/beneficiaries/' . $b->id) . '#acompanhamento')
            ->with('success', 'A Noêmia deixou uma orientação para este caso.');
    }
}
