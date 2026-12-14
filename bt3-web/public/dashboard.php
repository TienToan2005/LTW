<?php
require dirname(__DIR__) . '/includes/bootstrap.php';
require dirname(__DIR__) . '/includes/layout.php';

$user = Auth::requirePage();
render_header('Tổng quan', 'dashboard', $user);
?>
<div class="page-head">
  <div>
    <h1>Tổng quan công nợ</h1>
    <p class="page-sub" id="asOf">Đang tải số liệu...</p>
  </div>
  <div class="page-actions">
    <a class="btn btn-outline-secondary" href="transactions.php?status=overdue"><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Hóa đơn quá hạn</a>
    <button type="button" class="btn btn-outline-secondary" id="refreshBtn"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Làm mới</button>
  </div>
</div>

<section class="kpi-band" id="kpiBand" aria-label="Chỉ số chính"></section>

<section class="panel mb-3" aria-labelledby="timelineTitle">
  <div class="panel-head">
    <h2 id="timelineTitle">Dòng thời gian công nợ</h2>
    <div class="legend" aria-hidden="true">
      <span><i style="background:#bf2f2a"></i>Đã quá hạn</span>
      <span><i style="background:#a8680f"></i>Đến hạn trong 7 ngày</span>
      <span><i style="background:#244a8f"></i>Chưa đến hạn</span>
    </div>
  </div>
  <p class="panel-note">Mỗi bong bóng là một hóa đơn chưa trả đủ. Bóng càng lớn thì số còn nợ càng nhiều. Bên trái vạch "Hôm nay" là các hóa đơn đã quá hạn. Bấm vào bóng để xem hóa đơn.</p>
  <div class="panel-body">
    <div class="chart-box chart-hero" id="timelineBox">
      <canvas id="timelineChart" role="img" aria-label="Biểu đồ các hóa đơn còn nợ theo hạn thanh toán và nhóm nhà cung cấp"></canvas>
    </div>
  </div>
</section>

<div class="row g-3 mb-3">
  <div class="col-lg-4">
    <section class="panel h-100" aria-labelledby="agingTitle">
      <div class="panel-head"><h2 id="agingTitle">Tuổi nợ quá hạn</h2></div>
      <p class="panel-note">Số tiền còn nợ của hóa đơn quá hạn, chia theo số ngày trễ.</p>
      <div class="panel-body"><div class="chart-box chart-sm"><canvas id="agingChart" role="img" aria-label="Biểu đồ nợ quá hạn theo số ngày trễ"></canvas></div></div>
    </section>
  </div>
  <div class="col-lg-4">
    <section class="panel h-100" aria-labelledby="categoryTitle">
      <div class="panel-head"><h2 id="categoryTitle">Công nợ theo nhóm</h2></div>
      <p class="panel-note">Nhóm nhà cung cấp nào đang giữ nhiều công nợ nhất.</p>
      <div class="panel-body"><div class="chart-box chart-sm"><canvas id="categoryChart" role="img" aria-label="Biểu đồ công nợ còn lại theo nhóm nhà cung cấp"></canvas></div></div>
    </section>
  </div>
  <div class="col-lg-4">
    <section class="panel h-100" aria-labelledby="monthlyTitle">
      <div class="panel-head"><h2 id="monthlyTitle">Hóa đơn theo tháng</h2></div>
      <p class="panel-note">Tổng tiền hóa đơn và số đã trả của các hóa đơn ghi trong mỗi tháng.</p>
      <div class="panel-body"><div class="chart-box chart-sm"><canvas id="monthlyChart" role="img" aria-label="Biểu đồ tổng tiền hóa đơn và số đã trả theo tháng"></canvas></div></div>
    </section>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-4">
    <section class="panel h-100" aria-labelledby="topDebtTitle">
      <div class="panel-head"><h2 id="topDebtTitle">Công nợ lớn nhất</h2><a class="small" href="suppliers.php?sort=debt&amp;dir=desc">Xem tất cả</a></div>
      <div class="panel-body"><ul class="list-clean" id="topDebtList"></ul></div>
    </section>
  </div>
  <div class="col-lg-4">
    <section class="panel h-100" aria-labelledby="overdueTitle">
      <div class="panel-head"><h2 id="overdueTitle">Quá hạn lâu nhất</h2><a class="small" href="transactions.php?status=overdue&amp;sort=due&amp;dir=asc">Xem tất cả</a></div>
      <div class="panel-body"><ul class="list-clean" id="overdueList"></ul></div>
    </section>
  </div>
  <div class="col-lg-4">
    <section class="panel h-100" aria-labelledby="ratingTitle">
      <div class="panel-head"><h2 id="ratingTitle">Phân bố điểm đánh giá</h2></div>
      <p class="panel-note">Số nhà cung cấp theo điểm trung bình.</p>
      <div class="panel-body"><div class="chart-box chart-sm"><canvas id="ratingChart" role="img" aria-label="Biểu đồ số nhà cung cấp theo khoảng điểm đánh giá"></canvas></div></div>
    </section>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <section class="panel h-100" aria-labelledby="overLimitTitle">
      <div class="panel-head"><h2 id="overLimitTitle">Nhà cung cấp vượt hạn mức</h2><a class="small" href="suppliers.php?over_limit=1">Xem tất cả</a></div>
      <div class="panel-body"><ul class="list-clean" id="overLimitList"></ul></div>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="panel h-100" aria-labelledby="recentTitle">
      <div class="panel-head"><h2 id="recentTitle">Đánh giá gần đây</h2><a class="small" href="evaluations.php">Xem tất cả</a></div>
      <div class="panel-body"><ul class="list-clean" id="recentList"></ul></div>
    </section>
  </div>
</div>
<?php render_footer(['assets/js/dashboard.js'], true); ?>
