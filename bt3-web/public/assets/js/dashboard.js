/* Trang tổng quan: tải số liệu bằng AJAX rồi vẽ KPI, biểu đồ Chart.js và các danh sách. */
(function () {
  'use strict';

  const COLOR = { ink: '#1c2b4a', muted: '#5d6b82', blue: '#244a8f', red: '#bf2f2a', amber: '#a8680f', green: '#2b7a57', rule: '#e1e8e2' };
  let charts = {};

  function chartDefaults() {
    if (!window.Chart) return false;
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 12;
    Chart.defaults.color = COLOR.muted;
    Chart.defaults.borderColor = COLOR.rule;
    return true;
  }

  function mount(id, config) {
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(document.getElementById(id), config);
  }

  /** Bẻ nhãn dài thành nhiều dòng (Chart.js hiểu mảng chuỗi là nhãn nhiều dòng). */
  function wrap(label, max) {
    const lines = [];
    let cur = '';
    String(label).split(' ').forEach((w) => {
      if (cur && (cur + ' ' + w).length > max) { lines.push(cur); cur = w; } else { cur = cur ? cur + ' ' + w : w; }
    });
    if (cur) lines.push(cur);
    return lines;
  }

  const moneyAxis = { ticks: { callback: (v) => App.shortMoney(v) }, grid: { color: COLOR.rule }, border: { display: false }, beginAtZero: true };
  const tooltipMoney = (ctx) => ' ' + ctx.dataset.label + ': ' + App.money(ctx.parsed.y !== undefined && ctx.chart.options.indexAxis !== 'y' ? ctx.parsed.y : ctx.parsed.x);

  // ------------------------------------------------------------------ KPI

  function renderKpis(k) {
    const items = [
      { label: 'Công nợ còn lại', value: App.money(k.outstanding), sub: App.num(k.open_invoices) + ' hóa đơn chưa trả đủ', href: 'transactions.php?status=open' },
      {
        label: 'Quá hạn thanh toán', value: App.money(k.overdue_amount), href: 'transactions.php?status=overdue', cls: k.overdue_count ? 'is-alert' : '',
        sub: k.overdue_count ? App.num(k.overdue_count) + ' hóa đơn, trễ nhất ' + App.num(k.max_overdue_days) + ' ngày' : 'Không có hóa đơn quá hạn',
      },
      {
        label: 'Đến hạn trong 7 ngày', value: App.money(k.due_soon_amount), href: 'transactions.php?status=due_soon', cls: k.due_soon_count ? 'is-warn' : '',
        sub: k.due_soon_count ? App.num(k.due_soon_count) + ' hóa đơn' : 'Không có hóa đơn sắp đến hạn',
      },
      {
        label: 'Vượt hạn mức công nợ', href: 'suppliers.php?over_limit=1', cls: k.over_limit_count ? 'is-alert' : '',
        value: App.num(k.over_limit_count) + ' <span class="unit">nhà cung cấp</span>',
        sub: k.over_limit_count ? 'Cần xem lại hạn mức' : 'Mọi nhà cung cấp trong hạn mức',
      },
      {
        label: 'Nhà cung cấp đang hợp tác', href: 'suppliers.php?status=active',
        value: App.num(k.suppliers_active) + ' <span class="unit">/ ' + App.num(k.suppliers_total) + '</span>',
        sub: App.num(k.suppliers_total - k.suppliers_active) + ' đã ngừng hợp tác',
      },
      {
        label: 'Điểm đánh giá trung bình', href: 'suppliers.php?rating=low', cls: '',
        value: k.avg_rating === null ? '—' : App.score(k.avg_rating) + ' <span class="unit">/ 5</span>',
        sub: App.num(k.low_rated_count) + ' nhà cung cấp dưới 3 điểm',
      },
    ];
    document.getElementById('kpiBand').innerHTML = items.map((i) =>
      '<a class="kpi ' + (i.cls || '') + '" href="' + App.esc(i.href) + '">' +
      '<div class="kpi-label">' + App.esc(i.label) + '</div>' +
      '<div class="kpi-value">' + i.value + '</div>' +
      '<div class="kpi-sub">' + App.esc(i.sub) + '</div></a>').join('');
  }

  // ------------------------------------------------------------------ dòng thời gian công nợ (biểu đồ bong bóng)

  function renderTimeline(items) {
    const box = document.getElementById('timelineBox');
    if (!items.length) {
      box.innerHTML = '<div class="empty-note">Không có hóa đơn nào còn nợ.</div>';
      return;
    }
    const totals = {};
    items.forEach((i) => { totals[i.category_name] = (totals[i.category_name] || 0) + i.remaining_amount; });
    const lanes = Object.keys(totals).sort((a, b) => totals[b] - totals[a]);
    const laneOf = {};
    lanes.forEach((name, idx) => { laneOf[name] = idx; });
    const maxAmount = Math.max.apply(null, items.map((i) => i.remaining_amount));
    const point = (i) => ({ x: i.days_to_due, y: laneOf[i.category_name], r: 5 + 15 * Math.sqrt(i.remaining_amount / maxAmount), item: i });

    const groups = [
      { label: 'Đã quá hạn', color: COLOR.red, fill: 'rgba(191,47,42,0.62)', pts: items.filter((i) => i.days_to_due < 0).map(point) },
      { label: 'Đến hạn trong 7 ngày', color: COLOR.amber, fill: 'rgba(168,104,15,0.66)', pts: items.filter((i) => i.days_to_due >= 0 && i.days_to_due <= 7).map(point) },
      { label: 'Chưa đến hạn', color: COLOR.blue, fill: 'rgba(36,74,143,0.55)', pts: items.filter((i) => i.days_to_due > 7).map(point) },
    ];

    const days = items.map((i) => i.days_to_due);
    const minX = Math.floor((Math.min(-30, Math.min.apply(null, days)) - 5) / 30) * 30;
    const maxX = Math.ceil((Math.max(60, Math.max.apply(null, days)) + 5) / 30) * 30;

    const todayLine = {
      id: 'todayLine',
      beforeDatasetsDraw(chart) {
        const { ctx, chartArea: a, scales } = chart;
        const x0 = scales.x.getPixelForValue(0);
        ctx.save();
        ctx.fillStyle = 'rgba(191,47,42,0.05)';
        ctx.fillRect(a.left, a.top, Math.max(0, x0 - a.left), a.bottom - a.top);
        ctx.strokeStyle = COLOR.red;
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.moveTo(x0, a.top);
        ctx.lineTo(x0, a.bottom);
        ctx.stroke();
        ctx.fillStyle = COLOR.red;
        ctx.font = '600 12px ' + Chart.defaults.font.family;
        ctx.textAlign = 'center';
        ctx.fillText('Hôm nay', x0, a.top - 7);
        ctx.restore();
      },
    };

    box.style.height = Math.max(270, lanes.length * 46 + 96) + 'px';
    mount('timelineChart', {
      type: 'bubble',
      data: { datasets: groups.map((g) => ({ label: g.label, data: g.pts, backgroundColor: g.fill, borderColor: g.color, borderWidth: 1.5 })) },
      plugins: [todayLine],
      options: {
        responsive: true,
        maintainAspectRatio: false,
        layout: { padding: { top: 22, right: 12 } },
        onClick(evt, els, chart) {
          if (!els.length) return;
          const it = chart.data.datasets[els[0].datasetIndex].data[els[0].index].item;
          window.location.href = 'transactions.php?q=' + encodeURIComponent(it.invoice_number);
        },
        onHover(evt, els) { evt.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
        scales: {
          x: {
            type: 'linear', min: minX, max: maxX, border: { display: false }, grid: { color: COLOR.rule },
            ticks: { stepSize: 30, callback: (v) => (v === 0 ? '' : (v < 0 ? Math.abs(v) + ' ngày trước' : v + ' ngày nữa')) },
          },
          y: {
            type: 'linear', min: -0.6, max: lanes.length - 0.4, reverse: true, border: { display: false }, grid: { color: COLOR.rule },
            ticks: { stepSize: 1, callback: (v) => (Number.isInteger(v) && lanes[v] ? wrap(lanes[v], window.innerWidth < 576 ? 11 : 22) : '') },
          },
        },
        plugins: {
          legend: { display: false },
          tooltip: {
            displayColors: false,
            callbacks: {
              title: (c) => c[0].raw.item.supplier_name,
              label: (c) => {
                const it = c.raw.item;
                const when = it.days_to_due < 0 ? 'Quá hạn ' + (-it.days_to_due) + ' ngày (hạn ' + App.date(it.due_date) + ')'
                  : (it.days_to_due === 0 ? 'Đến hạn hôm nay' : 'Đến hạn sau ' + it.days_to_due + ' ngày (' + App.date(it.due_date) + ')');
                return ['Hóa đơn ' + it.invoice_number, 'Còn nợ ' + App.money(it.remaining_amount), when];
              },
            },
          },
        },
      },
    });
  }

  // ------------------------------------------------------------------ các biểu đồ cột

  function renderAging(rows) {
    mount('agingChart', {
      type: 'bar',
      data: {
        labels: rows.map((r) => wrap(r.label, 7)),
        datasets: [{ label: 'Còn nợ', data: rows.map((r) => r.amount), backgroundColor: ['#d9a441', '#d6803a', '#cc5a35', COLOR.red], borderRadius: 3, maxBarThickness: 46 }],
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        scales: { x: { grid: { display: false }, border: { color: COLOR.rule }, ticks: { maxRotation: 0, autoSkip: false, font: { size: 11 } } }, y: moneyAxis },
        plugins: {
          legend: { display: false },
          tooltip: { displayColors: false, callbacks: { label: (c) => [App.money(c.parsed.y), App.num(rows[c.dataIndex].count) + ' hóa đơn'] } },
        },
      },
    });
  }

  function renderCategory(rows) {
    if (!rows.length) {
      document.getElementById('categoryChart').closest('.chart-box').innerHTML = '<div class="empty-note">Chưa có công nợ nào.</div>';
      return;
    }
    document.getElementById('categoryChart').parentElement.style.height = Math.max(240, rows.length * 38 + 50) + 'px';
    mount('categoryChart', {
      type: 'bar',
      data: { labels: rows.map((r) => wrap(r.category_name, 20)), datasets: [{ label: 'Còn nợ', data: rows.map((r) => r.outstanding), backgroundColor: COLOR.blue, borderRadius: 3, maxBarThickness: 22 }] },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        scales: { x: { ticks: { callback: (v) => App.shortMoney(v) }, grid: { color: COLOR.rule }, border: { display: false }, beginAtZero: true }, y: { grid: { display: false }, border: { color: COLOR.rule }, ticks: { autoSkip: false } } },
        plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: { label: (c) => App.money(c.parsed.x) } } },
      },
    });
  }

  function renderMonthly(rows) {
    mount('monthlyChart', {
      type: 'bar',
      data: {
        labels: rows.map((r) => r.label),
        datasets: [
          { label: 'Tổng tiền hóa đơn', data: rows.map((r) => r.invoiced), backgroundColor: COLOR.blue, borderRadius: 3, maxBarThickness: 26 },
          { label: 'Đã trả', data: rows.map((r) => r.paid), backgroundColor: COLOR.green, borderRadius: 3, maxBarThickness: 26 },
        ],
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        scales: { x: { grid: { display: false }, border: { color: COLOR.rule }, ticks: { maxRotation: 0, autoSkip: false } }, y: moneyAxis },
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true } }, tooltip: { callbacks: { title: (c) => rows[c[0].dataIndex].title, label: tooltipMoney } } },
      },
    });
  }

  function renderRating(rows) {
    mount('ratingChart', {
      type: 'bar',
      data: {
        labels: rows.map((r) => wrap(r.label, 9)),
        datasets: [{ label: 'Nhà cung cấp', data: rows.map((r) => r.count), backgroundColor: [COLOR.red, '#d6803a', '#7d8fb0', COLOR.green, '#c3ccc5'], borderRadius: 3, maxBarThickness: 40 }],
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        scales: { x: { grid: { display: false }, border: { color: COLOR.rule }, ticks: { maxRotation: 0, autoSkip: false, font: { size: 11 } } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: COLOR.rule }, border: { display: false } } },
        plugins: { legend: { display: false }, tooltip: { displayColors: false, callbacks: { label: (c) => App.num(c.parsed.y) + ' nhà cung cấp' } } },
      },
    });
  }

  // ------------------------------------------------------------------ danh sách

  function link(supplierId, name) {
    return '<a class="entity-name" href="supplier.php?id=' + supplierId + '">' + App.esc(name) + '</a>';
  }

  function renderTopDebt(rows) {
    const el = document.getElementById('topDebtList');
    if (!rows.length) { el.innerHTML = '<li class="empty-note">Chưa có công nợ nào.</li>'; return; }
    el.innerHTML = rows.map((r) =>
      '<li><div class="li-row">' + link(r.supplier_id, r.supplier_name) + '<span class="tnum fw-semibold">' + App.money(r.outstanding) + '</span></div>' +
      App.usageBar(r.outstanding, r.credit_limit) +
      '<div class="small text-secondary mt-1">' + (r.credit_limit > 0 ? 'Hạn mức ' + App.money(r.credit_limit) : 'Chưa cấp hạn mức') + '</div></li>').join('');
  }

  function renderOverdue(rows) {
    const el = document.getElementById('overdueList');
    if (!rows.length) { el.innerHTML = '<li class="empty-note">Không có hóa đơn quá hạn.</li>'; return; }
    el.innerHTML = rows.map((r) =>
      '<li><div class="li-row"><a class="entity-name" href="transactions.php?q=' + encodeURIComponent(r.invoice_number) + '">' + App.esc(r.invoice_number) + '</a>' +
      '<span class="tnum fw-semibold">' + App.money(r.remaining_amount) + '</span></div>' +
      '<div class="li-row mt-1"><span class="small text-secondary">' + App.esc(r.supplier_name) + '</span>' +
      '<span class="pill pill-overdue">Quá hạn ' + App.num(r.days_overdue) + ' ngày</span></div></li>').join('');
  }

  function renderOverLimit(rows) {
    const el = document.getElementById('overLimitList');
    if (!rows.length) { el.innerHTML = '<li class="empty-note">Không có nhà cung cấp nào vượt hạn mức công nợ.</li>'; return; }
    el.innerHTML = rows.map((r) =>
      '<li><div class="li-row">' + link(r.supplier_id, r.supplier_name) + '<span class="tnum fw-semibold text-danger">Vượt ' + App.money(r.outstanding - r.credit_limit) + '</span></div>' +
      '<div class="small text-secondary mt-1">Công nợ ' + App.money(r.outstanding) + ', hạn mức ' + App.money(r.credit_limit) + '</div></li>').join('');
  }

  function renderRecent(rows) {
    const el = document.getElementById('recentList');
    if (!rows.length) { el.innerHTML = '<li class="empty-note">Chưa có đánh giá nào.</li>'; return; }
    el.innerHTML = rows.map((r) => {
      const text = r.comment ? (r.comment.length > 110 ? r.comment.slice(0, 110) + '…' : r.comment) : 'Không có nhận xét.';
      return '<li><div class="li-row">' + link(r.supplier_id, r.supplier_name) + '<span class="nowrap">' + App.stars(r.overall_score) + '</span></div>' +
        '<div class="small mt-1">' + App.esc(text) + '</div>' +
        '<div class="small text-secondary">' + App.esc(r.evaluator_name) + ', ' + App.date(r.evaluation_date) + '</div></li>';
    }).join('');
  }

  // ------------------------------------------------------------------ tải dữ liệu

  async function load() {
    const btn = document.getElementById('refreshBtn');
    btn.disabled = true;
    try {
      const resp = await App.api('api/dashboard.php');
      const d = resp.data;
      document.getElementById('asOf').textContent = 'Số liệu tính đến ngày ' + App.date(resp.as_of) + '.';
      renderKpis(d.kpis);
      renderTopDebt(d.top_debt);
      renderOverdue(d.overdue_top);
      renderOverLimit(d.over_limit);
      renderRecent(d.recent_ratings);
      if (chartDefaults()) {
        renderTimeline(d.timeline);
        renderAging(d.aging);
        renderCategory(d.by_category);
        renderMonthly(d.monthly);
        renderRating(d.rating_bands);
      } else {
        document.querySelectorAll('.chart-box').forEach((b) => {
          b.innerHTML = '<div class="empty-note">Không tải được thư viện biểu đồ. Hãy kiểm tra kết nối mạng rồi bấm Làm mới.</div>';
        });
      }
    } catch (err) {
      App.toast(err.message, 'danger');
      document.getElementById('asOf').textContent = 'Không tải được số liệu.';
    } finally {
      btn.disabled = false;
    }
  }

  document.getElementById('refreshBtn').addEventListener('click', load);
  load();
})();
