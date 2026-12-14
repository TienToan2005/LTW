/* Chi tiết một nhà cung cấp (công khai), tải bằng AJAX. */
(function () {
  'use strict';

  const host = document.getElementById('detail');
  const id = Number(new URLSearchParams(window.location.search).get('id')) || 0;

  function stateBox(title, text) {
    return '<div class="state-box"><div class="state-title">' + App.esc(title) + '</div><div>' + App.esc(text) + '</div>' +
      '<div class="mt-3"><a class="btn btn-sm btn-outline-secondary" href="index.php">Về danh bạ</a></div></div>';
  }

  function row(icon, label, html) {
    return html ? '<div class="info-row"><i class="bi ' + icon + '" aria-hidden="true"></i><div><dt>' + label + '</dt><dd>' + html + '</dd></div></div>' : '';
  }

  function scoreBar(label, v) {
    return '<div class="score-row"><span>' + label + '</span><div class="score-bar" role="img" aria-label="' + App.esc(label) + ' ' + App.score(v) + ' trên 5"><span style="width:' + Math.round(v / 5 * 100) + '%"></span></div><b class="tnum">' + App.score(v) + '</b></div>';
  }

  function render(s) {
    document.title = s.supplier_name + ' | Danh bạ nhà cung cấp';
    const contact = s.contact_name ? App.esc(s.contact_name) + (s.contact_position ? ', ' + App.esc(s.contact_position) : '') : '';
    host.innerHTML =
      '<header class="detail-head">' + App.logo(s, 'lg') +
        '<div class="min-w-0"><h1>' + App.esc(s.supplier_name) + '</h1>' +
        '<div class="detail-sub"><span class="ann-cat"><i class="bi ' + App.esc(s.category_icon) + '" aria-hidden="true"></i> ' + App.esc(s.category_name) + '</span><span class="text-secondary">' + App.esc(s.supplier_code) + '</span></div></div></header>' +
      '<div class="detail-grid">' +
        '<section class="detail-box"><h2>Thông tin liên hệ</h2><dl class="info-list">' +
          row('bi-geo-alt', 'Địa chỉ', s.address ? App.esc(s.address) : '') +
          row('bi-telephone', 'Điện thoại', s.phone ? '<a href="tel:' + App.esc(s.phone.replace(/[^0-9+]/g, '')) + '">' + App.esc(s.phone) + '</a>' : '') +
          row('bi-envelope', 'Email', s.email ? '<a href="mailto:' + App.esc(s.email) + '">' + App.esc(s.email) + '</a>' : '') +
          row('bi-person', 'Người liên hệ', contact) +
        '</dl></section>' +
        '<section class="detail-box"><h2>Đánh giá</h2>' +
          (s.scores
            ? '<div class="detail-rating">' + App.stars(s.avg_rating) + '<span class="text-secondary small ms-2">' + App.num(s.rating_count) + ' lượt đánh giá</span></div>' +
              scoreBar('Chất lượng', s.scores.quality) + scoreBar('Giao hàng', s.scores.delivery) + scoreBar('Dịch vụ', s.scores.service)
            : '<p class="text-secondary mb-0">Nhà cung cấp này chưa có đánh giá.</p>') +
        '</section>' +
      '</div>';
  }

  async function load() {
    if (!id) { host.innerHTML = stateBox('Thiếu mã nhà cung cấp', 'Hãy mở từ danh bạ nhà cung cấp.'); return; }
    try {
      render((await App.api('api/portal.php', { query: { action: 'supplier', id } })).data);
    } catch (err) {
      host.innerHTML = stateBox(err.status === 404 ? 'Không tìm thấy nhà cung cấp' : 'Không tải được thông tin', err.message);
    }
  }

  load();
})();
