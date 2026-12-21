<div class="container page">
  <h1><?= e($heading) ?></h1>
  <?php if (!empty($cat['description'])): ?><p class="muted prose"><?= e(strip_tags($cat['description'])) ?></p><?php endif ?>
  <?php if ($subs): ?><nav class="chips" aria-label="Categories"><?php foreach ($subs as $s): ?><a class="chip<?= $cat && $cat['id'] === $s['id'] ? ' on' : '' ?>" href="<?= url('category/' . $s['slug']) ?>"><?= e($s['name']) ?></a><?php endforeach ?></nav><?php endif ?>
  <form class="filters" data-multi="1"><?php if (get('q')): ?><input type="hidden" name="q" value="<?= e(get('q')) ?>"><?php endif ?>
    <div><label class="form-label" for="s1">Sort by</label><select id="s1" class="form-select js-auto" name="sort"><?php foreach (['' => 'Recommended', 'new' => 'Newest', 'price' => 'Price: low to high', 'price-desc' => 'Price: high to low', 'rating' => 'Rating'] as $k => $l): ?><option value="<?= $k ?>"<?= get('sort') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></div>
    <div><label class="form-label" for="s2">Show</label><select id="s2" class="form-select js-auto" name="show"><?php foreach (['' => 'Everything', 'best' => 'Best sellers', 'new' => 'New arrivals', 'offers' => 'Offers'] as $k => $l): ?><option value="<?= $k ?>"<?= get('show') === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach ?></select></div>
    <div><label class="form-label" for="s3">Price from</label><input id="s3" type="number" min="0" class="form-control" name="min" value="<?= e(get('min')) ?>"></div>
    <div><label class="form-label" for="s4">Price to</label><input id="s4" type="number" min="0" class="form-control" name="max" value="<?= e(get('max')) ?>"></div>
    <div class="form-check pb-2"><input class="form-check-input js-auto" type="checkbox" id="s5" name="stock" value="1"<?= get('stock') ? ' checked' : '' ?>><label class="form-check-label" for="s5">In stock only</label></div>
    <button class="btn btn-line">Apply</button>
  </form>
  <p class="muted" aria-live="polite"><?= $list['total'] ?> <?= $list['total'] === 1 ? 'product' : 'products' ?></p>
  <?php if ($list['rows']): ?><div class="grid mb-4"><?php foreach ($list['rows'] as $p) { echo partial('parts/product-card', ['p' => $p]); } ?></div><?= pager($list) ?>
  <?php else: ?><div class="empty"><?= icon('search') ?><p class="mt-2 mb-3">Nothing here matches yet. Try another category, or ask us on <?= e(setting('phone')) ?>.</p><a class="btn btn-primary" href="<?= url('shop') ?>">See all products</a></div><?php endif ?>
</div>
