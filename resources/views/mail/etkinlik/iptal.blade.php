@extends('mail.etkinlik.layout')

@section('title', 'Etkinlik İptal Edildi: ' . $event->title)

@section('content')
    <p style="margin:0 0 14px;">Merhaba {{ $recipientName }},</p>

    <p style="margin:0 0 16px;">
        <strong>{{ $event->title }}</strong> ({{ $dateLabel }} · {{ $timeLabel }}, Türkiye saati) etkinliği iptal
        edilmiştir.
    </p>

    @if ($cancellationNote !== null && $cancellationNote !== '')
        <p style="margin:0 0 18px;padding:12px 14px;background-color:#fdf6f5;border-left:3px solid #b54a3c;">
            <strong>İptal Açıklaması:</strong><br>
            {!! nl2br(e($cancellationNote)) !!}
        </p>
    @endif

    <p style="margin:0 0 18px;">
        Güncel program ve yaklaşan etkinlikler için Tevhidhâne sayfasını takip edebilirsiniz.
    </p>

    <p style="margin:0;">
        <a href="{{ $eventsUrl }}"
            style="display:inline-block;padding:12px 20px;background-color:#b28a3e;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">
            Tevhidhâne Etkinlikleri
        </a>
    </p>
@endsection
