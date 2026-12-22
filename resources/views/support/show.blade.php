@extends('layouts.app')

@section('content')
<style>
    .chat-container {
        max-width: 900px;
        margin: 0 auto;
    }
    .ticket-header {
        background: white;
        padding: 30px;
        border-radius: 16px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.03);
        border: 1px solid #e2e8f0;
        margin-bottom: 30px;
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
    }

    .message-bubble {
        padding: 24px;
        border-radius: 16px;
        margin-bottom: 24px;
        position: relative;
        max-width: 85%;
        box-shadow: 0 2px 10px rgba(0,0,0,0.02);
    }
    .message-user {
        background: white;
        border: 1px solid #e2e8f0;
        margin-right: auto;
        border-bottom-left-radius: 4px;
    }
    .message-admin {
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        margin-left: auto;
        border-bottom-right-radius: 4px;
    }
    .message-meta {
        font-size: 0.85rem;
        margin-bottom: 12px;
        display: flex;
        align-items: center;
        gap: 10px;
        padding-bottom: 12px;
        border-bottom: 1px dashed rgba(0,0,0,0.1);
    }
    .avatar-circle {
        width: 40px; height: 40px;
        border-radius: 12px;
        display: flex; align-items: center; justify-content: center;
        font-weight: bold;
        font-size: 1rem;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }

    .badge-pill {
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }
    .status-open { background: #fee2e2; color: #991b1b; }
    .status-answered { background: #dcfce7; color: #166534; }
    .status-user-reply { background: #fef9c3; color: #854d0e; }
    .status-closed { background: #f1f5f9; color: #64748b; }

    .reply-box {
        background: white;
        border-radius: 16px;
        box-shadow: 0 -5px 20px rgba(0,0,0,0.03);
        border: 1px solid #e2e8f0;
        padding: 24px;
    }

    /* Avaliação do atendimento */
    .rating-card { background: white; border: 1px solid #e2e8f0; border-radius: 16px; padding: 28px; box-shadow: 0 5px 20px rgba(0,0,0,0.03); }
    .star-input { display: inline-flex; flex-direction: row-reverse; gap: 6px; }
    .star-input input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .star-input label { font-size: 2.2rem; color: #cbd5e1; cursor: pointer; line-height: 1; transition: transform .1s, color .1s; padding: 2px; }
    .star-input label:hover, .star-input label:hover ~ label,
    .star-input input:checked ~ label { color: #f59e0b; }
    .star-input input:focus-visible + label { outline: 2px solid #6366f1; outline-offset: 2px; border-radius: 6px; }
    .star-input label:hover { transform: scale(1.12); }
    .stars-static { color: #f59e0b; letter-spacing: 2px; font-size: 1.2rem; }
    .stars-static .off { color: #cbd5e1; }
</style>

<div class="chat-container pt-4">
    <div class="mb-4">
        <a href="{{ route('support.index') }}" class="btn btn-light rounded-pill px-4 fw-bold text-muted border">
            <i class="fas fa-arrow-left me-2"></i> Voltar para Central
        </a>
    </div>

    <div class="ticket-header">
        <div>
            <div class="d-flex align-items-center gap-3 mb-2">
                @if($ticket->status == 'open')
                    <span class="badge-pill status-open">Aberto</span>
                @elseif($ticket->status == 'answered_by_admin')
                    <span class="badge-pill status-answered">Respondido</span>
                @elseif($ticket->status == 'answered_by_user')
                    <span class="badge-pill status-user-reply">Aguardando</span>
                @else
                    <span class="badge-pill status-closed">Fechado</span>
                @endif
                <span class="text-muted small">Ticket #{{ str_pad($ticket->id, 5, '0', STR_PAD_LEFT) }}</span>
            </div>
            <h2 class="fw-bold text-dark mb-2">{{ $ticket->subject }}</h2>
            <div class="d-flex align-items-center gap-3 text-muted small">
                <span><i class="far fa-calendar-alt me-1"></i> Criado em {{ $ticket->created_at->format('d/m/Y \à\s H:i') }}</span>
                <span>•</span>
                <span>Category: {{ ucfirst($ticket->category) }}</span>
            </div>
        </div>
        <div class="text-end">
             @if($ticket->priority == 'high')
                <div class="d-flex align-items-center gap-2 text-danger fw-bold">
                    <i class="fas fa-exclamation-circle"></i> Alta Prioridade
                </div>
             @elseif($ticket->priority == 'medium')
                <div class="d-flex align-items-center gap-2 text-warning fw-bold">
                    <i class="fas fa-arrow-up"></i> Média Prioridade
                </div>
             @else
                <div class="d-flex align-items-center gap-2 text-info fw-bold">
                    <i class="fas fa-arrow-down"></i> Baixa Prioridade
                </div>
             @endif
             @if($ticket->status != 'closed')
                <form action="{{ route('support.close', $ticket->id) }}" method="POST" class="mt-3"
                      onsubmit="return confirm('Encerrar este chamado?');">
                    @csrf
                    <button type="submit" class="btn btn-light border rounded-pill px-3 fw-bold text-muted btn-sm">
                        <i class="fas fa-check-circle me-1"></i> Encerrar chamado
                    </button>
                </form>
             @endif
        </div>
    </div>

    <div class="chat-history mb-5">
        @foreach($ticket->messages as $msg)
            <div class="d-flex {{ $msg->is_admin_reply ? 'justify-content-end' : 'justify-content-start' }}">
                <div class="message-bubble {{ $msg->is_admin_reply ? 'message-admin' : 'message-user' }}">
                    <div class="message-meta {{ $msg->is_admin_reply ? 'justify-content-end' : '' }}">
                        @if(!$msg->is_admin_reply)
                        <div class="avatar-circle bg-dark text-white">{{ substr($msg->user->name, 0, 1) }}</div>
                        <span class="fw-bold text-dark">{{ $msg->user->name }}</span>
                        @else
                        <span class="fw-bold text-primary">Equipe Vivensi</span>
                        <div class="avatar-circle bg-primary text-white"><i class="fas fa-headset"></i></div>
                        @endif
                        <span class="text-muted ms-2 small">{{ $msg->created_at->format('d/m/Y H:i') }}</span>
                    </div>
                    <div class="message-content" style="color: #334155; line-height: 1.7; font-size: 1rem;">
                        {!! nl2br(e($msg->message)) !!}
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if($ticket->status != 'closed')
    <div class="reply-box sticky-bottom mb-5">
        <form action="{{ route('support.reply', $ticket->id) }}" method="POST">
            @csrf
            <div class="mb-3">
                <label for="message" class="form-label fw-bold text-dark small text-uppercase">Adicionar Resposta</label>
                <textarea name="message" class="form-control bg-light border-0 p-3" rows="4" placeholder="Digite sua resposta aqui..." style="border-radius: 12px; resize: none;" required id="message"></textarea>
            </div>
            <div class="d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    <i class="fas fa-info-circle me-1"></i> Sua resposta notificará nossa equipe imediatamente.
                </div>
                <div class="d-flex gap-2 flex-wrap justify-content-end">
                    @if(auth()->user()->isSuperAdmin())
                    <button type="submit" formaction="{{ route('support.close', $ticket->id) }}"
                            class="btn btn-outline-success rounded-pill px-4 py-2 fw-bold"
                            title="Envia a resposta, encerra o chamado e convida o cliente a avaliar">
                        <i class="fas fa-check-double me-2"></i> Enviar e encerrar
                    </button>
                    @endif
                    <button type="submit" class="btn btn-primary rounded-pill px-5 py-2 fw-bold shadow-lg transform-hover">
                        <i class="fas fa-paper-plane me-2"></i> Enviar Resposta
                    </button>
                </div>
            </div>
        </form>
    </div>
    @else
    <div id="avaliar" class="mb-5">
        <div class="alert alert-secondary text-center rounded-4 py-3 border-0 bg-light mb-4">
            <span class="fw-bold text-muted"><i class="fas fa-lock me-2"></i>Chamado encerrado{{ $ticket->closed_at ? ' em ' . $ticket->closed_at->format('d/m/Y') : '' }}</span>
        </div>

        @if(auth()->user()->isSuperAdmin())
            <div class="rating-card text-center">
                <div class="text-uppercase small fw-bold text-muted mb-2" style="letter-spacing:1px">Avaliação do cliente</div>
                @if($ticket->isRated())
                    <div class="stars-static mb-1" aria-label="Nota {{ $ticket->rating }} de 5">
                        @for($i = 1; $i <= 5; $i++)<i class="fas fa-star {{ $i <= $ticket->rating ? '' : 'off' }}"></i>@endfor
                    </div>
                    <div class="fw-bold text-dark">{{ $ticket->rating }}/5</div>
                    @if($ticket->rating_comment)
                        <p class="text-muted mt-3 mb-0 fst-italic">"{{ $ticket->rating_comment }}"</p>
                    @endif
                @else
                    <p class="text-muted mb-0">Aguardando a avaliação do cliente.</p>
                @endif
            </div>
        @elseif($ticket->isRated())
            <div class="rating-card text-center">
                <div class="mb-2 text-success" style="font-size:2rem"><i class="fas fa-heart"></i></div>
                <h5 class="fw-bold text-dark mb-2">Obrigado pela avaliação!</h5>
                <div class="stars-static mb-2" aria-label="Sua nota: {{ $ticket->rating }} de 5">
                    @for($i = 1; $i <= 5; $i++)<i class="fas fa-star {{ $i <= $ticket->rating ? '' : 'off' }}"></i>@endfor
                </div>
                @if($ticket->rating_comment)
                    <p class="text-muted fst-italic mb-3">"{{ $ticket->rating_comment }}"</p>
                @endif
                <a href="{{ route('support.create') }}" class="btn btn-outline-dark rounded-pill fw-bold mt-2">Abrir novo chamado</a>
            </div>
        @else
            <form action="{{ route('support.rate', $ticket->id) }}" method="POST" class="rating-card text-center">
                @csrf
                <h5 class="fw-bold text-dark mb-1">Como foi o nosso atendimento?</h5>
                <p class="text-muted mb-3">Dê uma nota de 1 a 5. Leva menos de um minuto.</p>
                <fieldset class="mb-1">
                    <legend class="visually-hidden">Nota do atendimento</legend>
                    <div class="star-input">
                        @for($i = 5; $i >= 1; $i--)
                            <input type="radio" name="rating" id="rate-{{ $i }}" value="{{ $i }}" required {{ (int) old('rating') === $i ? 'checked' : '' }}>
                            <label for="rate-{{ $i }}" title="{{ $i }} de 5"><i class="fas fa-star"></i><span class="visually-hidden">{{ $i }} {{ $i === 1 ? 'estrela' : 'estrelas' }}</span></label>
                        @endfor
                    </div>
                </fieldset>
                <div class="d-flex justify-content-between text-muted small mx-auto mb-3" style="max-width:260px">
                    <span>Muito ruim</span><span>Excelente</span>
                </div>
                @error('rating')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                <label for="rating-comment" class="visually-hidden">Comentário (opcional)</label>
                <textarea name="comment" id="rating-comment" class="form-control bg-light border-0 p-3 mb-3" rows="3" maxlength="1000"
                          placeholder="Quer contar algo? O que foi bom ou o que podemos melhorar (opcional)"
                          style="border-radius:12px;resize:none">{{ old('comment') }}</textarea>
                <button type="submit" class="btn btn-primary rounded-pill px-5 py-2 fw-bold">
                    <i class="fas fa-star me-2"></i> Enviar avaliação
                </button>
                <div class="mt-3"><a href="{{ route('support.create') }}" class="small text-muted">Ainda precisa de ajuda? Abra um novo chamado</a></div>
            </form>
        @endif
    </div>
    @endif
</div>
@endsection
