<?php
declare(strict_types=1);

/** Nettoie le HTML des écrits : seules ces balises passent, aucun script ni attribut on*. */
function clean_html(string $html): string
{
    static $tags = ['p', 'br', 'h2', 'h3', 'h4', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'a', 'img', 'blockquote', 'hr', 'span', 'div', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'pre', 'code'];
    static $drop = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'template', 'noscript', 'link', 'meta', 'base', 'title'];
    if (trim($html) === '') return '';
    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="root">' . $html . '</div></body></html>', LIBXML_PARSEHUGE | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $body = $doc->getElementsByTagName('body')->item(0);

    $walk = function (DOMNode $node) use (&$walk, $tags, $drop, $doc) {
        foreach (iterator_to_array($node->childNodes) as $c) {
            if ($c instanceof DOMText && !($c instanceof DOMCdataSection)) continue;
            if (!$c instanceof DOMElement) { $node->removeChild($c); continue; }
            $t = strtolower($c->tagName);
            if (in_array($t, $drop, true)) { $node->removeChild($c); continue; }
            $walk($c);
            if ($t === 'h1') { $h = $doc->createElement('h2'); while ($c->firstChild) $h->appendChild($c->firstChild); $node->replaceChild($h, $c); continue; }
            if (!in_array($t, $tags, true)) { while ($c->firstChild) $node->insertBefore($c->firstChild, $c); $node->removeChild($c); continue; }
            $keep = [];
            if ($t === 'a' && preg_match('~^(https?://|/(?!/)|mailto:)~i', trim($c->getAttribute('href')))) $keep = ['href' => trim($c->getAttribute('href')), 'rel' => 'noopener nofollow'];
            if ($t === 'img') {
                $src = trim($c->getAttribute('src'));
                if (!preg_match('~^(https://|/media/img/[a-f0-9]{24}\.(jpg|png|gif|webp)$)~i', $src)) { $src = inline_image($src); }
                if (!$src) { $node->removeChild($c); continue; }
                $keep = ['src' => $src, 'alt' => $c->getAttribute('alt'), 'loading' => 'lazy'];
            }
            if (preg_match('/text-align:\s*(left|right|center|justify)/i', $c->getAttribute('style'), $m)) $keep['style'] = 'text-align: ' . strtolower($m[1]);
            while ($c->attributes->length) $c->removeAttributeNode($c->attributes->item(0));
            foreach ($keep as $k => $v) $c->setAttribute($k, $v);
        }
    };
    $walk($body);
    $out = '';
    foreach ($body->childNodes as $c) $out .= $doc->saveHTML($c);
    return trim(preg_replace('~^<div>(.*)</div>$~s', '$1', trim($out)));
}

/** Une image collée dans le texte devient un vrai fichier (les pages pesaient jusqu'à 5 Mo). */
function inline_image(string $src): ?string
{
    if (!preg_match('~^data:image/[a-z+]+;base64,~i', substr($src, 0, 60), $m)) return null;
    $bin = base64_decode(substr($src, strlen($m[0])), true);
    if (!$bin || strlen($bin) > 15 * 1024 * 1024) return null;
    $tmp = tempnam(sys_get_temp_dir(), 'wf');
    file_put_contents($tmp, $bin);
    $ext = image_ext($tmp);
    if (!$ext) { unlink($tmp); return null; }
    $name = substr(hash('sha256', $bin), 0, 24) . '.' . $ext; // même image = même fichier
    copy($tmp, storage('images') . '/' . $name);
    unlink($tmp);
    return '/media/img/' . $name;
}
function excerpt(string $html, int $len = 180): string
{
    $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES, 'UTF-8')));
    return mb_strlen($t) > $len ? rtrim(mb_substr($t, 0, $len)) . '…' : $t;
}
