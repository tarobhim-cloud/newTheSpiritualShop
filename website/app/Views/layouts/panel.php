<?php
use App\Core\{App, Auth, DB};
$u = Auth::user();
$site = setting('site_name');
$n = fn(string $q, array $p = []) => (int)DB::val("SELECT COUNT(*) FROM $q", $p);
$unread = $n('notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']]);
if ($area === 'admin') {
    $root = 'admin';
    $menu = [
        '' => [['Dashboard', 'admin', 'speedometer2'], ['Notifications', 'admin/notifications', 'bell', $unread], ['Reports and analytics', 'admin/reports', 'graph-up']],
        'Sales' => [['Orders', 'admin/orders', 'bag-check', $n("orders WHERE status = 'paid'")], ['Pooja bookings', 'admin/bookings', 'calendar2-heart', $n("pandit_bookings WHERE status = 'rejected'")], ['Payments', 'admin/payments', 'credit-card'], ['Refunds', 'admin/refunds', 'arrow-counterclockwise', $n("refunds WHERE status = 'requested'")], ['Coupons', 'admin/manage/coupons', 'tag']],
        'Catalogue' => [['Products', 'admin/products', 'box-seam'], ['Add new product', 'admin/products/new', 'plus-circle'], ['Categories', 'admin/manage/categories', 'diagram-3'], ['Inventory', 'admin/inventory', 'boxes'], ['Import products', 'admin/products/import', 'filetype-csv'], ['Download permissions', 'admin/downloads', 'cloud-arrow-down'], ['Delivery PIN codes', 'admin/manage/pincodes', 'truck']],
        'Pandit Ji' => [['Pandits', 'admin/pandits', 'person-badge', $n("pandits WHERE status IN ('pending','under_review')")], ['Add new pandit', 'admin/pandits/new', 'person-plus'], ['Pooja services', 'admin/manage/services', 'fire'], ['Pandit categories', 'admin/manage/pandit-categories', 'diagram-2'], ['Commission rules', 'admin/manage/commission-rules', 'percent'], ['Commission records', 'admin/commissions', 'receipt'], ['Payouts', 'admin/payouts', 'cash-stack'], ['Announcement', 'admin/announce', 'megaphone']],
        'People' => [['Customers', 'admin/customers', 'people'], ['Reviews', 'admin/reviews', 'star', $n("reviews WHERE status = 'pending'")], ['Enquiries', 'admin/messages', 'envelope', $n("contact_messages WHERE status = 'new'")], ['Support requests', 'admin/tickets', 'chat-dots', $n("support_tickets WHERE status = 'open'")], ['Subscribers', 'admin/subscribers', 'envelope-heart']],
        'Website' => [['Homepage banners', 'admin/manage/banners', 'images'], ['Homepage sections', 'admin/manage/home-sections', 'layout-text-window'], ['Pages and policies', 'admin/pages', 'file-text'], ['FAQ', 'admin/manage/faqs', 'question-circle']],
        'Settings' => [['Payment gateway', 'admin/payment-gateway', 'shield-lock'], ['Website settings', 'admin/settings', 'gear'], ['My account', 'admin/profile', 'person'], ['Audit log', 'admin/audit', 'clock-history']],
    ];
} elseif ($area === 'pandit') {
    $root = 'pandit';
    $menu = [
        '' => [['Dashboard', 'pandit', 'speedometer2'], ['Notifications', 'pandit/notifications', 'bell', $unread]],
        'Bookings' => [['Booking requests', 'pandit/bookings?view=requests', 'bell', $n("pandit_bookings WHERE pandit_id = ? AND status = 'booking_requested'", [$me['id']])], ['Upcoming', 'pandit/bookings?view=upcoming', 'calendar2-check'], ['Completed', 'pandit/bookings?view=completed', 'check2-circle'], ['All bookings', 'pandit/bookings', 'calendar2-week'], ['Customer details', 'pandit/customers', 'people']],
        'My work' => [['Availability calendar', 'pandit/availability', 'calendar3'], ['Services and charges', 'pandit/services', 'fire'], ['Reviews', 'pandit/reviews', 'star']],
        'Money' => [['Earnings', 'pandit/earnings', 'cash-stack'], ['Payout history', 'pandit/payouts', 'bank']],
        'Account' => [['My profile', 'pandit/profile', 'person'], ['Documents', 'pandit/documents', 'file-earmark-check']],
    ];
} else {
    $root = 'account';
    $menu = [
        '' => [['Dashboard', 'account', 'speedometer2'], ['Notifications', 'account/notifications', 'bell', $unread]],
        'Shopping' => [['My orders', 'account/orders', 'bag-check'], ['My downloads', 'account/downloads', 'cloud-arrow-down'], ['My wishlist', 'account/wishlist', 'heart'], ['My payments', 'account/payments', 'credit-card']],
        'Pandit Ji' => [['My pooja bookings', 'account/bookings', 'calendar2-heart'], ['Book a Pandit', 'book-pandit', 'plus-circle']],
        'Account' => [['My profile', 'account/profile', 'person'], ['My addresses', 'account/addresses', 'geo-alt'], ['My reviews', 'account/reviews', 'star'], ['Help and support', 'account/support', 'chat-dots']],
    ];
}
// The longest menu link that matches the page is the current one.
$here = trim(App::$path, '/');
$best = '';
foreach ($menu as $g) {
    foreach ($g as $m) {
        [$p, $q] = array_pad(explode('?', $m[1]), 2, '');
        $hit = $q !== '' ? $here === $p && $q === 'view=' . get('view') : ($here === $p || ($p !== $root && str_starts_with($here . '/', $p . '/')));
        if ($hit && strlen($m[1]) > strlen($best)) { $best = $m[1]; }
    }
}
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title><?= e($title) ?> | <?= e($site) ?></title>
<link rel="icon" href="<?= asset('assets/img/favicon.png') ?>"><link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap.min.css') ?>"><link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons.min.css') ?>"><link rel="stylesheet" href="<?= asset('assets/css/fonts.css') ?>"><link rel="stylesheet" href="<?= asset('assets/css/site.css') ?>"><link rel="stylesheet" href="<?= asset('assets/css/panel.css') ?>">
</head>
<body class="panel" data-base="<?= e(base_path()) ?>">
<a class="skip" href="#main">Skip to content</a>
<div class="shell">
<nav class="side" aria-label="Dashboard">
  <a class="logo" href="<?= url($root) ?>"><img src="<?= asset(setting('logo', 'assets/img/logo.webp')) ?>" alt="<?= e($site) ?>" width="480" height="380"></a>
  <?php foreach ($menu as $g => $items): if ($g): ?><div class="grp"><?= e($g) ?></div><?php endif; foreach ($items as $m): ?><a class="item<?= $m[1] === $best ? ' on' : '' ?>" href="<?= url($m[1]) ?>"<?= $m[1] === $best ? ' aria-current="page"' : '' ?>><?= icon($m[2]) ?><?= e($m[0]) ?><?php if (!empty($m[3])): ?><b><?= $m[3] ?></b><?php endif ?></a><?php endforeach; endforeach ?>
