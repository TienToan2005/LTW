/* Trang chủ công khai: danh bạ nhà cung cấp. Tìm kiếm, lọc theo nhóm và phân trang bằng AJAX (JSON). */
(function () {
  'use strict';

  const cards = document.getElementById('cards');
  const pagerEl = document.getElementById('pager');
  const chipsEl = document.getElementById('chips');
  const form = document.getElementById('searchForm');
  const count = document.getElementById('resultCount');
  const KEYS = ['q', 'category_id', 'page'];

  const state = Object.assign({ q: '', category_id: '', page: 1, per_page: 8, total: 0 }, App.readParams(KEYS));
  state.page = Math.max(1, Number(state.page) || 1);
  let seq = 0;
  let controller = null;
  let categories = [];

  function card(s) {
    const url = 'detail.php?id=' + s.supplier_id;
    const rating = s.avg_rating === null
      ? '<span class="text-secondary small">Chưa có đánh giá</span>'
      : App.stars(s.avg_rating);
    return '<article class="card-s">' +
      '<div class="card-top">' + App.logo(s) +
        '<div class="min-w-0"><h3 class="card-name"><a href="' + url + '">' + App.esc(s.supplier_name) + '</a></h3>' +
        '<div class="card-code">' + App.esc(s.supplier_code) + '</div></div></div>' +
      '<div class="card-mid"><span class="ann-cat"><i class="bi ' + App.esc(s.category_icon) + '" aria-hidden="true"></i> ' + App.esc(s.category_name) + '</span><span class="card-rating">' + rating + '</span></div>' +
      '<ul class="card-contact">' +
        (s.phone ? '<li><i class="bi bi-telephone" aria-hidden="true"></i><span>' + App.esc(s.phone) + '</span></li>' : '') +
        (s.email ? '<li><i class="bi bi-envelope" aria-hidden="true"></i><span class="text-truncate">' + App.esc(s.email) + '</span></li>' : '') +
      '</ul>' +
      '<a class="btn btn-outline-secondary btn-sm" href="' + url + '">Xem chi tiết</a>' +
    '</article>';
  }

  function stateBox(title, text, actions) {
    return '<div class="state-box state-wide"><div class="state-title">' + App.esc(title) + '</div>' +
      (text ? '<div>' + App.esc(text) + '</div>' : '') + (actions ? '<div class="mt-2">' + actions + '</div>' : '') + '</div>';
  }

  function paintChips() {
    const all = '<button type="button" class="chip' + (state.category_id === '' ? ' on' : '') + '" data-cat="">Tất cả</button>';
    chipsEl.innerHTML = all + categories.map((c) =>
      '<button type="button" class="chip' + (String(state.category_id) === String(c.category_id) ? ' on' : '') + '" data-cat="' + c.category_id + '"><i class="bi ' + App.esc(c.category_icon) + '" aria-hidden="true"></i> ' + App.esc(c.category_name) + '</button>').join('');
  }

  async function load() {
    const mine = ++seq;
    if (controller) controller.abort();
    controller = new AbortController();
    cards.setAttribute('aria-busy', 'true');
    cards.classList.add('loading-dim');
    App.writeParams({ q: state.q, category_id: state.category_id, page: state.page > 1 ? state.page : '' });
    try {
      const resp = await App.api('api/portal.php', {
        query: { action: 'suppliers', q: state.q, category_id: state.category_id, page: state.page, per_page: state.per_page },
        signal: controller.signal,
      });
      if (mine !== seq) return;
      const d = resp.data;
      state.total = d.total;
      state.page = d.page;
      if (d.items.length === 0 && d.total > 0 && d.page > 1) { state.page = 1; return load(); }
      cards.innerHTML = d.items.length
        ? d.items.map(card).join('')
        : stateBox('Không tìm thấy nhà cung cấp nào', 'Thử từ khóa khác hoặc chọn "Tất cả" nhóm hàng.', '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="clear">Xóa bộ lọc</button>');
      count.textContent = d.total === 0 ? '' : 'Có ' + App.num(d.total) + ' nhà cung cấp';
      App.pager(pagerEl, state, (p) => { state.page = p; load(); window.scrollTo({ top: 0, behavior: 'smooth' }); });
      pagerEl.classList.toggle('d-none', d.total === 0);
    } catch (err) {
      if (err && err.name === 'AbortError') return;
      if (mine !== seq) return;
      cards.innerHTML = stateBox('Không tải được danh sách', err.message, '<button type="button" class="btn btn-sm btn-outline-secondary" data-act="retry">Thử lại</button>');
      pagerEl.classList.add('d-none');
    } finally {
      if (mine === seq) {
        cards.classList.remove('loading-dim');
        cards.removeAttribute('aria-busy');
      }
    }
  }

  async function loadCategories() {
    try {
      categories = (await App.api('api/portal.php', { query: { action: 'categories' } })).data.items;
    } catch (_) { categories = []; }
    paintChips();
  }

  form.addEventListener('submit', (e) => { e.preventDefault(); state.q = form.elements.q.value.trim(); state.page = 1; load(); });
  form.elements.q.addEventListener('input', App.debounce(() => { state.q = form.elements.q.value.trim(); state.page = 1; load(); }, 280));

  chipsEl.addEventListener('click', (e) => {
    const b = e.target.closest('[data-cat]');
    if (!b) return;
    state.category_id = b.dataset.cat;
    state.page = 1;
    paintChips();
    load();
  });

  cards.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-act]');
    if (!btn) return;
    if (btn.dataset.act === 'retry') return load();
    if (btn.dataset.act === 'clear') {
      Object.assign(state, { q: '', category_id: '', page: 1 });
      form.elements.q.value = '';
      paintChips();
      load();
    }
  });

  form.elements.q.value = state.q || '';
  paintChips();
  loadCategories();
  load();
})();
