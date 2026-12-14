/* Trang chi tiết nhà cung cấp: hồ sơ, người liên hệ, giao dịch, đánh giá, tất cả tải bằng AJAX. */
(function () {
  'use strict';

  const root = document.getElementById('supplierRoot');
  const id = Number(root.dataset.supplierId);
  const $ = (sel) => document.getElementById(sel);
  let supplier = null;
  let trendChart = null;
  let txView = null;
  let evView = null;

  // ------------------------------------------------------------------ hồ sơ và chỉ số

  function renderHeader() {
    $('headLogo').innerHTML = App.logo(supplier, 'lg');
    $('supName').textContent = supplier.supplier_name;
    $('supSub').textContent = supplier.supplier_code + ', ' + supplier.category_name;
    $('supStatus').innerHTML = App.supplierPill(supplier.status);
    const active = supplier.status === 'active';
    $('statusBtn').innerHTML = active
      ? '<i class="bi bi-pause-circle me-1" aria-hidden="true"></i>Ngừng hợp tác'
      : '<i class="bi bi-play-circle me-1" aria-hidden="true"></i>Hợp tác lại';
    document.title = supplier.supplier_name + ' | ' + document.title.split(' | ').pop();
  }

  function renderKpis() {
    const s = supplier;
    const over = s.credit_limit > 0 ? s.outstanding > s.credit_limit : s.outstanding > 0;
    let limitSub;
    if (!(s.credit_limit > 0)) limitSub = s.outstanding > 0 ? 'Chưa cấp hạn mức mà đang có công nợ' : 'Chưa cấp hạn mức';
    else if (s.outstanding > s.credit_limit) limitSub = 'Vượt hạn mức ' + App.money(s.outstanding - s.credit_limit);
    else limitSub = 'Đã dùng ' + Math.round((s.outstanding / s.credit_limit) * 100) + '%, còn ' + App.money(s.credit_limit - s.outstanding);
    const cells = [
      { label: 'Công nợ còn lại', value: App.money(s.outstanding), sub: App.num(s.open_invoice_count) + ' hóa đơn chưa trả đủ', cls: '' },
      { label: 'Hạn mức công nợ', value: s.credit_limit > 0 ? App.money(s.credit_limit) : 'Chưa cấp', sub: limitSub, cls: over ? 'is-alert' : '', extra: App.usageBar(s.outstanding, s.credit_limit) },
      { label: 'Quá hạn thanh toán', value: App.money(s.overdue_amount), sub: s.overdue_amount > 0 ? 'Cần thanh toán sớm' : 'Không có hóa đơn quá hạn', cls: s.overdue_amount > 0 ? 'is-alert' : '' },
      { label: 'Điểm đánh giá', value: s.avg_rating === null ? '—' : App.score(s.avg_rating) + ' <span class="unit">/ 5</span>', sub: s.evaluation_count + ' lần đánh giá', cls: '', extra: s.avg_rating === null ? '' : '<div class="mt-1">' + App.stars(s.avg_rating).replace(/<span class="rating-num">.*$/, '') + '</div>' },
    ];
    $('supKpis').innerHTML = cells.map((c) =>
      '<div class="kpi ' + c.cls + '"><div class="kpi-label">' + App.esc(c.label) + '</div><div class="kpi-value">' + c.value + '</div>' +
      (c.extra || '') + '<div class="kpi-sub">' + App.esc(c.sub) + '</div></div>').join('');
  }

  function renderProfile() {
    const s = supplier;
    const link = (href, text) => (text ? '<a href="' + href + '">' + App.esc(text) + '</a>' : '<span class="text-secondary">Chưa có</span>');
    $('profile').innerHTML =
      '<dt>Nhóm</dt><dd>' + App.esc(s.category_name) + '</dd>' +
      '<dt>Mã số thuế</dt><dd class="tnum">' + App.esc(s.tax_code) + '</dd>' +
      '<dt>Email</dt><dd>' + link('mailto:' + encodeURIComponent(s.email || ''), s.email) + '</dd>' +
      '<dt>Điện thoại</dt><dd>' + link('tel:' + (s.phone || '').replace(/[^0-9+]/g, ''), s.phone) + '</dd>' +
      '<dt>Địa chỉ</dt><dd>' + (s.address ? App.esc(s.address) : '<span class="text-secondary">Chưa có</span>') + '</dd>' +
      '<dt>Trạng thái</dt><dd>' + App.supplierPill(s.status) + '</dd>' +
      '<dt>Ngày tạo hồ sơ</dt><dd>' + App.date(s.created_at) + '</dd>' +
      '<dt>Sửa gần nhất</dt><dd>' + App.date(s.updated_at) + '</dd>';
  }

  function renderContacts() {
    const body = $('contactBody');
    if (!supplier.contacts.length) {
      body.innerHTML = App.stateRow(3, 'Chưa có người liên hệ', 'Thêm người để biết liên lạc với ai khi cần.', '<button type="button" class="btn btn-sm btn-primary" data-act="add">Thêm người liên hệ</button>');
      return;
    }
    body.innerHTML = supplier.contacts.map((c) =>
      '<tr><td><div class="fw-medium">' + App.esc(c.full_name) + (c.is_primary ? ' <span class="pill pill-active ms-1">Liên hệ chính</span>' : '') + '</div>' +
      (c.position ? '<div class="small text-secondary">' + App.esc(c.position) + '</div>' : '') + '</td>' +
      '<td><div>' + (c.email ? '<a href="mailto:' + encodeURIComponent(c.email) + '">' + App.esc(c.email) + '</a>' : '<span class="text-secondary">Chưa có email</span>') + '</div>' +
      '<div class="small nowrap">' + (c.phone ? '<a href="tel:' + App.esc(c.phone.replace(/[^0-9+]/g, '')) + '">' + App.esc(c.phone) + '</a>' : '<span class="text-secondary">Chưa có điện thoại</span>') + '</div></td>' +
      '<td class="text-end nowrap">' +
      (c.is_primary ? '' : '<button type="button" class="btn btn-outline-secondary btn-icon" data-act="primary" data-id="' + c.contact_id + '" title="Đặt làm liên hệ chính" aria-label="Đặt ' + App.esc(c.full_name) + ' làm liên hệ chính"><i class="bi bi-star"></i></button> ') +
      '<button type="button" class="btn btn-outline-secondary btn-icon" data-act="edit" data-id="' + c.contact_id + '" title="Sửa" aria-label="Sửa ' + App.esc(c.full_name) + '"><i class="bi bi-pencil"></i></button>' +
      (App.isAdmin() ? ' <button type="button" class="btn btn-outline-danger btn-icon" data-act="delete" data-id="' + c.contact_id + '" title="Xóa" aria-label="Xóa ' + App.esc(c.full_name) + '"><i class="bi bi-trash"></i></button>' : '') +
      '</td></tr>').join('');
  }

  async function load() {
    try {
      const resp = await App.api('api/suppliers.php', { query: { action: 'get', id } });
      supplier = resp.data;
      renderHeader();
      renderKpis();
      renderProfile();
      renderContacts();
    } catch (err) {
      if (err.status === 404) { window.location.href = 'suppliers.php'; return; }
      App.toast(err.message, 'danger');
    }
  }

  // ------------------------------------------------------------------ thao tác trên hồ sơ


  $('statusBtn').addEventListener('click', async () => {
    if (!supplier) return;
    const active = supplier.status === 'active';
    if (active) {
      const ok = await App.confirm({
        title: 'Chuyển sang Ngừng hợp tác?',
        message: 'Vẫn giữ nguyên hồ sơ và lịch sử công nợ, nhưng không nhập thêm giao dịch mới cho nhà cung cấp này.',
        confirmText: 'Ngừng hợp tác', tone: 'primary',
      });
      if (!ok) return;
    }
    try {
      const resp = await App.api('api/suppliers.php', { method: 'POST', query: { action: 'set_status' }, json: { supplier_id: id, status: active ? 'inactive' : 'active' } });
      App.notifyResult(resp);
      load();
    } catch (err) {
      App.toast(err.message, 'danger');
    }
  });

  $('deleteBtn').addEventListener('click', async () => {
    if (!supplier) return;
    const ok = await App.confirm({
      title: 'Xóa nhà cung cấp?',
      message: 'Xóa vĩnh viễn <strong>' + App.esc(supplier.supplier_name) + '</strong> cùng người liên hệ và đánh giá. Không thể hoàn tác.' +
        '<div class="small text-secondary mt-2">Nhà cung cấp đã có giao dịch không xóa được, hãy chọn Ngừng hợp tác.</div>',
      confirmText: 'Xóa nhà cung cấp',
    });
    if (!ok) return;
    try {
      await App.api('api/suppliers.php', { method: 'POST', query: { action: 'delete' }, json: { supplier_id: id } });
      window.location.href = 'suppliers.php';
    } catch (err) {
      App.toast(err.message, 'danger');
    }
  });

  // ------------------------------------------------------------------ người liên hệ

  const contactForm = $('contactForm');

  function openContact(c) {
    contactForm.reset();
    App.clearErrors(contactForm);
    contactForm.elements.contact_id.value = c ? c.contact_id : '';
    contactForm.elements.full_name.value = c ? c.full_name : '';
    contactForm.elements.position.value = c && c.position ? c.position : '';
    contactForm.elements.email.value = c && c.email ? c.email : '';
    contactForm.elements.phone.value = c && c.phone ? c.phone : '';
    contactForm.elements.is_primary.checked = c ? c.is_primary : supplier.contacts.length === 0;
    $('contactModalTitle').textContent = c ? 'Sửa người liên hệ' : 'Thêm người liên hệ';
    App.modal('contactModal').show();
  }

  $('contactModal').addEventListener('shown.bs.modal', () => contactForm.elements.full_name.focus());

  contactForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    App.clearErrors(contactForm);
    const btn = contactForm.querySelector('[type="submit"]');
    App.setBusy(btn, true);
    try {
      const resp = await App.api('api/contacts.php', {
        method: 'POST', query: { action: 'save' },
        json: {
          contact_id: contactForm.elements.contact_id.value || null, supplier_id: id,
          full_name: contactForm.elements.full_name.value, position: contactForm.elements.position.value,
          email: contactForm.elements.email.value, phone: contactForm.elements.phone.value,
          is_primary: contactForm.elements.is_primary.checked,
        },
      });
      App.modal('contactModal').hide();
      App.notifyResult(resp);
      load();
    } catch (err) {
      App.showFormErrors(contactForm, err);
    } finally {
      App.setBusy(btn, false);
    }
  });

  $('addContactBtn').addEventListener('click', () => { if (supplier) openContact(null); });

  $('contactBody').addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-act]');
    if (!btn) return;
    if (btn.dataset.act === 'add') return openContact(null);
    const c = supplier.contacts.find((x) => x.contact_id === Number(btn.dataset.id));
    if (!c) return;
    if (btn.dataset.act === 'edit') return openContact(c);
    try {
      if (btn.dataset.act === 'primary') {
        const resp = await App.api('api/contacts.php', { method: 'POST', query: { action: 'set_primary' }, json: { contact_id: c.contact_id } });
        App.notifyResult(resp);
        load();
      } else if (btn.dataset.act === 'delete') {
        const ok = await App.confirm({
          title: 'Xóa người liên hệ?',
          message: 'Xóa <strong>' + App.esc(c.full_name) + '</strong> khỏi danh sách liên hệ của nhà cung cấp này?',
          confirmText: 'Xóa người liên hệ',
        });
        if (!ok) return;
        const resp = await App.api('api/contacts.php', { method: 'POST', query: { action: 'delete' }, json: { contact_id: c.contact_id } });
        App.notifyResult(resp);
        load();
      }
    } catch (err) {
      App.toast(err.message, 'danger');
    }
  });

  // ------------------------------------------------------------------ giao dịch và đánh giá (nạp khi mở tab)

  async function drawTrend() {
    const box = $('trendBox');
    try {
      const resp = await App.api('api/evaluations.php', { query: { action: 'trend', supplier_id: id } });
      const rows = resp.data.items;
      if (!window.Chart) { box.innerHTML = '<div class="empty-note">Không tải được thư viện biểu đồ.</div>'; return; }
      if (rows.length < 2) {
        if (trendChart) { trendChart.destroy(); trendChart = null; }
        box.innerHTML = '<div class="empty-note">Cần ít nhất 2 lần đánh giá để vẽ xu hướng. Hiện có ' + rows.length + '.</div>';
        return;
      }
      if (!box.querySelector('canvas')) box.innerHTML = '<canvas id="trendChart" role="img" aria-label="Biểu đồ điểm chung của các lần đánh giá theo thời gian"></canvas>';
      Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
      Chart.defaults.color = '#5d6b82';
      if (trendChart) trendChart.destroy();
      trendChart = new Chart($('trendChart'), {
        type: 'line',
        data: {
          labels: rows.map((r) => App.date(r.evaluation_date)),
          datasets: [{ label: 'Điểm chung', data: rows.map((r) => r.overall_score), borderColor: '#244a8f', backgroundColor: '#244a8f', borderWidth: 2, pointRadius: 4, tension: 0.25 }],
        },
        options: {
          responsive: true, maintainAspectRatio: false,
          scales: { y: { min: 1, max: 5, ticks: { stepSize: 1 }, grid: { color: '#e1e8e2' }, border: { display: false } }, x: { grid: { display: false } } },
          plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: { label: (c) => 'Điểm chung ' + App.score(c.parsed.y) } } },
        },
      });
    } catch (err) {
      box.innerHTML = '<div class="empty-note">' + App.esc(err.message) + '</div>';
    }
  }

  function ensureTx() {
    if (!txView) txView = TransactionsView.mount($('txRoot'), { supplierId: id });
    return txView;
  }

  function ensureEv() {
    if (!evView) { evView = EvaluationsView.mount($('evRoot'), { supplierId: id }); drawTrend(); }
    return evView;
  }

  $('tabTxBtn').addEventListener('shown.bs.tab', () => { ensureTx(); history.replaceState(null, '', '#giao-dich'); });
  $('tabEvBtn').addEventListener('shown.bs.tab', () => { ensureEv(); history.replaceState(null, '', '#danh-gia'); });
  $('tabInfoBtn').addEventListener('shown.bs.tab', () => history.replaceState(null, '', window.location.pathname + window.location.search));
  $('addTxBtn').addEventListener('click', () => ensureTx().openCreate());
  $('addEvBtn').addEventListener('click', () => ensureEv().openCreate());

  // Khi giao dịch hoặc đánh giá đổi, làm mới chỉ số và biểu đồ ở đầu trang
  document.addEventListener('srm:data-changed', () => { load(); if (evView) drawTrend(); });

  // Mở đúng tab theo phần #... trên địa chỉ (cũng khi bấm liên kết cùng trang)
  function showTabFromHash() {
    if (window.location.hash === '#giao-dich') bootstrap.Tab.getOrCreateInstance($('tabTxBtn')).show();
    else if (window.location.hash === '#danh-gia') bootstrap.Tab.getOrCreateInstance($('tabEvBtn')).show();
    else if (window.location.hash === '') bootstrap.Tab.getOrCreateInstance($('tabInfoBtn')).show();
  }
  window.addEventListener('hashchange', showTabFromHash);

  load();
  showTabFromHash();
})();
