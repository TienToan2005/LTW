/*
 * Bảng giao dịch và công nợ (lọc, sắp xếp, phân trang, thêm, sửa, ghi nhận thanh toán, xóa), tất cả bằng AJAX.
 * Dùng ở trang Giao dịch (mọi nhà cung cấp) và ở tab Giao dịch của trang chi tiết nhà cung cấp (một nhà cung cấp).
 *   const view = TransactionsView.mount(rootEl, { supplierId: 3 | null, urlState: true | false, onLoad(state) {} });
 *   view.openCreate();
 */
window.TransactionsView = (function () {
  'use strict';

  const STATUS_OPTIONS = [
    ['', 'Tất cả'], ['open', 'Còn nợ'], ['overdue', 'Quá hạn'], ['due_soon', 'Đến hạn trong 7 ngày'],
    ['unpaid', 'Chưa trả'], ['partial', 'Trả một phần'], ['paid', 'Đã trả'],
  ];
  const KEYS = ['q', 'supplier_id', 'status', 'date_from', 'date_to', 'sort', 'dir', 'page', 'per_page'];

  function mount(root, opts) {
    const options = Object.assign({ supplierId: null, urlState: false, onLoad: null }, opts || {});
    const fixed = options.supplierId !== null && options.supplierId !== undefined;
    const cols = 8;

    const state = Object.assign(
      { q: '', supplier_id: fixed ? String(options.supplierId) : '', status: '', date_from: '', date_to: '', sort: 'date', dir: 'desc', page: 1, per_page: 10 },
      options.urlState ? App.readParams(KEYS) : {}
    );
    if (fixed) state.supplier_id = String(options.supplierId);
    state.page = Number(state.page) || 1;
    state.per_page = Number(state.per_page) || 10;

    root.innerHTML =
      '<section class="panel">' +
      '<form class="filter-bar" data-el="filters" role="search" aria-label="Lọc giao dịch">' +
      '<div class="f-search"><label class="form-label" for="txq">Tìm kiếm</label><div class="input-icon"><i class="bi bi-search" aria-hidden="true"></i>' +
      '<input class="form-control" id="txq" type="search" placeholder="Số hóa đơn, nhà cung cấp, nội dung" autocomplete="off"></div></div>' +
      (fixed ? '' : '<div class="f-sm"><label class="form-label" for="txsup">Nhà cung cấp</label><select class="form-select" id="txsup"></select></div>') +
      '<div class="f-sm"><label class="form-label" for="txstatus">Trạng thái</label><select class="form-select" id="txstatus">' +
      STATUS_OPTIONS.map((o) => '<option value="' + o[0] + '">' + o[1] + '</option>').join('') + '</select></div>' +
      '<div class="f-sm" style="flex-basis:150px"><label class="form-label" for="txfrom">Từ ngày</label><input class="form-control" type="date" id="txfrom"></div>' +
      '<div class="f-sm" style="flex-basis:150px"><label class="form-label" for="txto">Đến ngày</label><input class="form-control" type="date" id="txto"></div>' +
      '<button type="button" class="btn btn-link btn-sm mb-1" data-el="reset">Xóa bộ lọc</button></form>' +
      '<div class="table-responsive"><table class="table table-ledger table-hover"><thead><tr>' +
      '<th class="col-name" data-sort="invoice">Hóa đơn</th>' +
      '<th data-sort="date">Ngày hóa đơn</th><th data-sort="due">Hạn thanh toán</th>' +
      '<th class="num" data-sort="total" data-dir="desc">Tổng tiền</th><th class="num">Đã trả</th>' +
      '<th class="num" data-sort="remaining" data-dir="desc">Còn lại</th><th>Trạng thái</th>' +
      '<th><span class="visually-hidden">Thao tác</span></th></tr></thead>' +
      '<tbody data-el="tbody"></tbody><tfoot data-el="tfoot"></tfoot></table></div>' +
      '<div class="list-foot" data-el="foot"></div></section>';

    const el = (name) => root.querySelector('[data-el="' + name + '"]');
    const $ = (id) => root.querySelector('#' + id);
    const tbody = el('tbody');
    const tfoot = el('tfoot');
    let items = [];
    let controller = null;
    let seq = 0;

    const paintSort = App.bindSort(root.querySelector('thead'), state, () => load());

    // ------------------------------------------------------------ tải và vẽ danh sách

    function filters() {
      return { q: state.q, supplier_id: fixed ? options.supplierId : state.supplier_id, status: state.status, date_from: state.date_from, date_to: state.date_to };
    }

    function syncControls() {
      $('txq').value = state.q;
      $('txstatus').value = state.status;
      $('txfrom').value = state.date_from;
      $('txto').value = state.date_to;
      if (!fixed && $('txsup').options.length) $('txsup').value = state.supplier_id;
    }

    function hasFilters() {
      const f = filters();
      return Object.keys(f).some((k) => !(fixed && k === 'supplier_id') && f[k] !== '' && f[k] !== null);
    }

    function dueCell(t) {
      return App.date(t.due_date) + (t.is_overdue ? '<div class="small text-danger">Trễ ' + App.num(t.days_overdue) + ' ngày</div>' : '');
    }

    function row(t) {
      const actions =
        (t.has_invoice ? '<a class="btn btn-outline-secondary btn-icon" href="api/invoice.php?id=' + t.transaction_id + '" target="_blank" rel="noopener" title="Xem file hóa đơn" aria-label="Xem file hóa đơn ' + App.esc(t.invoice_number) + '"><i class="bi bi-paperclip"></i></a> ' : '') +
        (t.remaining_amount > 0 ? '<button type="button" class="btn btn-outline-secondary btn-icon" data-act="pay" data-id="' + t.transaction_id + '" title="Ghi nhận thanh toán" aria-label="Ghi nhận thanh toán cho hóa đơn ' + App.esc(t.invoice_number) + '"><i class="bi bi-cash-coin"></i></button> ' : '') +
        '<button type="button" class="btn btn-outline-secondary btn-icon" data-act="edit" data-id="' + t.transaction_id + '" title="Sửa" aria-label="Sửa hóa đơn ' + App.esc(t.invoice_number) + '"><i class="bi bi-pencil"></i></button>' +
        (App.isAdmin() ? ' <button type="button" class="btn btn-outline-danger btn-icon" data-act="delete" data-id="' + t.transaction_id + '" title="Xóa" aria-label="Xóa hóa đơn ' + App.esc(t.invoice_number) + '"><i class="bi bi-trash"></i></button>' : '');
      return '<tr>' +
        '<td><div class="fw-medium">' + App.esc(t.invoice_number) + '</div>' +
        (fixed ? '' : '<div class="small"><a class="entity-name" href="supplier.php?id=' + t.supplier_id + '#giao-dich">' + App.esc(t.supplier_name) + '</a></div>') +
        (t.description ? '<div class="small text-secondary text-truncate" style="max-width:300px" title="' + App.esc(t.description) + '">' + App.esc(t.description) + '</div>' : '') + '</td>' +
        '<td class="nowrap">' + App.date(t.transaction_date) + '</td>' +
        '<td class="nowrap">' + dueCell(t) + '</td>' +
        '<td class="num">' + App.num(t.total_amount) + '</td>' +
        '<td class="num">' + App.num(t.paid_amount) + '</td>' +
        '<td class="num fw-semibold' + (t.is_overdue ? ' text-danger' : '') + '">' + App.num(t.remaining_amount) + '</td>' +
        '<td>' + App.paymentPill(t.display_status, t.days_overdue) + '</td>' +
        '<td class="text-end nowrap">' + actions + '</td></tr>';
    }

    function render(data) {
      items = data.items;
      const pages = Math.max(1, Math.ceil(data.total / state.per_page));
      if (data.items.length === 0 && state.page > pages) { state.page = pages; load(); return; }
      if (data.items.length === 0) {
        tbody.innerHTML = hasFilters()
          ? App.stateRow(cols, 'Không có giao dịch nào khớp bộ lọc', 'Thử bỏ bớt bộ lọc hoặc đổi khoảng ngày.', '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="clear">Xóa bộ lọc</button>')
          : App.stateRow(cols, 'Chưa có giao dịch nào', 'Thêm hóa đơn đầu tiên để theo dõi công nợ.', '<button type="button" class="btn btn-sm btn-primary" data-act="add">Thêm giao dịch</button>');
        tfoot.innerHTML = '';
      } else {
        tbody.innerHTML = data.items.map(row).join('');
        const t = data.totals;
        tfoot.innerHTML = '<tr><td colspan="3">Tổng cộng, ' + App.num(data.total) + ' giao dịch</td>' +
          '<td class="num">' + App.num(t.total_amount) + '</td><td class="num">' + App.num(t.paid_amount) + '</td>' +
          '<td class="num">' + App.num(t.remaining_amount) + '</td><td colspan="2"></td></tr>';
      }
      App.pager(el('foot'), { page: state.page, per_page: state.per_page, total: data.total }, (p) => { state.page = p; load(); });
    }

    async function load() {
      if (controller) controller.abort();
      controller = new AbortController();
      const mine = ++seq;
      tbody.classList.add('loading-dim');
      paintSort();
      if (options.urlState) {
        const isDefaultSort = state.sort === 'date' && state.dir === 'desc';
        App.writeParams(Object.assign({}, filters(), isDefaultSort ? {} : { sort: state.sort, dir: state.dir }, { page: state.page > 1 ? state.page : '' }));
      }
      if (options.onLoad) options.onLoad(Object.assign({ sort: state.sort, dir: state.dir }, filters()));
      try {
        const resp = await App.api('api/transactions.php', {
          query: Object.assign({ action: 'list', sort: state.sort, dir: state.dir, page: state.page, per_page: state.per_page }, filters()),
          signal: controller.signal,
        });
        if (mine !== seq) return;
        render(resp.data);
      } catch (err) {
        if (err.name === 'AbortError') return;
        tbody.innerHTML = App.stateRow(cols, 'Không tải được danh sách', err.message, '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="retry">Thử lại</button>');
        tfoot.innerHTML = '';
      } finally {
        if (mine === seq) tbody.classList.remove('loading-dim');
      }
    }

    function changed() {
      load();
      document.dispatchEvent(new CustomEvent('srm:data-changed'));
    }

    function clearFilters() {
      Object.assign(state, { q: '', status: '', date_from: '', date_to: '', page: 1 });
      if (!fixed) state.supplier_id = '';
      syncControls();
      load();
    }

    function applyControls() {
      state.q = $('txq').value.trim();
      if (!fixed) state.supplier_id = $('txsup').value;
      state.status = $('txstatus').value;
      state.date_from = $('txfrom').value;
      state.date_to = $('txto').value;
      state.page = 1;
      load();
    }

    el('filters').addEventListener('submit', (e) => e.preventDefault());
    $('txq').addEventListener('input', App.debounce(applyControls, 300));
    ['txstatus', 'txfrom', 'txto'].forEach((id) => $(id).addEventListener('change', applyControls));
    if (!fixed) $('txsup').addEventListener('change', applyControls);
    el('reset').addEventListener('click', clearFilters);

    // ------------------------------------------------------------ hộp thoại thêm / sửa

    const txModal = document.getElementById('txModal');
    const txForm = document.getElementById('txForm');
    const txTitle = document.getElementById('txModalTitle');
    const fTotal = txForm.elements.total_amount;
    const fPaid = txForm.elements.paid_amount;
    let dueTouched = false;
    let editing = null;

    if (!txForm.dataset.bound) {
      txForm.dataset.bound = '1';
      App.moneyInput(fTotal);
      App.moneyInput(fPaid);
    }

    function onDateChange() {
      const d = txForm.elements.transaction_date.value;
      if (!dueTouched && d) txForm.elements.due_date.value = App.addDays(d, 30);
    }

    async function openForm(t) {
      editing = t || null;
      txForm.reset();
      App.clearErrors(txForm);
      dueTouched = !!t;
      txForm.elements.transaction_id.value = t ? t.transaction_id : '';
      txTitle.textContent = t ? 'Sửa giao dịch' : 'Thêm giao dịch';

      let meta;
      try { meta = await App.loadMeta(true); } catch (err) { App.toast(err.message, 'danger'); return; }
      const select = txForm.elements.supplier_id;
      select.innerHTML = '<option value="">Chọn nhà cung cấp</option>' + meta.suppliers.map((s) =>
        '<option value="' + s.supplier_id + '"' + (s.status !== 'active' && (!t || t.supplier_id !== s.supplier_id) ? ' disabled' : '') + '>' +
        App.esc(s.supplier_name) + ' (' + App.esc(s.supplier_code) + ')' + (s.status !== 'active' ? ', ngừng hợp tác' : '') + '</option>').join('');

      if (t) {
        select.value = String(t.supplier_id);
        txForm.elements.invoice_number.value = t.invoice_number;
        txForm.elements.transaction_date.value = t.transaction_date;
        txForm.elements.due_date.value = t.due_date;
        txForm.elements.description.value = t.description || '';
        App.setMoney(fTotal, t.total_amount);
        App.setMoney(fPaid, t.paid_amount);
      } else {
        if (fixed) select.value = String(options.supplierId);
        const today = App.todayIso();
        txForm.elements.transaction_date.value = today;
        txForm.elements.due_date.value = App.addDays(today, 30);
        App.setMoney(fTotal, '');
        App.setMoney(fPaid, '');
      }
      select.disabled = fixed;

      const hasFile = !!(t && t.has_invoice);
      document.getElementById('txCurrentFile').classList.toggle('d-none', !hasFile);
      if (hasFile) document.getElementById('txFileLink').href = 'api/invoice.php?id=' + t.transaction_id;
      App.modal('txModal').show();
    }

    txForm.elements.transaction_date.addEventListener('change', onDateChange);
    txForm.elements.due_date.addEventListener('input', () => { dueTouched = true; });
    txModal.addEventListener('shown.bs.modal', () => {
      (editing ? txForm.elements.invoice_number : (fixed ? txForm.elements.invoice_number : txForm.elements.supplier_id)).focus();
    });

    txForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      App.clearErrors(txForm);
      const fd = new FormData(txForm);
      fd.set('total_amount', App.moneyValue(fTotal));
      fd.set('paid_amount', App.moneyValue(fPaid) || '0');
      if (txForm.elements.supplier_id.disabled) fd.set('supplier_id', txForm.elements.supplier_id.value);
      const file = txForm.elements.invoice_file.files[0];
      if (file && file.size > 5 * 1024 * 1024) {
        App.showFormErrors(txForm, { errors: { invoice_file: 'File hóa đơn không được lớn hơn 5 MB.' } });
        return;
      }
      const btn = txForm.querySelector('[type="submit"]');
      App.setBusy(btn, true);
      try {
        const resp = await App.api('api/transactions.php', { method: 'POST', query: { action: 'save' }, form: fd });
        App.modal('txModal').hide();
        App.notifyResult(resp);
        changed();
      } catch (err) {
        App.showFormErrors(txForm, err);
      } finally {
        App.setBusy(btn, false);
      }
    });

    // ------------------------------------------------------------ ghi nhận thanh toán

    const payModal = document.getElementById('payModal');
    const payForm = document.getElementById('payForm');
    const payAmount = payForm.elements.amount;
    let paying = null;
    if (!payForm.dataset.bound) {
      payForm.dataset.bound = '1';
      App.moneyInput(payAmount);
    }

    function openPay(t) {
      paying = t;
      payForm.reset();
      App.clearErrors(payForm);
      payForm.elements.transaction_id.value = t.transaction_id;
      document.getElementById('payInfo').innerHTML =
        '<dt>Hóa đơn</dt><dd>' + App.esc(t.invoice_number) + ', ' + App.esc(t.supplier_name) + '</dd>' +
        '<dt>Tổng tiền</dt><dd class="tnum">' + App.money(t.total_amount) + '</dd>' +
        '<dt>Đã trả</dt><dd class="tnum">' + App.money(t.paid_amount) + '</dd>' +
        '<dt>Còn lại</dt><dd class="tnum fw-semibold">' + App.money(t.remaining_amount) + '</dd>';
      App.setMoney(payAmount, t.remaining_amount);
      App.modal('payModal').show();
    }

    document.getElementById('payAll').addEventListener('click', () => { if (paying) App.setMoney(payAmount, paying.remaining_amount); payAmount.focus(); });
    payModal.addEventListener('shown.bs.modal', () => { payAmount.focus(); payAmount.select(); });
    payForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      App.clearErrors(payForm);
      const btn = payForm.querySelector('[type="submit"]');
      App.setBusy(btn, true);
      try {
        const resp = await App.api('api/transactions.php', {
          method: 'POST', query: { action: 'pay' },
          json: { transaction_id: Number(payForm.elements.transaction_id.value), amount: App.moneyValue(payAmount) },
        });
        App.modal('payModal').hide();
        App.notifyResult(resp);
        changed();
      } catch (err) {
        App.showFormErrors(payForm, err);
      } finally {
        App.setBusy(btn, false);
      }
    });

    // ------------------------------------------------------------ xóa và các nút trong bảng

    async function remove(t) {
      const ok = await App.confirm({
        title: 'Xóa giao dịch?',
        message: 'Xóa hóa đơn <strong>' + App.esc(t.invoice_number) + '</strong> của ' + App.esc(t.supplier_name) + ' (' + App.money(t.total_amount) + ')? Công nợ sẽ được tính lại. Không thể hoàn tác.',
        confirmText: 'Xóa giao dịch',
      });
      if (!ok) return;
      try {
        const resp = await App.api('api/transactions.php', { method: 'POST', query: { action: 'delete' }, json: { transaction_id: t.transaction_id } });
        App.notifyResult(resp);
        changed();
      } catch (err) {
        App.toast(err.message, 'danger');
      }
    }

    tbody.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-act]');
      if (!btn) return;
      const act = btn.dataset.act;
      if (act === 'clear') return clearFilters();
      if (act === 'retry') return load();
      if (act === 'add') return openForm(null);
      const t = items.find((x) => x.transaction_id === Number(btn.dataset.id));
      if (!t) return;
      if (act === 'pay') openPay(t);
      else if (act === 'edit') openForm(t);
      else if (act === 'delete') remove(t);
    });

    if (!fixed) {
      App.loadMeta().then((meta) => {
        App.fillSelect($('txsup'), meta.suppliers, { value: 'supplier_id', label: (s) => s.supplier_name, placeholder: 'Tất cả nhà cung cấp' });
        $('txsup').value = state.supplier_id;
      }).catch(() => {});
    }

    syncControls();
    load();
    return { reload: load, openCreate: () => openForm(null) };
  }

  return { mount };
})();
