<?php
/** Chi tiết một nhà cung cấp (công khai). Nội dung được tải bằng AJAX từ api/portal.php. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

render_public_header('Chi tiết nhà cung cấp', 'home');
?>
<div class="portal-wrap portal-narrow">
  <p class="back-link"><a href="index.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Tất cả nhà cung cấp</a></p>
  <article id="detail" class="detail" aria-live="polite">
    <div class="state-box"><div class="state-title">Đang tải...</div></div>
  </article>
</div>
<?php render_public_footer(['assets/js/portal-detail.js']); ?>
