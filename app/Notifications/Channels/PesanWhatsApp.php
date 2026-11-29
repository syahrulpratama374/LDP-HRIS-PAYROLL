<?php

namespace App\Notifications\Channels;

/**
 * Isi notifikasi WhatsApp: kunci template di TemplatePesan + datanya.
 */
final class PesanWhatsApp
{
    /**
     * @param  array<string, scalar|null>  $data
     */
    public function __construct(
        public readonly string $template,
        public readonly array $data = [],
    ) {}
}
