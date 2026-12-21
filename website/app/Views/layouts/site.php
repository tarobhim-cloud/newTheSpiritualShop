<?php
use App\Core\Auth;
use App\Services\{Cart, Catalog};
$site = setting('site_name', 'The Spiritual Shop');
$t = !empty($full_title) ? $title : "$title | $site";
$desc = trim(preg_replace('/\s+/', ' ', strip_tags((string)($description ?? '')))) ?: setting('seo_description');
$canon = abs_url($canonical ?? ltrim(App\Core\App::$path, '/'));
$og = abs_url(($og_image ?? '') ?: setting('og_image', 'assets/img/og.jpg'));
$u = Auth::user();
$cart = Cart::count();
$main = Catalog::children(null);
$logo = setting('logo', 'assets/img/logo.webp');
$phone = setting('phone');
$path = App\Core\App::$path;
$on = fn(string $p) => str_starts_with($path, $p) ? ' on' : '';
$pandit = [['Find a Pandit', 'find-pandit'], ['Browse pooja services', 'pooja-services'], ['Popular poojas', 'pandit-ji#popular'], ['Book a Pandit', 'book-pandit'], ['Become a Pandit', 'pandit/register'], ['Pandit login', 'pandit/login']];
$gift = array_filter([['Festival collection', 'festival'], ['Birthday and party', 'party'], ['Spiritual gifts', 'gifts']], fn($g) => setting('collection_' . $g[1]));
?>
<!DOCTYPE html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($t) ?></title>
<meta name="description" content="<?= e(mb_substr($desc, 0, 300)) ?>">
<?php if (!empty($noindex) || setting('seo_index', '1') !== '1'): ?><meta name="robots" content="noindex, follow"><?php else: ?><link rel="canonical" href="<?= e($canon) ?>"><?php endif ?>
<?php if ($g = setting('google_verify')): ?><meta name="google-site-verification" content="<?= e($g) ?>"><?php endif ?>
<meta property="og:site_name" content="<?= e($site) ?>"><meta property="og:type" content="<?= isset($p['selling_price']) ? 'product' : 'website' ?>"><meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e(mb_substr($desc, 0, 200)) ?>"><meta property="og:url" content="<?= e($canon) ?>"><meta property="og:image" content="<?= e($og) ?>">
<meta name="twitter:card" content="summary_large_image"><meta name="theme-color" content="#8B1A1A">
<link rel="icon" href="<?= asset('assets/img/favicon.png') ?>">
<link rel="preload" href="<?= url('assets/fonts/mukta-400-latin.woff2') ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap.min.css') ?>"><link rel="stylesheet" href="<?= asset('assets/vendor/bootstrap-icons.min.css') ?>"><link rel="stylesheet" href="<?= asset('assets/css/fonts.css') ?>"><link rel="stylesheet" href="<?= asset('assets/css/site.css') ?>">
<script type="application/ld+json" nonce="<?= nonce() ?>"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $site, 'url' => abs_url(), 'logo' => abs_url('assets/img/logo.png'), 'founder' => ['@type' => 'Person', 'name' => setting('founder')], 'contactPoint' => ['@type' => 'ContactPoint', 'telephone' => '+91-' . $phone, 'contactType' => 'customer service', 'areaServed' => 'IN'], 'sameAs' => array_values(array_filter([setting('facebook'), setting('instagram'), setting('youtube'), setting('linkedin')]))], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php if (!empty($crumbs)): $n = 1; ?><script type="application/ld+json" nonce="<?= nonce() ?>"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(function ($c) use (&$n, $canon) { return ['@type' => 'ListItem', 'position' => $n++, 'name' => $c[0], 'item' => $c[1] !== '' ? abs_url($c[1]) : $canon]; }, array_merge([['Home', '/']], $crumbs))], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif ?>
</head>
<body data-base="<?= e(base_path()) ?>">
<a class="skip" href="#main">Skip to content</a>
<?php if ($a = setting('announcement')): ?><div class="announce"><?= e($a) ?></div><?php endif ?>
<header class="head"><div class="container head-row">
  <a class="brand" href="<?= url() ?>"><img src="<?= asset($logo) ?>" width="480" height="380" alt="<?= e($site) ?>, home"></a>
  <form class="search" action="<?= url('shop') ?>" role="search"><input type="search" name="q" value="<?= e(get('q')) ?>" placeholder="Diya, havan kund, tulsi…" aria-label="Search products"><button aria-label="Search"><?= icon('search') ?></button></form>
  <div class="tools">
    <a class="tool tool-wide" href="tel:+91<?= e($phone) ?>"><?= icon('telephone') ?>Call us</a>
    <a class="tool" href="<?= url($u ? Auth::home($u['role']) : 'login') ?>"><?= icon('person') ?><?= $u ? 'Account' : 'Login' ?></a>
    <?php if (!Auth::id() || Auth::is('customer')): ?><a class="tool" href="<?= url('account/wishlist') ?>"><?= icon('heart') ?>Wishlist</a><?php endif ?>
    <a class="tool" href="<?= url('cart') ?>"><?= icon('bag') ?>Cart<b class="js-count"<?= $cart ? '' : ' hidden' ?>><?= $cart ?></b></a>
  </div>
