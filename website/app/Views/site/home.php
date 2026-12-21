<section class="hero carousel slide carousel-fade" id="hero" data-bs-ride="carousel" data-bs-interval="6500" aria-label="Highlights">
  <div class="carousel-inner"><?php foreach ($banners as $i => $b): $h = $i ? 'h2' : 'h1'; ?>
    <div class="carousel-item<?= $i ? '' : ' active' ?>"><div class="pane pane-<?= e($b['theme']) ?>"><div class="container">
      <div><<?= $h ?> class="display h1"><?= e($b['title']) ?></<?= $h ?>><p><?= e($b['subtitle']) ?></p><div class="btns">
        <?php if ($b['cta_text']): ?><a class="btn btn-lg <?= $b['theme'] === 'cream' || $b['theme'] === 'gold' ? 'btn-primary' : 'btn-gold' ?>" href="<?= e(url($b['cta_link'])) ?>"><?= e($b['cta_text']) ?></a><?php endif ?>
        <?php if ($b['cta2_text']): ?><a class="btn btn-lg <?= $b['theme'] === 'cream' || $b['theme'] === 'gold' ? 'btn-line' : 'btn-ghost' ?>" href="<?= e(url($b['cta2_link'])) ?>"><?= e($b['cta2_text']) ?></a><?php endif ?></div></div>
      <div class="arch"><img src="<?= img($b['image'], 'assets/img/art/thali.svg') ?>" alt="" <?= $i ? 'loading="lazy"' : 'fetchpriority="high"' ?>></div>
    </div></div></div><?php endforeach ?>
  </div>
  <?php if (count($banners) > 1): ?><div class="carousel-indicators"><?php foreach ($banners as $i => $b): ?><button type="button" data-bs-target="#hero" data-bs-slide-to="<?= $i ?>"<?= $i ? '' : ' class="active" aria-current="true"' ?> aria-label="<?= e($b['title']) ?>"></button><?php endforeach ?></div>
  <button class="carousel-control-prev" type="button" data-bs-target="#hero" data-bs-slide="prev"><span class="carousel-control-prev-icon" aria-hidden="true"></span><span class="visually-hidden">Previous</span></button><button class="carousel-control-next" type="button" data-bs-target="#hero" data-bs-slide="next"><span class="carousel-control-next-icon" aria-hidden="true"></span><span class="visually-hidden">Next</span></button><?php endif ?>
</section>
<?php foreach ($sections as $k => $s): $head = fn(string $link = '', string $txt = 'View all') => '<div class="sec-head"><div><h2>' . e($s['title']) . '</h2>' . ($s['subtitle'] ? '<p>' . e($s['subtitle']) . '</p>' : '') . '</div>' . ($link ? '<a href="' . e(url($link)) . '">' . $txt . '</a>' : '') . '</div>'; ?>
<section class="sec<?= $k % 2 ? ' sec-alt' : '' ?>"><div class="container">
<?php switch ($s['type']): case 'categories': ?>
  <?= $head('categories', 'All categories') ?><div class="cat-grid home-cats" style="--n:<?= ($n = count($s['items'])) <= 9 ? max(6, $n) : (int)ceil($n / 2) ?>"><?php foreach ($s['items'] as $c): ?><a class="cat-tile" href="<?= url('category/' . $c['slug']) ?>"><span class="pic"><img src="<?= img($c['image']) ?>" alt="" loading="lazy"></span><?= e($c['name']) ?></a><?php endforeach ?></div>
<?php break; case 'bestsellers': case 'featured': case 'new_arrivals': case 'category_products': ?>
  <?= $head($s['link'] ?: ['bestsellers' => 'shop?show=best', 'featured' => 'shop', 'new_arrivals' => 'shop?show=new'][$s['type']] ?? 'shop') ?><div class="grid"><?php foreach ($s['items'] as $p) { echo partial('parts/product-card', ['p' => $p]); } ?></div>
<?php break; case 'poojas': ?>
  <?= $head('pooja-services') ?><div class="svc-grid"><?php foreach ($s['items'] as $v): ?><?= partial('parts/service', ['v' => $v]) ?><?php endforeach ?></div>
<?php break; case 'book_pandit': ?>
  <div class="band"><div><h2><?= e($s['title']) ?></h2><p class="fs-5"><?= e($s['subtitle']) ?></p><div class="btns"><a class="btn btn-gold" href="<?= url('book-pandit') ?>">Book Pandit Ji</a><a class="btn btn-ghost" href="<?= url('pooja-services') ?>">See pooja services</a></div></div><div class="arch"><img src="<?= img('assets/img/art/mandap.svg') ?>" alt="" loading="lazy"></div></div>
<?php break; case 'pandits': ?>
  <?= $head('find-pandit') ?><div class="grid"><?php foreach ($s['items'] as $p) { echo partial('parts/pandit-card', ['p' => $p]); } ?></div>
<?php break; case 'reviews': ?>
  <?= $head() ?><div class="svc-grid"><?php foreach ($s['items'] as $r): ?><blockquote class="quote m-0"><?= stars((float)$r['rating']) ?><p class="my-2"><?= e($r['comment']) ?></p><footer class="small muted"><?= e($r['name']) ?>, <?= e($r['item']) ?></footer></blockquote><?php endforeach ?></div>
<?php break; case 'why_us': ?>
  <?= $head() ?><div class="why"><?= clean_html((string)$s['content']) ?></div>
<?php break; case 'founder': ?>
  <div class="founder"><div class="arch"><img src="<?= img(setting('founder_photo'), 'assets/img/founder.webp') ?>" alt="<?= e(setting('founder')) ?>, founder" loading="lazy"></div><div><h2><?= e($s['title']) ?></h2><blockquote><?= e(setting('founder_quote')) ?></blockquote><p class="mb-1 fw-bold"><?= e(setting('founder')) ?></p><p class="muted"><?= e(setting('founder_role')) ?></p><div class="btns"><a class="btn btn-primary" href="<?= url('about') ?>">Know our story</a><a class="btn btn-line" href="tel:+91<?= e(setting('phone')) ?>">Call <?= e(setting('phone')) ?></a></div></div></div>
<?php break; case 'newsletter': ?>
  <?= $head() ?><form class="news" method="post" action="<?= url('newsletter') ?>"><?= csrf() ?><input class="form-control" type="email" name="email" required placeholder="Your email" aria-label="Email"><button class="btn btn-primary">Subscribe</button></form>
<?php break; default: ?>
  <?= $head() ?><div class="prose"><?= clean_html((string)$s['content']) ?></div>
<?php endswitch ?>
</div></section>
<?php endforeach ?>
