<?php
// page.php
// The public link page: one short link that holds many destinations.
//
//   /<slug>          -> the page (logo, name, bio, social icons, buttons, cards)
//   /<slug>/go/<id>  -> counts a click, then redirects to that item's link
//
// Pages and their links are managed in /admin. Buttons never point at the
// destination directly: they go through /go/<id>, which looks the link up in
// the database, so the redirect can't be abused to send people to an address
// an attacker chose.

require_once __DIR__ . '/app/bootstrap.php';

if (!lp_installed()) {
    header('Location: install.php');
    exit;
}

require_once __DIR__ . '/app/schema.php';
lp_upgrade_if_needed();
$pdo = db();
$slug = strtolower((string) ($lpSlug ?? $_GET['s'] ?? ''));
$page = null;
if (link_slug_valid($slug)) {
    // Pages of blocked accounts, and of accounts that still have to confirm
    // their email, stay offline.
    // The verification rule is decided in PHP, not by comparing a bound value
    // with a literal in SQL: on some MySQL setups (Hostinger) those two get
    // different collations and the query fails with "Illegal mix of collations".
    $verified = setting('require_verification') === '0'
        ? ''
        : " AND (u.role = 'admin' OR u.email_verified_at IS NOT NULL)";
    $stmt = $pdo->prepare("SELECT p.* FROM " . t('pages') . " p
        JOIN " . t('users') . " u ON u.id = p.user_id
        WHERE p.slug = ? AND p.is_active = 1 AND u.status = 'active'" . $verified);
    $stmt->execute([$slug]);
    $page = $stmt->fetch() ?: null;
}

if ($page === null) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>Link not found</title><body style="font-family:system-ui,sans-serif;background:#0b1020;color:#e2e8f0;display:grid;place-items:center;min-height:100vh;margin:0;text-align:center;padding:16px">'
        . '<div><h1 style="font-size:22px">This link is not available</h1><p style="color:#94a3b8">It may have been moved or switched off.</p>'
        . '<p><a style="color:#60a5fa" href="' . e(site_url()) . '/">Go to the home page</a></p></div>';
    exit;
}

// Click: look the item up, count it, redirect.
if (isset($_GET['go'])) {
    $stmt = $pdo->prepare("SELECT * FROM " . t('items') . " WHERE id = ? AND page_id = ? AND style <> 'header'");
    $stmt->execute([(int) $_GET['go'], (int) $page['id']]);
    $item = $stmt->fetch();
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    if ($item && link_item_live($item) && link_normalize_url($item['url']) !== '') {
        link_log_event($page['id'], $item['id'], 'click');
        header('Location: ' . link_normalize_url($item['url']), true, 302);
    } else {
        header('Location: ' . link_page_url($page['slug']), true, 302);
    }
    exit;
}

link_log_event($page['id'], null, 'view');

