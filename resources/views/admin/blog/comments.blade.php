@extends('layouts.app')

@section('content')
@php
    $tabs = [
        'pending'  => ['Aguardando aprovação', 'fa-hourglass-half'],
        'approved' => ['Aprovados', 'fa-check'],
        'rejected' => ['Recusados', 'fa-ban'],
        'all'      => ['Todos', 'fa-list'],
    ];
    $countFor = fn ($k) => $k === 'all' ? $counts->sum() : (int) ($counts[$k] ?? 0);
@endphp

<div class="d-flex align-items-start gap-3 mb-4 flex-wrap">
    <div class="flex-1">
        <div style="font-size:.68rem;color:#94a3b8;text-transform:uppercase;letter-spacing:1.5px;font-weight:600;margin-bottom:4px;">
            Admin / CMS / <a href="{{ route('admin.blog.index') }}" style="color:#94a3b8;text-decoration:none;">Blog</a>
        </div>
        <h2 class="fw-800 mb-0" style="font-size:1.6rem;color:#0f172a;line-height:1.2;">Comentários do blog</h2>
        <p class="text-muted mb-0 mt-1" style="font-size:.85rem;">Os comentários só aparecem no artigo depois de aprovados. Responder um comentário também o aprova.</p>
    </div>
    <a href="{{ route('admin.blog.index') }}" class="btn btn-outline-secondary fw-bold rounded-3"><i class="fas fa-arrow-left me-1"></i> Voltar ao Blog</a>
</div>

@if(session('success'))
    <div class="alert alert-success rounded-3">{{ session('success') }}</div>
@endif

<div class="d-flex gap-2 flex-wrap mb-4">
    @foreach($tabs as $key => [$label, $icon])
        <a href="{{ route('admin.blog.comments.index', ['status' => $key]) }}"
           class="btn rounded-pill fw-bold {{ $status === $key ? 'btn-primary' : 'btn-outline-secondary' }}">
            <i class="fas {{ $icon }} me-1"></i> {{ $label }}
            <span class="badge {{ $status === $key ? 'bg-white text-primary' : 'bg-secondary' }} ms-1">{{ $countFor($key) }}</span>
        </a>
    @endforeach
</div>

@forelse($comments as $c)
    <div class="vivensi-card mb-3" style="border-left:5px solid {{ $c->status === 'approved' ? '#16a34a' : ($c->status === 'rejected' ? '#ef4444' : '#f59e0b') }};">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
            <div>
                <strong style="color:var(--ds-text)">{{ $c->name }}</strong>
                @if($c->organization)<span class="text-muted"> · {{ $c->organization }}</span>@endif
                <div class="small text-muted">{{ $c->email }} · {{ $c->created_at->format('d/m/Y H:i') }}</div>
            </div>
            <div class="small text-end">
                em <a href="{{ $c->post ? route('public.blog.show', $c->post->slug) . '#comentarios' : '#' }}" target="_blank" rel="noopener" class="fw-bold">{{ \Illuminate\Support\Str::limit($c->post->title ?? 'Artigo removido', 60) }}</a>
                <div>
                    @if($c->status === 'pending')<span class="badge bg-warning text-dark">Aguardando</span>
                    @elseif($c->status === 'approved')<span class="badge bg-success">Aprovado</span>
                    @else<span class="badge bg-danger">Recusado</span>@endif
                </div>
            </div>
        </div>

        <p class="mb-3" style="white-space:pre-line;color:var(--ds-text)">{{ $c->body }}</p>

        <form method="POST" action="{{ route('admin.blog.comments.reply', $c) }}" class="mb-3">
            @csrf
            <label class="small fw-bold text-muted mb-1" for="reply-{{ $c->id }}">Resposta da Equipe Vivensi (aparece abaixo do comentário)</label>
            <textarea id="reply-{{ $c->id }}" name="admin_reply" rows="2" maxlength="2000" class="form-control-vivensi" style="width:100%"
                      placeholder="Agradeça, responda a dúvida ou convide para conhecer a Vivensi">{{ $c->admin_reply }}</textarea>
            <button type="submit" class="btn btn-sm btn-outline-primary fw-bold rounded-pill mt-2"><i class="fas fa-reply me-1"></i> {{ $c->admin_reply ? 'Atualizar resposta' : 'Responder e aprovar' }}</button>
        </form>

        <div class="d-flex gap-2 flex-wrap">
            @if($c->status !== 'approved')
                <form method="POST" action="{{ route('admin.blog.comments.approve', $c) }}">@csrf
                    <button class="btn btn-sm btn-success fw-bold rounded-pill"><i class="fas fa-check me-1"></i> Aprovar</button></form>
            @endif
            @if($c->status !== 'rejected')
                <form method="POST" action="{{ route('admin.blog.comments.reject', $c) }}">@csrf
                    <button class="btn btn-sm btn-outline-warning fw-bold rounded-pill"><i class="fas fa-ban me-1"></i> Recusar</button></form>
            @endif
            <form method="POST" action="{{ route('admin.blog.comments.destroy', $c) }}" onsubmit="return confirm('Excluir este comentário de vez?');">@csrf @method('DELETE')
                <button class="btn btn-sm btn-outline-danger fw-bold rounded-pill"><i class="fas fa-trash me-1"></i> Excluir</button></form>
        </div>
    </div>
@empty
    <div class="vivensi-card text-center text-muted py-5">
        <i class="far fa-comments fa-2x mb-3 d-block"></i>
        {{ $status === 'pending' ? 'Nenhum comentário aguardando aprovação.' : 'Nenhum comentário aqui.' }}
    </div>
@endforelse

<div class="mt-3">{{ $comments->links() }}</div>
@endsection
