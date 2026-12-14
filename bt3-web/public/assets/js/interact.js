/*
 * Hành vi dùng chung cho các trang quản trị làm bằng form HTML. Phần chính (thêm, sửa, lọc, phân trang)
 * chạy được cả khi không có JavaScript; file này chỉ thêm bốn việc bằng AJAX / tiện ích:
 *   1. Tìm kiếm trực tiếp: gõ hoặc đổi bộ lọc thì tải lại riêng phần danh sách (#listArea), không tải lại cả trang.
 *   2. Xóa bằng AJAX: nút có data-delete-url hỏi xác nhận rồi gọi API xóa.
 *   3. Xác nhận trước khi gửi form hoặc nút có data-confirm.
 *   4. Ô tiền (data-money) tự thêm dấu chấm ngăn cách; hạn thanh toán tự điền sau ngày hóa đơn 30 ngày.
 */
(function () {
  'use strict';

  document.documentElement.classList.add('js');

  const form = document.querySelector('form[data-live]');
  const area = document.getElementById('listArea');
  let controller = null;
  let seq = 0;

  // ------------------------------------------------------------------ 1. tìm kiếm trực tiếp (AJAX trả về đoạn HTML)

  function formUrl() {
    const p = new URLSearchParams();
    new FormData(form).forEach((v, k) => { if (v !== '' && k !== '_csrf') p.append(k, v); });
    const qs = p.toString();
    return window.location.pathname + (qs ? '?' + qs : '');
  }

  function syncForm(url) {
    if (!form) return;
    const p = new URL(url, window.location.href).searchParams;
    Array.from(form.elements).forEach((el) => {
      if (!el.name || el.name === '_csrf' || el.type === 'submit' || el.type === 'button') return;
      if (el.type === 'checkbox') el.checked = p.has(el.name);
      else el.value = p.get(el.name) || '';
    });
  }

  /** Tải lại phần danh sách từ máy chủ (yêu cầu có header X-Partial nên máy chủ chỉ trả đoạn HTML của danh sách). */
  async function refresh(url) {
    if (!area) { window.location.reload(); return; }
    if (controller) controller.abort();
    controller = new AbortController();
    const mine = ++seq;
    area.classList.add('loading-dim');
    try {
      const res = await fetch(url, { headers: { 'X-Partial': '1', Accept: 'text/html' }, credentials: 'same-origin', signal: controller.signal });
      if (res.redirected) { window.location.reload(); return; } // hết phiên đăng nhập
      if (!res.ok) throw new Error('Máy chủ trả về lỗi (' + res.status + ').');
      const html = await res.text();
      if (mine !== seq) return;
      area.innerHTML = html;
      window.history.replaceState(null, '', url);
      syncForm(url);
    } catch (err) {
      if (err.name === 'AbortError') return;
      App.toast(err.message || 'Không tải được danh sách.', 'danger');
    } finally {
      if (mine === seq) area.classList.remove('loading-dim');
    }
  }

  if (form && area) {
    const isText = (el) => el.matches('input[type="search"], input[type="text"]');
    form.addEventListener('submit', (e) => { e.preventDefault(); refresh(formUrl()); });
    form.addEventListener('input', App.debounce((e) => { if (isText(e.target)) refresh(formUrl()); }, 300));
    form.addEventListener('change', (e) => { if (!isText(e.target)) refresh(formUrl()); });
  }

  // Liên kết phân trang, sắp xếp, tab trạng thái, "Xóa bộ lọc": chỉ tải lại phần danh sách.
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[data-live-link]');
    if (!a || !area) return;
    e.preventDefault();
    const u = new URL(a.getAttribute('href'), window.location.href);
    refresh(u.pathname + u.search);
  });

  // ------------------------------------------------------------------ 2. xóa bằng AJAX

  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-delete-url]');
    if (!btn) return;
    const ok = await App.confirm({
      title: btn.dataset.deleteTitle || 'Xóa?',
      message: App.esc(btn.dataset.deleteMessage || 'Không thể hoàn tác.'),
      confirmText: 'Xóa',
    });
    if (!ok) return;
    try {
      const resp = await App.api(btn.dataset.deleteUrl, { method: 'POST', json: JSON.parse(btn.dataset.deleteBody || '{}') });
      App.notifyResult(resp);
    } catch (err) {
      App.toast(err.message, 'danger');
    }
    refresh(window.location.pathname + window.location.search);
  });

  // ------------------------------------------------------------------ 3. xác nhận trước khi gửi form

  document.addEventListener('submit', async (e) => {
    const f = e.target;
    if (!(f instanceof HTMLFormElement) || f.dataset.confirmed) return;
    const trigger = e.submitter && e.submitter.dataset.confirm ? e.submitter : (f.dataset.confirm ? f : null);
    if (!trigger) return;
    e.preventDefault();
    const ok = await App.confirm({
      title: trigger.dataset.confirmTitle || 'Xác nhận',
      message: App.esc(trigger.dataset.confirm),
      confirmText: trigger.dataset.confirmOk || 'Xác nhận',
      tone: trigger.dataset.confirmTone || 'primary',
    });
    if (!ok) return;
    f.dataset.confirmed = '1';
    if (f.requestSubmit) f.requestSubmit(e.submitter || undefined); else f.submit();
  });

  // ------------------------------------------------------------------ 4. ô tiền, hạn thanh toán

  document.querySelectorAll('input[data-money]').forEach((el) => App.moneyInput(el));

  const dateEl = document.getElementById('f_transaction_date');
  const dueEl = document.getElementById('f_due_date');
  if (dateEl && dueEl && dueEl.dataset.autofill !== undefined) {
    let touched = false;
    dueEl.addEventListener('input', () => { touched = true; });
    dateEl.addEventListener('change', () => { if (!touched && dateEl.value) dueEl.value = App.addDays(dateEl.value, 30); });
  }
})();
