@php
    /** @var array{number: int, title: string, state: string, state_label: string, duration: string|null, author: string, labels: list<array{name: string, label: string, bg: string, text: string, border: string}>} $record */
    $isOpen = $record['state'] === 'open';
@endphp

<div class="at-wq-detail" data-test="is-kuyrugu-detay-modal">
    <div class="at-wq-meta">
        <div class="at-wq-meta-item">
            <span class="at-wq-meta-label">Durum</span>
            <span class="at-wq-state {{ $isOpen ? 'at-wq-state-open' : 'at-wq-state-closed' }}">
                {{ $record['state_label'] }}
            </span>
        </div>

        <div class="at-wq-meta-item">
            <span class="at-wq-meta-label">Açan</span>
            <span class="at-wq-meta-value">{{ $record['author'] }}</span>
        </div>

        <div class="at-wq-meta-item">
            <span class="at-wq-meta-label">Açılma tarihi</span>
            <span class="at-wq-meta-value">{{ $createdFormatted }}</span>
        </div>

        <div class="at-wq-meta-item">
            <span class="at-wq-meta-label">Kapanma tarihi</span>
            <span class="at-wq-meta-value">{{ $closedFormatted ?? '—' }}</span>
        </div>

        <div class="at-wq-meta-item">
            <span class="at-wq-meta-label">Kapanma süresi</span>
            <span class="at-wq-meta-value">{{ $record['duration'] ?? '—' }}</span>
        </div>
    </div>

    @if ($record['labels'] !== [])
        <div class="at-wq-detail-labels">
            <span class="at-wq-meta-label">Etiketler</span>
            <div class="at-gh-labels">
                @foreach ($record['labels'] as $label)
                    <span class="at-gh-label"
                        style="background-color: {{ $label['bg'] }}; color: {{ $label['text'] }}; border-color: {{ $label['border'] }};"
                        title="{{ $label['name'] }}">
                        {{ $label['label'] }}
                    </span>
                @endforeach
            </div>
        </div>
    @endif

    <div class="at-wq-body-section">
        <div class="at-wq-meta-label">Açıklama</div>

        @if ($bodyHtml !== '')
            <div class="at-wq-markdown" data-test="is-kuyrugu-detay-aciklama">
                {!! $bodyHtml !!}
            </div>
        @else
            <p class="at-wq-empty" data-test="is-kuyrugu-detay-aciklama">Açıklama girilmemiş.</p>
        @endif
    </div>
</div>
