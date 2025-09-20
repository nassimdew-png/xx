<?php
/**
 * /123/mh_feed.php
 * Flux d'actualités (FR) sur la santé mentale — JSON + cache (24h)
 */
require_once __DIR__.'/config.php';

// نوع الاستجابة
header('Content-Type: application/json; charset=utf-8');

// إعدادات الكاش
$cacheDir  = __DIR__ . '/cache';
$cacheFile = $cacheDir . '/mh_feed.json';
$ttl       = 60 * 60 * 24; // 24h
$force     = isset($_GET['refresh']); // ?refresh=1 لتحديث الكاش يدوياً

// تأكد من وجود مجلد الكاش
if (!is_dir($cacheDir)) { @mkdir($cacheDir, 0775, true); }

// لو الكاش صالح ولم يُطلب التحديث — أعِد الكاش مباشرة
if (!$force && file_exists($cacheFile) && (time() - filemtime($cacheFile) < $ttl)) {
    readfile($cacheFile);
    exit;
}

/* ====== مصادر الـ RSS (فرنسي) ======
   يمكنك تعديل/إضافة كلمات مفتاحية كما تشاء.
   Google News RSS (FR/France) يعيد نتائج بالفرنسية.
*/
$feeds = [
    // Santé mentale (فرنسي)
    'https://news.google.com/rss/search?q=sant%C3%A9%20mentale&hl=fr&gl=FR&ceid=FR:fr',
    // Psychiatrie (فرنسي)
    'https://news.google.com/rss/search?q=psychiatrie&hl=fr&gl=FR&ceid=FR:fr',
    // Dépression (فرنسي)
    'https://news.google.com/rss/search?q=d%C3%A9pression%20sant%C3%A9&hl=fr&gl=FR&ceid=FR:fr',
    // Anxiété (فرنسي)
    'https://news.google.com/rss/search?q=anxi%C3%A9t%C3%A9%20sant%C3%A9&hl=fr&gl=FR&ceid=FR:fr',
];

/**
 * جلب بيانات RSS عبر cURL
 */
function fetch_rss(string $url): string {
    if (!function_exists('curl_init')) {
        // لو cURL غير مفعّل، حاول file_get_contents (قد تمنعه الاستضافة)
        $ctx = stream_context_create([
            'http' => ['timeout' => 15, 'header' => "User-Agent: ClinicPRO/1.0\r\n"]
        ]);
        return @file_get_contents($url, false, $ctx) ?: '';
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'ClinicPRO/1.0',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $data = curl_exec($ch);
    curl_close($ch);
    return $data ?: '';
}

/**
 * تحليل RSS/Atom إلى مصفوفة موحّدة
 */
function parse_feed_xml(string $xml, string $sourceHost): array {
    $out = [];
    if (!$xml) return $out;

    try {
        $sx = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if (!$sx) return $out;

        // RSS 2.0
        if (isset($sx->channel->item)) {
            foreach ($sx->channel->item as $it) {
                $title = trim((string)($it->title ?? ''));
                $link  = trim((string)($it->link ?? ''));
                $date  = trim((string)($it->pubDate ?? ''));
                if ($title && $link) {
                    $out[] = [
                        'title'   => $title,
                        'link'    => $link,
                        'pubDate' => $date,
                        'source'  => $sourceHost,
                    ];
                }
            }
        }
        // Atom
        elseif (isset($sx->entry)) {
            foreach ($sx->entry as $it) {
                $title = trim((string)($it->title ?? ''));
                $link  = '';
                if (isset($it->link)) {
                    foreach ($it->link as $lnk) {
                        $attrs = $lnk->attributes();
                        if (isset($attrs['href'])) { $link = (string)$attrs['href']; break; }
                    }
                }
                $date = trim((string)($it->updated ?? $it->published ?? ''));
                if ($title && $link) {
                    $out[] = [
                        'title'   => $title,
                        'link'    => $link,
                        'pubDate' => $date,
                        'source'  => $sourceHost,
                    ];
                }
            }
        }
    } catch (Throwable $e) {
        // تجاهل الدخول المعطوبة
    }

    return $out;
}

/* ====== جلب ودمج كل المصادر ====== */
$items = [];
foreach ($feeds as $url) {
    $xml  = fetch_rss($url);
    $host = parse_url($url, PHP_URL_HOST) ?: 'source';
    $items = array_merge($items, parse_feed_xml($xml, $host));
}

/* ====== تنظيف التكرار والعناصر الفارغة ====== */
$seen  = [];
$clean = [];
foreach ($items as $it) {
    $title = $it['title'] ?? '';
    $link  = $it['link']  ?? '';
    if (!$title || !$link) continue;
    $key = md5($title.'|'.$link);
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $clean[] = $it;
}

/* ====== ترتيب بالتاريخ نزولاً ====== */
usort($clean, function($a, $b){
    $ta = strtotime($a['pubDate'] ?? '') ?: 0;
    $tb = strtotime($b['pubDate'] ?? '') ?: 0;
    return $tb <=> $ta;
});

/* ====== حفظ الكاش وإخراج JSON ====== */
$json = json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@file_put_contents($cacheFile, $json);
echo $json;
