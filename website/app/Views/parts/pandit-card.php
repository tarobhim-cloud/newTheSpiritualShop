<article class="card-pan">
  <img src="<?= img($p['photo'], 'assets/img/art/pandit.svg') ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="118" height="132">
  <?php if ($p['is_demo']): ?><div><span class="demo">Demo profile</span></div><?php endif ?>
  <h3 class="m-0"><a class="text-decoration-none" href="<?= url('pandits/' . $p['slug']) ?>"><?= e($p['name']) ?></a></h3>
  <div class="muted"><?= icon('geo-alt') ?> <?= e($p['city']) ?> · <?= (int)$p['experience_years'] ?> years</div>
  <?php if ($p['rating_count']): ?><div class="small"><?= stars((float)$p['rating_avg']) ?> (<?= $p['rating_count'] ?>)</div><?php endif ?>
  <div class="small"><?= e($p['specialization']) ?></div>
  <?php if ($p['from_price']): ?><div><span class="small muted"><?= empty($service) ? 'From' : 'Charge' ?></span> <span class="price"><?= money($p['from_price']) ?></span></div><?php endif ?>
  <div class="btns"><a class="btn btn-line btn-sm" href="<?= url('pandits/' . $p['slug']) ?>">Profile</a><a class="btn btn-primary btn-sm" href="<?= url('book-pandit?pandit=' . $p['id'] . (empty($service) ? '' : '&service=' . $service['id'])) ?>">Book</a></div>
</article>
