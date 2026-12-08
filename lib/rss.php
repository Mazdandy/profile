<?php
/**
 * Parser RSS 2.0 dan Atom sederhana untuk mengambil daftar artikel dari sebuah feed.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

/**
 * Ambil sejumlah item terbaru dari sebuah feed RSS/Atom.
 *
 * @return array<int, array{title:string, link:string, content:string, image:string}>
 */
function rss_fetch_items(string $feedUrl, int $limit = 3): array
{
    $raw = http_get($feedUrl);

    if ($raw === null || $raw === '') {
        return [];
    }

    $previous = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($raw);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if ($xml === false) {
        return [];
    }

    $items = [];

    // ── Format RSS 2.0/0.91: <rss><channel><item> ──
    if (isset($xml->channel->item)) {
        foreach ($xml->channel->item as $item) {
            $items[] = rss_map_rss_item($item);
        }
    }

    // ── Format Atom: <feed><entry> ──
    // Catatan: diakses langsung dari root ($xml->entry), bukan lewat children(),
    // karena akses children() membuat properti turunannya tidak terbaca.
    if (isset($xml->entry)) {
        foreach ($xml->entry as $entry) {
            $items[] = rss_map_atom_entry($entry);
        }
    }

    // Hanya ambil yang punya judul dan tautan.
    $items = array_values(array_filter($items, static function (array $item): bool {
        return $item['title'] !== '' && $item['link'] !== '';
    }));

    return array_slice($items, 0, max(0, $limit));
}

/**
 * Petakan satu <item> RSS.
 */
function rss_map_rss_item(SimpleXMLElement $item): array
{
    $title   = trim((string) $item->title);
    $link    = trim((string) $item->link);
    $content = (string) $item->children('http://purl.org/rss/1.0/modules/content/')->encoded;
    $content = $content !== '' ? $content : (string) $item->description;

    return [
        'title'   => $title,
        'link'    => $link,
        'content' => $content,
        'image'   => rss_extract_image($item, $content),
    ];
}

/**
 * Petakan satu <entry> Atom.
 */
function rss_map_atom_entry(SimpleXMLElement $entry): array
{
    $title = trim((string) $entry->title);

    $link = '';
    foreach ($entry->link as $node) {
        $rel  = (string) $node['rel'];
        $href = (string) $node['href'];

        if ($href !== '' && ($rel === '' || $rel === 'alternate')) {
            $link = trim($href);
            break;
        }
    }

    $content = (string) $entry->content;
    $content = $content !== '' ? $content : (string) $entry->summary;

    return [
        'title'   => $title,
        'link'    => $link,
        'content' => $content,
        'image'   => rss_extract_image($entry, $content),
    ];
}

/**
 * Cari URL gambar dari enclosure/media atau tag <img> pertama di konten.
 */
function rss_extract_image(SimpleXMLElement $node, string $content): string
{
    $media = $node->children('http://search.yahoo.com/mrss/');

    if (isset($media->content)) {
        $url = (string) $media->content->attributes()['url'];
        if ($url !== '') {
            return $url;
        }
    }

    if (isset($media->thumbnail)) {
        $url = (string) $media->thumbnail->attributes()['url'];
        if ($url !== '') {
            return $url;
        }
    }

    if (isset($node->enclosure)) {
        $type = (string) $node->enclosure['type'];
        $url  = (string) $node->enclosure['url'];

        if ($url !== '' && strpos($type, 'image/') === 0) {
            return $url;
        }
    }

    if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $matches)) {
        return $matches[1];
    }

    return '';
}

/**
 * Ambil isi utama sekaligus gambar utama halaman artikel dalam satu kali unduh.
 *
 * Feed media berita umumnya hanya memuat cuplikan pendek (10-40 kata) dan
 * sering tanpa gambar, sehingga keduanya diambil dari halaman artikelnya.
 *
 * @return array{text:string, image:string}
 */
function rss_fetch_article(string $url, int $minChars = 40, int $maxChars = 15000): array
{
    $html = http_get($url, 25);

    if ($html === null || trim($html) === '') {
        return ['text' => '', 'image' => ''];
    }

    $image = rss_extract_page_image($html);

    $previous = libxml_use_internal_errors(true);
    $dom      = new DOMDocument();
    // Awalan encoding mencegah karakter non-ASCII rusak saat dokumen di-parse.
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($dom);

    // Buang bagian yang bukan isi artikel (skrip, menu, iklan, kredit foto).
    // Catatan: <figure> tidak dibuang karena sebagian situs menaruh isi artikel di dalamnya.
    $junk = '//script|//style|//noscript|//nav|//header|//footer|//aside|//form|//iframe|//button';

    foreach ($xpath->query($junk) as $node) {
        if ($node->parentNode !== null) {
            $node->parentNode->removeChild($node);
        }
    }

    $container = rss_pick_content_container($xpath);

    if ($container === null) {
        return ['text' => '', 'image' => $image];
    }

    $paragraphs = [];
    $total      = 0;

    // Ambil teks milik tiap elemen. Cara ini tetap bekerja pada situs yang
    // menaruh isi di <div> (tanpa tag <p>) dan tidak menggandakan teks, karena
    // anak elemen blok tidak ikut dihitung pada induknya.
    foreach ($xpath->query('.//*', $container) as $element) {
        // Lewati elemen yang bukan isi paragraf: tautan, item daftar terkait, judul, dsb.
        if (in_array(strtolower($element->nodeName), ['a', 'li', 'h1', 'time', 'label', 'select', 'option'], true)) {
            continue;
        }

        $text = rss_direct_text($element);

        if (mb_strlen($text) < $minChars || rss_is_noise_paragraph($text)) {
            continue;
        }

        if ($paragraphs !== [] && end($paragraphs) === $text) {
            continue; // lewati pengulangan berurutan
        }

        $paragraphs[] = $text;
        $total       += mb_strlen($text);

        if ($total >= $maxChars) {
            break;
        }
    }

    return ['text' => implode("\n\n", $paragraphs), 'image' => $image];
}

