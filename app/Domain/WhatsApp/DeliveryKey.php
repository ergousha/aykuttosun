<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use InvalidArgumentException;

/**
 * Mükerrerlik anahtarı (TG-DB-08): (başvuru, şablon türü, deneme grubu). message_deliveries'te benzersizdir; aynı
 * anahtarla ikinci satır açılamaz, dolayısıyla aynı mesaj aynı kişiye iki kez kuyruğa giremez (çift tıklama, iki
 * editör, zamanlanmış gönderim + elle gönderim aynı anda).
 *
 * Deneme grubu 1'den başlar. Yalnızca editörün bilinçli "Yeniden Gönder" işlemi (veya iletilemeyenlere yeniden
 * gönderim) bir sonraki grubu açar: next().
 */
final readonly class DeliveryKey
{
    public const int FIRST_GROUP = 1;

    public function __construct(
        public int $registrationId,
        public TemplateType $type,
        public int $attemptGroup = self::FIRST_GROUP,
    ) {
        if ($registrationId < 1 || $attemptGroup < self::FIRST_GROUP) {
            throw new InvalidArgumentException('Başvuru kimliği ve deneme grubu pozitif olmalıdır.');
        }
    }

    /**
     * Var olan en büyük gruptan sonraki anahtar (yoksa ilk grup).
     */
    public static function after(int $registrationId, TemplateType $type, ?int $latestGroup): self
    {
        return new self($registrationId, $type, $latestGroup === null ? self::FIRST_GROUP : $latestGroup + 1);
    }

    public function next(): self
    {
        return new self($this->registrationId, $this->type, $this->attemptGroup + 1);
    }

    public function equals(self $other): bool
    {
        return $this->toString() === $other->toString();
    }

    /**
     * "42:zoom_link:1"
     */
    public function toString(): string
    {
        return $this->registrationId.':'.$this->type->value.':'.$this->attemptGroup;
    }

    /**
     * @return array{event_registration_id: int, template_type: string, attempt_group: int}
     */
    public function toArray(): array
    {
        return [
            'event_registration_id' => $this->registrationId,
            'template_type' => $this->type->value,
            'attempt_group' => $this->attemptGroup,
        ];
    }
}
