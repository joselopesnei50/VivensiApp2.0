{{-- Comentários do artigo: lista dos aprovados + formulário (moderado). --}}
@php($comments = $post->approvedComments)
<section id="comentarios" class="comments-wrap" aria-labelledby="comentarios-titulo">
    <h2 id="comentarios-titulo" class="comments-title">
        <i class="far fa-comments"></i>
        {{ $comments->count() ? $comments->count() . ' ' . ($comments->count() === 1 ? 'comentário' : 'comentários') : 'Comentários' }}
    </h2>

    @if(session('comment_success'))
        <div class="comment-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('comment_success') }}</div>
    @endif

    @forelse($comments as $c)
        <article class="comment">
            <div class="comment-avatar" aria-hidden="true">{{ $c->initials }}</div>
            <div class="comment-main">
                <div class="comment-head">
                    <strong>{{ $c->name }}</strong>
                    @if($c->organization)<span class="comment-org">{{ $c->organization }}</span>@endif
                    <time datetime="{{ $c->created_at->toIso8601String() }}">{{ $c->created_at->format('d/m/Y') }}</time>
                </div>
                <p class="comment-body">{!! nl2br(e($c->body)) !!}</p>
                @if($c->admin_reply)
                    <div class="comment-reply">
                        <div class="comment-reply-head"><i class="fas fa-reply"></i> Resposta da Equipe Vivensi</div>
                        <p>{!! nl2br(e($c->admin_reply)) !!}</p>
                    </div>
                @endif
            </div>
        </article>
    @empty
        <p class="comments-empty">Seja a primeira pessoa a comentar. Conte como isso funciona na sua organização ou deixe sua dúvida.</p>
    @endforelse

    <form method="POST" action="{{ route('public.blog.comment', $post->slug) }}#comentarios" class="comment-form" novalidate>
        @csrf
        <h3>Deixe seu comentário</h3>
        <p class="comment-help">Seu comentário aparece depois de aprovado pela equipe. O e-mail não é publicado.</p>

        {{-- Armadilhas para robôs (invisíveis para pessoas) --}}
        <div class="hp-field" aria-hidden="true">
            <label for="c-website">Site</label>
            <input type="text" id="c-website" name="website" tabindex="-1" autocomplete="off">
        </div>
        <input type="hidden" name="started_at" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) time()) }}">

        <div class="comment-grid">
            <div>
                <label for="c-name">Nome *</label>
                <input id="c-name" name="name" type="text" maxlength="80" required value="{{ old('name') }}" autocomplete="name">
                @error('name')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div>
                <label for="c-email">E-mail * <small>(não será publicado)</small></label>
                <input id="c-email" name="email" type="email" maxlength="160" required value="{{ old('email') }}" autocomplete="email">
                @error('email')<span class="field-error">{{ $message }}</span>@enderror
            </div>
        </div>
        <label for="c-org">Organização <small>(opcional)</small></label>
        <input id="c-org" name="organization" type="text" maxlength="120" value="{{ old('organization') }}" placeholder="Ex.: Associação Amigos do Bairro">

        <label for="c-body">Comentário *</label>
        <textarea id="c-body" name="body" rows="5" maxlength="2000" required placeholder="O que você achou? Como isso funciona na sua organização?">{{ old('body') }}</textarea>
        @error('body')<span class="field-error">{{ $message }}</span>@enderror

        <label class="comment-consent">
            <input type="checkbox" name="consent" value="1" required {{ old('consent') ? 'checked' : '' }}>
            <span>Concordo com o uso do meu nome e comentário nesta página e do meu e-mail apenas para contato sobre o comentário, conforme a <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">política de privacidade</a>.</span>
        </label>
        @error('consent')<span class="field-error">{{ $message }}</span>@enderror

        <button type="submit" class="btn-cta comment-submit"><i class="fas fa-paper-plane me-2"></i> Enviar comentário</button>
    </form>
</section>