</div></header>
<nav class="mainnav" aria-label="Main"><div class="container">
  <button class="nav-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#menu"><?= icon('list') ?> Menu</button>
  <a class="nav-toggle text-decoration-none" href="<?= url('book-pandit') ?>">Book Pandit Ji</a>
  <ul class="nav menu">
    <li><a class="nav-link<?= $path === '/' ? ' on' : '' ?>" href="<?= url() ?>">Home</a></li>
    <li class="dropdown"><a class="nav-link dropdown-toggle<?= $on('/shop') . $on('/category') ?>" href="<?= url('shop') ?>" data-bs-toggle="dropdown" aria-expanded="false">Shop</a><ul class="dropdown-menu"><li><a class="dropdown-item fw-bold" href="<?= url('shop') ?>">All products</a></li><?php foreach ($main as $c): ?><li><a class="dropdown-item" href="<?= url('category/' . $c['slug']) ?>"><?= e($c['name']) ?></a></li><?php endforeach ?><li><hr class="dropdown-divider"></li><li><a class="dropdown-item" href="<?= url('categories') ?>">All categories</a></li><li><a class="dropdown-item" href="<?= url('build-kit') ?>">Build your own kit</a></li></ul></li>
    <?php $first = reset($main); if ($first): ?><li><a class="nav-link<?= $path === '/category/' . $first['slug'] ? ' on' : '' ?>" href="<?= url('category/' . $first['slug']) ?>"><?= e($first['name']) ?></a></li><?php endif ?>
    <li class="dropdown"><a class="nav-link dropdown-toggle<?= $on('/pandit') . $on('/find-pandit') . $on('/pooja-services') . $on('/book-pandit') ?>" href="<?= url('pandit-ji') ?>" data-bs-toggle="dropdown" aria-expanded="false">Pandit Ji</a><ul class="dropdown-menu"><li><a class="dropdown-item fw-bold" href="<?= url('pandit-ji') ?>">Pandit Ji home</a></li><?php foreach ($pandit as [$n1, $l]): ?><li><a class="dropdown-item" href="<?= url($l) ?>"><?= e($n1) ?></a></li><?php endforeach ?></ul></li>
    <?php if (setting('collection_plants')): ?><li><a class="nav-link" href="<?= url('collections/plants') ?>">Plants</a></li><?php endif ?>
    <?php if ($gift): ?><li class="dropdown"><a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown" aria-expanded="false">Gifts and celebration</a><ul class="dropdown-menu"><?php foreach ($gift as [$n1, $l]): ?><li><a class="dropdown-item" href="<?= url('collections/' . $l) ?>"><?= e($n1) ?></a></li><?php endforeach ?></ul></li><?php endif ?>
    <li><a class="nav-link<?= $on('/about') ?>" href="<?= url('about') ?>">About us</a></li>
    <li><a class="nav-link<?= $on('/contact') ?>" href="<?= url('contact') ?>">Contact</a></li>
  </ul>
</div></nav>
<div class="offcanvas offcanvas-start" tabindex="-1" id="menu" aria-label="Menu"><div class="offcanvas-header"><strong class="h3 m-0">Menu</strong><button class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button></div><div class="offcanvas-body pt-0">
  <a href="<?= url() ?>">Home</a><a href="<?= url('shop') ?>">Shop</a><?php foreach ($main as $c): ?><a class="sub" href="<?= url('category/' . $c['slug']) ?>"><?= e($c['name']) ?></a><?php endforeach ?><a class="sub" href="<?= url('build-kit') ?>">Build your own kit</a>
  <a href="<?= url('pandit-ji') ?>">Pandit Ji</a><?php foreach ($pandit as [$n1, $l]): ?><a class="sub" href="<?= url($l) ?>"><?= e($n1) ?></a><?php endforeach ?>
  <a href="<?= url('panchang') ?>">Panchang</a><a href="<?= url('track-order') ?>">Track order</a><a href="<?= url('about') ?>">About us</a><a href="<?= url('contact') ?>">Contact</a><a href="tel:+91<?= e($phone) ?>">Call <?= e($phone) ?></a>
