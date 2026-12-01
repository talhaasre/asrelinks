<?php
// app/links.php
// Helpers for link pages: one short link (/<slug>) that opens a page
// listing many destinations (WhatsApp, website, Instagram, catalogues ...).
// Used by page.php (public page + click redirect) and the admin.

require_once __DIR__ . '/brand_icons.php';

/** Page themes the admin can pick. */
function link_themes()
{
    return [
        'dark' => 'Dark',
        'light' => 'Light',
        'gradient' => 'Gradient (uses the accent colour)',
    ];
}

/** How a single item is shown on the page. */
function link_item_styles()
{
    return [
        'button' => 'Button (with optional thumbnail)',
        'card' => 'Featured card (large image)',
        'social' => 'Social icon (row under the name)',
        'header' => 'Section heading (text only, no link)',
    ];
}

/** How app icons are coloured. */
function link_icon_styles()
{
    return ['brand' => 'App colours (WhatsApp green, Instagram pink ...)', 'mono' => 'Match the page theme'];
}

/** Button shapes. */
function link_button_shapes()
{
    return ['rounded' => 'Rounded', 'pill' => 'Pill', 'square' => 'Square'];
}

/** Lowercase letters, digits and dashes, 2 to 60 characters. */
function link_slug_valid($slug)
{
    return is_string($slug) && (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/', $slug) && strlen($slug) >= 2;
}

/** Slugs that would clash with site paths. */
function link_slug_reserved($slug)
{
    return in_array($slug, ['admin', 'app', 'api', 'assets', 'config', 'docs', 'storage', 'install', 'media', 'page', 'index', 'go', 'new', 'edit', 'login', 'logout', 'favicon-ico', 'robots-txt', 'sitemap-xml'], true);
}

/** A "#rrggbb" colour, or the default. */
function link_accent($value, $default = '#3b82f6')
{
    $value = strtolower(trim((string) $value));
    return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : $default;
}

/**
 * Validate and tidy a destination link. Returns the link to store, or '' if
 * it is not allowed. Accepts http(s), mailto: and tel: links. A link typed
 * without "https://" (e.g. "wa.me/9175...") gets it added.
 */
function link_normalize_url($url)
{
    $url = trim((string) $url);
    if ($url === '' || strlen($url) > 1000 || preg_match('/[\x00-\x20\x7f"<>\\\\]/', $url)) {
        return '';
    }
    if (preg_match('/^(mailto):[^@\s]+@[^@\s]+\.[^@\s]+$/i', $url)) {
        return $url;
    }
    if (preg_match('/^tel:\+?[0-9().\-]{5,25}$/i', $url)) {
        return $url;
    }
    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    if (!preg_match('#^https?://#i', $url)) {
        return ''; // javascript:, data:, file: and anything else
    }
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host) && !filter_var($host, FILTER_VALIDATE_IP)) {
        return '';
    }
    return $url;
}

/** Public address of a link page. */
function link_page_url($slug)
{
    return site_url() . '/' . rawurlencode($slug);
}

/** Address a button points to, so the click is counted before redirecting. */
function link_go_url($slug, $itemId)
{
    return site_url() . '/' . rawurlencode($slug) . '/go/' . (int) $itemId;
}

/** Search engines, link previews and uptime checkers are not counted. */
function link_is_bot($userAgent)
{
    return $userAgent === '' || (bool) preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|skype|discord|embedly|curl|wget|python|httpclient|headless|lighthouse|monitor/i', $userAgent);
}

function link_device($userAgent)
{
    if (preg_match('/ipad|tablet/i', $userAgent)) {
        return 'tablet';
    }
    return preg_match('/mobi|android|iphone/i', $userAgent) ? 'mobile' : 'desktop';
}

/** Host of the referring site, without "www.", or '' for direct visits. */
function link_referrer_host($referrer)
{
    $host = strtolower((string) parse_url((string) $referrer, PHP_URL_HOST));
    $host = preg_replace('/^(www\.|m\.|l\.|lm\.)/', '', $host);
    return substr(preg_replace('/[^a-z0-9.-]/', '', $host), 0, 100);
}

/**
 * Record a page view or click. Bots are skipped, and one IP can add at most
 * 60 events a minute so the counts can't be flooded.
 */
