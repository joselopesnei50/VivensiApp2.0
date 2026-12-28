<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Carteirinhas — {{ $project->name }}</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'Poppins', 'Segoe UI', Arial, sans-serif; background: #e9eef6; color: #0f172a; }
    .bar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; padding: 12px 16px; background: #fff; border-bottom: 1px solid #e2e8f0; }
    .bar h1 { font-size: 1.05rem; margin: 0 auto 0 0; font-weight: 800; }
    .bar a, .bar button, .bar select { font: inherit; font-size: .88rem; border-radius: 10px; padding: 9px 14px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; text-decoration: none; }
    .bar button.pr { background: #4f46e5; border-color: #4f46e5; color: #fff; font-weight: 800; }
    .hint { padding: 10px 16px; font-size: .85rem; color: #475569; }
    .sheet { width: 210mm; min-height: 297mm; margin: 10px auto 30px; background: #fff; padding: 8mm 15mm; display: grid; grid-template-columns: repeat(2, 85.6mm); grid-auto-rows: 54mm; gap: 2.5mm 8.8mm; align-content: start; box-shadow: 0 10px 30px rgba(15,23,42,.12); }
    .card { position: relative; border: 0.3mm dashed #94a3b8; border-radius: 3mm; overflow: hidden; display: flex; flex-direction: column; break-inside: avoid; }
    .card .top { background: #08347a; color: #fff; padding: 2.2mm 3.2mm; }
    .card .org { font-size: 7.5pt; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .card .kind { font-size: 5.6pt; letter-spacing: .9pt; opacity: .85; font-weight: 600; }
    .card .body { flex: 1; display: flex; gap: 2.5mm; padding: 2.5mm 3.2mm; align-items: center; }
    .card .info { flex: 1; min-width: 0; }
    .card .nome { font-size: 10.5pt; font-weight: 800; line-height: 1.15; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .card .proj { font-size: 7pt; color: #475569; margin-top: 1.2mm; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .card .use { font-size: 5.8pt; color: #64748b; margin-top: 1.8mm; }
    .card img.qr { width: 29mm; height: 29mm; margin-right: -1.5mm; flex: none; image-rendering: pixelated; }
    .empty { max-width: 560px; margin: 40px auto; background: #fff; border-radius: 16px; padding: 24px; text-align: center; color: #475569; }
    @page { size: A4; margin: 0; }
    @media print {
        body { background: #fff; }
        .bar, .hint { display: none !important; }
        .sheet { margin: 0; box-shadow: none; page-break-after: always; height: 297mm; overflow: hidden; }
        .sheet:last-child { page-break-after: auto; }
        .card .top { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
</style>
</head>
<body>
    <div class="bar">
        <h1>Carteirinhas · {{ $project->name }}</h1>
        <a href="{{ url('/projects/' . $project->id . '/class-sessions') }}">← Voltar</a>
        @if(!$pessoaId && $turmas->isNotEmpty())
            <select onchange="location.href='?turma=' + this.value" aria-label="Turma">
                <option value="0">Todos os participantes ativos</option>
                @foreach($turmas as $t)
                    <option value="{{ $t->id }}" @selected($turmaId === $t->id)>Turma: {{ $t->name }}</option>
                @endforeach
            </select>
        @endif
        <button type="button" class="pr" onclick="window.print()" @disabled($cards->isEmpty())>Imprimir {{ $cards->count() }} {{ $cards->count() === 1 ? 'carteirinha' : 'carteirinhas' }}</button>
    </div>

    @if($cards->isEmpty())
        <div class="empty">Nenhum participante ativo {{ $turmaId ? 'nesta turma' : 'neste projeto' }}.</div>
    @else
        <div class="hint">Imprima em papel A4 (de preferência mais grosso) e recorte na linha tracejada. O QR não tem nome nem documento: só quem é da organização, logado na Vivensi, consegue ver de quem é.</div>
        <div id="sheets"></div>
    @endif

<script src="{{ asset('js/vendor/qrcode-1.4.4.min.js') }}"></script>
<script>
(function () {
    var CARDS = @json($cards), ORG = @json($org ?: 'Organização'), PROJ = @json($project->name), PER = 10;
    var root = document.getElementById('sheets'); if (!root) return;
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    var sheet;
    CARDS.forEach(function (c, i) {
        if (i % PER === 0) { sheet = document.createElement('div'); sheet.className = 'sheet'; root.appendChild(sheet); }
        var el = document.createElement('div'); el.className = 'card';
        el.innerHTML = '<div class="top"><div class="org">' + esc(ORG) + '</div><div class="kind">CARTEIRINHA DE PARTICIPANTE</div></div>' +
            '<div class="body"><div class="info"><div class="nome">' + esc(c.nome) + '</div><div class="proj">' + esc(PROJ) + '</div>' +
            '<div class="use">Apresente na chamada</div></div><img class="qr" alt="QR"></div>';
        sheet.appendChild(el);
        QRCode.toDataURL(c.url, { width: 360, margin: 2, errorCorrectionLevel: 'M' }, function (err, url) { if (!err) el.querySelector('img.qr').src = url; });
    });
})();
</script>
</body>
</html>
