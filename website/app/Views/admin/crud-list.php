<?php $type = $d['type']; ?>
<div class="ttl"><h1><?= e($d['many']) ?></h1><a class="btn btn-primary" href="<?= url("admin/manage/$type/new") ?>"><?= icon('plus') ?> Add <?= e(lcfirst($d['one'])) ?></a></div>
<?php if (!empty($d['intro'])): ?><p class="muted"><?= e($d['intro']) ?></p><?php endif ?>
<?php if (!empty($d['tree']) || isset($d['search'])) { echo partial('parts/search', ['hint' => 'Search by name']); } ?>
<form method="post" action="<?= url("admin/manage/$type/action") ?>" id="bulk"><?= csrf() ?><div class="bar"><select class="form-select" name="action" aria-label="Action for selected rows"><option value="">With selected…</option><option value="on">Activate</option><option value="off">Deactivate</option><option value="delete">Delete</option></select><button class="btn btn-line btn-sm" data-ask="Apply this to the selected rows?">Apply</button><span class="muted"><?= $list['total'] ?> total</span></div>
<div class="tbl"><table><thead><tr><th><input type="checkbox" class="form-check-input js-all" aria-label="Select all"></th><?php foreach ($d['cols'] as $c => $l): ?><th><?= e($l) ?></th><?php endforeach ?><th></th></tr></thead><tbody>
<?php foreach ($list['rows'] as $r): ?><tr><td><input class="form-check-input" type="checkbox" name="ids[]" value="<?= $r['id'] ?>" aria-label="Select"></td><?php $k = 0; foreach ($d['cols'] as $c => $l): $f = $d['fields'][$c] ?? null; ?><td<?= in_array($c, ['name', 'title', 'question'], true) && !empty($r['_depth']) ? ' style="padding-left:' . (.8 + $r['_depth'] * 1.7) . 'rem"' : '' ?>><?php
    if ($c === 'image') { echo '<img class="thumb" src="' . img($r[$c]) . '" alt="">'; }
    elseif ($c === 'status') { echo badge($r[$c] ? 'active' : 'inactive'); }
    elseif (!$k++) { echo '<a href="' . url("admin/manage/$type/{$r['id']}") . '"><strong>' . e(($f[1] ?? '') === 'select' ? $f[2]['choices'][$r[$c]] : (string)$r[$c]) . '</strong></a>'; }
    elseif ($c === 'value') { echo ($r['type'] ?? '') === 'percent' ? (float)$r[$c] . '%' : money($r[$c]); }
    elseif (($f[1] ?? '') === 'money') { echo money($r[$c]); }
    elseif (($f[1] ?? '') === 'select') { echo e($f[2]['choices'][$r[$c]] ?? $r[$c]); }
    elseif (($f[1] ?? '') === 'date') { echo $r[$c] ? dt($r[$c]) : 'No end date'; }
    else { echo e($r[$c]); } ?></td><?php endforeach ?><td class="r"><?php if (!empty($d['tree'])): ?><a class="me-2" href="<?= url("admin/manage/$type/new?parent={$r['id']}") ?>">Add under</a><?php endif ?><?php if (!empty($d['public']) && $r['status']): ?><a class="me-2" target="_blank" href="<?= url($d['public'] . $r['slug']) ?>">View</a><?php endif ?><a href="<?= url("admin/manage/$type/{$r['id']}") ?>">Edit</a></td></tr><?php endforeach ?>
<?php if (!$list['rows']): ?><tr><td class="none" colspan="9">Nothing here yet.</td></tr><?php endif ?></tbody></table></div></form><?= pager($list) ?>