</nav>
<div>
  <header class="top"><button type="button" class="btn btn-line btn-sm side-toggle" aria-label="Open menu"><?= icon('list') ?></button><strong><?= e($u['name']) ?></strong><span class="sp"></span><a href="<?= url() ?>"><?= icon('shop') ?> <span class="d-none d-sm-inline">View website</span></a><form method="post" action="<?= url('logout') ?>"><?= csrf() ?><button class="btn btn-line btn-sm">Log out</button></form></header>
  <main class="main" id="main">
    <?= partial('parts/flash') ?>
    <?php if ($area === 'pandit' && $me['status'] !== 'approved'): ?><div class="alert alert-info"><strong>Profile status: <?= e(label($me['status'])) ?>.</strong> <?= e(['pending' => 'We have your application and will check it soon.', 'under_review' => 'Our team is checking your details.', 'rejected' => 'Please update your details or call us.', 'suspended' => 'Please call us about your profile.'][$me['status']] ?? '') ?> <?= e($me['status_note']) ?></div><?php endif ?>
    <?= $content ?>
  </main>
</div>
</div>
<script src="<?= asset('assets/vendor/bootstrap.bundle.min.js') ?>" defer></script><script src="<?= asset('assets/js/site.js') ?>" defer></script><script src="<?= asset('assets/js/panel.js') ?>" defer></script>
</body></html>
