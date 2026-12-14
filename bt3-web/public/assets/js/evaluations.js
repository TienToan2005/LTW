/* Trang Đánh giá: gắn bảng đánh giá và cập nhật liên kết xuất file theo bộ lọc. */
(function () {
  'use strict';
  const view = EvaluationsView.mount(document.getElementById('evRoot'), {
    urlState: true,
    onLoad(filters) {
      const qs = App.toQuery(Object.assign({ type: 'evaluations' }, filters));
      document.getElementById('exportXlsx').href = 'api/export.php?' + qs + '&format=xlsx';
      document.getElementById('exportCsv').href = 'api/export.php?' + qs + '&format=csv';
    },
  });
  document.getElementById('addBtn').addEventListener('click', () => view.openCreate());
})();
