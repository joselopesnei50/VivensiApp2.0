@extends('emails.layout')

@section('title', $heading)

@section('content')
<tr>
    <td style="padding: 36px 40px;">
        <div style="display:inline-block;background:{{ $empty ? '#fee2e2' : '#fef3c7' }};color:{{ $empty ? '#b91c1c' : '#b45309' }};font-size:0.75rem;font-weight:700;padding:5px 14px;border-radius:20px;margin-bottom:16px;">
            Saldo: {{ $amount }}
        </div>
        <h1 style="margin:0 0 10px;font-size:1.3rem;font-weight:800;color:#0f172a;line-height:1.3;">{{ $heading }}</h1>
        <p style="margin:0 0 22px;font-size:0.95rem;color:#475569;line-height:1.65;">{{ $body }}</p>
        <a href="https://platform.deepseek.com/top_up" style="display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;font-weight:700;padding:12px 24px;border-radius:10px;">Recarregar na DeepSeek</a>
        <p style="margin:22px 0 0;font-size:0.85rem;color:#64748b;">Para ver onde a IA está sendo usada, abra <a href="{{ url('/admin/custos-ia') }}" style="color:#4f46e5;">Custos de IA</a> no painel.</p>
    </td>
</tr>
@endsection
