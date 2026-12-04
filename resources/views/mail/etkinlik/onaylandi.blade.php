@extends('mail.etkinlik.layout')

@section('title', 'Başvurunuz Onaylandı: ' . $event->title)

@section('content')
    <p style="margin:0 0 14px;">Merhaba {{ $recipientName }},</p>

    <p style="margin:0 0 16px;">
        <strong>{{ $event->title }}</strong> etkinliğine yaptığınız başvuru onaylanmıştır.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
        style="margin:0 0 18px;background-color:#faf8f3;border:1px solid #e6dfd1;border-radius:8px;">
        <tr>
            <td style="padding:14px 16px;font-size:14px;">
                <p style="margin:0 0 6px;"><strong>Tarih:</strong> {{ $dateLabel }}</p>
                <p style="margin:0 0 6px;"><strong>Saat:</strong> {{ $timeLabel }} (Türkiye saati)</p>
                <p style="margin:0;"><strong>Mecra:</strong> {{ $placeLabel }}</p>
            </td>
        </tr>
    </table>

    @if ($joiningNote !== null && $joiningNote !== '')
        <p style="margin:0 0 16px;padding:12px 14px;background-color:#fcfaf5;border-left:3px solid #c5a25d;">
            <strong>Katılım Notu:</strong><br>
            {!! nl2br(e($joiningNote)) !!}
        </p>
    @endif

    <p style="margin:0 0 20px;">
        Etkinlik ayrıntılarını ve güncel katılım durumunuzu üye hesabınızla Tevhidhâne sayfasından takip edebilirsiniz.
    </p>

    <p style="margin:0 0 18px;">
        <a href="{{ $eventUrl }}"
            style="display:inline-block;padding:12px 20px;background-color:#b28a3e;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">
            Tevhidhâne Etkinlik Sayfasına Git
        </a>
    </p>

    <p style="margin:0;font-size:13px;color:#6c6a63;">
        Bağlantı çalışmazsa bu adresi tarayıcınıza yapıştırabilirsiniz:<br>
        <a href="{{ $eventUrl }}" style="color:#8c6d2f;">{{ $eventUrl }}</a>
    </p>
@endsection
