<?php
/** Trang chủ công khai (khách vãng lai, không cần đăng nhập): danh bạ nhà cung cấp, tìm kiếm và lọc theo nhóm bằng AJAX. */
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

render_public_header('Tìm nhà cung cấp', 'home');
?>
<section class="portal-hero" aria-labelledby="heroTitle">
  <div class="portal-hero-inner">
    <h1 id="heroTitle">Tìm nhà cung cấp<br>phù hợp với bạn</h1>
    <p>Tra cứu danh bạ nhà cung cấp theo tên, mã hoặc nhóm hàng; xem thông tin liên hệ và đánh giá.</p>
    <form class="hero-search" id="searchForm" role="search" novalidate>
      <label class="visually-hidden" for="fQ">Tìm theo tên, mã hoặc nhóm hàng</label>
      <div class="input-icon">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input class="form-control form-control-lg" type="search" id="fQ" name="q" placeholder="Tìm theo tên, mã hoặc nhóm hàng" autocomplete="off" maxlength="100">
      </div>
      <button class="btn btn-search btn-lg" type="submit">Tìm</button>
    </form>
    <div class="chips" id="chips" role="group" aria-label="Lọc theo nhóm hàng"></div>
  </div>
</section>

<section class="portal-section" aria-labelledby="listTitle">
  <div class="portal-wrap">
    <div class="section-head">
      <h2 id="listTitle">Nhà cung cấp</h2>
      <div class="small text-secondary" id="resultCount" aria-live="polite"></div>
    </div>
    <div id="cards" class="cards" aria-live="polite"></div>
    <div class="list-foot portal-pager" id="pager"></div>
  </div>
</section>
<?php render_public_footer(['assets/js/portal.js']); ?>
