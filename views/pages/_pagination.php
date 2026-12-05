<?php if (($totalPages ?? 1) > 1): $pagerParams = $_GET; unset($pagerParams['page_no']); ?>
<nav class="pagination" aria-label="صفحه‌بندی">
  <?php if ($pageNo > 1): $pagerParams['page_no'] = $pageNo - 1; ?><a class="btn gray sm" href="app.php?<?=h(http_build_query($pagerParams))?>" rel="prev">قبلی</a><?php endif ?>
  <span class="muted">صفحه <?=number_format($pageNo)?> از <?=number_format($totalPages)?> · <?=number_format($totalRows)?> نتیجه</span>
  <?php if ($pageNo < $totalPages): $pagerParams['page_no'] = $pageNo + 1; ?><a class="btn gray sm" href="app.php?<?=h(http_build_query($pagerParams))?>" rel="next">بعدی</a><?php endif ?>
</nav>
<?php endif ?>
