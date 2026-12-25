@extends('layouts.public')

@section('title', $post->title . ' - Blog Vivensi')
@section('meta_description', \Illuminate\Support\Str::limit(strip_tags($post->meta_description ?: ($post->excerpt ?: $post->content)), 160))

@push('meta')
    @php $shareImage = $post->image ? url($post->image) : asset('img/novalogo.png'); @endphp
    <link rel="canonical" href="{{ route('public.blog.show', $post->slug) }}">
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="Vivensi">
    <meta property="og:title" content="{{ $post->title }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($post->meta_description ?: ($post->excerpt ?: $post->content)), 200) }}">
    <meta property="og:url" content="{{ route('public.blog.show', $post->slug) }}">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="600">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $shareImage }}">
    @if($post->published_at)<meta property="article:published_time" content="{{ \Carbon\Carbon::parse($post->published_at)->toIso8601String() }}">@endif
    @php
        $ldArticle = [
            '@context' => 'https://schema.org', '@type' => 'BlogPosting',
            'headline' => \Illuminate\Support\Str::limit($post->title, 110, ''),
            'description' => \Illuminate\Support\Str::limit(strip_tags($post->meta_description ?: ($post->excerpt ?: $post->content)), 200),
            'image' => [$shareImage],
            'mainEntityOfPage' => route('public.blog.show', $post->slug),
            'author' => ['@type' => 'Organization', 'name' => 'Equipe Vivensi', 'url' => url('/')],
            'publisher' => ['@type' => 'Organization', 'name' => 'Vivensi', 'logo' => ['@type' => 'ImageObject', 'url' => asset('img/novalogo.png')]],
            'inLanguage' => 'pt-BR',
        ];
        if ($post->published_at) $ldArticle['datePublished'] = \Carbon\Carbon::parse($post->published_at)->toIso8601String();
        if ($post->updated_at) $ldArticle['dateModified'] = $post->updated_at->toIso8601String();
        if ($post->tags) $ldArticle['keywords'] = $post->tags;
        $faq = $post->faqItems();
        $ldFaq = $faq ? ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($f) => [
            '@type' => 'Question', 'name' => $f['q'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['a']],
        ], $faq)] : null;
        $ldFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
    @endphp
    <script type="application/ld+json">{!! json_encode($ldArticle, $ldFlags) !!}</script>
    @if($ldFaq)<script type="application/ld+json">{!! json_encode($ldFaq, $ldFlags) !!}</script>@endif
@endpush

