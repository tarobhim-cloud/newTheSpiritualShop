<div class="container page"><h1>Book a Pandit</h1><ol class="steps"><li class="<?= $service ? 'ok' : 'on' ?>">Choose pooja</li><li class="<?= $service ? 'on' : '' ?>">Choose Pandit Ji</li><li>Date and details</li><li>Payment</li></ol>
<?php if (!$service): ?>
  <?php if (!$pan): ?><nav class="chips" aria-label="Pooja category"><a class="chip<?= $cat ? '' : ' on' ?>" href="<?= url('book-pandit') ?>">All</a><?php foreach ($cats as $c): ?><a class="chip<?= $cat === (int)$c['id'] ? ' on' : '' ?>" href="<?= url('book-pandit?category=' . $c['id']) ?>"><?= e($c['name']) ?></a><?php endforeach ?></nav><?php endif ?>
  <?php if ($services): ?><div class="svc-grid"><?php foreach ($services as $s): ?><a class="svc" href="<?= url('book-pandit?service=' . $s['id'] . ($pan ? '&pandit=' . $pan : '')) ?>"><img src="<?= img($s['image'], 'assets/img/art/havan.svg') ?>" alt="" loading="lazy"><span><b><?= e($s['name']) ?></b><span class="small muted">About <?= round($s['duration_minutes'] / 60, 1) ?> hours</span><br><?= $pan ? '' : 'From ' ?><?= money($s['starting_price']) ?></span></a><?php endforeach ?></div>
  <?php else: ?><div class="empty"><p>No pooja is listed here yet. Call <?= e(setting('phone')) ?> and we will arrange it.</p></div><?php endif ?>
<?php else: ?>
  <p class="fs-5">Pandits for <strong><?= e($service['name']) ?></strong>. <a href="<?= url('book-pandit') ?>">Change pooja</a></p>
  <?php if ($pandits): ?><div class="grid"><?php foreach ($pandits as $p) { echo partial('parts/pandit-card', ['p' => $p, 'service' => $service]); } ?></div><?php else: ?><div class="empty"><p>No Pandit Ji is listed for this pooja yet. Call <?= e(setting('phone')) ?> and we will arrange one.</p></div><?php endif ?>
<?php endif ?></div>