$stmt = $pdo->prepare("SELECT * FROM " . t('items') . " WHERE page_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->execute([(int) $page['id']]);
$now = time();
$socials = [];
$items = [];
foreach ($stmt->fetchAll() as $item) {
    if (!link_item_live($item, $now)) {
        continue;
    }
    if ($item['style'] !== 'header' && link_normalize_url($item['url']) === '') {
        continue;
    }
    if ($item['style'] === 'social') {
        $socials[] = $item;
    } else {
        $items[] = $item;
    }
}

$theme = array_key_exists($page['theme'], link_themes()) ? $page['theme'] : 'dark';
$brandIcons = ($page['icon_style'] ?? 'brand') !== 'mono';

/** style="" and class for an icon shown in its app's colours (brand mode only). */
$brandAttr = function ($icon, $social = false) use ($brandIcons) {
    $color = $brandIcons ? link_icon_color($icon) : '';
    if ($brandIcons && $social && $color === '') {
        $color = '#475569'; // email, phone and website icons: a neutral circle next to the app colours
    }
    if ($color === '') {
        return '';
    }
    return ' style="--b:' . $color . ';--o:' . link_on_color($color) . '" data-b="' . e($icon) . '"';
};
$accent = link_accent($page['accent']);
$shape = array_key_exists($page['button_shape'], link_button_shapes()) ? $page['button_shape'] : 'rounded';
$radius = ['rounded' => '14px', 'pill' => '999px', 'square' => '4px'][$shape];

// Text colour that stays readable on the accent colour.
[$r, $g, $b] = sscanf($accent, '#%02x%02x%02x');
$onAccent = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#0f172a' : '#ffffff';
$accentDark = sprintf('#%02x%02x%02x', (int) ($r * 0.45), (int) ($g * 0.45), (int) ($b * 0.45));

$pageUrl = link_page_url($page['slug']);
$title = $page['title'];
$description = $page['bio'] !== '' ? $page['bio'] : 'All of ' . $page['title'] . "'s links in one place.";
$shareImage = $page['cover'] !== '' ? media_url($page['cover']) : ($page['avatar'] !== '' ? media_url($page['avatar']) : '');
$initial = mb_strtoupper(mb_substr(trim($page['title']), 0, 1));
$brandText = setting('branding_text');
$brandUrl = link_normalize_url(setting('branding_url'));
$nonce = base64_encode(random_bytes(16));

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'none'; img-src 'self' " . site_url() . " data:; style-src 'unsafe-inline'; script-src 'nonce-$nonce'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($title); ?></title>
    <meta name="description" content="<?php echo e($description); ?>">
    <link rel="canonical" href="<?php echo e($pageUrl); ?>">
    <meta property="og:type" content="profile">
    <meta property="og:title" content="<?php echo e($title); ?>">
    <meta property="og:description" content="<?php echo e($description); ?>">
    <meta property="og:url" content="<?php echo e($pageUrl); ?>">
    <?php if ($shareImage !== ''): ?>
    <meta property="og:image" content="<?php echo e($shareImage); ?>">
    <meta name="twitter:card" content="<?php echo $page['cover'] !== '' ? 'summary_large_image' : 'summary'; ?>">
    <?php endif; ?>
    <meta name="theme-color" content="<?php echo e($theme === 'light' ? '#f5f7fb' : ($theme === 'gradient' ? $accentDark : '#0b1020')); ?>">
    <?php if ($page['avatar'] !== ''): ?><link rel="icon" href="<?php echo e(media_url($page['avatar'])); ?>"><?php endif; ?>
    <style>
        :root {
            --accent: <?php echo $accent; ?>;
            --on-accent: <?php echo $onAccent; ?>;
            --radius: <?php echo $radius; ?>;
            --bg: #0b1020;
            --text: #f1f5f9;
            --muted: #94a3b8;
            --card: rgba(255, 255, 255, .06);
            --card-hover: rgba(255, 255, 255, .11);
            --border: rgba(255, 255, 255, .1);
        }
        body.t-light {
            --bg: #f5f7fb;
            --text: #0f172a;
            --muted: #64748b;
            --card: #ffffff;
            --card-hover: #ffffff;
            --border: rgba(15, 23, 42, .1);
        }
        body.t-gradient {
            --bg: <?php echo $accentDark; ?>;
            --text: #ffffff;
            --muted: rgba(255, 255, 255, .78);
            --card: rgba(255, 255, 255, .14);
            --card-hover: rgba(255, 255, 255, .22);
            --border: rgba(255, 255, 255, .22);
            background: linear-gradient(165deg, var(--accent) 0%, <?php echo $accentDark; ?> 70%) fixed;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            background: var(--bg);
            color: var(--text);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.45;
            -webkit-font-smoothing: antialiased;
        }
        .wrap { max-width: 580px; margin: 0 auto; padding: 0 16px 40px; position: relative; }
        .cover { height: 150px; margin: 0 -16px; overflow: hidden; }
        .cover img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .head { text-align: center; padding-top: 40px; }
        .has-cover .head { padding-top: 0; margin-top: -48px; }
        .avatar.letter { display: grid; place-items: center; font-size: 40px; font-weight: 700; background: var(--accent); color: var(--on-accent); }
        .avatar { width: 96px; height: 96px; border-radius: 50%; object-fit: cover; border: 3px solid var(--bg); background: var(--card); display: block; margin: 0 auto 14px; }
        h1 { font-size: 22px; font-weight: 700; letter-spacing: -.01em; overflow-wrap: anywhere; }
        .bio { color: var(--muted); font-size: 15px; margin-top: 6px; white-space: pre-line; overflow-wrap: anywhere; }
        .socials { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; margin-top: 16px; }
        .socials a { width: 42px; height: 42px; display: grid; place-items: center; border-radius: 50%; color: var(--text); text-decoration: none; transition: background .15s, transform .15s; }
        .socials a:hover, .socials a:focus-visible { background: var(--card-hover); transform: translateY(-1px); }
        .socials a[data-b] { background: var(--b); color: var(--o); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .14); margin: 0 2px; }
        .socials a[data-b]:hover, .socials a[data-b]:focus-visible { background: var(--b); filter: brightness(1.08); }
        [data-b="instagram"] { background: radial-gradient(circle at 30% 107%, #fdf497 0%, #fdf497 5%, #fd5949 45%, #d6249f 60%, #285aeb 90%) !important; }
        .lk .ico[data-b] { width: 40px; height: 40px; flex: 0 0 40px; margin: 2px; border-radius: calc(var(--radius) * .6); background: var(--b); color: var(--o); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .14); }
        .lk .ico[data-b] svg { width: 22px; height: 22px; }
        .list { display: flex; flex-direction: column; gap: 12px; margin-top: 26px; }
        .section { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); text-align: center; margin: 14px 0 0; }
        .lk {
            display: flex; align-items: center; gap: 12px; min-height: 60px; padding: 8px 14px 8px 8px;
            background: var(--card); border: 1px solid var(--border); border-radius: var(--radius);
            color: var(--text); text-decoration: none; transition: transform .15s, background .15s, box-shadow .15s;
        }
        body.t-light .lk, body.t-light .card { box-shadow: 0 1px 3px rgba(15, 23, 42, .06); }
        .lk:hover, .lk:focus-visible, .card:hover, .card:focus-visible { transform: translateY(-2px); background: var(--card-hover); }
        .lk.hl { background: var(--accent); border-color: var(--accent); color: var(--on-accent); }
        .lk.hl .desc { color: var(--on-accent); opacity: .85; }
        .lk .thumb { width: 44px; height: 44px; flex: 0 0 44px; border-radius: calc(var(--radius) * .7); object-fit: cover; }
        .lk .ico { width: 44px; height: 44px; flex: 0 0 44px; display: grid; place-items: center; }
        .lk .txt { flex: 1; min-width: 0; text-align: center; padding-right: 44px; }
        .lk .ttl { font-weight: 600; font-size: 16px; overflow-wrap: anywhere; }
        .desc { font-size: 13px; color: var(--muted); margin-top: 2px; overflow-wrap: anywhere; }
        .card { display: block; background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; color: var(--text); text-decoration: none; transition: transform .15s, background .15s; }
        .card img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; display: block; }
        .card .body { padding: 14px 16px; text-align: center; }
        .card .ttl { font-weight: 700; font-size: 17px; overflow-wrap: anywhere; }
        .card.hl { border-color: var(--accent); box-shadow: 0 0 0 2px var(--accent); }
        .share { position: absolute; top: 14px; right: 16px; width: 40px; height: 40px; border-radius: 50%; border: 1px solid var(--border); background: var(--card); color: var(--text); display: grid; place-items: center; cursor: pointer; z-index: 2; }
        .has-cover .share { background: rgba(0, 0, 0, .45); color: #fff; border-color: transparent; }
        .toast { position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); background: #0f172a; color: #fff; padding: 10px 16px; border-radius: 999px; font-size: 14px; opacity: 0; pointer-events: none; transition: opacity .2s; }
        .toast.on { opacity: 1; }
        .brand { display: block; text-align: center; margin-top: 36px; font-size: 13px; color: var(--muted); text-decoration: none; }
        .brand strong { color: var(--text); }
        .empty { text-align: center; color: var(--muted); margin-top: 30px; }
        a:focus-visible, button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
    </style>
</head>
<body class="t-<?php echo e($theme); ?>">
<main class="wrap<?php echo $page['cover'] !== '' ? ' has-cover' : ''; ?>">
    <?php if ((int) $page['show_share']): ?>
        <button type="button" class="share" id="share" aria-label="Share this page"><?php echo link_icon_svg('share', 18); ?></button>
    <?php endif; ?>

    <?php if ($page['cover'] !== ''): ?>
        <div class="cover"><img src="<?php echo e(media_url($page['cover'])); ?>" alt=""></div>
    <?php endif; ?>

    <header class="head">
        <?php if ($page['avatar'] !== ''): ?>
            <img class="avatar" src="<?php echo e(media_url($page['avatar'])); ?>" alt="<?php echo e($page['title']); ?>">
        <?php elseif ($initial !== ''): ?>
            <span class="avatar letter" aria-hidden="true"><?php echo e($initial); ?></span>
        <?php endif; ?>
        <h1><?php echo e($page['title']); ?></h1>
        <?php if ($page['bio'] !== ''): ?>
            <p class="bio"><?php echo e($page['bio']); ?></p>
        <?php endif; ?>

        <?php if ($socials): ?>
            <nav class="socials" aria-label="Social links">
                <?php foreach ($socials as $s): $icon = link_icon_name($s['url']); $label = $s['title'] !== '' ? $s['title'] : link_icon_label($icon); ?>
                    <a href="<?php echo e(link_go_url($page['slug'], $s['id'])); ?>" rel="noopener" aria-label="<?php echo e($label); ?>" title="<?php echo e($label); ?>"<?php echo $brandAttr($icon, true); ?>><?php echo link_icon_svg($icon, $brandIcons ? 22 : 24); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </header>

    <div class="list">
        <?php foreach ($items as $it): ?>
            <?php if ($it['style'] === 'header'): ?>
                <h2 class="section"><?php echo e($it['title']); ?></h2>
            <?php elseif ($it['style'] === 'card'): ?>
                <a class="card<?php echo (int) $it['highlight'] ? ' hl' : ''; ?>" href="<?php echo e(link_go_url($page['slug'], $it['id'])); ?>" rel="noopener">
                    <?php if ($it['image'] !== ''): ?>
                        <img src="<?php echo e(media_url($it['image'])); ?>" alt="" loading="lazy">
                    <?php endif; ?>
                    <div class="body">
                        <div class="ttl"><?php echo e($it['title']); ?></div>
                        <?php if ($it['description'] !== ''): ?><div class="desc"><?php echo e($it['description']); ?></div><?php endif; ?>
                    </div>
                </a>
            <?php else: ?>
                <a class="lk<?php echo (int) $it['highlight'] ? ' hl' : ''; ?>" href="<?php echo e(link_go_url($page['slug'], $it['id'])); ?>" rel="noopener">
                    <?php if ($it['image'] !== ''): ?>
                        <img class="thumb" src="<?php echo e(media_url($it['image'])); ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <?php $icon = link_icon_name($it['url']); ?>
                        <span class="ico"<?php echo $brandAttr($icon); ?>><?php echo link_icon_svg($icon); ?></span>
                    <?php endif; ?>
                    <span class="txt">
                        <span class="ttl"><?php echo e($it['title']); ?></span>
                        <?php if ($it['description'] !== ''): ?><span class="desc" style="display:block"><?php echo e($it['description']); ?></span><?php endif; ?>
                    </span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$items && !$socials): ?>
            <p class="empty">No links here yet.</p>
        <?php endif; ?>
    </div>

    <?php if ((int) $page['show_branding'] && $brandText !== ''): ?>
        <?php if ($brandUrl !== ''): ?>
            <a class="brand" href="<?php echo e($brandUrl); ?>" rel="noopener"><?php echo e($brandText); ?></a>
        <?php else: ?>
            <p class="brand"><?php echo e($brandText); ?></p>
        <?php endif; ?>
    <?php endif; ?>
</main>
<div class="toast" id="toast" role="status">Link copied</div>
<?php if ((int) $page['show_share']): ?>
<script nonce="<?php echo e($nonce); ?>">
    (function () {
        var btn = document.getElementById('share');
        var url = <?php echo json_encode($pageUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
        var title = <?php echo json_encode($title, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
        btn.addEventListener('click', function () {
            if (navigator.share) {
                navigator.share({ title: title, url: url }).catch(function () {});
                return;
            }
            if (navigator.clipboard) {
                navigator.clipboard.writeText(url).then(function () {
                    var t = document.getElementById('toast');
                    t.classList.add('on');
                    setTimeout(function () { t.classList.remove('on'); }, 1800);
                });
            }
        });
    })();
</script>
<?php endif; ?>
</body>
</html>
