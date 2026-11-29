// YouTube oynatma listesi yer tutucusu: <div class="video" data-pl="LİSTE"><button class="video-ph">…</button></div>
// Dokunulunca youtube-nocookie gömülü oynatıcı yüklenir (eski app.js videoBox()).
export function initVideo() {
    document.addEventListener('click', (event) => {
        const placeholder = event.target.closest('.video-ph');
        const box = placeholder ? placeholder.closest('.video[data-pl]') : null;
        if (!box || !/^[\w-]+$/.test(box.dataset.pl)) return;
        const frame = document.createElement('iframe');
        frame.src =
            'https://www.youtube-nocookie.com/embed/videoseries?list=' +
            encodeURIComponent(box.dataset.pl) +
            '&autoplay=1&rel=0';
        frame.title = 'YouTube oynatma listesi';
        // Tam ekran izni "allow" içindedir; ayrıca allowfullscreen verilirse Chrome konsola uyarı yazar.
        frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        box.replaceChildren(frame);
    });
}