function link_log_event($pageId, $itemId, $event)
{
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    if (link_is_bot($ua)) {
        return;
    }
    try {
        $pdo = db();
        $ip = client_ip();
        $recent = $pdo->prepare("SELECT COUNT(*) FROM " . t('events') . " WHERE ip = ? AND created_at > (NOW() - INTERVAL 1 MINUTE)");
        $recent->execute([$ip]);
        if ((int) $recent->fetchColumn() >= 60) {
            return;
        }
        $referrer = link_referrer_host($_SERVER['HTTP_REFERER'] ?? '');
        $ownHost = preg_replace('/^www\./', '', strtolower((string) parse_url(site_url(), PHP_URL_HOST)));
        if ($referrer === $ownHost) {
            $referrer = '';
        }
        $pdo->prepare("INSERT INTO " . t('events') . " (page_id, item_id, event, ip, device, referrer) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([(int) $pageId, $itemId ? (int) $itemId : null, $event, $ip, link_device($ua), $referrer]);

        // Now and then, drop stats older than the retention period and
        // forget visitor IPs after a day (they are only for flood control).
        if (random_int(1, 200) === 1) {
            link_prune_events();
        }
    } catch (Throwable $ex) {
        error_log('AsreLinks tracking: ' . $ex->getMessage());
    }
}

function link_prune_events()
{
    $days = max(30, (int) setting('stats_days_kept'));
    db()->prepare("DELETE FROM " . t('events') . " WHERE created_at < (NOW() - INTERVAL $days DAY)")->execute();
    db()->exec("UPDATE " . t('events') . " SET ip = NULL WHERE ip IS NOT NULL AND created_at < (NOW() - INTERVAL 1 DAY)");
}

/** Is the item live right now (switched on and inside its schedule)? */
function link_item_live(array $item, $now = null)
{
    $now = $now ?? time();
    if (!(int) $item['is_active']) {
        return false;
    }
    if (!empty($item['starts_at']) && strtotime($item['starts_at']) > $now) {
        return false;
    }
    if (!empty($item['ends_at']) && strtotime($item['ends_at']) <= $now) {
        return false;
    }
    return true;
}

/** Which icon fits a destination link: a brand key (see brand_icons.php) or a generic icon. */
function link_icon_name($url)
{
    $url = strtolower((string) $url);
    if (strpos($url, 'mailto:') === 0) {
        return 'email';
    }
    if (strpos($url, 'tel:') === 0) {
        return 'phone';
    }
    if (strpos($url, 'sms:') === 0) {
        return 'sms';
    }
    $host = preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));
    foreach (link_brand_icons() as $name => $brand) {
        foreach ($brand['hosts'] as $h) {
            if ($host === $h || substr($host, -strlen('.' . $h)) === '.' . $h) {
                return $name;
            }
        }
    }
    if (strpos($url, 'google.com/maps') !== false || strpos($url, 'google.co.in/maps') !== false) {
        return 'googlemaps';
    }
    if (preg_match('#(^|\.)(drive|docs)\.google\.com$|(^|\.)dropbox\.com$|(^|\.)onedrive\.live\.com$#', $host)) {
        return 'drive';
    }
    if (preg_match('/\.pdf(\?|#|$)/', $url)) {
        return 'file';
    }
    return 'link';
}

/** Brand colour for an icon, or '' for generic icons. */
function link_icon_color($name)
{
    $brands = link_brand_icons();
    return isset($brands[$name]) ? $brands[$name]['color'] : '';
}

