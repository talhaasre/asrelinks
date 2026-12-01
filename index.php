<?php
// index.php
// The site's home address. Shows, in order of preference:
//   1. the link page chosen in Admin -> Settings -> Home page
//   2. a sign-up landing page, when visitors may create accounts
//   3. a plain page with the site name
// Short links themselves are handled by page.php.

require_once __DIR__ . '/app/bootstrap.php';

if (!lp_installed()) {
    header('Location: install.php');
    exit;
}

$home = setting('home_page');
if ($home !== '' && link_slug_valid($home)) {
    $lpSlug = $home;
    require __DIR__ . '/page.php';
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$name = setting('site_name');
$signup = setting('allow_signup') === '1';
$host = preg_replace('#^https?://#', '', site_url());
$brandText = setting('branding_text');
$brandUrl = link_normalize_url(setting('branding_url'));
$title = $signup ? $name . ': your free link-in-bio page' : $name;
$description = 'Put all your links on one page: WhatsApp, website, Instagram, menus, maps and offers. One short link for your bio, with click stats and a QR code. Free.';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($title); ?></title>
    <?php if ($signup): ?>
        <meta name="description" content="<?php echo e($description); ?>">
        <link rel="canonical" href="<?php echo e(site_url()); ?>/">
        <meta property="og:type" content="website">
        <meta property="og:title" content="<?php echo e($title); ?>">
        <meta property="og:description" content="<?php echo e($description); ?>">
        <meta property="og:url" content="<?php echo e(site_url()); ?>/">
    <?php else: ?>
        <meta name="robots" content="noindex">
    <?php endif; ?>
    <style>
        :root { --bg: #0b1020; --panel: #121a2e; --card: #1a2440; --text: #e8edf7; --muted: #94a3b8; --accent: #3b82f6; --border: rgba(255, 255, 255, .09); }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        a { color: #93c5fd; }
        .wrap { max-width: 1080px; margin: 0 auto; padding: 0 16px; }
        header.top { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 0; }
        .logo { display: inline-flex; align-items: center; gap: 10px; color: var(--text); text-decoration: none; font-weight: 700; font-size: 18px; }
        .mark { width: 34px; height: 34px; border-radius: 9px; display: grid; place-items: center; background: var(--accent); color: #fff; font-weight: 800; }
        .btn { display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; padding: 11px 18px; font-weight: 600; text-decoration: none; border: 1px solid transparent; font-size: 15px; cursor: pointer; font-family: inherit; }
        .btn.primary { background: var(--accent); color: #fff; }
        .btn.ghost { border-color: var(--border); color: var(--text); }
        .hero { display: grid; grid-template-columns: 1.15fr .85fr; gap: 48px; align-items: center; padding: 48px 0 64px; }
        h1 { font-size: clamp(32px, 5vw, 50px); line-height: 1.1; margin: 0 0 16px; letter-spacing: -.02em; }
        .lead { color: var(--muted); font-size: 18px; margin: 0 0 26px; max-width: 520px; }
        .claim { display: flex; max-width: 520px; background: var(--panel); border: 1px solid var(--border); border-radius: 12px; padding: 6px; gap: 6px; }
        .claim .pre { color: var(--muted); padding: 10px 0 10px 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 45%; }
        .claim input { flex: 1; min-width: 0; background: transparent; border: 0; color: var(--text); font: inherit; padding: 10px 2px; outline: none; }
        .note { color: var(--muted); font-size: 14px; margin-top: 12px; }
        .phone { width: 290px; margin: 0 auto; background: #0b1020; border: 10px solid #1e293b; border-radius: 38px; padding: 30px 16px 26px; text-align: center; box-shadow: 0 30px 80px rgba(0, 0, 0, .45); }
        .phone .av { width: 64px; height: 64px; border-radius: 50%; background: #f59e0b; color: #0f172a; display: grid; place-items: center; font-weight: 800; font-size: 26px; margin: 0 auto 10px; }
        .phone b { display: block; font-size: 16px; }
        .phone small { display: block; color: var(--muted); font-size: 12px; margin: 4px 0 16px; }
        .phone .ln { position: relative; background: rgba(255, 255, 255, .06); border: 1px solid var(--border); border-radius: 12px; padding: 11px 38px; font-size: 14px; font-weight: 600; margin-top: 9px; }
        .phone .ln .ic { position: absolute; left: 6px; top: 50%; transform: translateY(-50%); width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; }
        .phone [data-b] { background: var(--b); color: var(--o); }
        .phone .soc { display: flex; justify-content: center; gap: 8px; margin: -4px 0 14px; }
        .phone .soc span { width: 32px; height: 32px; border-radius: 50%; display: grid; place-items: center; box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .16); }
        .phone [data-b="instagram"] { background: radial-gradient(circle at 30% 107%, #fdf497 0%, #fdf497 5%, #fd5949 45%, #d6249f 60%, #285aeb 90%); }
        .phone .ln.hl { background: #f59e0b; border-color: #f59e0b; color: #0f172a; }
        .phone .ln .ic:not([data-b]) { color: var(--muted); }
        .features { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; padding-bottom: 64px; }
        .f { background: var(--panel); border: 1px solid var(--border); border-radius: 14px; padding: 20px; }
        .f h3 { margin: 0 0 6px; font-size: 17px; }
        .f p { margin: 0; color: var(--muted); font-size: 15px; }
        footer { border-top: 1px solid var(--border); padding: 22px 0 32px; color: var(--muted); font-size: 14px; display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .plain { min-height: 70vh; display: grid; place-items: center; text-align: center; }
        @media (max-width: 860px) {
            .hero { grid-template-columns: 1fr; padding-top: 24px; }
            .features { grid-template-columns: 1fr; }
            .phone { width: 260px; }
        }
        @media (max-width: 480px) {
            .claim { flex-wrap: wrap; }
            .claim .pre { max-width: 60%; }
            .claim .btn { width: 100%; }
            header.top .btn { padding: 9px 12px; font-size: 14px; }
            header.top .ghost { border-color: transparent; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <header class="top">
        <a class="logo" href="./"><span class="mark">A</span><?php echo e($name); ?></a>
        <nav style="display:flex; gap:8px;">
            <a class="btn ghost" href="admin/login.php">Sign in</a>
            <?php if ($signup): ?><a class="btn primary" href="admin/signup.php">Sign up free</a><?php endif; ?>
        </nav>
    </header>

<?php if ($signup): ?>
    <main>
        <section class="hero">
            <div>
                <h1>All your links on one page.</h1>
                <p class="lead">One short link for your Instagram bio, WhatsApp status, visiting card or ad. Add your WhatsApp, website, menu, location and offers, and see what people click.</p>
                <form class="claim" action="admin/signup.php" method="get">
                    <span class="pre"><?php echo e($host); ?>/</span>
                    <input type="text" name="slug" placeholder="yourname" maxlength="60" pattern="[a-z0-9][a-z0-9\-]*[a-z0-9]" aria-label="Your link" autocapitalize="none" spellcheck="false">
                    <button class="btn primary" type="submit">Claim my link</button>
                </form>
                <p class="note">Free. No credit card. Ready in a minute.</p>
            </div>
            <div class="phone" aria-hidden="true">
                <div class="av">S</div>
                <b>Sunrise Bakery</b>
                <small>Fresh bread every morning</small>
                <div class="soc">
                    <?php foreach (['instagram', 'facebook', 'youtube', 'tiktok', 'snapchat'] as $app): $c = link_icon_color($app); ?>
                        <span style="--b:<?php echo e($c); ?>;--o:<?php echo e(link_on_color($c)); ?>" data-b="<?php echo e($app); ?>"><?php echo link_icon_svg($app, 18); ?></span>
                    <?php endforeach; ?>
                </div>
                <?php foreach ([['whatsapp', 'Order on WhatsApp', true], ['googlemaps', 'Find the shop', false], ['telegram', 'Daily offers', false], ['link', 'Birthday cakes', false]] as [$app, $label, $hl]): $c = link_icon_color($app); ?>
                    <div class="ln<?php echo $hl ? ' hl' : ''; ?>">
                        <span class="ic"<?php if ($c !== ''): ?> style="--b:<?php echo e($c); ?>;--o:<?php echo e(link_on_color($c)); ?>" data-b="<?php echo e($app); ?>"<?php endif; ?>><?php echo link_icon_svg($app, 16); ?></span>
                        <?php echo e($label); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="features">
            <div class="f"><h3>40+ app icons</h3><p>WhatsApp, Instagram, Facebook, YouTube, TikTok, Telegram, Snapchat, Google Maps and many more, in their own colours. Paste a link and the right icon appears.</p></div>
            <div class="f"><h3>Your style, fast pages</h3><p>Dark, light or gradient themes, any brand colour, your logo, a cover banner and image cards. Photos are shrunk automatically, so pages open fast on mobile data.</p></div>
            <div class="f"><h3>Click stats</h3><p>See views, clicks per link, where visitors came from and which devices they use. Bots and link previews are left out.</p></div>
            <div class="f"><h3>QR code included</h3><p>Download a print-ready QR code for menus, shop counters, flyers and visiting cards.</p></div>
            <div class="f"><h3>Schedule offers</h3><p>Show a link from a start time and hide it after an end time, so limited offers switch on and off by themselves.</p></div>
            <div class="f"><h3>Private by design</h3><p>No ad trackers on your page. Visitor IPs are forgotten after a day.</p></div>
        </section>
    </main>
<?php else: ?>
    <main class="plain">
        <div>
            <h1 style="font-size:28px;"><?php echo e($name); ?></h1>
            <p class="lead" style="margin:0 auto;">Open a short link to see a page of links.</p>
        </div>
    </main>
<?php endif; ?>

    <footer>
        <span>© <?php echo date('Y'); ?> <?php echo e($name); ?></span>
        <?php if ($brandText !== ''): ?>
            <span><?php if ($brandUrl !== ''): ?><a href="<?php echo e($brandUrl); ?>" rel="noopener"><?php echo e($brandText); ?></a><?php else: ?><?php echo e($brandText); ?><?php endif; ?></span>
        <?php endif; ?>
    </footer>
</div>
</body>
</html>
