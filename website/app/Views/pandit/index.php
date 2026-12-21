<div class="ttl"><h1>Pranam, <?= e(App\Core\Auth::user()['name']) ?></h1><a class="btn btn-line" href="<?= url('pandits/' . $me['slug']) ?>">View public profile</a></div>
<div class="kpis"><?php foreach ($stats as [$l, $v, $i, $h]): ?><a class="kpi" href="<?= url($h) ?>"><strong><?= e($v) ?></strong><?= icon($i) ?><?= e($l) ?></a><?php endforeach ?></div>
<h2 class="h3">Next bookings</h2><?= partial('parts/pandit-booking-table', ['rows' => $next]) ?>
