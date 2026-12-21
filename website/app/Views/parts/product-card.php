<?php use App\Services\Catalog;
$price = Catalog::priceOf($p); $in = Catalog::inStock($p); $off = !$p['variant_count'] && $p['regular_price'] > $price ? round(100 - $price / $p['regular_price'] * 100) : 0; ?>
<article class="card-p">
  <?php if ($off >= 1): ?><span class="flag"><?= $off ?>% off</span><?php elseif ($p['is_new']): ?><span class="flag soft">New</span><?php endif ?>
  <form class="js-wish" method="post" action="<?= url('account/wishlist') ?>"><?= csrf() ?><input type="hidden" name="product" value="<?= $p['id'] ?>"><button class="heart" aria-label="Save <?= e($p['name']) ?> to wishlist"><?= icon('heart') ?></button></form>
  <a class="pic" href="<?= url('product/' . $p['slug']) ?>" tabindex="-1" aria-hidden="true"><img src="<?= img($p['image']) ?>" alt="" loading="lazy" width="400" height="400"></a>
  <div class="in">
    <a class="name" href="<?= url('product/' . $p['slug']) ?>"><?= e($p['name']) ?></a>
    <?php if ($p['rating_count']): ?><span class="small"><?= stars((float)$p['rating_avg']) ?> <span class="muted">(<?= $p['rating_count'] ?>)</span></span><?php endif ?>
    <div class="price"><?= $p['variant_count'] ? '<span class="small fw-normal">From</span> ' : '' ?><?= $price > 0 ? money($price) : 'Free' ?><?php if ($off >= 1): ?><del><?= money($p['regular_price']) ?></del><?php endif ?></div>
    <?php if ($p['variant_count']): ?><a class="btn btn-line" href="<?= url('product/' . $p['slug']) ?>">Choose option</a>
    <?php elseif (!$in): ?><button class="btn btn-line" disabled>Out of stock</button>
    <?php else: ?><form class="js-add mt-auto" method="post" action="<?= url('cart/add') ?>"><?= csrf() ?><input type="hidden" name="product" value="<?= $p['id'] ?>"><button class="btn btn-primary">Add to cart</button></form><?php endif ?>
  </div>
</article>