@section('content')
<article style="padding-bottom: 100px;">
    <!-- Article Header -->
    <header style="padding: 80px 5% 40px; text-align: center; background: white;">
        <div style="max-width: 800px; margin: 0 auto;">
            <div style="font-size: 0.9rem; font-weight: 700; color: var(--primary); margin-bottom: 20px; text-transform: uppercase; letter-spacing: 1px;">
                {{ $post->published_at ? \Carbon\Carbon::parse($post->published_at)->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y') : 'Publicado Recentemente' }}
            </div>
            <h1 class="post-title" style="font-size: 3.5rem; color: var(--secondary); font-weight: 900; line-height: 1.1; letter-spacing: -2px; margin-bottom: 30px;">
                {{ $post->title }}
            </h1>
            <div style="display: flex; align-items: center; justify-content: center; gap: 15px;">
                <x-application-logo style="height: 30px; width: auto; opacity: 0.8;" />
                <span style="color: var(--text-light); font-weight: 600;">Equipe Vivensi</span>
            </div>
            <div style="margin-top: 28px; display: flex; justify-content: center;">
                @include('public.blog.partials.share', ['compact' => true])
            </div>
        </div>
    </header>

    <!-- Featured Image -->
    <div style="max-width: 1000px; margin: 0 auto 60px; padding: 0 5%;">
        <div style="width: 100%; aspect-ratio: 2 / 1; border-radius: 30px; overflow: hidden; box-shadow: 0 40px 80px -20px rgba(0,0,0,0.15);">
            <img loading="lazy" src="{{ $post->image ?: asset('images/blog-placeholder.jpg') }}" alt="{{ $post->title }}" style="width: 100%; height: 100%; object-fit: cover;">
        </div>
    </div>

    <!-- Article Content -->
    <div class="article-content" style="max-width: 800px; margin: 0 auto; padding: 0 5%;">
        {!! sanitize_user_html($post->content_html) !!}
    </div>

    <!-- Back to Blog -->
    <div style="max-width: 800px; margin: 60px auto 0; padding: 0 5%; text-align: center;">
        <hr style="border: 0; border-top: 1px solid #e2e8f0; margin-bottom: 40px;">
        <h3 style="margin-bottom: 12px; font-weight: 800;">Gostou deste conteúdo?</h3>
        <p style="color: var(--text-light); margin-bottom: 22px;">Compartilhe com quem trabalha no terceiro setor.</p>
        <div style="display: flex; justify-content: center; margin-bottom: 36px;">
            @include('public.blog.partials.share')
        </div>
        <div style="display: flex; gap: 15px; justify-content: center; flex-wrap: wrap;">
            <a href="{{ route('public.blog.index') }}" class="btn-outline">
                <i class="fas fa-arrow-left me-2"></i> Voltar ao Blog
            </a>
            <a href="{{ url('/#pricing') }}" class="btn-cta">Testar Vivensi</a>
        </div>
    </div>

    <div style="max-width: 800px; margin: 70px auto 0; padding: 0 5%;">
        @include('public.blog.partials.comments')
    </div>
</article>

<style>
    .article-content {
        font-size: 1.15rem;
        line-height: 1.8;
        color: #334155;
        font-family: 'Inter', sans-serif;
    }
    
    .article-content p { margin-bottom: 25px; }
    .article-content img { display: block; max-width: 100%; height: auto; border-radius: 18px; margin: 8px 0 32px;
        box-shadow: 0 18px 40px -22px rgba(15, 23, 42, .35); }
    
    .article-content h2 { 
        color: var(--secondary); 
        margin-top: 50px; 
        margin-bottom: 20px; 
        font-weight: 800; 
        font-size: 2rem;
        letter-spacing: -1px;
    }
    
    .article-content h3 { 
        color: var(--secondary); 
        margin-top: 40px; 
        margin-bottom: 15px; 
        font-weight: 700; 
        font-size: 1.5rem;
    }

    .article-content > h2:first-child, .article-content > h3:first-child { margin-top: 0; }
    .article-content h2 + h3 { margin-top: 24px; }
    .article-content h3 + p, .article-content h2 + p { margin-top: 0; }

    .article-content ul, .article-content ol {
        margin-bottom: 30px;
        padding-left: 20px;
    }

    .article-content li {
        margin-bottom: 10px;
        padding-left: 5px;
    }

    .article-content a {
        color: var(--primary);
        font-weight: 600;
        text-decoration: underline;
        text-underline-offset: 3px;
        transition: color 0.2s;
    }

    .article-content a:hover {
        color: var(--secondary);
    }

    .article-content blockquote {
        border-left: 5px solid var(--primary);
        padding: 20px 30px;
        margin: 40px 0;
        background: #f8fafc;
        border-radius: 0 15px 15px 0;
        font-style: italic;
        color: var(--secondary);
        font-weight: 500;
        font-size: 1.2rem;
    }

    .article-content img {
        max-width: 100%;
        height: auto;
        border-radius: 15px;
        margin: 30px 0;
        box-shadow: 0 20px 40px -10px rgba(0,0,0,0.1);
    }

    .article-content strong {
        color: #1e293b;
        font-weight: 700;
    }

    /* Compartilhar */
    .share-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 10px; }
    .share-label { font-weight: 700; color: var(--secondary); margin-right: 4px; }
    .share-btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; min-height: 44px; border-radius: 999px;
        border: 1px solid #e2e8f0; background: #fff; color: var(--net, #334155); font: 600 .92rem 'Inter', sans-serif;
        text-decoration: none; cursor: pointer; transition: background .15s, color .15s, transform .15s, border-color .15s; }
    .share-btn i { font-size: 1.05rem; }
    .share-btn:hover, .share-btn:focus-visible { background: var(--net, #334155); border-color: var(--net, #334155); color: #fff; transform: translateY(-1px); }
    .share-native { --net: #0f172a; }
    .share-bar--compact .share-btn { width: 44px; justify-content: center; padding: 0; }
    .share-bar--compact .share-native { width: auto; padding: 0 16px; }
    .share-copied { background: #10b981 !important; border-color: #10b981 !important; color: #fff !important; }

    /* Comentários */
    .comments-wrap { border-top: 1px solid #e2e8f0; padding-top: 50px; }
    .comments-title { font-size: 1.6rem; font-weight: 800; color: var(--secondary); margin: 0 0 28px; display: flex; align-items: center; gap: 12px; }
    .comments-title i { color: var(--primary); }
    .comment-flash { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 14px 18px; border-radius: 14px; margin-bottom: 24px; font-weight: 600; }
    .comment { display: flex; gap: 16px; padding: 22px 0; border-bottom: 1px solid #f1f5f9; }
    .comment-avatar { flex: none; width: 46px; height: 46px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), #8b5cf6);
        color: #fff; font-weight: 800; display: flex; align-items: center; justify-content: center; font-size: .95rem; }
    .comment-main { flex: 1; min-width: 0; }
    .comment-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 8px 12px; margin-bottom: 6px; }
    .comment-head strong { color: var(--secondary); }
    .comment-org { font-size: .85rem; color: var(--primary); font-weight: 600; }
    .comment-head time { font-size: .82rem; color: #94a3b8; }
    .comment-body { margin: 0; color: #334155; line-height: 1.7; overflow-wrap: anywhere; }
    .comment-reply { margin-top: 14px; background: #f8fafc; border-radius: 14px; padding: 14px 18px; border: 1px solid #e2e8f0; }
    .comment-reply-head { font-size: .85rem; font-weight: 700; color: var(--primary); margin-bottom: 6px; }
    .comment-reply p { margin: 0; color: #334155; line-height: 1.7; }
    .comments-empty { color: var(--text-light); background: #f8fafc; border-radius: 14px; padding: 18px 22px; }
    .comment-form { margin-top: 36px; background: #fff; border: 1px solid #e2e8f0; border-radius: 24px; padding: 30px; box-shadow: 0 20px 40px -20px rgba(15,23,42,.12); }
    .comment-form h3 { margin: 0 0 6px; font-weight: 800; color: var(--secondary); }
    .comment-help { margin: 0 0 20px; color: var(--text-light); font-size: .92rem; }
    .comment-form label { display: block; font-weight: 600; color: var(--secondary); font-size: .9rem; margin: 14px 0 6px; }
    .comment-form label small { font-weight: 400; color: #94a3b8; }
    .comment-form input[type=text], .comment-form input[type=email], .comment-form textarea {
        width: 100%; box-sizing: border-box; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 14px; font: 1rem 'Inter', sans-serif; background: #f8fafc; }
    .comment-form input:focus, .comment-form textarea:focus { outline: none; border-color: var(--primary); background: #fff; box-shadow: 0 0 0 4px rgba(99,102,241,.12); }
    .comment-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
    .comment-grid label { margin-top: 0; }
    .comment-consent { display: flex !important; gap: 10px; align-items: flex-start; font-weight: 400 !important; color: #475569 !important; font-size: .88rem !important; margin-top: 18px !important; }
    .comment-consent input { margin-top: 4px; width: 18px; height: 18px; flex: none; }
    .comment-submit { margin-top: 20px; border: 0; cursor: pointer; }
    .field-error { display: block; color: #dc2626; font-size: .85rem; margin-top: 4px; }
    .hp-field { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
    @media (max-width: 640px) { .post-title { font-size: 2.1rem !important; letter-spacing: -1px !important; } }
    @media (max-width: 640px) { .comment-grid { grid-template-columns: 1fr; } .comment-form { padding: 22px; } }
</style>
<script>
(function () {
    document.querySelectorAll('.share-bar').forEach(function (bar) {
        var endpoint = bar.dataset.shareEndpoint, url = bar.dataset.shareUrl, title = bar.dataset.shareTitle, csrf = bar.dataset.csrf;
        function track(network) {
            try {
                var body = new FormData(); body.append('network', network); body.append('_token', csrf);
                if (navigator.sendBeacon) { navigator.sendBeacon(endpoint, body); }
                else { fetch(endpoint, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }); }
            } catch (e) {}
        }
        var nativeBtn = bar.querySelector('.share-native');
        if (navigator.share && nativeBtn) {
            nativeBtn.hidden = false;
            nativeBtn.addEventListener('click', function () {
                navigator.share({ title: title, url: url }).then(function () { track('native'); }).catch(function () {});
            });
        }
        bar.querySelectorAll('a.share-btn').forEach(function (a) {
            a.addEventListener('click', function () { track(a.dataset.network); });
        });
        var copy = bar.querySelector('.share-copy');
        if (copy) copy.addEventListener('click', function () {
            var done = function () {
                track('copy');
                var lbl = copy.querySelector('.share-copy-label'), old = lbl.textContent;
                copy.classList.add('share-copied'); lbl.textContent = 'Link copiado!';
                setTimeout(function () { copy.classList.remove('share-copied'); lbl.textContent = old; }, 2000);
            };
            if (navigator.clipboard) navigator.clipboard.writeText(url).then(done).catch(function () { window.prompt('Copie o link:', url); });
            else window.prompt('Copie o link:', url);
        });
    });
})();
</script>
@endsection
