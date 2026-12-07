{{-- Uma fala da Sala de Estratégia (agente ou pergunta do gestor). --}}
        @if($m->agent === 'gestor')
            @php
                $para = null;
                foreach ((array) $m->facts_used as $f) {
                    if (is_string($f) && str_starts_with($f, 'para:')) { $para = $agents[substr($f, 5)]['name'] ?? null; }
                }
            @endphp
            <div style="align-self: flex-end; max-width: 640px; background: #312e81; color: white; border: 1px solid rgba(165,180,252,0.45); border-radius: 20px 20px 6px 20px; padding: 16px 20px;">
                <div style="color: #a5b4fc; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 6px;">
                    <i class="fas fa-user me-1"></i> Você perguntou{{ $para ? ' para ' . $para : '' }}
                </div>
                <div style="font-size: 0.96rem; line-height: 1.6;">{{ $m->content }}</div>
            </div>
        @elseif(\App\Services\StrategyRoom\DebateReactionService::isReaction($m))
            @php
                $a = $agents[$m->agent] ?? $agentFallback;
                $rf = (array) $m->facts_used;
                $alvo = $agents[$rf[0] ?? ''] ?? null;
                $pos = substr((string) collect($rf)->first(fn ($f) => is_string($f) && str_starts_with($f, 'reacao:')), 7);
                $posMeta = [
                    'concorda'    => ['#047857', '#ecfdf5', 'fa-thumbs-up'],
                    'discorda'    => ['#b91c1c', '#fef2f2', 'fa-hand-paper'],
                    'complementa' => ['#1d4ed8', '#eff6ff', 'fa-plus-circle'],
                ][$pos] ?? ['#475569', '#f1f5f9', 'fa-comment'];
                $rotulo = \App\Services\StrategyRoom\StrategyLabels::reactionLabel($pos, (string) ($rf[0] ?? ''));
            @endphp
            <div class="sr-reaction" style="display: flex; gap: 14px; align-items: flex-start; background: white; border: 1px solid #e2e8f0; border-radius: 16px; padding: 14px 18px; margin-left: 48px;">
                <div style="flex: none; width: 36px; height: 36px; border-radius: 11px; background: linear-gradient(135deg, {{ $a['from'] }}, {{ $a['to'] }}); color: white; display: flex; align-items: center; justify-content: center; font-weight: 900; font-size: 0.85rem;">{{ $a['initials'] }}</div>
                <div style="flex: 1; min-width: 0;">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                        <strong style="color: #1e293b; font-size: 0.92rem;">{{ $a['name'] }}</strong>
                        <span style="background: {{ $posMeta[1] }}; color: {{ $posMeta[0] }}; border-radius: 99px; padding: 2px 10px; font-size: 0.72rem; font-weight: 800;">
                            <i class="fas {{ $posMeta[2] }}"></i> {{ $rotulo }}
                        </span>
                    </div>
                    <div style="color: #334155; font-size: 0.92rem; line-height: 1.55;">{!! \App\Services\StrategyRoom\StrategyLabels::renderContent((string) $m->content) !!}</div>
                </div>
            </div>
        @else
        @php
            $a = $agents[$m->agent] ?? $agentFallback;
            $conf = $confMeta[$m->confidence] ?? $confMeta['media'];
            $facts = is_array($m->facts_used) ? $m->facts_used : [];
            // Aviso de falha ao responder: sem selo de confiança nem fontes.
            $isFailure = in_array('sistema:falha', $facts, true);
            if ($isFailure) { $facts = []; }
        @endphp
        <div class="sr-message-card" style="border-left: 5px solid {{ $a['color'] }};">
            @if(!empty($a['img']))
                <img src="{{ $a['img'] }}" alt="{{ $a['name'] }} · BruceIA" class="sr-avatar-big" style="padding: 0; object-fit: cover; box-shadow: 0 0 0 3px rgba(255,122,26,.18), 0 10px 26px rgba(234,88,12,.28);">
            @else
            <div class="sr-avatar-big" style="background: linear-gradient(135deg, {{ $a['from'] }}, {{ $a['to'] }});">
                {{ $a['initials'] }}
                <span class="sr-avatar-icon" style="color: {{ $a['color'] }};">
                    <i class="fas {{ $a['icon'] }}"></i>
                </span>
            </div>
            @endif

            <div style="flex: 1; min-width: 0;">
                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 4px; flex-wrap: wrap;">
                    <strong style="color: #1e293b; font-size: 1.1rem; font-weight: 900;">{{ $a['name'] }}</strong>
                    @if(!empty($a['img']))
                        <span style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; border-radius: 99px; padding: 2px 9px; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.04em;">BruceIA</span>
                    @endif
