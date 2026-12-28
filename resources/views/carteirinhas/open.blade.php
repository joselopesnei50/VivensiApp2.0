@extends('layouts.app')

@section('content')
<div style="max-width:560px; margin:0 auto;">
    @if(!$person)
        <div style="background:#fff; color:#0f172a; border:1px solid #e2e8f0; border-radius:22px; padding:26px; text-align:center;">
            <div style="width:60px; height:60px; border-radius:18px; background:#fef2f2; color:#dc2626; display:flex; align-items:center; justify-content:center; font-size:1.5rem; margin:0 auto 12px;"><i class="fas fa-id-card"></i></div>
            <h2 style="font-size:1.2rem; font-weight:800; margin:0 0 6px; color:#0f172a;">Carteirinha não reconhecida</h2>
            <p style="margin:0; color:#64748b;">Ela não é desta organização ou o código está danificado.</p>
        </div>
    @else
        <div style="background:#fff; color:#0f172a; border:1px solid #e2e8f0; border-radius:22px; overflow:hidden;">
            <div style="background:#08347a; color:#fff; padding:14px 20px;">
                <div style="font-size:.72rem; letter-spacing:2px; font-weight:700; opacity:.85;">CARTEIRINHA DE PARTICIPANTE</div>
                <div style="font-size:1.35rem; font-weight:800; margin-top:2px;">{{ $person->name }}</div>
                <div style="font-size:.88rem; opacity:.9;">{{ optional($project)->name }} · {{ $person->enrollment_status === 'ativo' ? 'Ativo' : ucfirst($person->enrollment_status) }}</div>
            </div>
            <div style="padding:18px 20px;">
                <div style="font-weight:800; margin-bottom:10px; color:#0f172a;">Aulas de hoje</div>
                @forelse($sessoes as $item)
                    @php($s = $item['session'])
                    <div style="display:flex; align-items:center; gap:12px; padding:12px; border:1px solid #e2e8f0; border-radius:14px; margin-bottom:10px;">
                        <div style="flex:1; min-width:0;">
                            <div style="font-weight:700; color:#0f172a;">{{ $s->title }}</div>
                            <div style="font-size:.82rem; color:#64748b;">{{ $s->start_time ? substr($s->start_time, 0, 5) : 'Sem horário' }}</div>
                        </div>
                        @if($item['status'] === 'presente')
                            <span style="color:#059669; font-weight:800; font-size:.9rem;"><i class="fas fa-check-circle"></i> Presente</span>
                        @elseif(!$item['naLista'])
                            <span style="color:#94a3b8; font-size:.82rem;">Não está na lista</span>
                        @elseif($canWrite)
                            <form method="POST" action="{{ url('/projects/' . $s->project_id . '/class-sessions/' . $s->id . '/carteirinha') }}">
                                @csrf
                                <input type="hidden" name="codigo" value="{{ $code }}">
                                <button type="submit" style="border:0; border-radius:12px; padding:10px 14px; background:#10b981; color:#fff; font-weight:800;">Marcar presença</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p style="color:#64748b; margin:0;">Nenhuma aula deste projeto marcada para hoje.</p>
                @endforelse
                @if($canWrite)
                    <a href="{{ url('/projects/' . $person->project_id . '/carteirinhas?pessoa=' . $person->id) }}" style="display:inline-block; margin-top:6px; font-size:.85rem; font-weight:700; color:#4f46e5;"><i class="fas fa-print"></i> Imprimir outra via</a>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
