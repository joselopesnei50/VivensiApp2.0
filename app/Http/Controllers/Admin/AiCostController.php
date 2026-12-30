<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\AiCosts\AiBalanceService;
use App\Services\AiCosts\AiCostReport;
use Illuminate\Http\Request;

/** Super admin: quanto a plataforma gasta com IA. Só números, sem conteúdo. */
class AiCostController extends Controller
{
    public function index(Request $request, AiCostReport $report)
    {
        return view('admin.ai-costs.index', [
            'm'       => $report->build((string) $request->query('periodo', '30')),
            'periods' => AiCostReport::PERIODS,
        ]);
    }

    public function refreshBalance(AiBalanceService $balance)
    {
        return $balance->refresh()
            ? back()->with('success', 'Saldo atualizado.')
            : back()->with('error', 'Não consegui consultar o saldo agora. Confira a chave da DeepSeek em Configurações Globais.');
    }

    public function settings(Request $request)
    {
        // aceita "2,50" e "2.50"
        foreach (['limite', 'cotacao'] as $f) {
            $request->merge([$f => str_replace(',', '.', (string) $request->input($f))]);
        }
        $data = $request->validate([
            'limite'  => 'required|numeric|min:0|max:1000',
            'cotacao' => 'required|numeric|min:1|max:50',
        ], [], ['limite' => 'aviso de saldo', 'cotacao' => 'cotação do dólar']);

        SystemSetting::setValue('ai_low_balance_usd', $data['limite'], 'ai');
        SystemSetting::setValue('ai_usd_brl', $data['cotacao'], 'ai');
        SystemSetting::setValue('ai_gemini_free', $request->boolean('gemini_gratis') ? '1' : '0', 'ai');

        return back()->with('success', 'Configurações salvas.');
    }
}
