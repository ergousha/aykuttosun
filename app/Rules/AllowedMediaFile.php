<?php

declare(strict_types=1);

namespace App\Rules;

use App\Domain\Media\FileInspector;
use App\Domain\Media\MediaType;
use App\Domain\Media\RejectedUpload;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use SplFileInfo;

/**
 * Doğrulama kuralı: dosya FileInspector'dan geçmeli (TG-SEC-11); tür verilirse o türde olmalı.
 * Yükleme alanında hatanın dosya seçilir seçilmez alanın altında görünmesi içindir; MediaUploader aynı
 * denetimi kayıttan önce yine yapar.
 */
final readonly class AllowedMediaFile implements ValidationRule
{
    public function __construct(private ?MediaType $type = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $files = is_array($value) ? $value : [$value];

        foreach ($files as $file) {
            $path = $file instanceof SplFileInfo ? $file->getRealPath() : false;

            if ($path === false) {
                $fail(RejectedUpload::unreadable()->getMessage());

                return;
            }

            try {
                $inspected = app(FileInspector::class)->inspect($path);

                if ($this->type instanceof MediaType && $inspected->type() !== $this->type) {
                    throw RejectedUpload::wrongType($this->type, $inspected->type());
                }
            } catch (RejectedUpload $exception) {
                $fail($exception->getMessage());

                return;
            }
        }
    }
}
