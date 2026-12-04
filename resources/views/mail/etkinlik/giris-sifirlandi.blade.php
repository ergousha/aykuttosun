@extends('mail.etkinlik.layout')

@section('title', 'Oda Giriş Hakkınız Yenilendi: ' . $event->title)

@section('content')
    <p style="margin:0 0 14px;">Merhaba {{ $recipientName }},</p>

    <p style="margin:0 0 16px;">
        <strong>{{ $event->title }}</strong> etkinliği için site içi toplantı odası giriş hakkınız yönetici tarafından
        yenilenmiştir. Etkinlik sayfasından tekrar katılım sağlayabilirsiniz.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
        style="margin:0 0 18px;background-color:#faf8f3;border:1px solid #e6dfd1;border-radius:8px;">
        <tr>
            <td style="padding:14px 16px;font-size:14px;">
                <p style="margin:0 0 6px;"><strong>Tarih:</strong> {{ $dateLabel }}</p>
                <p style="margin:0;"><strong>Saat:</strong> {{ $timeLabel }} (Türkiye saati)</p>
            </td>
        </tr>
    </table>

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
