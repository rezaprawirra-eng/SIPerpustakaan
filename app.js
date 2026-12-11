/**
 * Script interaksi ringan untuk konfirmasi hapus dan pemilihan multi-buku pada peminjaman.
 */
document.addEventListener('DOMContentLoaded', () => {
  // Konfirmasi sebelum menghapus data
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      const msg = form.getAttribute('data-confirm') || 'Yakin ingin menghapus data ini?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Tambah / hapus baris buku pada modal tambah peminjaman
  const bookRowsContainer = document.getElementById('book-rows-container');
  const addBookRowBtn = document.getElementById('add-book-row-btn');
  const bookRowTemplate = document.getElementById('book-row-template');

  if (bookRowsContainer && addBookRowBtn && bookRowTemplate) {
    addBookRowBtn.addEventListener('click', () => {
      const clone = bookRowTemplate.content.cloneNode(true);
      bookRowsContainer.appendChild(clone);
      refreshRemoveButtons();
    });

    bookRowsContainer.addEventListener('click', (e) => {
      const btn = e.target.closest('.remove-book-row');
      if (!btn) return;
      const rows = bookRowsContainer.querySelectorAll('.book-select-row');
      if (rows.length > 1) {
        btn.closest('.book-select-row').remove();
        refreshRemoveButtons();
      }
    });

    function refreshRemoveButtons() {
      const rows = bookRowsContainer.querySelectorAll('.book-select-row');
      rows.forEach((row) => {
        const btn = row.querySelector('.remove-book-row');
        if (btn) {
          btn.disabled = rows.length <= 1;
        }
      });
    }

    refreshRemoveButtons();
  }
});
