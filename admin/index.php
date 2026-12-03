<?php
// admin/index.php
// Link pages: one short link (/<slug>) that opens a page with many links,
// each with its own image, title, description, order, schedule and click count.
require_once __DIR__ . '/../app/bootstrap.php';
$currentUser = require_login();
$isAdmin = $currentUser['role'] === 'admin';
$pdo = db();
$TP = t('pages');
$TI = t('items');
$TE = t('events');

$action = (string) ($_GET['action'] ?? 'list');
$pageId = (int) ($_GET['id'] ?? 0);
$itemId = (int) ($_GET['item'] ?? 0);

/** A page the signed-in user may edit: their own, or any page for the admin. */
function links_find_page(PDO $pdo, $id)
{
    global $currentUser, $isAdmin;
    if ($isAdmin) {
        $stmt = $pdo->prepare("SELECT * FROM " . t('pages') . " WHERE id = ?");
        $stmt->execute([(int) $id]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM " . t('pages') . " WHERE id = ? AND user_id = ?");
        $stmt->execute([(int) $id, (int) $currentUser['id']]);
    }
    return $stmt->fetch() ?: null;
}

/** Pages this user owns, and whether they may create another one. */
function links_page_quota(PDO $pdo)
{
    global $currentUser, $isAdmin;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM " . t('pages') . " WHERE user_id = ?");
    $stmt->execute([(int) $currentUser['id']]);
    $count = (int) $stmt->fetchColumn();
    $max = user_limit($currentUser, 'pages');
    return [$count, $max, $max <= 0 || $count < $max];
}

/** Links on a page (headings don't count), the limit, and whether one more fits. */
function links_link_quota(PDO $pdo, $pageId)
{
    global $currentUser;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM " . t('items') . " WHERE page_id = ? AND style <> 'header'");
    $stmt->execute([(int) $pageId]);
    $count = (int) $stmt->fetchColumn();
    $max = user_limit($currentUser, 'links');
    return [$count, $max, $max <= 0 || $count < $max];
}

function links_find_item(PDO $pdo, $pageId, $itemId)
{
    $stmt = $pdo->prepare("SELECT * FROM " . t('items') . " WHERE id = ? AND page_id = ?");
    $stmt->execute([(int) $itemId, (int) $pageId]);
    return $stmt->fetch() ?: null;
}

/** "2026-12-01T10:00" from a datetime-local input -> "2026-12-01 10:00:00", or null. */
function links_datetime($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    $ts = strtotime($value);
    return $ts ? date('Y-m-d H:i:s', $ts) : null;
}

function links_datetime_input($value)
{
    return $value ? date('Y-m-d\TH:i', strtotime($value)) : '';
}

function links_redirect($url)
{
    redirect($url);
}

/* --------------------------------------------------------------------------
 * Changes (all POST, CSRF-checked by require_login)
 * ------------------------------------------------------------------------ */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $op = (string) ($_POST['op'] ?? '');

    if ($op === 'save_page') {
        $existing = $pageId > 0 ? links_find_page($pdo, $pageId) : null;
        $title = mb_substr(clean($_POST['title'] ?? ''), 0, 120);
        $bio = mb_substr(clean($_POST['bio'] ?? ''), 0, 400);
        $slug = strtolower(clean($_POST['slug'] ?? ''));
        if ($slug === '') {
            $slug = substr(slugify($title), 0, 60);
        }
        $theme = array_key_exists($_POST['theme'] ?? '', link_themes()) ? $_POST['theme'] : 'dark';
        $shape = array_key_exists($_POST['button_shape'] ?? '', link_button_shapes()) ? $_POST['button_shape'] : 'rounded';
        $accent = link_accent($_POST['accent'] ?? '');
        $iconStyle = array_key_exists($_POST['icon_style'] ?? '', link_icon_styles()) ? $_POST['icon_style'] : 'brand';
        $showShare = isset($_POST['show_share']) ? 1 : 0;
        $showBranding = isset($_POST['show_branding']) ? 1 : 0;
        if (!$isAdmin && setting('users_can_hide_branding') !== '1') {
            $showBranding = 1;
        }
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        $error = '';
        if (!$existing && !links_page_quota($pdo)[2]) {
            $max = links_page_quota($pdo)[1];
            flash_error($max === 1 ? 'Your account has one link page. Edit it below.' : 'You have reached the limit of ' . $max . ' pages on this site.');
            links_redirect('index.php');
        }
        if ($pageId > 0 && !$existing) {
            links_redirect('index.php');
        }
        if ($title === '') {
            $error = 'Please enter a page name.';
        } elseif (!link_slug_valid($slug) || link_slug_reserved($slug)) {
            $error = 'The short link can only use lowercase letters, numbers and dashes (2 to 60 characters), and can\'t be a reserved word like "admin".';
        } else {
            $taken = $pdo->prepare("SELECT id FROM $TP WHERE slug = ? AND id <> ?");
            $taken->execute([$slug, $pageId]);
            if ($taken->fetchColumn()) {
                $error = 'The short link "' . $slug . '" is already used by another page.';
            }
        }
        if ($error !== '') {
            flash_error($error);
            links_redirect('index.php?action=page' . ($pageId ? '&id=' . $pageId : ''));
        }

        $avatar = replace_upload('avatar', 'pages', $existing['avatar'] ?? '', 400, 400);
        $cover = replace_upload('cover', 'pages', $existing['cover'] ?? '', 1600, 900);

        if ($existing && $existing['slug'] !== $slug && setting('home_page') === $existing['slug']) {
            setting_save('home_page', $slug);
        }
        if ($existing) {
            $pdo->prepare("UPDATE $TP SET slug=?, title=?, bio=?, avatar=?, cover=?, theme=?, accent=?, button_shape=?, icon_style=?, show_share=?, show_branding=?, is_active=? WHERE id=?")
                ->execute([$slug, $title, $bio, $avatar, $cover, $theme, $accent, $shape, $iconStyle, $showShare, $showBranding, $isActive, $pageId]);
        } else {
            $pdo->prepare("INSERT INTO $TP (user_id, slug, title, bio, avatar, cover, theme, accent, button_shape, icon_style, show_share, show_branding, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([(int) $currentUser['id'], $slug, $title, $bio, $avatar, $cover, $theme, $accent, $shape, $iconStyle, $showShare, $showBranding, $isActive]);
            $pageId = (int) $pdo->lastInsertId();
        }
        links_redirect('index.php?action=' . ($existing ? 'page' : 'links') . '&id=' . $pageId . '&msg=' . ($existing ? 'saved' : 'created'));
    }

    $page = links_find_page($pdo, $pageId);
    if (!$page) {
        links_redirect('index.php');
    }

    if ($op === 'delete_page') {
        link_delete_page($page);
        links_redirect('index.php?msg=deleted');
    }

    if ($op === 'remove_page_image') {
        $field = ($_POST['field'] ?? '') === 'cover' ? 'cover' : 'avatar';
        delete_upload((string) $page[$field]);
        $pdo->prepare("UPDATE $TP SET $field = '' WHERE id = ?")->execute([$pageId]);
        links_redirect('index.php?action=page&id=' . $pageId);
    }

    if ($op === 'save_item') {
        $item = $itemId > 0 ? links_find_item($pdo, $pageId, $itemId) : null;
        $style = array_key_exists($_POST['style'] ?? '', link_item_styles()) ? $_POST['style'] : 'button';
        $title = mb_substr(clean($_POST['title'] ?? ''), 0, 150);
        $description = mb_substr(clean($_POST['description'] ?? ''), 0, 400);
        $rawUrl = clean($_POST['url'] ?? '');
        $url = $style === 'header' ? '' : link_normalize_url($rawUrl);
        $highlight = isset($_POST['highlight']) ? 1 : 0;
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $startsAt = links_datetime($_POST['starts_at'] ?? '');
        $endsAt = links_datetime($_POST['ends_at'] ?? '');

        $back = 'index.php?action=item&id=' . $pageId . ($item ? '&item=' . $itemId : '');
        if (!$item && $style !== 'header') {
            [, $maxLinks, $canAdd] = links_link_quota($pdo, $pageId);
            if (!$canAdd) {
                flash_error('This page has reached its limit of ' . $maxLinks . ' links. Delete a link to add a new one.');
                links_redirect('index.php?action=links&id=' . $pageId);
            }
        }
        if ($style !== 'social' && $title === '') {
            flash_error('Please enter a title.');
            links_redirect($back);
        }
        if ($style !== 'header' && $url === '') {
            flash_error('The link must be a web address (https://...), a mailto: email or a tel: phone number.');
            links_redirect($back);
        }
        if ($startsAt && $endsAt && $endsAt <= $startsAt) {
            flash_error('The end time must be after the start time.');
            links_redirect($back);
        }

        $image = $style === 'header' || $style === 'social' ? (string) ($item['image'] ?? '') : replace_upload('image', 'items', $item['image'] ?? '', $style === 'card' ? 1200 : 400, $style === 'card' ? 1200 : 400);

        if ($item) {
            $pdo->prepare("UPDATE $TI SET style=?, title=?, description=?, url=?, image=?, highlight=?, is_active=?, starts_at=?, ends_at=? WHERE id=? AND page_id=?")
                ->execute([$style, $title, $description, $url, $image, $highlight, $isActive, $startsAt, $endsAt, $itemId, $pageId]);
        } else {
            $next = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 10 FROM $TI WHERE page_id = ?");
            $next->execute([$pageId]);
            $pdo->prepare("INSERT INTO $TI (page_id, style, title, description, url, image, highlight, is_active, starts_at, ends_at, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$pageId, $style, $title, $description, $url, $image, $highlight, $isActive, $startsAt, $endsAt, (int) $next->fetchColumn()]);
        }
        links_redirect('index.php?action=links&id=' . $pageId . '&msg=item_saved');
    }

    $item = links_find_item($pdo, $pageId, (int) ($_POST['item'] ?? 0));
    if (!$item) {
        links_redirect('index.php?action=links&id=' . $pageId);
    }

    if ($op === 'delete_item') {
        delete_upload((string) $item['image']);
        $pdo->prepare("DELETE FROM $TI WHERE id = ?")->execute([$item['id']]);
        links_redirect('index.php?action=links&id=' . $pageId . '&msg=item_deleted');
    }

    if ($op === 'remove_item_image') {
        delete_upload((string) $item['image']);
        $pdo->prepare("UPDATE $TI SET image = '' WHERE id = ?")->execute([$item['id']]);
        links_redirect('index.php?action=item&id=' . $pageId . '&item=' . $item['id']);
    }

    if ($op === 'toggle_item') {
        $pdo->prepare("UPDATE $TI SET is_active = 1 - is_active WHERE id = ?")->execute([$item['id']]);
        links_redirect('index.php?action=links&id=' . $pageId);
    }

    if ($op === 'move_item') {
        // Renumber in steps of 10, swapping this item with its neighbour.
        $stmt = $pdo->prepare("SELECT id FROM $TI WHERE page_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$pageId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $pos = array_search((int) $item['id'], $ids, true);
        $to = ($_POST['dir'] ?? '') === 'up' ? $pos - 1 : $pos + 1;
        if ($pos !== false && $to >= 0 && $to < count($ids)) {
            [$ids[$pos], $ids[$to]] = [$ids[$to], $ids[$pos]];
        }
        $set = $pdo->prepare("UPDATE $TI SET sort_order = ? WHERE id = ?");
        foreach ($ids as $i => $id) {
            $set->execute([($i + 1) * 10, $id]);
        }
        links_redirect('index.php?action=links&id=' . $pageId . '#items');
    }

    links_redirect('index.php');
}

/* --------------------------------------------------------------------------
 * Data for the screens
 * ------------------------------------------------------------------------ */

if (!$isAdmin && $pageId === 0 && in_array($action, ['stats', 'links'], true)) {
    $first = $pdo->prepare("SELECT id FROM $TP WHERE user_id = ? ORDER BY id LIMIT 1");
    $first->execute([(int) $currentUser['id']]);
    $pageId = (int) $first->fetchColumn();
}
$page = $pageId > 0 ? links_find_page($pdo, $pageId) : null;
if ((in_array($action, ['item', 'stats', 'links'], true) || ($action === 'page' && $pageId > 0)) && !$page) {
    links_redirect('index.php');
}
$item = ($action === 'item' && $itemId > 0) ? links_find_item($pdo, $pageId, $itemId) : null;
$linkQuota = $page ? links_link_quota($pdo, $page['id']) : [0, 0, true];

// A normal user with one page (the usual case) goes straight to it.
if ($action === 'list' && !$isAdmin) {
    $own = $pdo->prepare("SELECT id FROM $TP WHERE user_id = ? ORDER BY id");
    $own->execute([(int) $currentUser['id']]);
    $ownIds = $own->fetchAll(PDO::FETCH_COLUMN);
    if (count($ownIds) === 0) {
        links_redirect('index.php?action=page');
    }
    if (count($ownIds) === 1 && !links_page_quota($pdo)[2]) {
        $m = (string) ($_GET['msg'] ?? '');
        links_redirect('index.php?action=links&id=' . (int) $ownIds[0] . ($m !== '' ? '&msg=' . rawurlencode($m) : ''));
    }
}
if ($action === 'page' && !$page && !links_page_quota($pdo)[2]) {
    links_redirect('index.php');
}
if ($action === 'item' && !$item && !$linkQuota[2]) {
    flash_error('This page has reached its limit of ' . $linkQuota[1] . ' links. Delete a link to add a new one.');
    links_redirect('index.php?action=links&id=' . (int) $page['id']);
}

$msg = (string) ($_GET['msg'] ?? '');
$messages = [
    'saved' => 'Page saved.',
    'created' => 'Your page is ready. Add your first links below.',
    'deleted' => 'Page deleted.',
    'item_saved' => 'Link saved.',
    'item_deleted' => 'Link deleted.',
];

if ($action === 'list') {
    $pagesSql = "
        SELECT p.*, u.email AS owner_email, u.username AS owner_name,
               (SELECT COUNT(*) FROM $TI i WHERE i.page_id = p.id AND i.style <> 'header') AS link_count,
               (SELECT COUNT(*) FROM $TE v WHERE v.page_id = p.id AND v.event = 'view' AND v.created_at > NOW() - INTERVAL 30 DAY) AS views_30,
               (SELECT COUNT(*) FROM $TE c WHERE c.page_id = p.id AND c.event = 'click' AND c.created_at > NOW() - INTERVAL 30 DAY) AS clicks_30
        FROM $TP p
        LEFT JOIN " . t('users') . " u ON u.id = p.user_id
        " . ($isAdmin && ($_GET['mine'] ?? '') !== '1'
            ? (isset($_GET['owner']) ? 'WHERE p.user_id = ' . (int) $_GET['owner'] : '')
            : 'WHERE p.user_id = ' . (int) $currentUser['id']) . "
        ORDER BY p.id DESC";
    $pages = $pdo->query($pagesSql)->fetchAll();
}
$quota = links_page_quota($pdo);

if ($action === 'links') {
    $stmt = $pdo->prepare("
        SELECT i.*,
               (SELECT COUNT(*) FROM $TE e WHERE e.item_id = i.id AND e.event = 'click') AS clicks
        FROM $TI i
        WHERE i.page_id = ?
        ORDER BY i.sort_order ASC, i.id ASC
    ");
    $stmt->execute([$pageId]);
    $items = $stmt->fetchAll();
}

if ($action === 'stats') {
    $days = (int) ($_GET['days'] ?? 30);
    if (!in_array($days, [7, 30, 90, 365], true)) {
        $days = 30;
    }
    $since = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));

    $q = $pdo->prepare("SELECT event, COUNT(*) FROM $TE WHERE page_id = ? AND created_at >= ? GROUP BY event");
    $q->execute([$pageId, $since]);
    $totals = array_merge(['view' => 0, 'click' => 0], array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR)));

    $q = $pdo->prepare("SELECT DATE(created_at) AS d, SUM(event = 'view') AS views, SUM(event = 'click') AS clicks
        FROM $TE WHERE page_id = ? AND created_at >= ? GROUP BY DATE(created_at)");
    $q->execute([$pageId, $since]);
    $byDay = [];
    foreach ($q->fetchAll() as $row) {
        $byDay[$row['d']] = $row;
    }

    $q = $pdo->prepare("SELECT i.id, i.title, i.url, i.style, COUNT(e.id) AS clicks
        FROM $TI i
        LEFT JOIN $TE e ON e.item_id = i.id AND e.event = 'click' AND e.created_at >= ?
        WHERE i.page_id = ? AND i.style <> 'header'
        GROUP BY i.id, i.title, i.url, i.style
        ORDER BY clicks DESC, i.sort_order ASC");
    $q->execute([$since, $pageId]);
    $perItem = $q->fetchAll();

    $q = $pdo->prepare("SELECT IF(referrer = '', 'Direct / app', referrer) AS source, COUNT(*) AS n
        FROM $TE WHERE page_id = ? AND event = 'view' AND created_at >= ?
        GROUP BY source ORDER BY n DESC LIMIT 10");
    $q->execute([$pageId, $since]);
    $sources = $q->fetchAll();

    $q = $pdo->prepare("SELECT device, COUNT(*) AS n FROM $TE WHERE page_id = ? AND event = 'view' AND created_at >= ? GROUP BY device ORDER BY n DESC");
    $q->execute([$pageId, $since]);
    $devices = $q->fetchAll();
}

// Top bar: where we are. A member with one page never sees the page list.
$listCrumb = ($isAdmin || $quota[1] !== 1) ? [['Link pages', 'index.php']] : [];
$crumbs = [];
if ($action === 'list') {
    $pageTitle = 'Link pages';
} elseif ($action === 'page' && !$page) {
    $crumbs = $listCrumb;
    $pageTitle = 'New page';
} elseif ($action === 'page' || $action === 'links') {
    $crumbs = ($isAdmin || $quota[1] !== 1) ? array_merge($listCrumb, [[$page['title'], 'index.php?action=links&id=' . (int) $page['id']]]) : [];
    $pageTitle = $action === 'page' ? 'Page settings' : ($crumbs ? 'Links' : 'My links');
} elseif ($action === 'item') {
    $crumbs = array_merge($listCrumb, [[$page['title'], 'index.php?action=links&id=' . (int) $page['id']]]);
    $pageTitle = $item ? 'Edit link' : 'Add link';
} else {
    $crumbs = array_merge($listCrumb, [[$page['title'], 'index.php?action=links&id=' . (int) $page['id']]]);
    $pageTitle = 'Stats';
}
require __DIR__ . '/../app/admin_header.php';

$styles = link_item_styles();
?>

    <div class="container" style="padding-top:32px; padding-bottom:60px;">
        <?php if (isset($messages[$msg])): ?>
            <div class="alert alert-success"><?php echo e($messages[$msg]); ?></div>
        <?php endif; ?>

<?php if ($page && in_array($action, ['links', 'page', 'stats'], true) && ($isAdmin || $quota[1] !== 1)): // members with one page use the sidebar ?>
        <nav class="tabs">
            <?php foreach (['links' => 'Links', 'page' => 'Page settings', 'stats' => 'Stats'] as $tab => $tabLabel): ?>
                <a href="index.php?action=<?php echo $tab; ?>&id=<?php echo (int) $page['id']; ?>" class="<?php echo $action === $tab ? 'active' : ''; ?>"><?php echo e($tabLabel); ?></a>
            <?php endforeach; ?>
            <a href="<?php echo e(link_page_url($page['slug'])); ?>" target="_blank" rel="noopener" class="tab-out">/<?php echo e($page['slug']); ?> ↗</a>
        </nav>
<?php endif; ?>

<?php if ($action === 'list'): ?>

        <div class="admin-card">
            <div class="admin-card-header">
                <h3><?php echo $isAdmin && ($_GET['mine'] ?? '') !== '1' ? 'All link pages' : 'My link pages'; ?></h3>
                <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                    <?php if ($isAdmin): ?>
                        <a href="index.php" class="btn btn-outline-sm">All</a>
                        <a href="index.php?mine=1" class="btn btn-outline-sm">Mine</a>
                    <?php endif; ?>
                    <?php if ($quota[2]): ?>
                        <a href="index.php?action=page" class="btn btn-primary">+ New Link Page</a>
                    <?php else: ?>
                        <span class="lp-muted">Page limit reached (<?php echo (int) $quota[1]; ?>)</span>
                    <?php endif; ?>
                </div>
            </div>
            <p class="lp-muted" style="padding:14px 20px; margin:0;">
                One short link that opens a page with all your links: WhatsApp, website, Instagram, catalogues, offers and more.
                Put it in a bio, on a visiting card or in an ad. Every visit and click is counted.
            </p>

            <?php if (empty($pages)): ?>
                <p style="padding:24px;" class="lp-muted">No link pages yet. Create the first one.</p>
            <?php else: ?>
                <div class="lp-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Page</th>
                            <?php if ($isAdmin): ?><th>Owner</th><?php endif; ?>
                            <th>Short link</th>
                            <th>Links</th>
                            <th>Views (30 days)</th>
                            <th>Clicks (30 days)</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pages as $p): ?>
                            <tr>
                                <td><strong><?php echo e($p['title']); ?></strong><?php if (setting('home_page') === $p['slug']): ?> <span class="badge">Home page</span><?php endif; ?></td>
                                <?php if ($isAdmin): ?><td class="lp-muted"><?php echo e($p['owner_email'] ?: ($p['owner_name'] ?: '—')); ?></td><?php endif; ?>
                                <td><a href="<?php echo e(link_page_url($p['slug'])); ?>" target="_blank" rel="noopener" class="link-btn">/<?php echo e($p['slug']); ?> ↗</a></td>
                                <td><?php echo (int) $p['link_count']; ?></td>
                                <td><?php echo (int) $p['views_30']; ?></td>
                                <td><?php echo (int) $p['clicks_30']; ?></td>
                                <td><?php echo $p['is_active'] ? '<span class="badge">Live</span>' : '<span class="badge grey">Off</span>'; ?></td>
                                <td style="white-space:nowrap;">
                                    <a href="index.php?action=links&id=<?php echo (int) $p['id']; ?>" class="btn btn-outline-sm">Links</a>
                                    <a href="index.php?action=page&id=<?php echo (int) $p['id']; ?>" class="btn btn-outline-sm">Settings</a>
                                    <a href="index.php?action=stats&id=<?php echo (int) $p['id']; ?>" class="btn btn-outline-sm">Stats</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php endif; ?>
        </div>

<?php elseif ($action === 'page'): ?>

        <div class="admin-card">
            <div class="admin-card-header">
                <h3><?php echo $page ? 'Page settings' : 'New link page'; ?></h3>
                <?php if (!$page && ($isAdmin || $quota[1] !== 1)): ?><a href="index.php" class="btn btn-outline-sm">← All Link Pages</a><?php endif; ?>
            </div>

            <div class="lp-pad">
            <div class="<?php echo $page ? 'lp-grid' : ''; ?>">
            <form method="POST" enctype="multipart/form-data" action="index.php?action=page<?php echo $page ? '&id=' . (int) $page['id'] : ''; ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="save_page">

                <div class="form-row">
                    <div class="field">
                        <label>Page name *</label>
                        <input type="text" name="title" maxlength="120" value="<?php echo e($page['title'] ?? ''); ?>" placeholder="e.g. Sunrise Bakery" required>
                    </div>
                    <div class="field">
                        <label>Short link</label>
                        <input type="text" name="slug" maxlength="60" pattern="[a-z0-9][a-z0-9\-]*[a-z0-9]" value="<?php echo e($page['slug'] ?? ''); ?>" placeholder="e.g. sunrise-bakery">
                        <p class="form-hint"><?php echo e(site_url()); ?>/<strong>your-link</strong>. Lowercase letters, numbers and dashes. Leave empty to make it from the name.</p>
                    </div>
                </div>

                <div class="field">
                    <label>Bio / tagline</label>
                    <textarea name="bio" rows="2" maxlength="400" placeholder="e.g. Fresh bread every morning. Order on WhatsApp below."><?php echo e($page['bio'] ?? ''); ?></textarea>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label>Profile picture / logo</label>
                        <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
                        <p class="form-hint">Square image, shown as a circle.</p>
                    </div>
                    <div class="field">
                        <label>Cover banner (optional)</label>
                        <input type="file" name="cover" accept="image/jpeg,image/png,image/webp,image/gif">
                        <p class="form-hint">Wide image across the top. Also used as the preview when the link is shared.</p>
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label>Theme</label>
                        <select name="theme">
                            <?php foreach (link_themes() as $k => $label): ?>
                                <option value="<?php echo e($k); ?>" <?php echo ($page['theme'] ?? 'dark') === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>Accent colour</label>
                        <input type="color" name="accent" value="<?php echo e(link_accent($page['accent'] ?? '')); ?>" style="height:44px; padding:4px;">
                    </div>
                    <div class="field">
                        <label>Button shape</label>
                        <select name="button_shape">
                            <?php foreach (link_button_shapes() as $k => $label): ?>
                                <option value="<?php echo e($k); ?>" <?php echo ($page['button_shape'] ?? 'rounded') === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label>App icons</label>
                        <select name="icon_style">
                            <?php foreach (link_icon_styles() as $k => $label): ?>
                                <option value="<?php echo e($k); ?>" <?php echo ($page['icon_style'] ?? 'brand') === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="field" style="display:flex; gap:24px; flex-wrap:wrap;">
                    <label><input type="checkbox" name="is_active" value="1" <?php echo ($page['is_active'] ?? 1) ? 'checked' : ''; ?>> Page is live</label>
                    <label><input type="checkbox" name="show_share" value="1" <?php echo ($page['show_share'] ?? 1) ? 'checked' : ''; ?>> Show share button</label>
                    <?php if ($isAdmin || setting('users_can_hide_branding') === '1'): ?>
                    <label><input type="checkbox" name="show_branding" value="1" <?php echo ($page['show_branding'] ?? 1) ? 'checked' : ''; ?>> Show the footer credit (Settings)</label>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top:12px;"><?php echo $page ? 'Save Page' : 'Create Page and Add Links →'; ?></button>
            </form>

            <?php if ($page): ?>
                <aside>
                    <p class="lp-muted" style="margin-bottom:6px;">Images on this page</p>
                    <?php if ($page['avatar'] !== '' || $page['cover'] !== ''): ?>
                        <div style="display:flex; gap:12px; flex-wrap:wrap;">
                            <?php foreach (['avatar' => 'profile picture', 'cover' => 'cover banner'] as $field => $label): if ($page[$field] === '') continue; ?>
                                <form method="POST" class="lp-inline" action="index.php?id=<?php echo (int) $page['id']; ?>" onsubmit="return confirm('Remove the <?php echo e($label); ?>?')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="op" value="remove_page_image">
                                    <input type="hidden" name="field" value="<?php echo e($field); ?>">
                                    <img src="<?php echo e(media_url($page[$field])); ?>" alt="" class="lp-thumb" style="<?php echo $field === 'avatar' ? 'border-radius:50%;' : 'width:80px;'; ?> margin-bottom:4px;">
                                    <button type="submit" class="lp-icon-btn">Remove <?php echo e($label); ?></button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($page['avatar'] === '' && $page['cover'] === ''): ?><p class="lp-muted">No profile picture or cover yet. Upload them on the left.</p><?php endif; ?>
                </aside>
            <?php endif; ?>
            </div>
            </div>
        </div>

        <?php if ($page): ?>
            <div class="admin-card">
                <div class="admin-card-header"><h3>Delete this page</h3></div>
                <form method="POST" class="lp-pad" action="index.php?id=<?php echo (int) $page['id']; ?>" onsubmit="return confirm('Delete this page, all its links, images and stats? This cannot be undone.')">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="op" value="delete_page">
                    <p class="lp-muted" style="margin-bottom:10px;">Removes the page, its links, uploaded images and stats. The short link will stop working. To hide it for a while instead, untick "Page is live".</p>
                    <button type="submit" class="btn btn-danger-sm">Delete Page</button>
                </form>
            </div>

        <?php endif; ?>

<?php elseif ($action === 'links'): ?>

        <div class="admin-card">
            <div class="lp-share">
                <div class="lp-qr" id="lpQr"></div>
                <div style="min-width:0; flex:1;">
                    <p class="lp-muted" style="margin:0 0 6px;">Your short link<?php echo $page['is_active'] ? '' : ' <span class="badge grey">Page is off</span>'; ?></p>
                    <div class="lp-url" style="margin-bottom:12px;"><code id="lpUrl" style="font-size:15px;"><?php echo e(link_page_url($page['slug'])); ?></code></div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap;">
                        <button type="button" class="btn btn-outline-sm" id="lpCopy">Copy link</button>
                        <a href="<?php echo e(link_page_url($page['slug'])); ?>" target="_blank" rel="noopener" class="btn btn-outline-sm">Open page ↗</a>
                        <button type="button" class="btn btn-outline-sm" id="lpQrDl">Download QR (PNG)</button>
                    </div>
                    <p class="lp-muted" style="margin:10px 0 0;">Put the link in your bio, or print the QR code on menus, cards and stands.</p>
                </div>
            </div>
        </div>

        <div class="admin-card" id="items">
                <div class="admin-card-header">
                    <h3>Links on this page <span class="lp-muted" style="font-weight:400;"><?php echo (int) $linkQuota[0]; ?><?php echo $linkQuota[1] ? ' of ' . (int) $linkQuota[1] : ''; ?></span></h3>
                    <?php if ($linkQuota[2]): ?>
                        <a href="index.php?action=item&id=<?php echo (int) $page['id']; ?>" class="btn btn-primary">+ Add Link</a>
                    <?php else: ?>
                        <span class="badge warn">Link limit reached</span>
                    <?php endif; ?>
                </div>

                <?php if (empty($items)): ?>
                    <p style="padding:24px;" class="lp-muted">No links yet. Add your WhatsApp, website, Instagram, catalogue or any other link.</p>
                <?php else: ?>
                    <div class="lp-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th></th>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Clicks</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $n => $it): $live = link_item_live($it); ?>
                                <tr class="<?php echo $live ? '' : 'lp-off'; ?>">
                                    <td style="white-space:nowrap;">
                                        <?php foreach (['up' => '↑', 'down' => '↓'] as $dir => $arrow): ?>
                                            <?php if (($dir === 'up' && $n === 0) || ($dir === 'down' && $n === count($items) - 1)) continue; ?>
                                            <form method="POST" class="lp-inline" action="index.php?id=<?php echo (int) $page['id']; ?>">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="op" value="move_item">
                                                <input type="hidden" name="item" value="<?php echo (int) $it['id']; ?>">
                                                <input type="hidden" name="dir" value="<?php echo $dir; ?>">
                                                <button type="submit" class="lp-icon-btn" title="Move <?php echo $dir; ?>" aria-label="Move <?php echo $dir; ?>"><?php echo $arrow; ?></button>
                                            </form>
                                        <?php endforeach; ?>
                                    </td>
                                    <td>
                                        <?php if ($it['image'] !== '' && in_array($it['style'], ['button', 'card'], true)): ?>
                                            <img class="lp-thumb" src="<?php echo e(media_url($it['image'])); ?>" alt="">
                                        <?php elseif ($it['style'] !== 'header'): ?>
                                            <?php $ic = link_icon_name($it['url']); $icc = link_icon_color($ic); ?>
                                            <span class="lp-ico"<?php if ($icc !== ''): ?> style="background:<?php echo e($icc); ?>;color:<?php echo e(link_on_color($icc)); ?>"<?php endif; ?>><?php echo link_icon_svg($ic, 20); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo e($it['title'] !== '' ? $it['title'] : link_icon_label(link_icon_name($it['url']))); ?></strong>
                                        <?php if ((int) $it['highlight']): ?><span class="badge" style="margin-left:6px;">Highlighted</span><?php endif; ?>
                                        <?php if ($it['url'] !== ''): ?>
                                            <div class="lp-muted" style="max-width:340px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?php echo e($it['url']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="lp-muted"><?php echo e(strtok($styles[$it['style']] ?? $it['style'], '(')); ?></td>
                                    <td><?php echo $it['style'] === 'header' ? '—' : (int) $it['clicks']; ?></td>
                                    <td>
                                        <form method="POST" class="lp-inline" action="index.php?id=<?php echo (int) $page['id']; ?>">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="op" value="toggle_item">
                                            <input type="hidden" name="item" value="<?php echo (int) $it['id']; ?>">
                                            <button type="submit" class="lp-icon-btn" title="Switch on or off">
                                                <?php if (!(int) $it['is_active']): ?>Off<?php elseif (!$live): ?>Scheduled<?php else: ?>On<?php endif; ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <a href="index.php?action=item&id=<?php echo (int) $page['id']; ?>&item=<?php echo (int) $it['id']; ?>" class="btn btn-outline-sm">Edit</a>
                                        <form method="POST" class="lp-inline" action="index.php?id=<?php echo (int) $page['id']; ?>" onsubmit="return confirm('Delete this link?')">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="op" value="delete_item">
                                            <input type="hidden" name="item" value="<?php echo (int) $it['id']; ?>">
                                            <button type="submit" class="btn btn-danger-sm">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </div>


            <script src="../assets/qrcode-generator-1.4.4.js"></script>
            <script>
                (function () {
                    var url = <?php echo json_encode(link_page_url($page['slug']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                    var slug = <?php echo json_encode($page['slug']); ?>;
                    document.getElementById('lpCopy').addEventListener('click', function (ev) {
                        navigator.clipboard && navigator.clipboard.writeText(url).then(function () {
                            ev.target.textContent = 'Copied ✓';
                            setTimeout(function () { ev.target.textContent = 'Copy link'; }, 1500);
                        });
                    });

                    var qr = qrcode(0, 'M');
                    qr.addData(url);
                    qr.make();
                    function draw(px) {
                        var n = qr.getModuleCount(), quiet = 4, cell = Math.floor(px / (n + quiet * 2));
                        var size = cell * (n + quiet * 2), c = document.createElement('canvas');
                        c.width = c.height = size;
                        var ctx = c.getContext('2d');
                        ctx.fillStyle = '#fff';
                        ctx.fillRect(0, 0, size, size);
                        ctx.fillStyle = '#000';
                        for (var r = 0; r < n; r++) {
                            for (var col = 0; col < n; col++) {
                                if (qr.isDark(r, col)) ctx.fillRect((col + quiet) * cell, (r + quiet) * cell, cell, cell);
                            }
                        }
                        return c;
                    }
                    var preview = draw(200);
                    preview.style.width = preview.style.height = '120px';
                    document.getElementById('lpQr').appendChild(preview);
                    document.getElementById('lpQrDl').addEventListener('click', function () {
                        var a = document.createElement('a');
                        a.href = draw(1200).toDataURL('image/png');
                        a.download = 'qr-' + slug + '.png';
                        a.click();
                    });
                })();
            </script>

<?php elseif ($action === 'item'): ?>

        <?php $style = $item['style'] ?? 'button'; ?>
        <div class="admin-card">
            <div class="admin-card-header">
                <h3><?php echo $item ? 'Edit Link' : 'Add Link'; ?> <span class="lp-muted">on <?php echo e($page['title']); ?></span></h3>
                <a href="index.php?action=links&id=<?php echo (int) $page['id']; ?>#items" class="btn btn-outline-sm">← Back to links</a>
            </div>

            <form method="POST" enctype="multipart/form-data" class="lp-pad" action="index.php?id=<?php echo (int) $page['id']; ?>&item=<?php echo (int) ($item['id'] ?? 0); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="save_item">

                <div class="field">
                    <label>Show as</label>
                    <select name="style" id="lpStyle">
                        <?php foreach ($styles as $k => $label): ?>
                            <option value="<?php echo e($k); ?>" <?php echo $style === $k ? 'selected' : ''; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php
                $quick = [
                    ['whatsapp', 'https://wa.me/', 'Chat on WhatsApp', 'Add your number with the country code, digits only: https://wa.me/919876543210'],
                    ['instagram', 'https://instagram.com/', 'Instagram', 'Add your username after instagram.com/'],
                    ['facebook', 'https://facebook.com/', 'Facebook', 'Add your page name after facebook.com/'],
                    ['messenger', 'https://m.me/', 'Message us', 'Add your page username after m.me/'],
                    ['youtube', 'https://youtube.com/@', 'YouTube', 'Add your channel handle after @'],
                    ['tiktok', 'https://tiktok.com/@', 'TikTok', 'Add your username after @'],
                    ['x', 'https://x.com/', 'X', 'Add your username after x.com/'],
                    ['threads', 'https://threads.net/@', 'Threads', 'Add your username after @'],
                    ['telegram', 'https://t.me/', 'Telegram', 'Add your username or channel after t.me/'],
                    ['snapchat', 'https://snapchat.com/add/', 'Snapchat', 'Add your username after /add/'],
                    ['linkedin', 'https://linkedin.com/in/', 'LinkedIn', 'Add your profile name after /in/ (or use /company/ for a business page)'],
                    ['pinterest', 'https://pinterest.com/', 'Pinterest', 'Add your username after pinterest.com/'],
                    ['discord', 'https://discord.gg/', 'Join our Discord', 'Add your invite code after discord.gg/'],
                    ['spotify', 'https://open.spotify.com/', 'Listen on Spotify', 'Paste your Spotify share link'],
                    ['googlemaps', 'https://maps.app.goo.gl/', 'Find us on Google Maps', 'Paste the share link from Google Maps'],
                    ['email', 'mailto:', 'Email us', 'Add your email address after mailto:'],
                    ['phone', 'tel:+', 'Call us', 'Add your number with the country code after tel:+'],
                ];
                ?>
                <div class="field" data-hide-for="header">
                    <label>Quick add an app</label>
                    <div class="lp-apps">
                        <?php foreach ($quick as [$key, $prefix, $defTitle, $hint]): $color = link_icon_color($key); ?>
                            <button type="button" class="lp-app" title="<?php echo e(link_icon_label($key)); ?>" aria-label="<?php echo e(link_icon_label($key)); ?>"
                                data-prefix="<?php echo e($prefix); ?>" data-title="<?php echo e($defTitle); ?>" data-hint="<?php echo e($hint); ?>"
                                <?php if ($color !== ''): ?>style="background:<?php echo e($color); ?>;color:<?php echo e(link_on_color($color)); ?>"<?php endif; ?>><?php echo link_icon_svg($key, 20); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <p class="form-hint" id="lpAppHint">Pick an app to fill in the start of its link.</p>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label id="lpTitleLabel">Title *</label>
                        <input type="text" id="lpTitle" name="title" maxlength="150" value="<?php echo e($item['title'] ?? ''); ?>" placeholder="e.g. Chat on WhatsApp">
                    </div>
                    <div class="field" data-hide-for="header">
                        <label>Link *</label>
                        <input type="text" id="lpUrlInput" name="url" maxlength="1000" value="<?php echo e($item['url'] ?? ''); ?>" placeholder="https://wa.me/15551234567">
                        <p class="form-hint">Any web address, or <code>mailto:you@example.com</code> or <code>tel:+15551234567</code>. The icon is picked from the link (WhatsApp, Instagram, YouTube, Maps ...).</p>
                    </div>
                </div>

                <div class="field" data-hide-for="header social">
                    <label>Short description (optional)</label>
                    <input type="text" name="description" maxlength="400" value="<?php echo e($item['description'] ?? ''); ?>" placeholder="e.g. Replies within 10 minutes">
                </div>

                <div class="field" data-hide-for="header social">
                    <label>Image (optional)</label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
                    <p class="form-hint">Buttons show it as a small square thumbnail; featured cards show it large (16:9 works best). Without an image, buttons show an icon.</p>
                    <?php if (!empty($item['image'])): ?>
                        <div class="admin-thumb-row" style="display:flex; align-items:center; gap:10px; margin-top:8px;">
                            <img src="<?php echo e(media_url($item['image'])); ?>" alt="" class="lp-thumb" style="width:72px; height:48px;">
                            <button type="submit" form="lpRemoveImage" class="lp-icon-btn">Remove image</button>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-row" data-hide-for="header">
                    <div class="field">
                        <label>Show from (optional)</label>
                        <input type="datetime-local" name="starts_at" value="<?php echo e(links_datetime_input($item['starts_at'] ?? null)); ?>">
                    </div>
                    <div class="field">
                        <label>Hide after (optional)</label>
                        <input type="datetime-local" name="ends_at" value="<?php echo e(links_datetime_input($item['ends_at'] ?? null)); ?>">
                        <p class="form-hint">Handy for limited offers: the link appears and disappears on its own.</p>
                    </div>
                </div>

                <div class="field" style="display:flex; gap:24px; flex-wrap:wrap;">
                    <label><input type="checkbox" name="is_active" value="1" <?php echo ($item['is_active'] ?? 1) ? 'checked' : ''; ?>> Show on page</label>
                    <label data-hide-for="header social"><input type="checkbox" name="highlight" value="1" <?php echo ($item['highlight'] ?? 0) ? 'checked' : ''; ?>> Highlight (accent colour, to make it stand out)</label>
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top:12px;">Save Link</button>
            </form>

            <?php if (!empty($item['image'])): ?>
                <form method="POST" id="lpRemoveImage" action="index.php?id=<?php echo (int) $page['id']; ?>" onsubmit="return confirm('Remove this image?')">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="op" value="remove_item_image">
                    <input type="hidden" name="item" value="<?php echo (int) $item['id']; ?>">
                </form>
            <?php endif; ?>
        </div>

        <script>
            (function () {
                var select = document.getElementById('lpStyle');
                var titleLabel = document.getElementById('lpTitleLabel');
                function update() {
                    var v = select.value;
                    document.querySelectorAll('[data-hide-for]').forEach(function (el) {
                        el.style.display = el.getAttribute('data-hide-for').split(' ').indexOf(v) >= 0 ? 'none' : '';
                    });
                    titleLabel.textContent = v === 'social' ? 'Label (optional)' : (v === 'header' ? 'Heading text *' : 'Title *');
                }
                select.addEventListener('change', update);
                update();

                var urlInput = document.getElementById('lpUrlInput');
                var titleInput = document.getElementById('lpTitle');
                document.querySelectorAll('.lp-app').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        urlInput.value = btn.getAttribute('data-prefix');
                        if (select.value !== 'social' && titleInput.value.trim() === '') {
                            titleInput.value = btn.getAttribute('data-title');
                        }
                        document.getElementById('lpAppHint').textContent = btn.getAttribute('data-hint');
                        urlInput.focus();
                        urlInput.setSelectionRange(urlInput.value.length, urlInput.value.length);
                    });
                });
            })();
        </script>

