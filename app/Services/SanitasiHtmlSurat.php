<?php

namespace App\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Penyaring HTML isi surat dan konten template (dari editor Quill), dipakai saat disimpan dan saat
 * dikirim ke halaman/PDF. Daftar putih mengikuti format toolbar Quill: paragraf, judul, tebal/miring/
 * garis bawah/coret, warna, rata, daftar, inden, tautan. Skrip, atribut event (onerror, onclick),
 * URL javascript:, gambar, iframe, dan CSS lain dibuang.
 *
 * Nilai `class` dan `style` disaring per item (lihat sanitizeAttribute): bila semuanya diizinkan,
 * nilai asli dipertahankan apa adanya agar isi lama tidak berubah.
 */
class SanitasiHtmlSurat implements AttributeSanitizerInterface
{
    /** @var array<string, array<int, string>> elemen => atribut yang diizinkan */
    private const ELEMEN = [
        'p' => ['class', 'style'],
        'br' => [],
        'h1' => ['class', 'style'],
        'h2' => ['class', 'style'],
        'h3' => ['class', 'style'],
        'h4' => ['class', 'style'],
        'strong' => ['style'],
        'b' => ['style'],
        'em' => ['style'],
        'i' => ['style'],
        'u' => ['style'],
        's' => ['style'],
        'strike' => ['style'],
        'sub' => [],
        'sup' => [],
        'span' => ['class', 'style'],
        'ol' => ['class'],
        'ul' => ['class'],
        'li' => ['class', 'style'],
        'blockquote' => ['class'],
        'a' => ['href', 'target', 'rel'],
    ];

    /** Elemen yang dibuang beserta isinya (bukan hanya tag-nya). */
    private const DIBUANG_BESERTA_ISI = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
        'svg', 'math', 'form', 'input', 'textarea', 'button', 'select', 'option', 'title', 'head', 'meta',
        'link', 'base', 'img', 'video', 'audio', 'source', 'canvas',
    ];

    /** Kelas Quill (rata, inden, ukuran, huruf) dan penanda isian kosong dari form Buat Surat. */
    private const POLA_KELAS = '/^(ql-align-(center|right|justify)|ql-indent-[1-8]|ql-size-(small|large|huge)|ql-font-(serif|monospace)|bg-yellow-200|px-1|rounded)$/';

    private const POLA_WARNA = '/^(#[0-9a-f]{3,8}|rgba?\(\s*\d{1,3}%?\s*,\s*\d{1,3}%?\s*,\s*\d{1,3}%?\s*(,\s*(0|1|0?\.\d+)\s*)?\)|[a-z]{3,20})$/i';

    private ?HtmlSanitizer $penyaring = null;

    public function saring(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        return $this->penyaring()->sanitize($html);
    }

    private function penyaring(): HtmlSanitizer
    {
        if ($this->penyaring) {
            return $this->penyaring;
        }

        $config = (new HtmlSanitizerConfig)
            // Elemen lain (mis. div, table dari tempelan) dilepas tag-nya, teksnya tetap
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(false)
            // Bawaan paket memotong masukan > 20.000 byte tanpa pesan; isi surat tidak boleh terpotong
            ->withMaxInputLength(-1)
            ->withAttributeSanitizer($this);

        foreach (self::ELEMEN as $elemen => $atribut) {
            $config = $config->allowElement($elemen, $atribut);
        }
        foreach (self::DIBUANG_BESERTA_ISI as $elemen) {
            $config = $config->dropElement($elemen);
        }

        return $this->penyaring = new HtmlSanitizer($config);
    }

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['class', 'style'];
    }

    /** Saring nilai class/style per item; null = atribut dibuang. */
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        return $attribute === 'class' ? $this->saringKelas($value) : $this->saringGaya($value);
    }

    private function saringKelas(string $nilai): ?string
    {
        $semua = preg_split('/\s+/', trim($nilai), -1, PREG_SPLIT_NO_EMPTY);
        $lolos = array_values(array_filter($semua, fn (string $kelas) => preg_match(self::POLA_KELAS, $kelas) === 1));

        if ($lolos === []) {
            return null;
        }

        return count($lolos) === count($semua) ? $nilai : implode(' ', $lolos);
    }

    /** Hanya color, background-color, dan text-align dengan nilai sederhana (tanpa url(), expression, dsb.). */
    private function saringGaya(string $nilai): ?string
    {
        $deklarasi = array_values(array_filter(array_map('trim', explode(';', $nilai)), fn (string $d) => $d !== ''));
        $lolos = [];
        foreach ($deklarasi as $d) {
            [$properti, $isi] = array_map('trim', explode(':', $d, 2) + [1 => '']);
            $properti = strtolower($properti);
            $boleh = match ($properti) {
                'color', 'background-color' => preg_match(self::POLA_WARNA, $isi) === 1,
                'text-align' => in_array(strtolower($isi), ['left', 'right', 'center', 'justify'], true),
                default => false,
            };
            if ($boleh) {
                $lolos[] = "{$properti}: {$isi}";
            }
        }

        if ($lolos === []) {
            return null;
        }

        return count($lolos) === count($deklarasi) ? $nilai : implode('; ', $lolos);
    }
}