/** Text colour that stays readable on a brand colour. */
function link_on_color($hex)
{
    [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 170 ? '#111827' : '#ffffff';
}

/** Inline SVG icon (simple line icons, coloured by currentColor). */
function link_icon_svg($name, $size = 22)
{
    $paths = [
        'whatsapp' => '<path d="M20.5 11.6a8.5 8.5 0 0 1-12.6 7.4L3.5 20.5l1.5-4.3a8.5 8.5 0 1 1 15.5-4.6z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1.2-1.6-2-1-.9.8a5 5 0 0 1-2.5-2.5l.8-.9-1-2z"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6" fill="currentColor"/>',
        'facebook' => '<path d="M14 21v-8h3l.5-3.5H14V7.8c0-1 .4-1.8 1.8-1.8h1.8V3a20 20 0 0 0-2.6-.2c-2.6 0-4.3 1.6-4.3 4.5v2.2H7.8V13h2.9v8"/>',
        'youtube' => '<rect x="2.5" y="5" width="19" height="14" rx="4"/><path d="m10 9 5 3-5 3z" fill="currentColor"/>',
        'linkedin' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M7.5 10.5V17M7.5 7.2v.1M11 17v-6.5M11 13.5c0-1.7 1.2-3 2.8-3s2.7 1.1 2.7 3V17"/>',
        'tiktok' => '<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.4 2.6 2.2 4.3 5 4.5"/>',
        'x' => '<path d="M4 4l16 16M20 4 4 20"/>',
        'telegram' => '<path d="M21 4 3 11l6 2 2 6 3-4 5 4z"/><path d="m9 13 8-6"/>',
        'map' => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'pinterest' => '<circle cx="12" cy="12" r="9"/><path d="M10.5 20.5 12.5 12M10 14.2c.5 1 1.4 1.5 2.5 1.5 2.4 0 4-2.1 4-4.7 0-2.8-2.2-4.5-4.8-4.5-3 0-5 2.1-5 4.6 0 1 .4 2 1.1 2.4"/>',
        'behance' => '<path d="M3 7h5a2.5 2.5 0 0 1 0 5H3zM3 12h5.5a2.5 2.5 0 0 1 0 5H3zM14.5 14h6a3 3 0 1 0-.8 2.3M15 7h4"/>',
        'dribbble' => '<circle cx="12" cy="12" r="9"/><path d="M5 6.5c4 4 9 5 15 4M8 20c1-5 4-8 11.5-8.5M9 3.5c3 3.5 5.5 9 6.5 16.5"/>',
        'github' => '<path d="M9 19c-4 1.3-4-2-6-2.5M15 21v-3.5c0-1 .1-1.5-.5-2 2.8-.3 5.5-1.4 5.5-6a4.6 4.6 0 0 0-1.3-3.2 4.2 4.2 0 0 0-.1-3.2s-1-.3-3.4 1.3a11.7 11.7 0 0 0-6.2 0C6.6 2.8 5.6 3.1 5.6 3.1a4.2 4.2 0 0 0-.1 3.2A4.6 4.6 0 0 0 4.2 9.5c0 4.6 2.7 5.7 5.5 6-.6.5-.6 1.1-.5 2V21"/>',
        'drive' => '<path d="M9 3h6l6 10.5-3 5.5H6l-3-5.5z"/><path d="m9 3 6 10.5M15 3 9 13.5M3 13.5h18"/>',
        'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'email' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/>',
        'sms' => '<path d="M4 5h16v11H8l-4 4z"/><path d="M8 10h8M8 13h5"/>',
        'phone' => '<path d="M5 3h3.5l1.5 4.5-2 1.5a12 12 0 0 0 7 7l1.5-2L21 15.5V19a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z"/>',
        'link' => '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>',
        'share' => '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/>',
    ];
    $size = (int) $size;
    $brands = link_brand_icons();
    if (isset($brands[$name])) {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . $brands[$name]['path'] . '"/></svg>';
    }
    $inner = $paths[$name] ?? $paths['link'];
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
}

/** Short label for a social icon (screen readers and tooltips). */
function link_icon_label($name)
{
    $brands = link_brand_icons();
    if (isset($brands[$name])) {
        return $brands[$name]['label'];
    }
    $labels = ['drive' => 'Files', 'file' => 'File', 'email' => 'Email', 'phone' => 'Call', 'sms' => 'Message', 'map' => 'Location', 'link' => 'Website'];
    return $labels[$name] ?? 'Link';
}

/** Delete a page with its links, uploaded images and stats. */
function link_delete_page(array $page)
{
    $pdo = db();
    $images = $pdo->prepare("SELECT image FROM " . t('items') . " WHERE page_id = ?");
    $images->execute([(int) $page['id']]);
    foreach ($images->fetchAll(PDO::FETCH_COLUMN) as $img) {
        delete_upload((string) $img);
    }
    delete_upload((string) $page['avatar']);
    delete_upload((string) $page['cover']);
    $pdo->prepare("DELETE FROM " . t('events') . " WHERE page_id = ?")->execute([(int) $page['id']]);
    $pdo->prepare("DELETE FROM " . t('items') . " WHERE page_id = ?")->execute([(int) $page['id']]);
    $pdo->prepare("DELETE FROM " . t('pages') . " WHERE id = ?")->execute([(int) $page['id']]);
    if (setting('home_page') === $page['slug']) {
        setting_save('home_page', '');
    }
}

/** Delete a user account and everything it owns. */
function delete_user_and_pages($userId)
{
    $pdo = db();
    $pages = $pdo->prepare("SELECT * FROM " . t('pages') . " WHERE user_id = ?");
    $pages->execute([(int) $userId]);
    foreach ($pages->fetchAll() as $page) {
        link_delete_page($page);
    }
    $pdo->prepare("DELETE FROM " . t('users') . " WHERE id = ?")->execute([(int) $userId]);
}
