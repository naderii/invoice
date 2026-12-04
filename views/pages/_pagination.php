<?php if (($totalPages ?? 1) > 1): $pagerParams = $_GET; unset($pagerParams['page_no']); ?>
<nav class="pagination" aria-label="صفحه‌بندی" style="display:flex;gap:8px;align-items:center;justify-content:center;flex-wrap:wrap;margin-top:18px">
  <?php if ($pageNo > 1): $pagerParams['page_no'] = $pageNo - 1; ?><a class="btn light sm" href="app.php?<?=h(http_build_query($pagerParams))?>">قبلی</a><?php endif ?>
  <span class="muted">صفحه <?=number_format($pageNo)?> از <?=number_format($totalPages)?> · <?=number_format($totalRows)?> نتیجه</span>
  <?php if ($pageNo < $totalPages): $pagerParams['page_no'] = $pageNo + 1; ?><a class="btn light sm" href="app.php?<?=h(http_build_query($pagerParams))?>">بعدی</a><?php endif ?>
</nav>
<?php endif ?>
