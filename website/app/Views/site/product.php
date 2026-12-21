<?php
$active = array_values(array_filter($variants, fn($v) => $v['stock'] > 0 || $p['type'] !== 'physical'))[0] ?? ($variants[0] ?? null);
$price = (float)($active ? $active['selling_price'] : $p['selling_price']); $reg = (float)($active ? $active['regular_price'] : $p['regular_price']);
$stock = (int)($active ? $active['stock'] : $p['stock']); $phys = $p['type'] === 'physical'; $ok = !$phys || $stock > 0;
$tag = fn($pr, $r) => ($pr > 0 ? money($pr) : 'Free') . ($r > $pr ? '<del>' . money($r) . '</del><span class="off">' . round(100 - $pr / $r * 100) . '% off</span>' : '');
$first = $images[0]['path'] ?? '';
$ld = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'sku' => $p['sku'], 'description' => $p['short_description'], 'image' => array_map(fn($i) => abs_url($i['path']), $images), 'brand' => ['@type' => 'Brand', 'name' => setting('site_name')], 'offers' => ['@type' => 'Offer', 'url' => abs_url('product/' . $p['slug']), 'priceCurrency' => 'INR', 'price' => number_format($price, 2, '.', ''), 'availability' => 'https://schema.org/' . ($ok ? 'InStock' : 'OutOfStock')]];
if ($p['rating_count']) { $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $p['rating_avg'], 'reviewCount' => $p['rating_count']]; }
?>
<script type="application/ld+json" nonce="<?= nonce() ?>"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<div class="container page">
<?php if (!$p['status']): ?><div class="alert alert-info">This product is inactive. Only admins can see this page.</div><?php endif ?>
<div class="pdp">
  <div><div class="pdp-main"><img src="<?= img($first) ?>" alt="<?= e($images[0]['alt'] ?? $p['name']) ?>" fetchpriority="high"></div>
    <?php if (count($images) > 1): ?><div class="thumbs"><?php foreach ($images as $i => $im): ?><button type="button" class="<?= $i ? '' : 'on' ?>" data-src="<?= img($im['path']) ?>" aria-label="Photo <?= $i + 1 ?>"><img src="<?= img($im['path']) ?>" alt="" loading="lazy"></button><?php endforeach ?></div><?php endif ?>
    <?php if ($p['video_url']): ?><p class="mt-3"><a class="btn btn-line btn-sm" href="<?= e($p['video_url']) ?>" target="_blank" rel="noopener"><?= icon('play-circle') ?> Watch video</a></p><?php endif ?></div>
  <div>
    <h1><?= e($p['name']) ?></h1>
    <?php if ($p['rating_count']): ?><p><?= stars((float)$p['rating_avg']) ?> <a href="#reviews"><?= $p['rating_count'] ?> <?= $p['rating_count'] == 1 ? 'review' : 'reviews' ?></a></p><?php endif ?>
    <p class="fs-5"><?= e($p['short_description']) ?></p>
    <div class="price" id="js-price"><?= $tag($price, $reg) ?></div>
    <p class="small muted"><?= $p['gst_rate'] > 0 ? (setting('prices_include_gst', '1') === '1' ? 'Includes GST' : '+ ' . (float)$p['gst_rate'] . '% GST at checkout') : 'All taxes included' ?><?= $phys ? '. Shipping is shown at checkout.' : '' ?></p>
    <form class="js-add" method="post" action="<?= url('cart/add') ?>"><?= csrf() ?><input type="hidden" name="product" value="<?= $p['id'] ?>">
      <?php if ($variants): ?><fieldset class="mb-3"><p class="form-label">Choose an option</p><div class="opts"><?php foreach ($variants as $v): $dis = $phys && $v['stock'] < 1; ?><label><input type="radio" name="variant" value="<?= $v['id'] ?>" required<?= $active && $v['id'] === $active['id'] ? ' checked' : '' ?><?= $dis ? ' disabled' : '' ?> data-stock="<?= $v['stock'] ?>" data-price="<?= e($tag((float)$v['selling_price'], (float)$v['regular_price'])) ?>"><span><?= e($v['name']) ?></span></label><?php endforeach ?></div></fieldset><?php endif ?>
      <?php if ($ok): ?><div class="d-flex flex-wrap gap-2 align-items-end mb-2"><?php if ($phys): ?><div><label class="form-label" for="qty">Quantity</label><input class="form-control qty" id="qty" type="number" name="qty" value="1" min="1" max="<?= min(99, $stock) ?>"></div><?php endif ?><button class="btn btn-primary btn-lg"><?= icon('bag-plus') ?> Add to cart</button><button class="btn btn-cta btn-lg" name="buy" value="1">Buy now</button></div>
        <?php if ($phys && $stock <= $p['low_stock']): ?><p class="text-danger fw-bold">Only <?= $stock ?> left</p><?php endif ?>
      <?php else: ?><p class="text-danger fw-bold fs-5">Out of stock</p><p>Call <a href="tel:+91<?= e(setting('phone')) ?>"><?= e(setting('phone')) ?></a> to ask when it is back.</p><?php endif ?>
    </form>
    <div class="d-flex flex-wrap gap-2 my-3"><form class="js-wish" method="post" action="<?= url('account/wishlist') ?>"><?= csrf() ?><input type="hidden" name="product" value="<?= $p['id'] ?>"><button class="btn btn-line btn-sm" aria-pressed="<?= $wished ? 'true' : 'false' ?>"><i class="bi bi-heart<?= $wished ? '-fill' : '' ?>" aria-hidden="true"></i> Wishlist</button></form><a class="btn btn-line btn-sm" target="_blank" rel="noopener" href="<?= e(wa_link(setting('whatsapp', setting('phone')), 'Namaste! Mujhe ' . $p['name'] . ' ke baare mein jaankari chahiye. ' . abs_url('product/' . $p['slug']))) ?>"><?= icon('whatsapp') ?> Ask on WhatsApp</a><button type="button" class="btn btn-line btn-sm" data-share><?= icon('share') ?> Share</button></div>
    <?php if ($phys): ?><div class="box mb-3"><form id="js-pin" data-product="<?= $p['id'] ?>" data-multi="1"><label class="form-label" for="pin">Check delivery</label><div class="d-flex gap-2"><input class="form-control" id="pin" inputmode="numeric" maxlength="6" pattern="[1-9][0-9]{5}" required placeholder="PIN code" style="max-width:160px"><button class="btn btn-line">Check</button></div></form><p id="js-pin-out" class="small mb-0" role="status"></p>
      <?php foreach (['shipping_info', 'packaging_note'] as $k): if ($p[$k]): ?><p class="small muted mb-0 mt-2"><?= e($p[$k]) ?></p><?php endif; endforeach ?></div>
    <?php elseif ($p['type'] === 'digital'): ?><p class="box"><?= icon('cloud-arrow-down') ?> Digital download. It opens in My Downloads as soon as your payment is confirmed.<?= $p['download_limit'] ? ' You can download it ' . $p['download_limit'] . ' times.' : '' ?></p>
    <?php else: ?><p class="box"><?= icon('telephone') ?> We will call you on your registered number to fix a time. Please add your birth date, and time and place if you know them, in the order note.</p><?php endif ?>
  </div>