<?php elseif ($action === 'stats'): ?>

        <div class="admin-card">
            <div class="admin-card-header">
                <h3>Stats: <?php echo e($page['title']); ?></h3>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <?php foreach ([7, 30, 90, 365] as $d): ?>
                        <a href="index.php?action=stats&id=<?php echo (int) $page['id']; ?>&days=<?php echo $d; ?>" class="btn <?php echo $d === $days ? 'btn-primary' : 'btn-outline-sm'; ?>"><?php echo $d === 365 ? '1 year' : $d . ' days'; ?></a>
                    <?php endforeach; ?>
                    <a href="index.php?action=links&id=<?php echo (int) $page['id']; ?>" class="btn btn-outline-sm">← Links</a>
                </div>
            </div>

            <div class="lp-kpis">
                <div class="lp-kpi"><span class="lp-muted">Page views</span><b><?php echo $totals['view']; ?></b></div>
                <div class="lp-kpi"><span class="lp-muted">Link clicks</span><b><?php echo $totals['click']; ?></b></div>
                <div class="lp-kpi"><span class="lp-muted">Click rate</span><b><?php echo $totals['view'] ? round($totals['click'] / $totals['view'] * 100) . '%' : '—'; ?></b></div>
            </div>
            <p class="lp-muted" style="padding:0 20px 16px; margin:0;">Search engines and link previews (WhatsApp, Facebook) are not counted. Visits from inside apps like Instagram often show as "Direct / app".</p>
        </div>

        <div class="admin-card">
            <div class="admin-card-header"><h3>Clicks per link</h3></div>
            <?php $maxClicks = max(1, ...array_map(function ($r) { return (int) $r['clicks']; }, $perItem ?: [['clicks' => 0]])); ?>
            <div class="lp-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Link</th><th style="width:40%;"></th><th>Clicks</th><th>Share of clicks</th></tr></thead>
                <tbody>
                    <?php foreach ($perItem as $r): ?>
                        <tr>
                            <td><strong><?php echo e($r['title'] !== '' ? $r['title'] : link_icon_label(link_icon_name($r['url']))); ?></strong></td>
                            <td><div class="lp-bar" style="width:<?php echo round((int) $r['clicks'] / $maxClicks * 100); ?>%;"></div></td>
                            <td><?php echo (int) $r['clicks']; ?></td>
                            <td><?php echo $totals['click'] ? round((int) $r['clicks'] / $totals['click'] * 100) . '%' : '—'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>

        <div class="lp-grid" style="grid-template-columns:1fr 1fr;">
            <div class="admin-card">
                <div class="admin-card-header"><h3>Where visitors came from</h3></div>
                <?php if (!$sources): ?><p class="lp-pad lp-muted">No visits yet.</p><?php else: ?>
                    <table class="admin-table"><tbody>
                        <?php foreach ($sources as $s): ?>
                            <tr><td><?php echo e($s['source']); ?></td><td style="text-align:right;"><?php echo (int) $s['n']; ?></td></tr>
                        <?php endforeach; ?>
                    </tbody></table>
                <?php endif; ?>
            </div>
            <div class="admin-card">
                <div class="admin-card-header"><h3>Devices</h3></div>
                <?php if (!$devices): ?><p class="lp-pad lp-muted">No visits yet.</p><?php else: ?>
                    <table class="admin-table"><tbody>
                        <?php foreach ($devices as $d): ?>
                            <tr><td><?php echo e(ucfirst($d['device'])); ?></td><td style="text-align:right;"><?php echo (int) $d['n']; ?> (<?php echo round((int) $d['n'] / max(1, $totals['view']) * 100); ?>%)</td></tr>
                        <?php endforeach; ?>
                    </tbody></table>
                <?php endif; ?>
            </div>
        </div>

        <div class="admin-card">
            <div class="admin-card-header"><h3>Day by day</h3></div>
            <div class="lp-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Date</th><th>Views</th><th>Clicks</th></tr></thead>
                <tbody>
                    <?php for ($i = 0; $i < min($days, 90); $i++): $d = date('Y-m-d', strtotime('-' . $i . ' days')); $row = $byDay[$d] ?? null; ?>
                        <tr>
                            <td><?php echo date('D, M j', strtotime($d)); ?></td>
                            <td><?php echo (int) ($row['views'] ?? 0); ?></td>
                            <td><?php echo (int) ($row['clicks'] ?? 0); ?></td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
            </div>
        </div>

<?php endif; ?>
    </div>
<?php require __DIR__ . '/../app/admin_footer.php'; ?>
