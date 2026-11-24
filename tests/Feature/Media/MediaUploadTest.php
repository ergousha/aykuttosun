<?php

declare(strict_types=1);

use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\RejectedUpload;
use App\Jobs\ProcessMedia;
use App\Models\Media;
use App\Models\MediaVariant;
use App\Models\User;
use App\Support\Media\ImageProcessor;
use App\Support\Media\MediaProcessor;
use App\Support\Media\MediaStorage;
use App\Support\Media\MediaUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Media\MediaFixtures;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    config([
        'media.image.max_width' => 400,
        'media.image.widths' => [100, 200, 800],
    ]);

    $this->fixtures = new MediaFixtures;
    $this->uploader = app(MediaUploader::class);
    $this->actingAs(User::factory()->editor()->create());
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

test('görsel küçültülür, WebP varyantları üretilir, ölçüler saklanır', function (): void {
    $media = $this->uploader->upload($this->fixtures->jpeg(1000, 500), 'Kapak Fotoğrafı.JPG');
    $disk = Storage::disk('media');

    expect($media->status)->toBe(MediaStatus::Ready)
        ->and($media->type)->toBe(MediaType::Image)
        ->and($media->mime_type)->toBe('image/jpeg')
        ->and([$media->width, $media->height])->toBe([400, 200])
        ->and($media->size)->toBe(strlen((string) $disk->get($media->path)))
        ->and(getimagesize($disk->path($media->path)))->toMatchArray([0 => 400, 1 => 200, 'mime' => 'image/jpeg'])
        ->and($media->processed_at)->not->toBeNull()
        ->and($media->url())->toBe('/media/'.$media->path);

    $variants = $media->variants()->get();

    expect($variants->map(fn (MediaVariant $variant): array => [$variant->format, $variant->width, $variant->height])->all())
        ->toBe([[MediaFormat::Webp, 100, 50], [MediaFormat::Webp, 200, 100], [MediaFormat::Webp, 400, 200]]);

    foreach ($variants as $variant) {
        expect($disk->exists($variant->path))->toBeTrue()
            ->and(getimagesize($disk->path($variant->path))['mime'] ?? null)->toBe('image/webp')
            ->and($variant->path)->toStartWith(dirname($media->path).'/')
            ->and($variant->url())->toBe('/media/'.$variant->path);
    }

    expect($media->webpSrcset())->toBe(sprintf(
        '/media/%s 100w, /media/%s 200w, /media/%s 400w',
        $variants[0]->path,
        $variants[1]->path,
        $variants[2]->path,
    ));

    // İşlenmeyi bekleyen dosya özel diskten silinir.
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->group('TG-APP-19');

test('EXIF (GPS konumu dahil) yayımlanan dosyada yoktur; yön etiketi önce uygulanır', function (): void {
    $source = $this->fixtures->jpeg(80, 40, gps: true, orientation: 6);

    expect(exif_read_data($source, 'GPS'))->toBeArray()
        ->and(exif_read_data($source)['GPSLatitude'] ?? null)->not->toBeNull();

    $media = $this->uploader->upload($source, 'konum.jpg');
    $published = Storage::disk('media')->path($media->path);
    $exif = @exif_read_data($published);

    expect($exif === false || ! array_key_exists('GPSLatitude', $exif))->toBeTrue()
        ->and($exif === false ? null : ($exif['Make'] ?? null))->toBeNull()
        ->and($exif === false ? null : ($exif['Orientation'] ?? null))->toBeNull()
        ->and((string) file_get_contents($published))->not->toContain('TestCam')
        // Yön 6 (90° saat yönünde): yatay 80×40 kaynak dikey 40×80 yayımlanır.
        ->and([$media->width, $media->height])->toBe([40, 80]);
})->group('TG-APP-19');

test('PNG PNG olarak, AVIF WebP olarak yayımlanır', function (): void {
    $png = $this->uploader->upload($this->fixtures->png(120, 60), 'logo.png');
    $avif = $this->uploader->upload($this->fixtures->avif(120, 60), 'foto.avif');

    expect($png->mime_type)->toBe('image/png')
        ->and($png->path)->toEndWith('.png')
        ->and(getimagesize(Storage::disk('media')->path($png->path))['mime'] ?? null)->toBe('image/png')
        ->and($avif->mime_type)->toBe('image/webp')
        ->and($avif->path)->toEndWith('.webp')
        ->and(getimagesize(Storage::disk('media')->path($avif->path))['mime'] ?? null)->toBe('image/webp')
        ->and([$avif->width, $avif->height])->toBe([120, 60]);
})->group('TG-APP-19');

test('GD sürücüsüyle de işlenir (Imagick olmayan sunucu)', function (): void {
    config(['image.driver' => 'gd']);
    $this->app->forgetInstance(ImageProcessor::class);
    $this->app->forgetInstance(MediaProcessor::class);
    $this->app->forgetInstance(MediaUploader::class);

    $media = app(MediaUploader::class)->upload($this->fixtures->jpeg(600, 300, gps: true), 'gd.jpg');

    expect($media->status)->toBe(MediaStatus::Ready)
        ->and([$media->width, $media->height])->toBe([400, 200])
        ->and($media->variants()->count())->toBe(3)
        ->and(@exif_read_data(Storage::disk('media')->path($media->path), 'GPS'))->toBeFalse();
})->group('TG-APP-19');

test('rastgele ad saklanır, özgün ad yalnızca veritabanındadır', function (): void {
    $media = $this->uploader->upload($this->fixtures->jpeg(), '../../etc/Gizli Rapor<script>.jpg');

    expect($media->original_name)->toBe('Gizli Rapor<script>.jpg')
        ->and($media->title)->toBe('Gizli Rapor<script>')
        ->and($media->path)->toMatch('#^[0-9a-f]{2}/[0-9a-f]{2}/[0-9a-f]{32}\.jpg$#')
        ->and($media->checksum)->toMatch('/^[0-9a-f]{64}$/')
        ->and($media->created_by)->toBe(auth()->id());

    foreach (Storage::disk('media')->allFiles() as $file) {
        expect($file)->not->toContain('Gizli')->not->toContain('Rapor');
    }
})->group('TG-SEC-12');

test('MP3 ve M4A hemen yayımlanır, süre saklanır', function (): void {
    $mp3 = $this->uploader->upload($this->fixtures->mp3(seconds: 3.0), 'sohbet.mp3', ['title' => 'Sohbet 1', 'credit' => 'Kayıt: Ekip']);
    $m4a = $this->uploader->upload($this->fixtures->m4a(seconds: 65.0), 'siir.m4a');

    expect($mp3->status)->toBe(MediaStatus::Ready)
        ->and($mp3->type)->toBe(MediaType::Audio)
        ->and($mp3->duration)->toBe(3)
        ->and($mp3->humanDuration())->toBe('0:03')
        ->and($mp3->title)->toBe('Sohbet 1')
        ->and($mp3->credit)->toBe('Kayıt: Ekip')
        ->and($mp3->path)->toEndWith('.mp3')
        ->and(Storage::disk('media')->get($mp3->path))->toBe(file_get_contents($this->fixtures->directory().'/ses.mp3'))
        ->and($m4a->mime_type)->toBe('audio/mp4')
        ->and($m4a->path)->toEndWith('.m4a')
        ->and($m4a->duration)->toBe(65)
        ->and($m4a->humanDuration())->toBe('1:05');
})->group('TG-APP-19', 'TG-APP-21');

test('PDF sayfa sayısı saklanır', function (): void {
    $media = $this->uploader->upload($this->fixtures->pdf(pages: 3), 'risale.pdf');

    expect($media->status)->toBe(MediaStatus::Ready)
        ->and($media->type)->toBe(MediaType::Pdf)
        ->and($media->page_count)->toBe(3)
        ->and($media->path)->toEndWith('.pdf');
})->group('TG-APP-19');

test('büyük PDF\'te sayfa sayısı hafif taramayla bulunur', function (): void {
    config(['media.pdf_parse_max_bytes' => 10]);

    expect($this->uploader->upload($this->fixtures->pdf(pages: 4), 'buyuk.pdf')->page_count)->toBe(4);
})->group('TG-APP-19');

test('reddedilen dosya hiçbir iz bırakmaz', function (string $fixture): void {
    $path = match ($fixture) {
        'jpegWithPhp' => $this->fixtures->jpegWithPhp(),
        'phpAsJpeg' => $this->fixtures->phpAsJpeg(),
        'htmlAsPdf' => $this->fixtures->htmlAsPdf(),
        'svg' => $this->fixtures->svg(),
    };

    expect(fn () => $this->uploader->upload($path, basename($path)))->toThrow(RejectedUpload::class);
    expect(Media::withTrashed()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with(['jpegWithPhp', 'phpAsJpeg', 'htmlAsPdf', 'svg'])->group('TG-SEC-11');

test('beklenen tür verilirse başka türde dosya reddedilir', function (): void {
    expect(fn () => $this->uploader->upload($this->fixtures->jpeg(), 'kapak.jpg', expectedType: MediaType::Audio))
        ->toThrow(RejectedUpload::class, 'Burada yalnızca Ses dosyası kullanılabilir');
})->group('TG-SEC-11');

test('işlenemeyen küçük görsel yüklemede reddedilir ve kayıt kalmaz', function (): void {
    expect(fn () => $this->uploader->upload($this->fixtures->corruptPng(), 'bozuk.png'))
        ->toThrow(RejectedUpload::class, 'Dosya işlenemedi');

    expect(Media::withTrashed()->count())->toBe(0)
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->group('TG-APP-19');

test('büyük dosya kuyruğa alınır; işlenene kadar herkese açık dizine konmaz', function (): void {
    Queue::fake();
    config(['media.sync_max_bytes' => 10]);

    $media = $this->uploader->upload($this->fixtures->jpeg(800, 400, gps: true), 'buyuk.jpg');

    Queue::assertPushed(ProcessMedia::class, fn (ProcessMedia $job): bool => $job->mediaId === $media->id);

    expect($media->status)->toBe(MediaStatus::Pending)
        ->and($media->url())->toBeNull()
        ->and($media->webpSrcset())->toBe('')
        ->and(Storage::disk('media')->allFiles())->toBe([])
        ->and(Storage::disk('local')->exists(app(MediaStorage::class)->incomingPath($media)))->toBeTrue();

    new ProcessMedia($media->id)->handle(app(MediaProcessor::class));
    $media->refresh();

    expect($media->status)->toBe(MediaStatus::Ready)
        ->and([$media->width, $media->height])->toBe([400, 200])
        ->and(Storage::disk('media')->exists($media->path))->toBeTrue()
        ->and(@exif_read_data(Storage::disk('media')->path($media->path), 'GPS'))->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    // İkinci çalıştırma bir şey yapmaz.
    new ProcessMedia($media->id)->handle(app(MediaProcessor::class));
    expect($media->refresh()->status)->toBe(MediaStatus::Ready);
})->group('TG-APP-19');

test('kuyruk zamanlayıcının çalıştırdığı queue:work ile boşaltılır (database kuyruğu)', function (): void {
    config(['queue.default' => 'database', 'media.sync_max_bytes' => 10]);

    $media = $this->uploader->upload($this->fixtures->png(300, 150), 'kuyruk.png');

    expect($media->status)->toBe(MediaStatus::Pending)
        ->and(DB::table('jobs')->count())->toBe(1);

    // routes/console.php ile aynı seçenekler; --memory yalnızca testte: tüm takım tek süreçte koştuğu için
    // bellek kullanımı varsayılan 128 MB işçi sınırını aşabilir ve işçi iş almadan durur.
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 3, '--memory' => 2048])
        ->assertSuccessful();

    expect($media->refresh()->status)->toBe(MediaStatus::Ready)
        ->and(DB::table('jobs')->count())->toBe(0);
})->group('TG-APP-19', 'TG-ARC-02');

test('kuyrukta işlenemeyen dosya Hatalı olarak işaretlenir', function (): void {
    Queue::fake();
    config(['media.sync_max_bytes' => 10]);

    $media = $this->uploader->upload($this->fixtures->corruptPng(), 'bozuk.png');
    new ProcessMedia($media->id)->handle(app(MediaProcessor::class));
    $media->refresh();

    expect($media->status)->toBe(MediaStatus::Failed)
        ->and($media->processing_error)->toContain('Dosya işlenemedi')
        ->and($media->url())->toBeNull()
        ->and(Storage::disk('media')->allFiles())->toBe([]);
})->group('TG-APP-19');

test('iş zaman aşımına uğrarsa kayıt Hatalı olur; bekleyen dosyası yoksa da', function (): void {
    Queue::fake();
    config(['media.sync_max_bytes' => 10]);

    $timedOut = $this->uploader->upload($this->fixtures->png(), 'a.png');
    new ProcessMedia($timedOut->id)->failed(new RuntimeException('timeout'));

    $missing = $this->uploader->upload($this->fixtures->png(), 'b.png');
    app(MediaStorage::class)->deleteIncoming($missing);
    new ProcessMedia($missing->id)->handle(app(MediaProcessor::class));

    expect($timedOut->refresh()->status)->toBe(MediaStatus::Failed)
        ->and($timedOut->processing_error)->toContain('zaman aşımı')
        ->and($missing->refresh()->status)->toBe(MediaStatus::Failed)
        ->and($missing->processing_error)->toBe('Yüklenen dosya bulunamadı; yeniden yükleyin.');
})->group('TG-APP-19');

test('UploadedFile ile yükleme (panel)', function (): void {
    $file = new UploadedFile($this->fixtures->webp(50, 50), 'Ney Üflerken.webp', test: true);

    $media = $this->uploader->uploadFile($file, ['alt' => 'Ney üfleyen kişi']);

    expect($media->original_name)->toBe('Ney Üflerken.webp')
        ->and($media->title)->toBe('Ney Üflerken')
        ->and($media->alt)->toBe('Ney üfleyen kişi')
        ->and($media->mime_type)->toBe('image/webp');
})->group('TG-APP-19');

test('dosya adı temizlenir, başlık dosya adından üretilir', function (): void {
    expect(MediaUploader::cleanName("C:\\Users\\x\\Belge\x00 1.pdf"))->toBe('Belge 1.pdf')
        ->and(MediaUploader::cleanName(''))->toBe('dosya')
        ->and(MediaUploader::titleFromName('kapak_fotografi-2024.jpg'))->toBe('kapak fotografi 2024')
        ->and(MediaUploader::titleFromName('.jpg'))->toBe('.jpg');
});
