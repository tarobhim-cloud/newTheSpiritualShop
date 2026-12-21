<?php use App\Services\Catalog; ?>
<div class="container page"><h1>All categories</h1>
<?php foreach (Catalog::children(null) as $c): $kids = Catalog::children((int)$c['id']); ?>
<section class="d-flex gap-4 py-4 border-bottom"><a class="cat-tile flex-shrink-0 d-none d-sm-block" style="width:130px" href="<?= url('category/' . $c['slug']) ?>" tabindex="-1" aria-hidden="true"><span class="pic"><img src="<?= img($c['image']) ?>" alt="" loading="lazy"></span></a>
<div><h2 class="h3"><a class="text-decoration-none" href="<?= url('category/' . $c['slug']) ?>"><?= e($c['name']) ?></a></h2><?php if ($c['description']): ?><p class="muted"><?= e(strip_tags($c['description'])) ?></p><?php endif ?>
<?php if ($kids): ?><div class="chips mb-0"><?php foreach ($kids as $k): ?><a class="chip" href="<?= url('category/' . $k['slug']) ?>"><?= e($k['name']) ?></a><?php endforeach ?></div><?php endif ?></div></section>
<?php endforeach ?></div>
