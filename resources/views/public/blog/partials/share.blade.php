{{-- Barra de compartilhar. $compact = true para a versão do topo. --}}
@php
    $shareUrl   = route('public.blog.show', $post->slug);
    $shareTitle = $post->title;
    $u = urlencode($shareUrl);
    $t = urlencode($shareTitle);
    $links = [
        'whatsapp' => ['https://api.whatsapp.com/send?text=' . urlencode($shareTitle . ' ' . $shareUrl), 'fab fa-whatsapp', 'WhatsApp', '#25d366'],
        'facebook' => ['https://www.facebook.com/sharer/sharer.php?u=' . $u, 'fab fa-facebook-f', 'Facebook', '#1877f2'],
        'linkedin' => ['https://www.linkedin.com/sharing/share-offsite/?url=' . $u, 'fab fa-linkedin-in', 'LinkedIn', '#0a66c2'],
        'x'        => ['https://twitter.com/intent/tweet?text=' . $t . '&url=' . $u, 'svg-x', 'X', '#0f172a'],
        'email'    => ['mailto:?subject=' . rawurlencode($shareTitle) . '&body=' . rawurlencode("Achei que você ia gostar deste artigo:\n\n" . $shareTitle . "\n" . $shareUrl), 'fas fa-envelope', 'E-mail', '#64748b'],
    ];
@endphp
<div class="share-bar {{ !empty($compact) ? 'share-bar--compact' : '' }}"
     data-share-endpoint="{{ route('public.blog.share', $post->slug) }}"
     data-share-url="{{ $shareUrl }}" data-share-title="{{ $shareTitle }}" data-csrf="{{ csrf_token() }}">
    @if(empty($compact))<span class="share-label">Compartilhe:</span>@endif
    <button type="button" class="share-btn share-native" data-network="native" aria-label="Compartilhar" hidden>
        <i class="fas fa-share-nodes"></i><span>Compartilhar</span>
    </button>
    @foreach($links as $net => [$href, $icon, $label, $color])
        <a class="share-btn" href="{{ $href }}" target="_blank" rel="noopener noreferrer"
           data-network="{{ $net }}" style="--net: {{ $color }}" aria-label="Compartilhar no {{ $label }}" title="{{ $label }}">
            @if($net === 'x')
                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
            @else
                <i class="{{ $icon }}"></i>
            @endif
            @if(empty($compact))<span>{{ $label }}</span>@endif
        </a>
    @endforeach
    <button type="button" class="share-btn share-copy" data-network="copy" style="--net:#4f46e5" aria-label="Copiar link" title="Copiar link">
        <i class="fas fa-link"></i><span class="share-copy-label">{{ empty($compact) ? 'Copiar link' : '' }}</span>
    </button>
</div>
