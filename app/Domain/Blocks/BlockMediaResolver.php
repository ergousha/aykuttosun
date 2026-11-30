<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use App\Domain\Media\MediaType;
use App\Models\Media;

/**
 * İçerik bloklarındaki medya görseli kimliklerini (BlockType::Image) toplar ve tek sorguda çözümler.
 */
final class BlockMediaResolver
{
    /**
     * Bloklarda geçen benzersiz, pozitif görsel kimlikleri (görünme sırasıyla).
     *
     * @return list<int>
     */
    public static function mediaIds(mixed $blocks): array
    {
        $ids = [];

        foreach (BlockDocument::parse($blocks) as $block) {
            if ($block->type !== BlockType::Image) {
                continue;
            }

            $id = $block->int('media_id');

            if ($id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Verilen kimliklerden yayına hazır görselleri tek sorguda yükler.
     *
     * @param  list<int>  $ids
     * @return array<int, BlockImage>
     */
    public static function resolve(array $ids, bool $readyOnly = true): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === [] || Media::getConnectionResolver() === null) {
            return [];
        }

        $query = Media::query()->ofType(MediaType::Image)->with('variants')->whereKey($ids);

        if ($readyOnly) {
            $query->ready();
        }

        $resolved = [];

        foreach ($query->get() as $media) {
            $image = self::fromMedia($media, $readyOnly);

            if ($image instanceof BlockImage) {
                $resolved[$media->id] = $image;
            }
        }

        return $resolved;
    }

    public static function fromMedia(Media $media, bool $readyOnly = true): ?BlockImage
    {
        if (! $media->isImage()) {
            return null;
        }

        $url = $media->url();

        if ($readyOnly && (! $media->isReady() || $url === null)) {
            return null;
        }

        return new BlockImage(
            url: $url ?? '',
            alt: (string) $media->alt,
            webpSrcset: $media->webpSrcset(),
            width: $media->width,
            height: $media->height,
            label: $media->displayName(),
            thumbnailUrl: $media->thumbnailUrl(720),
        );
    }
}
