<div class="ttl"><h1><?= e($title) ?></h1></div><?= partial('parts/pandit-booking-table', ['rows' => $list['rows']]) ?><?= pager($list) ?>
