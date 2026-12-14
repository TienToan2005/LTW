/* Tiện ích dùng chung cho mọi trang: gọi API (AJAX), thông báo, hộp thoại xác nhận, định dạng, phân trang... */
(function () {
  'use strict';

  const NUM = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 });
  const SCORE = new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  // ------------------------------------------------------------------ gọi API

  class ApiError extends Error {
    constructor(message, status, errors, code, payload) {
      super(message);
      this.status = status;
      this.errors = errors || {};
      this.code = code || '';
      this.payload = payload || null;
    }
  }

  function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
  }

  function toQuery(obj) {
    const p = new URLSearchParams();
    Object.entries(obj || {}).forEach(([k, v]) => {
      if (v === undefined || v === null || v === '' || v === false) return;
      p.set(k, v === true ? '1' : String(v));
    });
    return p.toString();
  }

  /**
   * Gọi một endpoint JSON.
   *   api('api/suppliers.php', { query: { action: 'list', page: 1 } })
   *   api('api/suppliers.php?action=delete', { method: 'POST', json: { supplier_id: 3 } })
   *   api('api/suppliers.php?action=save', { method: 'POST', form: formData })
   * Trả về toàn bộ phản hồi {ok, data, message?, warning?...}; lỗi thì ném ApiError.
   */
  async function api(url, { method = 'GET', query, json, form, signal } = {}) {
    let target = url;
    const qs = toQuery(query);
    if (qs) target += (target.includes('?') ? '&' : '?') + qs;

    const headers = { Accept: 'application/json' };
    const options = { method, headers, credentials: 'same-origin', signal };
    if (method !== 'GET') headers['X-CSRF-Token'] = csrfToken();
    if (json !== undefined) {
      headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(json);
    } else if (form) {
      options.body = form;
    }

    let res;
    try {
      res = await fetch(target, options);
    } catch (e) {
      if (e && e.name === 'AbortError') throw e;
      throw new ApiError('Không kết nối được máy chủ. Hãy kiểm tra mạng rồi thử lại.', 0, {}, 'network');
    }

    let payload = null;
    try { payload = await res.json(); } catch (_) { /* phản hồi không phải JSON */ }

    if (!res.ok || !payload || payload.ok !== true) {
      const code = (payload && payload.code) || '';
      if (res.status === 401 && code === 'unauthenticated') {
        window.location.href = 'login.php?expired=1';
      }
      throw new ApiError(
        (payload && payload.message) || ('Máy chủ trả về lỗi (' + res.status + ').'),
        res.status, payload && payload.errors, code, payload
      );
    }
    return payload;
  }

  // ------------------------------------------------------------------ định dạng

  function esc(value) {
    return String(value === null || value === undefined ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  const num = (n) => NUM.format(Number(n) || 0);
  const money = (n) => NUM.format(Number(n) || 0) + ' ₫';
  const score = (n) => SCORE.format(Number(n) || 0);

  /** Số tiền ngắn gọn cho trục biểu đồ và ô hẹp: 1,36 tỷ, 615 triệu. */
  function shortMoney(n) {
    const v = Number(n) || 0;
    const a = Math.abs(v);
    if (a >= 1e9) return NUM.format(Math.round(v / 1e7) / 100) + ' tỷ';
    if (a >= 1e6) return NUM.format(Math.round(v / 1e4) / 100) + ' triệu';
    if (a >= 1e3) return NUM.format(Math.round(v / 10) / 100) + ' nghìn';
    return NUM.format(v);
  }

  /** 2026-10-26 thành 26/10/2026. */
  function date(iso) {
    if (!iso) return '';
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso);
    return m ? m[3] + '/' + m[2] + '/' + m[1] : String(iso);
  }

  function todayIso() {
    const d = new Date();
    const pad = (x) => String(x).padStart(2, '0');
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  }

  function addDays(iso, days) {
    const [y, m, d] = iso.split('-').map(Number);
    const dt = new Date(y, m - 1, d + days);
    const pad = (x) => String(x).padStart(2, '0');
    return dt.getFullYear() + '-' + pad(dt.getMonth() + 1) + '-' + pad(dt.getDate());
  }

  /** Năm sao (có nửa sao) và số điểm. */
  function stars(value) {
    if (value === null || value === undefined) return '<span class="text-secondary small">Chưa đánh giá</span>';
    const v = Math.round(Number(value) * 2) / 2;
    let html = '<span class="stars" aria-hidden="true">';
    for (let i = 1; i <= 5; i++) {
      if (v >= i) html += '<i class="bi bi-star-fill"></i>';
      else if (v >= i - 0.5) html += '<i class="bi bi-star-half"></i>';
      else html += '<i class="bi bi-star"></i>';
    }
    return html + '</span><span class="rating-num">' + score(value) + '</span><span class="visually-hidden"> trên 5 sao</span>';
  }

  /** Nhãn trạng thái thanh toán. */
  function paymentPill(status, daysOverdue) {
    switch (status) {
      case 'overdue': return '<span class="pill pill-overdue">Quá hạn ' + num(daysOverdue) + ' ngày</span>';
      case 'partial': return '<span class="pill pill-partial">Trả một phần</span>';
      case 'paid': return '<span class="pill pill-paid">Đã trả</span>';
      default: return '<span class="pill pill-unpaid">Chưa trả</span>';
    }
  }

  function supplierPill(status) {
    return status === 'active'
      ? '<span class="pill pill-active">Đang hợp tác</span>'
      : '<span class="pill pill-inactive">Ngừng hợp tác</span>';
  }

  function rolePill(role) {
    return role === 'admin'
      ? '<span class="pill pill-role-admin">Quản trị viên</span>'
      : '<span class="pill pill-role-staff">Nhân viên</span>';
  }

  /** Chữ cái đầu của tên thương hiệu (bỏ tiền tố Công ty TNHH / CP...). */
  function brandInitial(name) {
    const cleaned = String(name || '').trim()
      .replace(/^(công ty|cty)\s+/i, '')
      .replace(/^(trách nhiệm hữu hạn|tnhh|cổ phần|cp)\s+/i, '')
      .replace(/^(một thành viên|mtv)\s+/i, '');
    return (cleaned.charAt(0) || '?').toUpperCase();
  }

  function logo(item, extraClass) {
    const cls = 'logo-box' + (extraClass ? ' ' + extraClass : '');
    if (item.logo_url) {
      return '<span class="' + cls + '"><img src="' + esc(item.logo_url) + '" alt="" loading="lazy"></span>';
    }
    return '<span class="' + cls + '" aria-hidden="true">' + esc(brandInitial(item.supplier_name)) + '</span>';
  }

  /** Thanh mức dùng hạn mức công nợ: công nợ so với hạn mức. */
  function usageBar(outstanding, limit) {
    if (!(limit > 0)) {
      return outstanding > 0 ? '<div class="small text-danger">Chưa cấp hạn mức</div>' : '<div class="small text-secondary">Chưa cấp hạn mức</div>';
    }
    const pct = Math.min(100, Math.round((outstanding / limit) * 100));
    const cls = outstanding > limit ? 'over' : (pct >= 80 ? 'warn' : '');
    return '<div class="usage ' + cls + '" role="img" aria-label="Đã dùng ' + Math.round((outstanding / limit) * 100) + '% hạn mức"><span style="width:' + pct + '%"></span></div>';
  }

  // ------------------------------------------------------------------ thông báo, xác nhận

  function toast(message, type) {
    const stack = document.getElementById('toastStack');
    if (!stack) return;
    const t = type || 'success';
    const icons = { success: 'bi-check-circle-fill', danger: 'bi-exclamation-octagon-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill' };
    const el = document.createElement('div');
    el.className = 'srm-toast t-' + t;
    el.setAttribute('role', t === 'danger' ? 'alert' : 'status');
    el.innerHTML = '<i class="bi ' + (icons[t] || icons.info) + '" aria-hidden="true"></i><div>' + esc(message) +
      '</div><button type="button" class="btn-close" aria-label="Đóng"></button>';
    stack.appendChild(el);
    const close = () => { if (el.parentNode) el.parentNode.removeChild(el); };
    el.querySelector('.btn-close').addEventListener('click', close);
    setTimeout(close, t === 'danger' || t === 'warning' ? 8000 : 4500);
  }

  /** Báo kết quả của một lần gọi API thành công, kèm cảnh báo nếu có. */
  function notifyResult(resp) {
    if (resp.message) toast(resp.message, 'success');
    if (resp.warning) toast(resp.warning, 'warning');
  }

  /** Hộp thoại xác nhận. `message` là HTML (người gọi tự escape dữ liệu). Trả về Promise<boolean>. */
  function confirmDialog(opts) {
    const o = Object.assign({ title: 'Xác nhận', message: '', confirmText: 'Xác nhận', tone: 'danger' }, opts || {});
    return new Promise((resolve) => {
      const el = document.getElementById('confirmModal');
      el.querySelector('#confirmTitle').textContent = o.title;
      el.querySelector('#confirmBody').innerHTML = o.message;
      const ok = el.querySelector('#confirmOk');
      ok.textContent = o.confirmText;
      ok.className = 'btn btn-' + o.tone;
      const modal = bootstrap.Modal.getOrCreateInstance(el);
      let result = false;
      const onOk = () => { result = true; modal.hide(); };
      const onHidden = () => {
        ok.removeEventListener('click', onOk);
        el.removeEventListener('hidden.bs.modal', onHidden);
        resolve(result);
      };
      ok.addEventListener('click', onOk);
      el.addEventListener('hidden.bs.modal', onHidden);
      modal.show();
    });
  }

  function modal(id) {
    return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
  }

  // ------------------------------------------------------------------ biểu mẫu

  function clearErrors(form) {
    form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    form.querySelectorAll('.invalid-feedback').forEach((el) => { el.textContent = ''; });
    const alert = form.querySelector('.form-alert');
    if (alert) { alert.classList.add('d-none'); alert.textContent = ''; }
  }

  /** Tô đỏ đúng ô theo lỗi từ API. Lỗi không có ô tương ứng hiện ở khung .form-alert của form. */
  function showFormErrors(form, err) {
    const errors = (err && err.errors) || {};
    let first = null;
    const loose = [];
    Object.keys(errors).forEach((name) => {
      const el = form.querySelector('[name="' + name + '"]');
      if (!el) { loose.push(errors[name]); return; }
      el.classList.add('is-invalid');
      const holder = el.closest('.field') || el.parentElement;
      const fb = holder.querySelector('.invalid-feedback');
      if (fb) fb.textContent = errors[name];
      if (!first) first = el;
    });
    if (first) first.focus();
    const alert = form.querySelector('.form-alert');
    if (alert) {
      const text = loose.length ? loose.join(' ') : (first ? '' : (err && err.message) || '');
      if (text) { alert.textContent = text; alert.classList.remove('d-none'); }
    } else if (!first) {
      toast((err && err.message) || 'Có lỗi xảy ra.', 'danger');
    }
  }

  function setBusy(button, busy, busyText) {
    if (!button) return;
    if (busy) {
      button.dataset.label = button.innerHTML;
      button.disabled = true;
      button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>' + esc(busyText || 'Đang lưu');
    } else {
      button.disabled = false;
      if (button.dataset.label !== undefined) button.innerHTML = button.dataset.label;
    }
  }

  /** Ô nhập tiền: tự thêm dấu chấm ngăn cách hàng nghìn khi gõ. Giá trị thật lấy bằng moneyValue(). */
  function moneyInput(el) {
    el.setAttribute('inputmode', 'numeric');
    el.setAttribute('autocomplete', 'off');
    el.addEventListener('input', () => {
      const digits = el.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 13);
      el.value = digits === '' ? '' : NUM.format(Number(digits));
    });
  }

  const moneyValue = (el) => el.value.replace(/\D/g, '');

  function setMoney(el, value) {
    el.value = (value === null || value === undefined || value === '') ? '' : NUM.format(Math.round(Number(value)));
  }

  function debounce(fn, ms) {
    let t;
    return function (...args) {
      clearTimeout(t);
      t = setTimeout(() => fn.apply(this, args), ms);
    };
  }

  /** Điền các <option> cho một <select>. */
  function fillSelect(select, items, { value, label, placeholder, selected } = {}) {
    const opts = [];
    if (placeholder !== undefined) opts.push('<option value="">' + esc(placeholder) + '</option>');
    items.forEach((it) => {
      const v = String(it[value]);
      opts.push('<option value="' + esc(v) + '"' + (selected !== undefined && String(selected) === v ? ' selected' : '') + '>' + esc(label(it)) + '</option>');
    });
    select.innerHTML = opts.join('');
  }

  // ------------------------------------------------------------------ danh sách: phân trang, sắp xếp, trạng thái trên URL

  function pager(host, state, go) {
    const { page, per_page: perPage, total } = state;
    const pages = Math.max(1, Math.ceil(total / perPage));
    const from = total === 0 ? 0 : (page - 1) * perPage + 1;
    const to = Math.min(total, page * perPage);

    const list = [];
    if (pages <= 7) {
      for (let i = 1; i <= pages; i++) list.push(i);
    } else {
      list.push(1);
      if (page > 3) list.push('…');
      for (let i = Math.max(2, page - 1); i <= Math.min(pages - 1, page + 1); i++) list.push(i);
      if (page < pages - 2) list.push('…');
      list.push(pages);
    }
    const item = (label, target, disabled, active, aria) =>
      '<li class="page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '') + '">' +
      (disabled || target === null
        ? '<span class="page-link">' + label + '</span>'
        : '<a class="page-link" href="#" data-page="' + target + '"' + (aria ? ' aria-label="' + aria + '"' : '') + (active ? ' aria-current="page"' : '') + '>' + label + '</a>') + '</li>';

    let html = '<div>' + (total === 0 ? 'Không có kết quả' : 'Hiển thị ' + num(from) + ' đến ' + num(to) + ' trong ' + num(total) + ' kết quả') + '</div>';
    if (pages > 1) {
      html += '<nav aria-label="Phân trang"><ul class="pagination">' +
        item('<i class="bi bi-chevron-left"></i>', page - 1, page <= 1, false, 'Trang trước') +
        list.map((p) => p === '…' ? item('…', null, true, false) : item(p, p, false, p === page)).join('') +
        item('<i class="bi bi-chevron-right"></i>', page + 1, page >= pages, false, 'Trang sau') +
        '</ul></nav>';
    }
    host.innerHTML = html;
    host.querySelectorAll('[data-page]').forEach((a) => {
      a.addEventListener('click', (e) => { e.preventDefault(); go(Number(a.dataset.page)); });
    });
  }

  /** Cho các <th data-sort="khóa"> bấm để sắp xếp. Trả về hàm vẽ lại mũi tên theo state. */
  function bindSort(thead, state, reload) {
    thead.querySelectorAll('th[data-sort]').forEach((th) => {
      th.classList.add('sortable');
      th.tabIndex = 0;
      th.insertAdjacentHTML('beforeend', '<i class="bi bi-arrow-down-up sort-ind" aria-hidden="true"></i>');
      const act = () => {
        const key = th.dataset.sort;
        if (state.sort === key) state.dir = state.dir === 'asc' ? 'desc' : 'asc';
        else { state.sort = key; state.dir = th.dataset.dir || 'asc'; }
        state.page = 1;
        reload();
      };
      th.addEventListener('click', act);
      th.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); act(); } });
    });
    return function paint() {
      thead.querySelectorAll('th[data-sort]').forEach((th) => {
        const on = th.dataset.sort === state.sort;
        th.classList.toggle('sorted', on);
        th.setAttribute('aria-sort', on ? (state.dir === 'asc' ? 'ascending' : 'descending') : 'none');
        const ind = th.querySelector('.sort-ind');
        ind.className = 'bi sort-ind ' + (on ? (state.dir === 'asc' ? 'bi-arrow-up' : 'bi-arrow-down') : 'bi-arrow-down-up');
      });
    };
  }

  function readParams(keys) {
    const p = new URLSearchParams(window.location.search);
    const out = {};
    keys.forEach((k) => { if (p.has(k)) out[k] = p.get(k); });
    return out;
  }

  function writeParams(obj, keep) {
    const merged = Object.assign({}, keep || {}, obj);
    const qs = toQuery(merged);
    window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : ''));
  }

  /** Hàng trạng thái của bảng: đang tải, lỗi, trống. */
  function stateRow(colspan, title, text, actionHtml) {
    return '<tr class="state-row"><td colspan="' + colspan + '"><div class="state-title">' + esc(title) + '</div>' +
      (text ? '<div>' + esc(text) + '</div>' : '') + (actionHtml ? '<div class="mt-2">' + actionHtml + '</div>' : '') + '</td></tr>';
  }

  // ------------------------------------------------------------------ dữ liệu dùng chung (nhóm, nhà cung cấp, người dùng)

  let metaPromise = null;
  function loadMeta(force) {
    if (!metaPromise || force) {
      metaPromise = api('api/meta.php').then((r) => r.data);
      metaPromise.catch(() => { metaPromise = null; });
    }
    return metaPromise;
  }

  const isAdmin = () => document.body.dataset.role === 'admin';

  // ------------------------------------------------------------------ đăng xuất, đổi mật khẩu (có trên mọi trang)

  function initChrome() {
    const logout = document.getElementById('logoutBtn');
    if (logout) {
      logout.addEventListener('click', async () => {
        try { await api('api/auth.php', { method: 'POST', query: { action: 'logout' }, json: {} }); } catch (_) { /* vẫn chuyển về đăng nhập */ }
        window.location.href = 'login.php';
      });
    }

    const form = document.getElementById('passwordForm');
    if (form) {
      const dlg = document.getElementById('passwordModal');
      dlg.addEventListener('show.bs.modal', () => { form.reset(); clearErrors(form); });
      dlg.addEventListener('shown.bs.modal', () => form.elements.current_password.focus());
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearErrors(form);
        const btn = form.querySelector('[type="submit"]');
        if (form.elements.new_password.value !== form.elements.confirm_password.value) {
          showFormErrors(form, { errors: { confirm_password: 'Mật khẩu nhập lại chưa khớp.' } });
          return;
        }
        setBusy(btn, true, 'Đang đổi');
        try {
          const resp = await api('api/auth.php', {
            method: 'POST', query: { action: 'change_password' },
            json: { current_password: form.elements.current_password.value, new_password: form.elements.new_password.value },
          });
          modal('passwordModal').hide();
          toast(resp.message || 'Đã đổi mật khẩu.');
        } catch (err) {
          showFormErrors(form, err);
        } finally {
          setBusy(btn, false);
        }
      });
    }
  }

  document.addEventListener('DOMContentLoaded', initChrome);

  window.App = {
    ApiError, api, esc, num, money, score, shortMoney, date, todayIso, addDays, stars, paymentPill, supplierPill, rolePill,
    brandInitial, logo, usageBar, toast, notifyResult, confirm: confirmDialog, modal, clearErrors, showFormErrors, setBusy,
    debounce, fillSelect, pager, bindSort, readParams, writeParams, toQuery, stateRow, loadMeta, isAdmin, csrfToken,
    moneyInput, moneyValue, setMoney,
  };
})();
