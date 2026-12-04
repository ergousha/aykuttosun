@extends('mail.etkinlik.layout')

@section('title', 'Saat Değişikliği: ' . $event->title)

@section('content')
    <p style="margin:0 0 14px;">Merhaba {{ $recipientName }},</p>

    <p style="margin:0 0 16px;">
        Onaylı olduğunuz <strong>{{ $event->title }}</strong> etkinliğinin başlangıç zamanı güncellenmiştir.
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0"
        style="margin:0 0 18px;background-color:#faf8f3;border:1px solid #e6dfd1;border-radius:8px;">
        <tr>
            <td style="padding:14px 16px;font-size:14px;">
                @if ($previousLabel !== null)
                    <p style="margin:0 0 6px;color:#6c6a63;"><strong>Önceki zaman:</strong> {{ $previousLabel }}</p>
                @endif
                <p style="margin:0 0 6px;"><strong>Yeni tarih:</strong> {{ $dateLabel }}</p>
                <p style="margin:0 0 6px;"><strong>Yeni saat:</strong> {{ $timeLabel }} (Türkiye saati)</p>
                <p style="margin:0;"><strong>Mecra:</strong> {{ $placeLabel }}</p>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 18px;">
        <a href="{{ $eventUrl }}"
            style="display:inline-block;padding:12px 20px;background-color:#b28a3e;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">
            Güncel Etkinlik Sayfasına Git
        </a>
    </p>

    <p style="margin:0;font-size:13px;color:#6c6a63;">
        Takviminizi ekteki güncel .ics dosyasıyla yenileyebilirsiniz.
    </p>
@endsection
