@php
    use App\Domain\Site\MenuLocation;
    use App\Support\Site\SiteShell;
    $signature = $shell->setting(SiteShell::MOTTO_SIGNATURE);
    $mottoLine = '“' . $shell->setting(SiteShell::MOTTO) . '”' . ($signature !== '' ? ' — ' . $signature : '');
    $note = $shell->optionalSetting(SiteShell::FOOTER_NOTE);
@endphp
<footer class="footer" data-test="site-alt-bilgi">
    <div class="wrap footer-in">
        <div>
            <p class="f-brand">{{ $shell->siteName() }}</p>
            <p class="f-motto" data-test="footer-motto">{{ $mottoLine }}</p>
        </div>
        <div class="f-links">
            @foreach ($shell->menu(MenuLocation::Footer) as $item)
                @continue($item->isGroup())
                <a href="{{ $item->href }}" @if ($item->current) aria-current="page" @endif
                    @if ($item->newTab) target="_blank" rel="noopener" @endif
                    data-test="footer-link">{{ $item->label }}</a>
            @endforeach
            @foreach ($shell->footerChannels() as $channel)
                <a href="{{ $channel->href() }}" @if ($channel->isExternal()) target="_blank" rel="noopener" @endif
                    data-test="footer-channel">{{ $channel->label }}</a>
            @endforeach
        </div>
        @if ($note !== '')
            <p class="f-note">{{ $note }}</p>
        @endif
        <p class="f-copy">© <span id="yr" data-year>{{ now(config('app.display_timezone'))->year }}</span>
            {{ $shell->siteName() }}. {{ $shell->setting(SiteShell::COPYRIGHT) }}</p>
    </div>
</footer>
