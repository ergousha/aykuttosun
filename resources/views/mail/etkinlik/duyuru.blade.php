@extends('mail.etkinlik.layout')

@section('title', $announcementSubject)

@section('content')
    <p style="margin:0 0 14px;">Merhaba {{ $recipientName }},</p>

    <p style="margin:0 0 16px;font-size:13px;color:#6c6a63;">
        <strong>{{ $event->title }}</strong> · {{ $dateLabel }} · {{ $timeLabel }} (Türkiye saati)
    </p>

    @foreach ($paragraphs as $paragraph)
        <p style="margin:0 0 14px;">{!! nl2br(e($paragraph)) !!}</p>
    @endforeach

    <p style="margin:18px 0 0;">
        <a href="{{ $eventUrl }}"
            style="display:inline-block;padding:12px 20px;background-color:#b28a3e;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;">
            Etkinlik Sayfasını Görüntüle
        </a>
    </p>
@endsection
