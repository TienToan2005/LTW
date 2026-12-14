/*
 * Bảng đánh giá nhà cung cấp (lọc, sắp xếp, phân trang, thêm, sửa, xóa) bằng AJAX.
 * Dùng ở trang Đánh giá (mọi nhà cung cấp) và ở tab Đánh giá của trang chi tiết nhà cung cấp.
 *   const view = EvaluationsView.mount(rootEl, { supplierId: 3 | null, urlState: true | false, onLoad(state) {} });
 *   view.openCreate();
 */
window.EvaluationsView = (function () {
  'use strict';

  const KEYS = ['q', 'supplier_id', 'evaluator_id', 'min_score', 'date_from', 'date_to', 'sort', 'dir', 'page', 'per_page'];
  const SCORE_OPTIONS = [['', 'Tất cả'], ['4.5', 'Từ 4,5 trở lên'], ['4', 'Từ 4 trở lên'], ['3', 'Từ 3 trở lên']];

  function mount(root, opts) {
    const options = Object.assign({ supplierId: null, urlState: false, onLoad: null }, opts || {});
    const fixed = options.supplierId !== null && options.supplierId !== undefined;
    const cols = fixed ? 5 : 6;

    const state = Object.assign(
      { q: '', supplier_id: fixed ? String(options.supplierId) : '', evaluator_id: '', min_score: '', date_from: '', date_to: '', sort: 'date', dir: 'desc', page: 1, per_page: 10 },
      options.urlState ? App.readParams(KEYS) : {}
    );
    if (fixed) state.supplier_id = String(options.supplierId);
    state.page = Number(state.page) || 1;
    state.per_page = Number(state.per_page) || 10;

    root.innerHTML =
      '<section class="panel">' +
      '<form class="filter-bar" data-el="filters" role="search" aria-label="Lọc đánh giá">' +
      '<div class="f-search"><label class="form-label" for="evq">Tìm kiếm</label><div class="input-icon"><i class="bi bi-search" aria-hidden="true"></i>' +
      '<input class="form-control" id="evq" type="search" placeholder="Nhà cung cấp hoặc nhận xét" autocomplete="off"></div></div>' +
      (fixed ? '' : '<div class="f-sm"><label class="form-label" for="evsup">Nhà cung cấp</label><select class="form-select" id="evsup"></select></div>') +
      '<div class="f-sm"><label class="form-label" for="evuser">Người đánh giá</label><select class="form-select" id="evuser"></select></div>' +
      '<div class="f-sm" style="flex-basis:150px"><label class="form-label" for="evmin">Điểm chung</label><select class="form-select" id="evmin">' +
      SCORE_OPTIONS.map((o) => '<option value="' + o[0] + '">' + o[1] + '</option>').join('') + '</select></div>' +
      '<div class="f-sm" style="flex-basis:150px"><label class="form-label" for="evfrom">Từ ngày</label><input class="form-control" type="date" id="evfrom"></div>' +
      '<div class="f-sm" style="flex-basis:150px"><label class="form-label" for="evto">Đến ngày</label><input class="form-control" type="date" id="evto"></div>' +
      '<button type="button" class="btn btn-link btn-sm mb-1" data-el="reset">Xóa bộ lọc</button></form>' +
      '<div class="table-responsive"><table class="table table-ledger table-hover"><thead><tr>' +
      '<th data-sort="date">Ngày</th>' + (fixed ? '' : '<th class="col-name" data-sort="supplier">Nhà cung cấp</th>') +
      '<th class="num wrap" title="Chất lượng / Giao hàng / Dịch vụ">Chất lượng, giao hàng, dịch vụ</th>' +
      '<th data-sort="overall" data-dir="desc">Điểm chung</th><th class="col-comment">Nhận xét</th>' +
      '<th><span class="visually-hidden">Thao tác</span></th></tr></thead>' +
      '<tbody data-el="tbody"></tbody></table></div>' +
      '<div class="list-foot" data-el="foot"></div></section>';

    const el = (name) => root.querySelector('[data-el="' + name + '"]');
    const $ = (id) => root.querySelector('#' + id);
    const tbody = el('tbody');
    let items = [];
    let controller = null;
    let seq = 0;

    const paintSort = App.bindSort(root.querySelector('thead'), state, () => load());

    function filters() {
      return { q: state.q, supplier_id: fixed ? options.supplierId : state.supplier_id, evaluator_id: state.evaluator_id, min_score: state.min_score, date_from: state.date_from, date_to: state.date_to };
    }

    function syncControls() {
      $('evq').value = state.q;
      $('evmin').value = state.min_score;
      $('evfrom').value = state.date_from;
      $('evto').value = state.date_to;
      if (!fixed && $('evsup').options.length) $('evsup').value = state.supplier_id;
      if ($('evuser').options.length) $('evuser').value = state.evaluator_id;
    }

    function hasFilters() {
      const f = filters();
      return Object.keys(f).some((k) => !(fixed && k === 'supplier_id') && f[k] !== '' && f[k] !== null);
    }

    function row(e) {
      const comment = e.comment
        ? '<div class="text-truncate" style="max-width:300px" title="' + App.esc(e.comment) + '">' + App.esc(e.comment) + '</div>'
        : '<div class="text-secondary">Không có nhận xét</div>';
      return '<tr>' +
        '<td class="nowrap">' + App.date(e.evaluation_date) + '</td>' +
        (fixed ? '' : '<td><a class="entity-name" href="supplier.php?id=' + e.supplier_id + '#danh-gia">' + App.esc(e.supplier_name) + '</a><div class="small text-secondary">' + App.esc(e.supplier_code) + '</div></td>') +
        '<td class="num tnum" title="Chất lượng ' + e.quality_score + ', giao hàng ' + e.delivery_score + ', dịch vụ ' + e.service_score + '">' + e.quality_score + ' / ' + e.delivery_score + ' / ' + e.service_score + '</td>' +
        '<td class="nowrap">' + App.stars(e.overall_score) + '</td>' +
        '<td>' + comment + '<div class="small text-secondary">' + App.esc(e.evaluator_name) + '</div></td>' +
        '<td class="text-end nowrap">' +
        '<button type="button" class="btn btn-outline-secondary btn-icon" data-act="edit" data-id="' + e.evaluation_id + '" title="Sửa" aria-label="Sửa đánh giá ngày ' + App.date(e.evaluation_date) + '"><i class="bi bi-pencil"></i></button>' +
        (App.isAdmin() ? ' <button type="button" class="btn btn-outline-danger btn-icon" data-act="delete" data-id="' + e.evaluation_id + '" title="Xóa" aria-label="Xóa đánh giá ngày ' + App.date(e.evaluation_date) + '"><i class="bi bi-trash"></i></button>' : '') +
        '</td></tr>';
    }

    function render(data) {
      items = data.items;
      const pages = Math.max(1, Math.ceil(data.total / state.per_page));
      if (data.items.length === 0 && state.page > pages) { state.page = pages; load(); return; }
      if (data.items.length === 0) {
        tbody.innerHTML = hasFilters()
          ? App.stateRow(cols, 'Không có đánh giá nào khớp bộ lọc', 'Thử bỏ bớt bộ lọc hoặc đổi khoảng ngày.', '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="clear">Xóa bộ lọc</button>')
          : App.stateRow(cols, 'Chưa có đánh giá nào', 'Chấm điểm chất lượng, giao hàng và dịch vụ để theo dõi nhà cung cấp.', '<button type="button" class="btn btn-sm btn-primary" data-act="add">Thêm đánh giá</button>');
      } else {
        tbody.innerHTML = data.items.map(row).join('');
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
        const resp = await App.api('api/evaluations.php', {
          query: Object.assign({ action: 'list', sort: state.sort, dir: state.dir, page: state.page, per_page: state.per_page }, filters()),
          signal: controller.signal,
        });
        if (mine !== seq) return;
        render(resp.data);
      } catch (err) {
        if (err.name === 'AbortError') return;
        tbody.innerHTML = App.stateRow(cols, 'Không tải được danh sách', err.message, '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="retry">Thử lại</button>');
      } finally {
        if (mine === seq) tbody.classList.remove('loading-dim');
      }
    }

    function changed() {
      load();
      document.dispatchEvent(new CustomEvent('srm:data-changed'));
    }

    function clearFilters() {
      Object.assign(state, { q: '', evaluator_id: '', min_score: '', date_from: '', date_to: '', page: 1 });
      if (!fixed) state.supplier_id = '';
      syncControls();
      load();
    }

    function applyControls() {
      state.q = $('evq').value.trim();
      if (!fixed) state.supplier_id = $('evsup').value;
      state.evaluator_id = $('evuser').value;
      state.min_score = $('evmin').value;
      state.date_from = $('evfrom').value;
      state.date_to = $('evto').value;
      state.page = 1;
      load();
    }

    el('filters').addEventListener('submit', (e) => e.preventDefault());
    $('evq').addEventListener('input', App.debounce(applyControls, 300));
    ['evuser', 'evmin', 'evfrom', 'evto'].forEach((id) => $(id).addEventListener('change', applyControls));
    if (!fixed) $('evsup').addEventListener('change', applyControls);
    el('reset').addEventListener('click', clearFilters);

    // ------------------------------------------------------------ hộp thoại thêm / sửa

    const modalEl = document.getElementById('evModal');
    const form = document.getElementById('evForm');
    const title = document.getElementById('evModalTitle');
    const overall = document.getElementById('evOverall');
    let editing = null;

    function updateOverall() {
      const v = ['quality_score', 'delivery_score', 'service_score'].map((n) => {
        const c = form.querySelector('input[name="' + n + '"]:checked');
        return c ? Number(c.value) : null;
      });
      if (v.some((x) => x === null)) { overall.textContent = 'Chọn đủ 3 mục để xem điểm chung.'; return; }
      const avg = Math.round(((v[0] + v[1] + v[2]) / 3) * 100) / 100;
      overall.innerHTML = 'Điểm chung của lần đánh giá này: <strong>' + App.score(avg) + '</strong> trên 5.';
    }
    form.querySelectorAll('input[type="radio"]').forEach((r) => r.addEventListener('change', updateOverall));

    async function openForm(e) {
      editing = e || null;
      form.reset();
      App.clearErrors(form);
      form.elements.evaluation_id.value = e ? e.evaluation_id : '';
      title.textContent = e ? 'Sửa đánh giá' : 'Thêm đánh giá';

      let meta;
      try { meta = await App.loadMeta(true); } catch (err) { App.toast(err.message, 'danger'); return; }
      const select = form.elements.supplier_id;
      App.fillSelect(select, meta.suppliers, {
        value: 'supplier_id', label: (s) => s.supplier_name + ' (' + s.supplier_code + ')' + (s.status !== 'active' ? ', ngừng hợp tác' : ''), placeholder: 'Chọn nhà cung cấp',
      });
      if (e) {
        select.value = String(e.supplier_id);
        form.elements.evaluation_date.value = e.evaluation_date;
        ['quality_score', 'delivery_score', 'service_score'].forEach((n) => {
          const r = form.querySelector('input[name="' + n + '"][value="' + e[n] + '"]');
          if (r) r.checked = true;
        });
        form.elements.comment.value = e.comment || '';
      } else {
        if (fixed) select.value = String(options.supplierId);
        form.elements.evaluation_date.value = App.todayIso();
      }
      select.disabled = fixed || !!e;
      updateOverall();
      App.modal('evModal').show();
    }

    modalEl.addEventListener('shown.bs.modal', () => {
      const first = form.elements.supplier_id.disabled ? form.querySelector('input[name="quality_score"]') : form.elements.supplier_id;
      first.focus();
    });

    form.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      App.clearErrors(form);
      const body = {
        evaluation_id: form.elements.evaluation_id.value || null,
        supplier_id: form.elements.supplier_id.value,
        evaluation_date: form.elements.evaluation_date.value,
        comment: form.elements.comment.value,
      };
      ['quality_score', 'delivery_score', 'service_score'].forEach((n) => {
        const c = form.querySelector('input[name="' + n + '"]:checked');
        body[n] = c ? c.value : '';
      });
      const btn = form.querySelector('[type="submit"]');
      App.setBusy(btn, true);
      try {
        const resp = await App.api('api/evaluations.php', { method: 'POST', query: { action: 'save' }, json: body });
        App.modal('evModal').hide();
        App.toast(resp.message + (resp.avg_rating === null ? '' : ' Điểm trung bình của nhà cung cấp hiện là ' + App.score(resp.avg_rating) + '.'));
        changed();
      } catch (err) {
        App.showFormErrors(form, err);
      } finally {
        App.setBusy(btn, false);
      }
    });

    async function remove(e) {
      const ok = await App.confirm({
        title: 'Xóa đánh giá?',
        message: 'Xóa đánh giá ngày ' + App.date(e.evaluation_date) + ' của <strong>' + App.esc(e.supplier_name) + '</strong>? Điểm trung bình của nhà cung cấp sẽ được tính lại. Không thể hoàn tác.',
        confirmText: 'Xóa đánh giá',
      });
      if (!ok) return;
      try {
        const resp = await App.api('api/evaluations.php', { method: 'POST', query: { action: 'delete' }, json: { evaluation_id: e.evaluation_id } });
        App.toast(resp.message + (resp.avg_rating === null ? ' Nhà cung cấp chưa còn đánh giá nào.' : ' Điểm trung bình của nhà cung cấp hiện là ' + App.score(resp.avg_rating) + '.'));
        changed();
      } catch (err) {
        App.toast(err.message, 'danger');
      }
    }

    tbody.addEventListener('click', (ev) => {
      const btn = ev.target.closest('[data-act]');
      if (!btn) return;
      const act = btn.dataset.act;
      if (act === 'clear') return clearFilters();
      if (act === 'retry') return load();
      if (act === 'add') return openForm(null);
      const e = items.find((x) => x.evaluation_id === Number(btn.dataset.id));
      if (!e) return;
      if (act === 'edit') openForm(e);
      else if (act === 'delete') remove(e);
    });

    App.loadMeta().then((meta) => {
      if (!fixed) {
        App.fillSelect($('evsup'), meta.suppliers, { value: 'supplier_id', label: (s) => s.supplier_name, placeholder: 'Tất cả nhà cung cấp' });
        $('evsup').value = state.supplier_id;
      }
      App.fillSelect($('evuser'), meta.evaluators, { value: 'user_id', label: (u) => u.full_name, placeholder: 'Tất cả' });
      $('evuser').value = state.evaluator_id;
    }).catch(() => {});

    syncControls();
    load();
    return { reload: load, openCreate: () => openForm(null) };
  }

  return { mount };
})();
