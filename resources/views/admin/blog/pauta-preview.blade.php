{{-- Prévia do texto da pauta (carregada dentro da janela "Revisar texto") --}}
@php
    $notes = array_values(array_filter(array_map(fn ($l) => trim(ltrim(trim($l), '-•* ')), preg_split('/\R/', (string) $post->ai_notes))));
@endphp
<div class="pv">
    @if($notes)
        <div class="pv-check">
            <div class="pv-check-title"><i class="fas fa-clipboard-check"></i> Antes de aprovar, confira</div>
            <ul>@foreach($notes as $n)<li>{{ $n }}</li>@endforeach</ul>
        </div>
    @endif
    @if($post->image)
        <img class="pv-cover" src="{{ $post->image }}" alt="">
    @endif
    <h1 class="pv-title">{{ $post->title }}</h1>
    @if($post->excerpt)<p class="pv-excerpt">{{ $post->excerpt }}</p>@endif
    <div class="pv-body">{!! sanitize_user_html($post->content_html) !!}</div>
</div>
