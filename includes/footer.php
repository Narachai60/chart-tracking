  </main><!-- end page-content -->
</div><!-- end main-content -->

<!-- Scripts (Single jQuery 3.7.1) -->
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- DataTables -->
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.0.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.0.2/js/buttons.bootstrap5.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.0.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/3.0.2/js/buttons.print.min.js"></script>
<!-- Select2 -->
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- Thai Buddhist Date Picker -->
<script src="assets/thai-datepicker.js?v=2"></script>

<script>
// Mobile sidebar drawer toggle with backdrop
function toggleSidebar(force) {
  const sidebar  = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  if (!sidebar) return;
  const open = typeof force === 'boolean' ? force : !sidebar.classList.contains('show');
  sidebar.classList.toggle('show', open);
  if (backdrop) backdrop.classList.toggle('show', open);
}
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') toggleSidebar(false);
});

// Shared HTML escaping helper for dynamic templates
window.escapeHtml = function (str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
};

// Auto-attach CSRF token to same-origin jQuery AJAX requests only
$.ajaxSetup({
  beforeSend: function (xhr, settings) {
    if (!settings.crossDomain) {
      const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
      if (token) xhr.setRequestHeader('X-CSRF-Token', token);
    }
  }
});

// Global DataTable defaults (Inline Thai — no external CDN i18n fetch)
if ($.fn.dataTable) {
  $.extend(true, $.fn.dataTable.defaults, {
    language: {
      processing: 'กำลังประมวลผล...',
      search: 'ค้นหา:',
      lengthMenu: 'แสดง _MENU_ รายการ',
      info: 'แสดง _START_ ถึง _END_ จาก _TOTAL_ รายการ',
      infoEmpty: 'แสดง 0 ถึง 0 จาก 0 รายการ',
      infoFiltered: '(กรองจากทั้งหมด _MAX_ รายการ)',
      loadingRecords: 'กำลังโหลดข้อมูล...',
      zeroRecords: 'ไม่พบข้อมูลที่ตรงกับเงื่อนไข',
      emptyTable: 'ไม่มีข้อมูลในตาราง',
      paginate: {
        first: 'หน้าแรก',
        previous: 'ก่อนหน้า',
        next: 'ถัดไป',
        last: 'หน้าสุดท้าย'
      },
      aria: {
        sortAscending: ': เรียงจากน้อยไปมาก',
        sortDescending: ': เรียงจากมากไปน้อย'
      }
    },
    pageLength: 25,
    dom: "<'row mb-2 align-items-center'<'col-sm-6'B><'col-sm-6'f>>" +
         "<'row'<'col-sm-12'tr>>" +
         "<'row mt-2 align-items-center'<'col-sm-5'i><'col-sm-7'p>>",
    buttons: [
      { extend: 'excel', text: '<i class="bi bi-file-earmark-excel me-1"></i>Excel', className: 'btn-sm btn-success' },
      { extend: 'print', text: '<i class="bi bi-printer me-1"></i>พิมพ์', className: 'btn-sm btn-secondary' }
    ]
  });
}

// Global Select2 defaults
if ($.fn.select2) {
  $.fn.select2.defaults.set('theme', 'bootstrap-5');
  $.fn.select2.defaults.set('language', 'th');
  $(document).ready(function () {
    $('select.select2').select2({ width: '100%' });
  });
}
</script>

<?php if (isset($extraScripts)) echo $extraScripts; ?>
</body>
</html>
