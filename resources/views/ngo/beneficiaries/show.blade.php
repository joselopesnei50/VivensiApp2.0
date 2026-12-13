@extends('layouts.app')

@push('styles')
<style>
    /* Encaminhamentos: botões de seleção */
    .att-chips{display:flex;flex-wrap:wrap;gap:8px}
    .att-chip{position:relative;cursor:pointer;margin:0}
    .att-chip input{position:absolute;opacity:0;width:1px;height:1px}
    .att-chip span{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;border:1px solid var(--ds-border);background:var(--ds-surface, #fff);color:var(--ds-text);font-size:.83rem;font-weight:600;transition:background .15s,border-color .15s,color .15s;user-select:none}
    .att-chip span i{color:var(--ds-text-muted);font-size:.8rem}
    .att-chip:hover span{border-color:var(--ds-brand, #4f46e5)}
    .att-chip input:checked + span{background:var(--ds-brand, #4f46e5);border-color:var(--ds-brand, #4f46e5);color:#fff}
    .att-chip input:checked + span i{color:#fff}
    .att-chip input:focus-visible + span{outline:2px solid var(--ds-brand, #4f46e5);outline-offset:2px}
    .att-dets{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;margin-top:10px}
    .att-dets:not(:has(.att-det:not([hidden]))){margin-top:0}
    .att-det label{display:block;font-size:.78rem;margin-bottom:4px;color:var(--ds-text)}
    /* Timeline */
    .att-tip{display:inline-block;font-size:.72rem;font-weight:600;color:var(--ds-brand, #4f46e5);background:var(--ds-brand-bg, #eef2ff);border-radius:6px;padding:2px 8px;margin-bottom:6px}
    .att-refs{display:flex;flex-direction:column;gap:6px;margin-top:10px}
    .att-ref{border:1px solid var(--ds-border);border-left:3px solid #f59e0b;border-radius:8px;padding:7px 10px;background:var(--vv-surface-soft)}
    .att-ref.ok{border-left-color:#16a34a}
    .att-ref-l1{display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px;font-size:.82rem}
    .att-ref-name{font-weight:700;color:var(--ds-text)}
    .att-ref-name i{color:var(--ds-text-muted);margin-right:2px}
    .att-ref-st{font-size:.75rem;color:#b45309}
    .att-ref.ok .att-ref-st{color:#15803d}
    .att-ref-obs{font-size:.8rem;color:var(--ds-text-muted);margin-top:4px;white-space:pre-line}
    .att-link{border:none;background:none;padding:0;color:var(--vv-link, #4f46e5);font-size:.78rem;font-weight:600;cursor:pointer;text-decoration:underline}
    .att-inline{display:flex;gap:8px;margin-top:8px;flex-wrap:wrap}
    .att-inline input{flex:1;min-width:180px}
    .att-comp{margin-top:10px;border-left:3px solid var(--ds-brand, #4f46e5);padding:6px 10px;background:var(--vv-surface-soft);border-radius:0 8px 8px 0}
    .att-comp-h{font-size:.74rem;font-weight:700;color:var(--ds-text-muted);margin-bottom:3px}
    .att-comp-h i{font-size:.65rem}
    .att-comp-t{font-size:.88rem;color:var(--ds-text);line-height:1.5;white-space:pre-line;overflow-wrap:anywhere}
    .att-btn-sm{font-size:.78rem !important;padding:4px 10px !important;width:auto !important}
    .att-btn-soft{background:var(--vv-surface-soft) !important;color:var(--ds-text) !important}
    .att-btn-danger{background:#fee2e2 !important;color:#991b1b !important}
    .att-box{margin-top:10px;background:var(--vv-surface-soft);border:1px solid var(--ds-border);border-radius:10px;padding:12px}
    .att-box-danger{border-color:#fecaca}
    .att-inline[hidden],.att-box[hidden],.att-det[hidden]{display:none !important}
    [data-theme="dark"] .att-ref-st{color:#fbbf24}
    [data-theme="dark"] .att-ref.ok .att-ref-st{color:#4ade80}
    [data-theme="dark"] .att-tip{background:rgba(16,185,129,.14);color:#6ee7b7}
</style>
@endpush

@section('content')
<div data-theme-scope>
<div class="header-page" style="margin-bottom: 20px; display: flex; justify-content: space-between;">
    <div>
        <h2 style="margin: 0; color: var(--ds-text);">{{ $beneficiary->name }}</h2>
        <span style="color: var(--ds-text-muted); font-size: 0.9rem;">
            @php $statusLabel = ['active' => 'Ativo', 'inactive' => 'Inativo', 'graduated' => 'Graduado'][$beneficiary->status] ?? ($beneficiary->status ?: '—'); @endphp
            @if($beneficiary->codigo)Código: <strong style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--ds-text);">{{ $beneficiary->codigo }}</strong> | @endif
            NIS: {{ $beneficiary->nis ?: 'não informado' }} | Status: {{ $statusLabel }}
        </span>
    </div>
    <div style="display:flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end;">
        <button type="button" class="btn-premium" onclick="toggleEditBeneficiary()">
            <i class="fas fa-pen"></i> Editar
        </button>
        @php
            $bPhone = preg_replace('/\D+/', '', (string) ($beneficiary->phone ?? ''));
            $bMsg = "Olá! Entrando em contato referente ao seu acompanhamento. Beneficiário: " . ($beneficiary->name ?? '');
        @endphp
        @if(!empty($bPhone))
            <a target="_blank" rel="noopener" href="https://wa.me/{{ $bPhone }}?text={{ urlencode($bMsg) }}"
               class="btn-ds btn-ds-outline" style="background:#dcfce7; color:#166534; border-color:#bbf7d0;">
                <i class="fab fa-whatsapp"></i> WhatsApp
            </a>
        @endif
        <button id="btn-term-pdf" onclick="generateTermPdf(this)"
           class="btn-ds btn-ds-outline" style="background:#f0fdf4; color:#16a34a; border-color:#bbf7d0;">
            <i class="fas fa-file-pdf"></i> PDF
        </button>
        <a href="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/attendance/export') . '?' . http_build_query(request()->query()) }}"
           class="btn-ds btn-ds-outline" style="background:var(--ds-brand-bg); color:var(--ds-brand); border-color:var(--ds-brand);">
            <i class="fas fa-file-csv"></i> CSV
        </a>
        <a href="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/attendance/print') . '?' . http_build_query(request()->query()) }}"
           class="btn-ds btn-ds-outline">
            <i class="fas fa-print"></i> Imprimir
        </a>
        <a href="{{ route('attachments.index', ['morphType' => 'beneficiary', 'morphId' => $beneficiary->id]) }}"
           class="btn-ds btn-ds-outline" style="background:#eff6ff; color:#1d4ed8; border-color:#bfdbfe;">
            <i class="fas fa-paperclip"></i> Documentos ({{ $beneficiary->attachments()->count() }})
        </a>
        <a href="{{ url('/ngo/beneficiaries') }}" class="btn-ds btn-ds-ghost">
            <i class="fas fa-arrow-left"></i> Voltar
        </a>
        @can('delete-beneficiaries')
        <form method="POST" action="{{ url('/ngo/beneficiaries/' . $beneficiary->id) }}" onsubmit="return confirm('Remover este beneficiário e todo o histórico?');" style="display:inline;">
            @csrf @method('DELETE')
            <button type="submit" class="btn-ds btn-ds-danger">
                <i class="fas fa-trash"></i> Remover
            </button>
        </form>
        @endcan
    </div>
</div>

@include('ngo.beneficiaries.partials.acompanhamento_card')

<div class="grid-2" style="grid-template-columns: 1fr 2fr; gap: 20px;">
    <!-- Coluna Esquerda: Dados e Família -->
    <div style="display: flex; flex-direction: column; gap: 20px;">
        @include('ngo.beneficiaries.partials.consent_card')

        <!-- Dados Básicos -->
        <div class="vivensi-card">
            <h4 style="margin-top: 0; color: var(--ds-text); border-bottom: 1px solid var(--ds-border); padding-bottom: 10px;">Dados Pessoais</h4>
            <div id="beneficiaryView">
                @php
                    $genderLabels = ['masculino'=>'Masculino','feminino'=>'Feminino','nao_binario'=>'Não-binário','outro'=>'Outro','prefiro_nao_informar'=>'Não informado'];
                    $raceLabels   = ['branca'=>'Branca','preta'=>'Preta','parda'=>'Parda','amarela'=>'Amarela','indigena'=>'Indígena','prefiro_nao_informar'=>'Não informado'];
                    $eduLabels    = ['sem_escolaridade'=>'Sem escolaridade','fundamental_incompleto'=>'Fund. incompleto','fundamental_completo'=>'Fund. completo','medio_incompleto'=>'Médio incompleto','medio_completo'=>'Médio completo','superior_incompleto'=>'Superior incompleto','superior_completo'=>'Superior completo','pos_graduacao'=>'Pós-graduação'];
                    $idade = $beneficiary->birth_date ? \Carbon\Carbon::parse($beneficiary->birth_date)->age . ' anos' : '-';
                @endphp
                <ul style="list-style: none; padding: 0; font-size: 0.9rem; color: var(--ds-text-muted);">
                    <li style="margin-bottom: 8px;"><strong>CPF:</strong> {{ $beneficiary->cpf ?? '-' }}</li>
                    <li style="margin-bottom: 8px;"><strong>Nascimento:</strong> {{ $beneficiary->birth_date ? \Carbon\Carbon::parse($beneficiary->birth_date)->format('d/m/Y') : '-' }} @if($beneficiary->birth_date)<span style="color:#94a3b8; font-size:0.8rem;">({{ $idade }})</span>@endif</li>
                    <li style="margin-bottom: 8px;"><strong>Sexo:</strong> {{ $genderLabels[$beneficiary->gender ?? ''] ?? '-' }}</li>
                    <li style="margin-bottom: 8px;"><strong>Cor/Raça:</strong> {{ $raceLabels[$beneficiary->race_color ?? ''] ?? '-' }}</li>
                    <li style="margin-bottom: 8px;"><strong>Escolaridade:</strong> {{ $eduLabels[$beneficiary->education ?? ''] ?? '-' }}</li>
                    <li style="margin-bottom: 8px;"><strong>Telefone:</strong> {{ $beneficiary->phone ?? '-' }}</li>
                    <li style="margin-bottom: 8px;"><strong>Status:</strong> {{ $statusLabel }}</li>
                    <li><strong>Endereço:</strong> {{ $beneficiary->address ?? '-' }}</li>
                </ul>
            </div>

            <div id="beneficiaryEdit" style="display:none;">
                <form method="POST" action="{{ url('/ngo/beneficiaries/' . $beneficiary->id) }}">
                    @csrf @method('PUT')

                    <div class="form-group">
                        <label class="form-label">Nome <span style="color:var(--ds-danger)">*</span></label>
                        <input type="text" name="name" class="form-control-vivensi" value="{{ $beneficiary->name }}" required>
                    </div>

                    <div class="grid-2" style="gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">NIS</label>
                            <input type="text" name="nis" class="form-control-vivensi" value="{{ $beneficiary->nis }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label">CPF</label>
                            <input type="text" name="cpf" class="form-control-vivensi" value="{{ $beneficiary->cpf }}">
                        </div>
                    </div>

                    <div class="grid-2" style="gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">Nascimento</label>
                            <input type="date" name="birth_date" class="form-control-vivensi" value="{{ optional($beneficiary->birth_date)->format('Y-m-d') }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Telefone</label>
                            <input type="text" name="phone" class="form-control-vivensi" value="{{ $beneficiary->phone }}">
                        </div>
                    </div>

                    <div class="grid-2" style="gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">Sexo / Gênero</label>
                            <select name="gender" class="form-control-vivensi">
                                <option value="">Selecione...</option>
                                @foreach(['masculino'=>'Masculino','feminino'=>'Feminino','nao_binario'=>'Não-binário','outro'=>'Outro','prefiro_nao_informar'=>'Prefiro não informar'] as $val => $lbl)
                                    <option value="{{ $val }}" {{ $beneficiary->gender === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Cor / Raça</label>
                            <select name="race_color" class="form-control-vivensi">
                                <option value="">Selecione...</option>
                                @foreach(['branca'=>'Branca','preta'=>'Preta','parda'=>'Parda','amarela'=>'Amarela','indigena'=>'Indígena','prefiro_nao_informar'=>'Prefiro não informar'] as $val => $lbl)
                                    <option value="{{ $val }}" {{ $beneficiary->race_color === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid-2" style="gap: 12px;">
                        <div class="form-group">
                            <label class="form-label">Escolaridade</label>
                            <select name="education" class="form-control-vivensi">
                                <option value="">Selecione...</option>
                                @foreach(['sem_escolaridade'=>'Sem escolaridade','fundamental_incompleto'=>'Fund. incompleto','fundamental_completo'=>'Fund. completo','medio_incompleto'=>'Médio incompleto','medio_completo'=>'Médio completo','superior_incompleto'=>'Superior incompleto','superior_completo'=>'Superior completo','pos_graduacao'=>'Pós-graduação'] as $val => $lbl)
                                    <option value="{{ $val }}" {{ $beneficiary->education === $val ? 'selected' : '' }}>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Status <span style="color:var(--ds-danger)">*</span></label>
                            <select name="status" class="form-control-vivensi" required>
                                <option value="active"    {{ $beneficiary->status === 'active'    ? 'selected' : '' }}>Ativo</option>
                                <option value="inactive"  {{ $beneficiary->status === 'inactive'  ? 'selected' : '' }}>Inativo</option>
                                <option value="graduated" {{ $beneficiary->status === 'graduated' ? 'selected' : '' }}>Graduado</option>
                            </select>
                        </div>
                    </div>

                    <x-address-fields :model="$beneficiary" />

                    <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:12px;">
                        <button type="button" class="btn-ds btn-ds-ghost" onclick="toggleEditBeneficiary(false)">Cancelar</button>
                        <button type="submit" class="btn-premium"><i class="fas fa-save"></i> Salvar</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Composição Familiar -->
        <div class="vivensi-card">
            <h4 style="margin-top: 0; color: var(--ds-text); border-bottom: 1px solid var(--ds-border); padding-bottom: 10px;">Composição Familiar</h4>
            @if($beneficiary->familyMembers->count() > 0)
                <ul style="list-style: none; padding: 0; font-size: 0.9rem;">
                    @foreach($beneficiary->familyMembers as $member)
                        <li style="padding: 10px 0; border-bottom: 1px solid var(--ds-border); display: flex; justify-content: space-between; gap: 10px; align-items: center;">
                            <div>
                                <div style="font-weight:800; color: var(--ds-text);">{{ $member->name }}</div>
                                <div style="color: var(--ds-text-muted); font-size: 0.82rem;">
                                    {{ $member->kinship }}
                                    @if(!empty($member->birth_date))
                                        · Nasc.: {{ $member->birthDateBr() }}
                                    @endif
                                </div>
                            </div>
                            <form method="POST" action="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/family-members/' . $member->id) }}" onsubmit="return confirm('Remover este familiar?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" title="Remover" style="border:none; background:#fee2e2; color:#991b1b; padding:6px 10px; border-radius:10px; cursor:pointer; font-weight:800;">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @else
                <p style="color: #94a3b8; font-size: 0.9rem;">Nenhum familiar cadastrado.</p>
            @endif
            <button onclick="document.getElementById('familyForm').style.display = 'block'" class="btn-premium" style="width: 100%; margin-top: 10px; font-size: 0.85rem; justify-content: center;">
                <i class="fas fa-user-plus"></i> Adicionar Familiar
            </button>

            <div id="familyForm" style="display:none; margin-top: 12px; background: var(--vv-surface-soft); padding: 14px; border-radius: 10px; border: 1px solid var(--ds-border);">
                <form method="POST" action="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/family-members') }}">
                    @csrf
                    <div class="form-group">
                        <label style="display:block; font-size:.8rem; margin-bottom:5px;">Nome</label>
                        <input type="text" name="name" class="form-control-vivensi" required>
                    </div>
                    <div class="grid-2" style="gap: 12px;">
                        <div>
                            <label style="display:block; font-size:.8rem; margin-bottom:5px;">Parentesco</label>
                            <input type="text" name="kinship" class="form-control-vivensi" placeholder="Ex: Filho(a), Cônjuge, Avó" required>
                        </div>
                        <div>
                            <label style="display:block; font-size:.8rem; margin-bottom:5px;">Nascimento (opcional)</label>
                            <input type="date" name="birth_date" class="form-control-vivensi">
                        </div>
                    </div>
                    <div style="text-align:right; margin-top: 10px;">
                        <button type="button" onclick="document.getElementById('familyForm').style.display='none'" style="border: none; background: none; color: var(--ds-text-muted); margin-right: 12px; cursor: pointer;">Cancelar</button>
                        <button type="submit" class="btn-premium" style="display:inline-flex; width:auto; font-size:.9rem;">
                            <i class="fas fa-save"></i> Salvar
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Projetos vinculados -->
        <div class="vivensi-card">
            <h4 style="margin-top: 0; color: var(--ds-text); border-bottom: 1px solid var(--ds-border); padding-bottom: 10px;">
                <i class="fas fa-project-diagram" style="color: var(--vv-link); margin-right:6px;"></i> Projetos vinculados
                <span style="color:#94a3b8; font-weight:700; font-size:.85rem;">({{ $beneficiary->projectMemberships->count() }})</span>
            </h4>
            @forelse($beneficiary->projectMemberships as $link)
                @php
                    $enrolStatus = $link->enrollment_status ?? 'ativo';
                    $enrolColor  = match(strtolower($enrolStatus)) {
                        'ativo'         => ['#059669', '#d1fae5'],
                        'desligado'     => ['#dc2626', '#fee2e2'],
                        'concluido', 'concluído' => ['#2563eb', '#dbeafe'],
                        default         => ['#64748b', '#f1f5f9'],
                    };
                @endphp
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:10px 0; border-bottom: 1px solid var(--ds-border);">
                    <div style="flex:1;">
                        @if($link->project)
                            <a href="{{ url('/projects/details/' . $link->project->id) }}"
                               style="font-weight:800; color: var(--ds-text); text-decoration:none;">
                                {{ $link->project->name }}
                                <i class="fas fa-external-link-alt" style="font-size:.7rem; color:#94a3b8; margin-left:4px;"></i>
                            </a>
                        @else
                            <span style="font-weight:800; color:#94a3b8;">— projeto excluído —</span>
                        @endif
                        <div style="font-size:.8rem; color: var(--ds-text-muted); margin-top:2px;">
                            Nome no projeto: {{ $link->name }}
                        </div>
                        @php
                            $activeTurmas = $link->enrollments
                                ->map(fn ($e) => $e->projectClass)
                                ->filter()
                                ->unique('id');
                        @endphp
                        @if($activeTurmas->isNotEmpty())
                            <div style="font-size:.75rem; color: var(--vv-link); margin-top:4px; font-weight:700;">
                                <i class="fas fa-chalkboard-teacher" style="margin-right:4px;"></i>
                                Turmas ativas:
                                @foreach($activeTurmas as $turma)
                                    <span style="display:inline-block; margin-right:6px; padding:2px 8px; border-radius:99px; background:#eef2ff; color:#4338ca; font-weight:800;">
                                        {{ $turma->name }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <span style="padding:4px 10px; border-radius:99px; font-size:.72rem; font-weight:800; letter-spacing:.3px; color:{{ $enrolColor[0] }}; background:{{ $enrolColor[1] }};">
                        {{ ucfirst($enrolStatus) }}
                    </span>
                </div>
            @empty
                <p style="color:#94a3b8; font-size:.9rem; margin:0;">Este beneficiário ainda não foi vinculado a nenhum projeto.</p>
                <div style="font-size:.8rem; color: var(--ds-text-muted); margin-top:6px;">Vá em <strong>Projetos</strong> → escolha um projeto → <em>"Adicionar pessoa"</em> → botão "Escolher beneficiário".</div>
            @endforelse
        </div>

        @if(($historicoMatriculas ?? collect())->isNotEmpty())
        <div class="vivensi-card" style="margin-top: 16px;">
            <h4 style="margin-top: 0; color: var(--ds-text); border-bottom: 1px solid var(--ds-border); padding-bottom: 10px;">
                <i class="fas fa-history" style="color:#94a3b8; margin-right:6px;"></i> Histórico de matrículas
                <span style="color:#94a3b8; font-weight:700; font-size:.85rem;">({{ $historicoMatriculas->count() }})</span>
            </h4>
            @foreach($historicoMatriculas as $enr)
                @php
                    $statusColor = match($enr->status) {
                        \App\Models\ProjectClassEnrollment::STATUS_CONCLUIDO => ['#2563eb', '#dbeafe', 'Concluído'],
                        \App\Models\ProjectClassEnrollment::STATUS_SAIU      => ['#dc2626', '#fee2e2', 'Saiu'],
                        default => ['#64748b', '#f1f5f9', ucfirst($enr->status)],
                    };
                @endphp
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:10px 0; border-bottom: 1px solid var(--ds-border);">
                    <div style="flex:1;">
                        <div style="font-weight:800; color: var(--ds-text);">
                            {{ $enr->projectClass->name ?? '— turma excluída —' }}
                        </div>
                        <div style="font-size:.8rem; color: var(--ds-text-muted); margin-top:2px;">
                            Projeto: {{ $enr->projectClass->project->name ?? '— excluído —' }}
                        </div>
                        <div style="font-size:.72rem; color:#94a3b8; margin-top:3px;">
                            {{ optional($enr->enrolled_at)->format('d/m/Y') ?: '—' }}
                            →
                            {{ optional($enr->unenrolled_at)->format('d/m/Y') ?: '—' }}
                        </div>
                    </div>
                    <span style="padding:4px 10px; border-radius:99px; font-size:.72rem; font-weight:800; letter-spacing:.3px; color:{{ $statusColor[0] }}; background:{{ $statusColor[1] }};">
                        {{ $statusColor[2] }}
                    </span>
                </div>
            @endforeach
        </div>
        @endif
    </div>

    <!-- Coluna Direita: Evolução e Atendimentos -->
    <div class="vivensi-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid var(--ds-border); padding-bottom: 15px;">
            <h3 style="margin: 0; font-size: 1.1rem; color: var(--ds-text);">Histórico de Atendimentos</h3>
            <button type="button" onclick="openAttendanceForm()" class="btn-premium" style="font-size: 0.9rem;">
                <i class="fas fa-notes-medical"></i> Registrar Evolução
            </button>
        </div>

        @php
            $totalAttendances = (int) ($stats['attendances_total'] ?? 0);
            $lastAttendanceAt = $stats['last_attendance_at'] ?? null;
        @endphp
        <div class="vivensi-card" style="margin-bottom: 14px; background: var(--vv-surface-soft); border: 1px solid var(--ds-border);">
            <div style="display:flex; gap: 14px; flex-wrap: wrap; justify-content: space-between; align-items:center;">
                <div style="color: var(--ds-text); font-weight:800;">
                    Total de registros: <span style="color: var(--vv-link);">{{ number_format($totalAttendances) }}</span>
                </div>
                <div style="color: var(--ds-text-muted);">
                    Último atendimento: <strong>{{ $lastAttendanceAt ? \Carbon\Carbon::parse($lastAttendanceAt)->format('d/m/Y') : '—' }}</strong>
                </div>
            </div>
        </div>

        <div class="vivensi-card" style="margin-bottom: 14px; border: 1px solid var(--ds-border);">
            <form method="GET" action="" style="display:flex; gap: 10px; flex-wrap: wrap; align-items: end;">
                <div class="form-group" style="margin:0;">
                    <label style="display:block; font-size:.8rem; margin-bottom:5px;">De</label>
                    <input type="date" name="from" class="form-control-vivensi" value="{{ $from ?? '' }}">
                </div>
                <div class="form-group" style="margin:0;">
                    <label style="display:block; font-size:.8rem; margin-bottom:5px;">Até</label>
                    <input type="date" name="to" class="form-control-vivensi" value="{{ $to ?? '' }}">
                </div>
                <div class="form-group" style="min-width: 220px; margin:0;">
                    <label style="display:block; font-size:.8rem; margin-bottom:5px;">Tipo</label>
                    <select name="type" class="form-control-vivensi">
                        <option value="">Todos</option>
                        @foreach(($types ?? []) as $t)
                            <option value="{{ $t }}" @if(($type ?? '')===$t) selected @endif>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="min-width: 240px; margin:0;">
                    <label style="display:block; font-size:.8rem; margin-bottom:5px;">Busca</label>
                    <input type="text" name="q" class="form-control-vivensi" value="{{ $q ?? '' }}" placeholder="Texto na descrição...">
                </div>
                <div style="display:flex; gap: 10px;">
                    <button class="btn-premium" type="submit"><i class="fas fa-filter"></i> Filtrar</button>
                    <a class="btn-premium" style="background: var(--vv-surface-soft) !important; color: var(--ds-text) !important;" href="{{ url('/ngo/beneficiaries/' . $beneficiary->id) }}">Limpar</a>
                </div>
            </form>
        </div>

        <!-- Form de Novo Atendimento (Hidden by default) -->
        @php
            $attFormErr = $errors->has('description') || $errors->has('date') || $errors->has('type')
                || $errors->has('tipificacao_suas') || $errors->has('encaminhamentos') || $errors->has('encaminhamentos.*')
                || $errors->has('encaminhamento_detalhe.outros');
            $encOld = (array) old('encaminhamentos', []);
            $tipOld = old('tipificacao_suas', $tipificacaoPadrao ?? '');
        @endphp
        <div id="attendanceForm" style="display: {{ $attFormErr ? 'block' : 'none' }}; background: var(--vv-surface-soft); padding: 20px; border-radius: 8px; margin-bottom: 20px; border: 1px solid var(--ds-border);">
            <form action="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/attendance') }}" method="POST">
                @csrf
                <div class="grid-2" style="gap: 15px; margin-bottom: 15px;">
                    <div>
                        <label style="display: block; font-size: 0.8rem; margin-bottom: 5px;">Data</label>
                        <input type="date" name="date" class="form-control-vivensi" value="{{ old('date', date('Y-m-d')) }}" max="{{ date('Y-m-d') }}" required>
                    </div>
                    <div>
                        <label style="display: block; font-size: 0.8rem; margin-bottom: 5px;">Tipo</label>
                        <select name="type" class="form-control-vivensi">
                            @foreach(['Atendimento Social' => 'Atendimento Social', 'Visita Domiciliar' => 'Visita Domiciliar', 'Entr. Benefícios' => 'Entrega de Benefícios', 'Psicológico' => 'Apoio Psicológico'] as $tv => $tl)
                                <option value="{{ $tv }}" @selected(old('type') === $tv)>{{ $tl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div style="margin-bottom: 15px;">
                    <label for="attTipificacao" style="display: block; font-size: 0.8rem; margin-bottom: 5px;">Tipificação SUAS <span style="color: var(--ds-text-muted);">(Resolução CNAS 109/2009)</span></label>
                    <select id="attTipificacao" name="tipificacao_suas" class="form-control-vivensi">
                        <option value="">Selecione...</option>
                        @foreach(\App\Support\AtendimentoCatalogo::TIPIFICACOES as $grupo => $itens)
                            <optgroup label="{{ $grupo }}">
                                @foreach($itens as $tk => $tl)
                                    <option value="{{ $tk }}" @selected($tipOld === $tk)>{{ $tl }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div style="margin-bottom: 15px;">
                    <label style="display: block; font-size: 0.8rem; margin-bottom: 5px;">Descrição da Evolução</label>
                    <textarea id="attendanceDescription" name="description" rows="4" class="form-control-vivensi" placeholder="Descreva o atendimento..." required>{{ old('description') }}</textarea>
                    <small style="color: var(--ds-text-muted); font-size: .75rem;">Depois de salva, a evolução não pode ser editada. O que faltar entra como complemento.</small>
                </div>

                <div class="att-enc" style="margin-bottom: 15px;">
                    <span style="display: block; font-size: 0.8rem; margin-bottom: 6px;">Encaminhamentos dados <span style="color: var(--ds-text-muted);">(marque um ou mais)</span></span>
                    <div class="att-chips" role="group" aria-label="Encaminhamentos dados">
                        @foreach(\App\Support\AtendimentoCatalogo::ENCAMINHAMENTOS as $ek => [$el, $eicon])
                            <label class="att-chip">
                                <input type="checkbox" name="encaminhamentos[]" value="{{ $ek }}" data-enc="{{ $ek }}" @checked(in_array($ek, $encOld, true))>
                                <span><i class="fas {{ $eicon }}" aria-hidden="true"></i> {{ $el }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="att-dets">
                        @foreach(\App\Support\AtendimentoCatalogo::ENCAMINHAMENTOS as $ek => [$el, $eicon])
                            <div class="att-det" id="attDet-{{ $ek }}" @if(!in_array($ek, $encOld, true)) hidden @endif>
                                <label for="attDetIn-{{ $ek }}">{{ $ek === 'outros' ? 'Outros: para onde?' : $el . ': detalhe' }} @if($ek !== 'outros')<span style="color: var(--ds-text-muted);">(opcional)</span>@endif</label>
                                <input id="attDetIn-{{ $ek }}" type="text" name="encaminhamento_detalhe[{{ $ek }}]" maxlength="255" class="form-control-vivensi"
                                       value="{{ old('encaminhamento_detalhe.' . $ek) }}"
                                       placeholder="{{ ['cras' => 'Ex.: CRAS Vale Verde', 'creas' => 'Ex.: CREAS Centro', 'saude' => 'Ex.: UBS Vila Xavier, CAPS', 'conselho_tutelar' => 'Ex.: Conselho Tutelar I', 'educacao' => 'Ex.: EMEF Prof. João', 'cesta_basica' => 'Ex.: entregue na sede', 'outros' => 'Ex.: Defensoria Pública'][$ek] ?? '' }}">
                                @if($ek === 'outros') @error('encaminhamento_detalhe.outros')<small style="color:#dc2626;">{{ $message }}</small>@enderror @endif
                            </div>
                        @endforeach
                    </div>
                </div>

                <label style="display:flex; gap:8px; align-items:flex-start; font-size:.85rem; color: var(--ds-text); margin-bottom: 15px; cursor:pointer;">
                    <input type="hidden" name="gratuito" value="0">
                    <input type="checkbox" name="gratuito" value="1" @checked(old('gratuito', '1') === '1') style="margin-top:3px;">
                    <span>Atendimento gratuito <span style="color: var(--ds-text-muted);">(sem cobrança ao beneficiário; conta para a Conformidade e o CEBAS)</span></span>
                </label>

                <div style="text-align: right;">
                    <button type="button" onclick="closeAttendanceForm()" style="border: none; background: none; color: var(--ds-text-muted); margin-right: 15px; cursor: pointer;">Cancelar</button>
                    <button type="submit" class="btn-premium" style="display: inline-flex; width: auto; font-size: 0.9rem;">Salvar Registro</button>
                </div>
            </form>
        </div>

        <!-- Timeline -->
        <div class="timeline">
            @foreach($attendances as $attendance)
            @php
                $aid = (int) $attendance->id;
                $compVoltou = (string) old('complement_for') === (string) $aid;
                $delVoltou = (string) old('delete_for') === (string) $aid;
            @endphp
            <div class="att-item" id="att-{{ $aid }}" style="display: flex; gap: 15px; margin-bottom: 20px;">
                <div style="display: flex; flex-direction: column; align-items: center;">
                    <div style="width: 12px; height: 12px; background: #4f46e5; border-radius: 50%; margin-top: 5px;"></div>
                    <div style="width: 2px; height: 100%; background: #e2e8f0; flex: 1;"></div>
                </div>
                <div style="flex: 1; padding-bottom: 20px; min-width: 0;">
                    <div style="display: flex; justify-content: space-between; gap: 10px; margin-bottom: 5px;">
                        <strong style="color: var(--ds-text); font-size: 0.95rem;">{{ $attendance->type }}</strong>
                        <span style="color: var(--ds-text-muted); font-size: 0.8rem; white-space: nowrap;">{{ \Carbon\Carbon::parse($attendance->date)->format('d/m/Y') }}</span>
                    </div>
                    @if($attendance->tipificacaoLabel())
                        <div class="att-tip" title="Tipificação SUAS">{{ $attendance->tipificacaoLabel() }}</div>
                    @endif
                    <p style="margin: 0; font-size: 0.9rem; color: var(--ds-text-muted); line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere;">{{ $attendance->description }}</p>

                    @if($attendance->referrals->isNotEmpty())
                        <div class="att-refs">
                            @foreach($attendance->referrals as $ref)
                                <div class="att-ref {{ $ref->aguardandoRetorno() ? 'pend' : 'ok' }}">
                                    <div class="att-ref-l1">
                                        <span class="att-ref-name"><i class="fas {{ \App\Support\AtendimentoCatalogo::encaminhamentoIcon($ref->destino) }}" aria-hidden="true"></i> {{ $ref->fullLabel() }}</span>
                                        @if($ref->aguardandoRetorno())
                                            <span class="att-ref-st">Aguardando retorno</span>
                                            <button type="button" class="att-link" onclick="toggleBox('refRet{{ (int) $ref->id }}')">Registrar retorno</button>
                                        @else
                                            <span class="att-ref-st">Retorno em {{ $ref->retorno_em->format('d/m/Y') }}@if($ref->retornoUser) · {{ $ref->retornoUser->name }}@endif</span>
                                        @endif
                                    </div>
                                    @if(!$ref->aguardandoRetorno() && $ref->retorno_obs)
                                        <div class="att-ref-obs">{{ $ref->retorno_obs }}</div>
                                    @endif
                                    @if($ref->aguardandoRetorno())
                                        <form id="refRet{{ (int) $ref->id }}" hidden method="POST" action="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/referrals/' . $ref->id . '/return') }}" class="att-inline">
                                            @csrf
                                            <input type="text" name="retorno_obs" maxlength="2000" class="form-control-vivensi" placeholder="O que voltou do serviço? (opcional)">
                                            <button type="submit" class="btn-premium att-btn-sm">Salvar retorno</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @foreach($attendance->complements as $comp)
                        <div class="att-comp">
                            <div class="att-comp-h"><i class="fas fa-plus" aria-hidden="true"></i> Complemento · {{ $comp->created_at->format('d/m/Y H:i') }} · {{ $comp->user->name ?? 'Sistema' }}</div>
                            <div class="att-comp-t">{{ $comp->text }}</div>
                        </div>
                    @endforeach

                    <div style="display:flex; justify-content: space-between; gap: 10px; align-items:center; margin-top: 8px; flex-wrap: wrap;">
                        <span style="font-size: 0.75rem; color: #94a3b8;">Registrado por: {{ $attendance->user->name ?? 'Sistema' }}@if($attendance->created_at) em {{ $attendance->created_at->format('d/m/Y H:i') }}@endif</span>
                        <div style="display:flex; gap: 8px; align-items:center;">
                            <button type="button" class="btn-premium att-btn-sm att-btn-soft" onclick="toggleBox('attComp{{ $aid }}', 'attCompText{{ $aid }}')">
                                <i class="fas fa-plus"></i> Complementar
                            </button>
                            @if($canDeleteAttendances ?? false)
                                <button type="button" class="btn-premium att-btn-sm att-btn-danger" onclick="toggleBox('attDel{{ $aid }}', 'attDelText{{ $aid }}')" aria-label="Excluir atendimento" title="Excluir atendimento">
                                    <i class="fas fa-trash"></i>
                                </button>
                            @endif
                        </div>
                    </div>

                    <form id="attComp{{ $aid }}" @unless($compVoltou) hidden @endunless method="POST" action="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/attendance/' . $aid . '/complement') }}" class="att-box">
                        @csrf
                        <input type="hidden" name="complement_for" value="{{ $aid }}">
                        <label for="attCompText{{ $aid }}" style="display:block; font-size:.8rem; margin-bottom:5px;">Complemento</label>
                        <textarea id="attCompText{{ $aid }}" name="text" rows="3" maxlength="5000" class="form-control-vivensi" required placeholder="O que faltou ou mudou desde este registro?">{{ $compVoltou ? old('text') : '' }}</textarea>
                        @if($compVoltou) @error('text')<small style="color:#dc2626; display:block;">{{ $message }}</small>@enderror @endif
                        <small style="color: var(--ds-text-muted); font-size: .75rem;">Fica abaixo da evolução, com seu nome, data e hora. Também não pode ser editado.</small>
                        <div style="text-align:right; margin-top: 10px;">
                            <button type="button" onclick="toggleBox('attComp{{ $aid }}')" style="border:none; background:none; color: var(--ds-text-muted); margin-right: 12px; cursor:pointer;">Cancelar</button>
                            <button type="submit" class="btn-premium" style="display:inline-flex; width:auto; font-size:.85rem;"><i class="fas fa-save"></i> Salvar complemento</button>
                        </div>
                    </form>

                    @if($canDeleteAttendances ?? false)
                        <form id="attDel{{ $aid }}" @unless($delVoltou) hidden @endunless method="POST" action="{{ url('/ngo/beneficiaries/' . $beneficiary->id . '/attendance/' . $aid) }}" class="att-box att-box-danger" onsubmit="return confirm('Excluir este atendimento? Ele sai do histórico; uma cópia e o motivo ficam no log de auditoria.');">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="delete_for" value="{{ $aid }}">
                            <label for="attDelText{{ $aid }}" style="display:block; font-size:.8rem; margin-bottom:5px;">Motivo da exclusão</label>
                            <input id="attDelText{{ $aid }}" type="text" name="motivo" minlength="10" maxlength="500" class="form-control-vivensi" required placeholder="Ex.: registrado no beneficiário errado" value="{{ $delVoltou ? old('motivo') : '' }}">
                            @if($delVoltou) @error('motivo')<small style="color:#dc2626; display:block;">{{ $message }}</small>@enderror @endif
                            <small style="color: var(--ds-text-muted); font-size: .75rem;">Só a administração exclui. Para corrigir uma informação, use "Complementar".</small>
                            <div style="text-align:right; margin-top: 10px;">
                                <button type="button" onclick="toggleBox('attDel{{ $aid }}')" style="border:none; background:none; color: var(--ds-text-muted); margin-right: 12px; cursor:pointer;">Cancelar</button>
                                <button type="submit" class="btn-premium" style="display:inline-flex; width:auto; font-size:.85rem; background:#b91c1c !important;"><i class="fas fa-trash"></i> Excluir</button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
            @endforeach
            
            @if($attendances->count() == 0)
                <p style="text-align: center; color: #94a3b8; padding: 20px;">Nenhum atendimento registrado.</p>
            @endif
        </div>

        <div style="margin-top: 10px;">
            {{ $attendances->links() }}
        </div>
    </div>
</div>

<script>
    function toggleEditBeneficiary(force) {
        const view = document.getElementById('beneficiaryView');
        const edit = document.getElementById('beneficiaryEdit');
        if (!view || !edit) return;
        const showEdit = (typeof force === 'boolean') ? force : (edit.style.display === 'none' || edit.style.display === '');
        edit.style.display = showEdit ? 'block' : 'none';
        view.style.display = showEdit ? 'none' : 'block';
    }

    // Abre/fecha um bloco (complemento, retorno, exclusão) e foca o campo.
    function toggleBox(id, focusId) {
        const el = document.getElementById(id);
        if (!el) return;
        el.hidden = !el.hidden;
        if (!el.hidden && focusId) {
            const f = document.getElementById(focusId);
            if (f) { try { f.focus(); } catch (e) {} }
        }
    }

    // Encaminhamentos: marcar um botão mostra o campo de detalhe dele.
    document.addEventListener('change', function (ev) {
        const cb = ev.target;
        if (!cb.matches || !cb.matches('input[data-enc]')) return;
        const det = document.getElementById('attDet-' + cb.dataset.enc);
        if (!det) return;
        det.hidden = !cb.checked;
        const input = det.querySelector('input');
        if (input) {
            if (cb.dataset.enc === 'outros') input.required = cb.checked;
            if (cb.checked) { try { input.focus(); } catch (e) {} }
        }
    });

    // Vindo da lista com "+ Atendimento": já abre o formulário
    document.addEventListener('DOMContentLoaded', function () {
        if (location.hash === '#novo-atendimento') { try { openAttendanceForm(); } catch (e) {} }
    });

    function openAttendanceForm() {
        const box = document.getElementById('attendanceForm');
        if (!box) return;
        box.style.display = 'block';
        // Ensure user sees it (sometimes it's below the fold)
        try { box.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) {}
        // Focus textarea for quick typing
        const t = document.getElementById('attendanceDescription');
        if (t) {
            try { t.focus(); } catch (e) {}
        }
    }

    function closeAttendanceForm() {
        const box = document.getElementById('attendanceForm');
        if (!box) return;
        box.style.display = 'none';
    }
</script>

@push('scripts')
<script>
const _termPdfUrl = '{{ url("/ngo/beneficiaries/".$beneficiary->id."/pdf") }}';
const _termPdfQuery = '{{ http_build_query(request()->query()) }}';
let _termPdfPollStatusUrl = null;
let _termPdfPollBtn = null;
let _termPdfPollOrig = null;

function pollTermPdf(attempts) {
    attempts = attempts || 0;
    if (attempts > 36) {
        alert('A geração do PDF demorou demais. Tente novamente.');
        if (_termPdfPollBtn) { _termPdfPollBtn.innerHTML = _termPdfPollOrig; _termPdfPollBtn.disabled = false; }
        return;
    }
    fetch(_termPdfPollStatusUrl).then(r => r.json()).then(function(data) {
        if (data.status === 'done' && data.download_url) {
            window.location.href = data.download_url;
            if (_termPdfPollBtn) { _termPdfPollBtn.innerHTML = _termPdfPollOrig; _termPdfPollBtn.disabled = false; }
        } else if (data.status === 'failed') {
            alert('Falha ao gerar o PDF. Tente novamente.');
            if (_termPdfPollBtn) { _termPdfPollBtn.innerHTML = _termPdfPollOrig; _termPdfPollBtn.disabled = false; }
        } else {
            setTimeout(function() { pollTermPdf(attempts + 1); }, 5000);
        }
    }).catch(function() {
        setTimeout(function() { pollTermPdf(attempts + 1); }, 8000);
    });
}

async function generateTermPdf(btn) {
    _termPdfPollOrig = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Gerando...';
    btn.disabled = true;
    _termPdfPollBtn = btn;
    const url = _termPdfUrl + (_termPdfQuery ? '?' + _termPdfQuery : '');
    try {
        const resp = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
        const data = await resp.json();
        if (data.status_url) {
            _termPdfPollStatusUrl = data.status_url;
            pollTermPdf(0);
        } else {
            alert('Erro ao iniciar geração do PDF.');
            btn.innerHTML = _termPdfPollOrig; btn.disabled = false;
        }
    } catch(e) {
        alert('Falha na comunicação com o servidor.');
        btn.innerHTML = _termPdfPollOrig; btn.disabled = false;
    }
}
</script>
@endpush
</div>
@endsection
