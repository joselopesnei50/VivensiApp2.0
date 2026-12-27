<?php

namespace App\Http\Controllers;

use App\Models\RequisitoLegal;
use App\Support\TeamAccess;
use Illuminate\Support\Facades\Schema;

/**
 * Compartilhar para a Vivensi (app no Android).
 *
 * O arquivo compartilhado fica só no aparelho (o service worker guarda) até a
 * pessoa escolher onde ele entra. Esta tela só mostra os destinos que a pessoa
 * pode usar; o arquivo é anexado no formulário escolhido e só vai para o
 * servidor quando ela salvar, com as validações de sempre.
 */
class ShareTargetController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $destinos = [];

        if ($user->tenant_id && $user->role !== 'super_admin' && TeamAccess::canSee('/transactions/create')) {
            $destinos[] = [
                'key'   => 'despesa',
                'icon'  => 'fa-receipt',
                'title' => 'Anexar a uma nova despesa',
                'desc'  => 'Abre o lançamento com a nota ou o comprovante já anexado.',
                'url'   => '/transactions/create',
                'max'   => 5 * 1024 * 1024,
                'types' => ['application/pdf', 'image/jpeg', 'image/png'],
            ];
        }

        $requisitos = collect();
        $podeConformidade = $user->tenant_id && $user->role === 'ngo'
            && optional($user->tenant)->type === 'ngo'
            && Schema::hasTable('requisitos_legais');
        if ($podeConformidade) {
            $requisitos = RequisitoLegal::where('tipo', 'B')->where('ativo', true)
                ->orderBy('titulo')->get(['id', 'titulo']);
            if ($requisitos->isNotEmpty()) {
                $destinos[] = [
                    'key'   => 'conformidade',
                    'icon'  => 'fa-file-shield',
                    'title' => 'Guardar como documento da organização',
                    'desc'  => 'Estatuto, certidões, atas e outros documentos da Conformidade.',
                    'url'   => null,
                    'max'   => 10 * 1024 * 1024,
                    'types' => ['application/pdf', 'image/jpeg', 'image/png'],
                ];
            }
        }

        return view('share.index', [
            'destinos'   => $destinos,
            'requisitos' => $requisitos,
            'erro'       => request()->boolean('erro'),
        ]);
    }
}