</div></div>
<?php if (!empty($home)): ?><div class="today"><div class="container" id="js-today"><span>&nbsp;</span></div></div><?php endif ?>
<main id="main">
<?php if (!empty($crumbs)): ?><nav class="container crumbs" aria-label="Breadcrumb"><a href="<?= url() ?>">Home</a><?php foreach ($crumbs as [$n1, $l]): ?><span>/</span><?php if ($l !== ''): ?><a href="<?= url($l) ?>"><?= e($n1) ?></a><?php else: ?><?= e($n1) ?><?php endif; endforeach ?></nav><?php endif ?>
<?= partial('parts/flash') ?>
<?= $content ?>
</main>
<footer class="foot"><div class="container">
  <div class="foot-grid">
    <div><a class="logo-panel" href="<?= url() ?>"><img src="<?= asset($logo) ?>" width="480" height="380" alt="<?= e($site) ?>" loading="lazy"></a><p class="mt-3 mb-0"><?= e(setting('tagline')) ?></p>
      <div class="social"><?php foreach (['facebook', 'instagram', 'youtube', 'linkedin'] as $s): if ($l = setting($s)): ?><a href="<?= e($l) ?>" rel="noopener" target="_blank" aria-label="<?= ucfirst($s) ?>"><?= icon($s) ?></a><?php endif; endforeach ?><a href="<?= e(wa_link(setting('whatsapp', $phone))) ?>" rel="noopener" target="_blank" aria-label="WhatsApp"><?= icon('whatsapp') ?></a></div></div>
    <div><h2>Shop</h2><ul><?php foreach (array_slice($main, 0, 8) as $c): ?><li><a href="<?= url('category/' . $c['slug']) ?>"><?= e($c['name']) ?></a></li><?php endforeach ?></ul></div>
    <div><h2>Help</h2><ul><li><a href="<?= url('track-order') ?>">Track order</a></li><li><a href="<?= url('faq') ?>">FAQ</a></li><li><a href="<?= url('page/shipping-delivery-policy') ?>">Shipping and delivery</a></li><li><a href="<?= url('page/refund-cancellation-policy') ?>">Refund and cancellation</a></li><li><a href="<?= url('contact') ?>">Contact us</a></li><li><a href="<?= url('book-pandit') ?>">Book a Pandit</a></li><li><a href="<?= url('pandit/register') ?>">Become a Pandit partner</a></li></ul></div>
    <div><h2>Talk to us</h2><p class="mb-1"><a href="tel:+91<?= e($phone) ?>"><?= icon('telephone') ?> <?= e($phone) ?></a></p><?php if ($m = setting('contact_email')): ?><p class="mb-1"><a href="mailto:<?= e($m) ?>"><?= icon('envelope') ?> <?= e($m) ?></a></p><?php endif ?><?php if ($m = setting('address')): ?><p class="mb-1"><?= nl2br(e($m)) ?></p><?php endif ?><p><?= e(setting('hours')) ?></p></div>
  </div>
  <div class="legal"><span>&copy; <?= date('Y') ?> <?= e($site) ?></span><a href="<?= url('page/terms-conditions') ?>">Terms and conditions</a><a href="<?= url('page/privacy-policy') ?>">Privacy policy</a><a href="<?= url('page/disclaimer') ?>">Disclaimer</a></div>
</div></footer>
<div class="dock"><button type="button" data-dock="panchang">Panchang</button><button type="button" data-dock="rashifal">Rashifal</button><a class="wa" href="<?= e(wa_link(setting('whatsapp', $phone), 'Namaste! Mujhe The Spiritual Shop se madad chahiye.')) ?>" target="_blank" rel="noopener" aria-label="Chat on WhatsApp"><?= icon('whatsapp') ?></a></div>
<div class="dock-panel" id="js-dock-panel" data-phone="<?= e($phone) ?>" hidden></div>
<script src="<?= asset('assets/vendor/bootstrap.bundle.min.js') ?>" defer></script><script src="<?= asset('assets/js/panchang.js') ?>" defer></script><script src="<?= asset('assets/js/site.js') ?>" defer></script>
</body></html>