@unless($isFailure)
                    <span class="sr-conf-badge" style="background: {{ $conf['bg'] }}; color: {{ $conf['fg'] }}; border: 1px solid {{ $conf['border'] }};">
                        <i class="fas {{ $conf['icon'] }}"></i> {{ $conf['label'] }}
                    </span>
                    @endunless
                </div>
                <div style="color: #64748b; font-size: 0.78rem; font-weight: 700; letter-spacing: 0.3px; margin-bottom: 16px;">
                    {{ $a['role'] }} · {{ $a['sub_role'] }}
                </div>

                <div style="color: #1e293b; font-size: 0.96rem; line-height: 1.65; margin-bottom: 20px;">
                    {!! \App\Services\StrategyRoom\StrategyLabels::renderContent((string) $m->content) !!}
                </div>

                @if(!empty($facts))
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; padding-top: 16px; border-top: 1px dashed #e2e8f0;">
                        <span style="color: #94a3b8; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; align-self: center; margin-right: 4px;">
                            <i class="fas fa-link me-1"></i> Fontes:
                        </span>
                        @foreach($facts as $handle)
                            @php
                                [$type, $id] = array_pad(explode(':', $handle, 2), 2, null);
                                $url = null; $tip = null; $kind = 'catalog';
                                if ($type === 'projeto' && is_numeric($id)) {
                                    $url = url('/projects/' . (int) $id);
                                    $tip = 'Abrir projeto #' . $id;
                                    $kind = 'entity';
                                } elseif ($type === 'edital' && is_numeric($id)) {
                                    $url = url('/ngo/grants/' . (int) $id);
                                    $tip = 'Abrir edital #' . $id;
                                    $kind = 'entity';
                                } elseif ($type === 'tool') {
                                    $tip = 'Consulta feita no painel';
                                    $kind = 'tool';
                                } elseif (in_array($handle, ['financeiro', 'inteligencia', 'mobilizacao', 'programas'], true)) {
                                    $refAgent = $agents[$handle] ?? null;
                                    $tip = 'Referência ao ' . ($refAgent['name'] ?? ucfirst($handle));
                                    $kind = 'agent';
                                } else {
                                    $tip = 'Número do painel';
                                    $kind = 'catalog';
                                }
                                $styles = [
                                    'entity'  => ['bg' => '#eff6ff', 'fg' => '#1d4ed8', 'border' => '#bfdbfe'],
                                    'tool'    => ['bg' => '#f1f5f9', 'fg' => '#475569', 'border' => '#e2e8f0'],
                                    'agent'   => ['bg' => '#eef2ff', 'fg' => '#3730a3', 'border' => '#c7d2fe'],
                                    'catalog' => ['bg' => '#ecfdf5', 'fg' => '#065f46', 'border' => '#a7f3d0'],
                                ][$kind];
                            @endphp
                            @if($url)
                                <a href="{{ $url }}" target="_blank" rel="noopener" title="{{ $tip }}"
                                   class="sr-fact-pill"
                                   style="background: {{ $styles['bg'] }}; color: {{ $styles['fg'] }}; border-color: {{ $styles['border'] }};">
                                    <i class="fas fa-external-link-alt" style="font-size: 0.6rem;"></i> {{ \App\Services\StrategyRoom\StrategyLabels::fact($handle) }}
                                </a>
                            @else
                                <span title="{{ $tip }}"
                                      class="sr-fact-pill"
                                      style="background: {{ $styles['bg'] }}; color: {{ $styles['fg'] }}; border-color: {{ $styles['border'] }}; cursor: help;">
                                    {{ \App\Services\StrategyRoom\StrategyLabels::fact($handle) }}
                                </span>
                            @endif
                        @endforeach
                    </div>
                @endif

                <div style="margin-top: 14px; color: #94a3b8; font-size: 0.72rem; letter-spacing: 0.2px;">
                    {{ $m->created_at->format('d/m H:i') }}
                </div>
            </div>
        </div>
        @endif