</div>
<div class="split mt-5"><div><h2>About this product</h2><div class="prose"><?= rich($p['description']) ?></div></div>
  <aside><?php $spec = $attrs; if ($p['weight_grams']) { $spec['Weight'] = $p['weight_grams'] >= 1000 ? (float)($p['weight_grams'] / 1000) . ' kg' : $p['weight_grams'] . ' g'; } if ($p['length_cm'] > 0) { $spec['Size'] = (float)$p['length_cm'] . ' × ' . (float)$p['width_cm'] . ' × ' . (float)$p['height_cm'] . ' cm'; } $spec['SKU'] = $p['sku']; ?>
  <div class="box"><h2>Details</h2><table class="spec"><?php foreach ($spec as $k => $v): ?><tr><th scope="row"><?= e($k) ?></th><td><?= e($v) ?></td></tr><?php endforeach ?></table></div></aside></div>
<section id="reviews" class="mt-5"><h2>Customer reviews</h2>
  <?php foreach ($reviews as $r): ?><div class="border-bottom py-3"><?= stars((float)$r['rating']) ?> <strong><?= e($r['title']) ?></strong><p class="mb-1"><?= nl2br(e($r['comment'])) ?></p><span class="small muted"><?= e($r['name']) ?>, <?= dt($r['created_at']) ?></span></div><?php endforeach ?>
  <?php if (!$reviews): ?><p class="muted">No reviews yet.</p><?php endif ?>
  <?php if ($can_review): ?><div class="box mt-3" style="max-width:560px"><h2>Write a review</h2><?= partial('parts/review-form', ['hidden' => ['product', $p['id']]]) ?></div><?php endif ?>
</section>
<?php if ($related): ?><section class="mt-5"><h2 class="mb-3">You may also need</h2><div class="grid"><?php foreach ($related as $r) { echo partial('parts/product-card', ['p' => $r]); } ?></div></section><?php endif ?>
</div>