/**
 * Ambil URL gambar utama dari HTML halaman artikel.
 *
 * Urutan prioritas: og:image → twitter:image → <link rel="image_src">.
 * Hanya meta/link yang diurai (bukan seluruh isi), agar gambarnya benar-benar
 * gambar utama pilihan penerbit, bukan gambar iklan di dalam artikel.
 */
function rss_extract_page_image(string $html): string
{
    $metaPatterns = [
        '/<meta[^>]+(?:property|name)=["\']og:image(?::url)?["\'][^>]*>/i',
        '/<meta[^>]+(?:property|name)=["\']twitter:image(?::src)?["\'][^>]*>/i',
    ];

    foreach ($metaPatterns as $pattern) {
        if (preg_match($pattern, $html, $tag) === 1
            && preg_match('/content=["\']([^"\']+)["\']/i', $tag[0], $match) === 1) {
            $url = rss_normalize_image_url($match[1]);

            if ($url !== '') {
                return $url;
            }
        }
    }

    if (preg_match('/<link[^>]+rel=["\']image_src["\'][^>]*>/i', $html, $tag) === 1
        && preg_match('/href=["\']([^"\']+)["\']/i', $tag[0], $match) === 1) {
        return rss_normalize_image_url($match[1]);
    }

    return '';
}

/**
 * Bersihkan URL gambar: buang entitas HTML, dan lengkapi skema bila tanpa protokol.
 */
function rss_normalize_image_url(string $url): string
{
    $url = html_entity_decode(trim($url), ENT_QUOTES);

    if ($url === '' || stripos($url, 'data:') === 0) {
        return '';
    }

    // URL protokol-relatif (//cdn.contoh.com/x.jpg) mengikuti skema HTTPS situs.
    if (strpos($url, '//') === 0) {
        return 'https:' . $url;
    }

    return preg_match('#^https?://#i', $url) === 1 ? $url : '';
}

/**
 * Pilih wadah isi artikel: <article>/<main> dengan teks terbanyak, atau <body>.
 */
function rss_pick_content_container(DOMXPath $xpath): ?DOMNode
{
    $best     = null;
    $bestSize = 0;

    foreach ($xpath->query('//article|//main') as $node) {
        $size = mb_strlen($node->textContent);

        if ($size > $bestSize) {
            $bestSize = $size;
            $best     = $node;
        }
    }

    return $best ?? $xpath->query('//body')->item(0);
}

/**
 * Teks milik satu elemen saja, tanpa teks dari anak elemen blok.
 */
function rss_direct_text(DOMNode $element): string
{
    $blockTags = [
        'p', 'div', 'section', 'article', 'li', 'ul', 'ol',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote',
        'table', 'thead', 'tbody', 'tr', 'td', 'th', 'figure', 'main',
    ];

    $text = '';

    foreach ($element->childNodes as $child) {
        if ($child->nodeType === XML_TEXT_NODE) {
            $text .= $child->nodeValue;
        } elseif ($child->nodeType === XML_ELEMENT_NODE && !in_array(strtolower($child->nodeName), $blockTags, true)) {
            $text .= $child->textContent;
        }
    }

    return plain_text($text);
}

/**
 * Saring paragraf yang bukan bagian isi berita (promo, navigasi, kredit penulis).
 *
 * Pencocokan dilakukan di AWAL teks saja, supaya paragraf isi yang di dalamnya
 * sekadar menyebut "Baca juga:" tidak ikut terbuang.
 */
function rss_is_noise_paragraph(string $text): bool
{
    $prefixes = [
        'Baca juga', 'Baca Juga', 'Simak', 'Ikuti', 'Saksikan', 'Tonton',
        'Klik di sini', 'Editor:', 'Reporter:', 'Penulis:', 'Tags:', 'Tag:',
        'Berita terkait', 'Berita Lainnya', 'Baca berita', 'Follow WhatsApp',
        'Foto:', 'Foto :',
    ];

    foreach ($prefixes as $prefix) {
        if (strncasecmp($text, $prefix, strlen($prefix)) === 0) {
            return true;
        }
    }

    // Penanda yang tetap dianggap noise di posisi mana pun.
    foreach (['ADVERTISEMENT', 'SCROLL TO CONTINUE'] as $needle) {
        if (stripos($text, $needle) !== false) {
            return true;
        }
    }

    return false;
}
