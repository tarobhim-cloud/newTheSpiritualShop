<?php $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); if ($f): ?>
<div class="container pt-3" role="status"><?php foreach ($f as [$t, $m]): ?><div class="alert alert-<?= ['error' => 'danger', 'success' => 'success'][$t] ?? 'info' ?>"><?= e($m) ?></div><?php endforeach ?></div>
<?php endif ?>
