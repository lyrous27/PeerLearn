// assets/js/tutor.js
document.addEventListener("DOMContentLoaded", () => {
  //  mobile sidebar toggle
  const menuToggle = document.querySelector(
    ".menu, .menu-toggle, #menuToggle, .nav-toggle",
  );
  const sidebar = document.querySelector(".side, .sidebar, aside");
  if (menuToggle && sidebar) {
    menuToggle.addEventListener("click", () => {
      sidebar.classList.toggle("open");
    });
  }

  // close modal when clicking outside the modal card
  document.querySelectorAll(".modal").forEach((modal) => {
    modal.addEventListener("click", (e) => {
      if (e.target === modal) {
        modal.classList.remove("open");
        modal.style.display = "none";
        modal.hidden = true;
      }
    });
  });

  // Filter table rows dengan search input
  const searchInputs = document.querySelectorAll('input[type="search"]');
  searchInputs.forEach((input) => {
    input.addEventListener("input", () => {
      const q = input.value.trim().toLowerCase();
      const targetId = input.dataset.target;
      const tables = targetId
        ? [document.getElementById(targetId)].filter(Boolean)
        : input.closest("section, .card")
          ? [input.closest("section, .card").querySelector("table")].filter(
              Boolean,
            )
          : Array.from(document.querySelectorAll("main table"));

      tables.forEach((table) => {
        table.querySelectorAll("tbody tr").forEach((row) => {
          const text = (row.dataset.search || row.innerText).toLowerCase();
          row.style.display = text.includes(q) ? "" : "none";
        });
      });
    });
  });
});

//  Open / CLOSE modal helpers
function openModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.hidden = false;
  el.classList.add("open");
  el.style.display = "flex";
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.remove("open");
  el.style.display = "none";
  el.hidden = true;
}

// Toast notification helper
function showToast(msg) {
  let toast = document.querySelector(".toast");
  if (!toast) {
    toast = document.createElement("div");
    toast.id = "toast";
    toast.className = "toast";
    toast.setAttribute("role", "status");
    document.body.appendChild(toast);
  }
  toast.textContent = msg;
  toast.classList.add("on", "show");
  setTimeout(() => toast.classList.remove("on", "show"), 2500);
}

function sendBookingAction(id, action, nextState, onSuccess) {
  const body = new URLSearchParams({
    ajax_action: action,
    booking_id: String(id)
  });

  const actionUrl = window.location.pathname.includes('/tutor/')
    ? 'bookings.php'
    : 'tutor/bookings.php';

  fetch(actionUrl, { method: 'POST', body })
    .then((res) => res.json())
    .then((data) => {
      if (!data.ok) throw new Error(data.error || 'Save failed');
      const item = bookings.find((b) => Number(b.id) === Number(id));
      if (item) Object.assign(item, nextState);
      if (typeof refreshAll === 'function') refreshAll();
      if (typeof onSuccess === 'function') onSuccess();
    })
    .catch((err) => alert(err.message));
}

function confirmBooking(id) {
  sendBookingAction(id, 'confirm', {
    st: 'CONFIRMED',
    grp: 'Confirmed',
    label: 'Confirmed',
    color: 'green'
  });
}

function declineBooking(id) {
  if (!confirm('Reject this booking? The slot will be released.')) return; 
  sendBookingAction(id, 'reject', {
    st: 'CANCELLED',
    grp: 'Cancelled',
    label: 'Cancelled',
    color: 'red'
  });
}
(function () {
    const BK_PER_PAGE = 5;
    const tbody = document.getElementById('bkTableBody');
    const pager = document.getElementById('bkPager');
    if (!tbody || !pager) return;

    // Capture the rendered rows once (or hook into your existing render function)
    let allRows = Array.from(tbody.querySelectorAll('tr'));
    let currentPage = 1;

    function getMatchingRows() {
        // Keep rows your existing filter hid via display:none, or just return allRows
        return allRows.filter((row) => row.dataset.filteredOut !== '1');
    }

    function renderPager(totalPages) {
        const indicator = document.getElementById('bookingsPageIndicator');
        const buttonsWrap = document.getElementById('bookingsPaginationButtons');
        if (indicator) {
            indicator.textContent = `Page ${currentPage} of ${totalPages}`;
        }
        if (!buttonsWrap) return;

        buttonsWrap.innerHTML = '';
        for (let p = 1; p <= totalPages; p++) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `page-btn${p === currentPage ? ' active' : ''}`;
            btn.dataset.page = String(p);
            btn.textContent = String(p);
            buttonsWrap.appendChild(btn);
        }
    }

    function applyBookingPagination(resetPage = false) {
        if (resetPage) currentPage = 1;

        const matching = getMatchingRows();
        const totalPages = Math.max(1, Math.ceil(matching.length / BK_PER_PAGE));
        if (currentPage > totalPages) currentPage = totalPages;

        const start = (currentPage - 1) * BK_PER_PAGE;
        const end = start + BK_PER_PAGE;

        allRows.forEach((row) => {
            row.style.display = 'none';
        });

        matching.slice(start, end).forEach((row) => {
            row.style.display = '';
        });

        renderPager(totalPages);
    }

    pager.addEventListener('click', (e) => {
        const btn = e.target.closest('.page-btn[data-page]');
        if (!btn) return;
        currentPage = Number(btn.dataset.page) || 1;
        applyBookingPagination(false);
    });

    // Re-sync if your existing JS populates #bkTableBody asynchronously
    const observer = new MutationObserver(() => {
        const currentRows = Array.from(tbody.querySelectorAll('tr')).filter(
            (r) => !r.dataset.paginated
        );
        if (currentRows.length > 0) {
            allRows = currentRows;
            allRows.forEach((r) => { r.dataset.paginated = '1'; });
            applyBookingPagination(true);
        }
    });
    observer.observe(tbody, { childList: true });

    // Expose helper if your search/filter JS wants to call it directly
    window.refreshBookingPagination = (filteredRows) => {
        if (Array.isArray(filteredRows)) {
            const keepSet = new Set(filteredRows);
            allRows.forEach((r) => {
                r.dataset.filteredOut = keepSet.has(r) ? '0' : '1';
            });
        }
        applyBookingPagination(true);
    };

    if (allRows.length > 0) {
        allRows.forEach((r) => { r.dataset.paginated = '1'; });
        applyBookingPagination(true);
    }
})();

(function() {
            const editModal = document.getElementById('editMaterialModal');
            const matPanel = document.getElementById('matPanel');
            const form = matPanel ? matPanel.querySelector('form') : document.getElementById('mForm');
            const fileInput = document.getElementById('mNew');
            const newNameEl = document.getElementById('mNewName');
            const fileNameEl = document.getElementById('mFile') || document.getElementById('mFileName');
            const metaEl = document.getElementById('mMeta') || document.getElementById('mFileMeta');
            const actionInput = document.getElementById('editMaterialAction');

            let removeFlag = document.getElementById('mRemoveFlag');
            if (form && !removeFlag) {
                removeFlag = document.createElement('input');
                removeFlag.type = 'hidden';
                removeFlag.name = 'remove_file';
                removeFlag.id = 'mRemoveFlag';
                removeFlag.value = '0';
                form.appendChild(removeFlag);
            }

            function openEditModalFromBtn(btn) {
                if (!btn) return;
                const d = btn.dataset;

                const mId = document.getElementById('mId');
                const mTitle = document.getElementById('mTitle');
                const mSubj = document.getElementById('mSubj');
                const mDesc = document.getElementById('mDesc');

                if (mId) mId.value = d.id || '';
                if (mTitle) mTitle.value = d.title || '';
                if (mSubj && d.subjectId) mSubj.value = d.subjectId;
                if (mDesc) mDesc.value = d.description || '';
                if (actionInput) actionInput.value = 'save_material';
                if (removeFlag) removeFlag.value = '0';
                if (fileInput) fileInput.value = '';
                if (newNameEl) newNameEl.textContent = '';

                if (fileNameEl) fileNameEl.textContent = d.fileName || '';
                if (metaEl) {
                    const kb = (Number(d.fileSize || 0) / 1024).toFixed(1);
                    metaEl.textContent = `${d.fileType || 'FILE'} · ${kb} KB · Uploaded ${d.uploadedAt || ''}`;
                }

                if (matPanel) {
                    matPanel.hidden = false;
                    matPanel.style.display = '';
                    matPanel.style.pointerEvents = '';
                }
                if (editModal) {
                    editModal.hidden = false;
                    editModal.style.display = '';
                    editModal.style.pointerEvents = '';
                }
            }

            function closeModal() {
                [matPanel, editModal].forEach((el) => {
                    if (!el) return;
                    el.hidden = true;
                    el.style.display = 'none';
                    el.style.pointerEvents = 'none';
                });
                document.body.style.overflow = '';
                document.body.style.pointerEvents = '';
            }

            function notify(msg) {
                if (typeof window.showToast === 'function') {
                    window.showToast(msg);
                }
            }

            window.openEditModal = openEditModalFromBtn;
            window.closeEditModal = closeModal;

            // Open Edit Material from table rows
            document.addEventListener('click', (e) => {
                const editBtn = e.target.closest('.edit-mat-btn');
                if (!editBtn) return;
                e.preventDefault();
                openEditModalFromBtn(editBtn);
            });

            // Replace File -> opens native file picker
            document.addEventListener('click', (e) => {
                const replaceBtn = e.target.closest('#mReplace');
                if (!replaceBtn) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                if (fileInput) {
                    fileInput.value = '';
                    fileInput.click();
                }
            }, true);

            fileInput?.addEventListener('change', () => {
                const file = fileInput.files && fileInput.files[0];
                if (!file) return;
                if (removeFlag) removeFlag.value = '0';
                if (newNameEl) newNameEl.textContent = `Selected: ${file.name}`;
                if (fileNameEl) fileNameEl.textContent = file.name;
                if (metaEl) {
                    const kb = (file.size / 1024).toFixed(1);
                    metaEl.textContent = `NEW FILE · ${kb} KB (pending save)`;
                }
                notify(`Selected "${file.name}" to replace.`);
            });

            // Remove File -> clears selected file & marks file for removal
            document.addEventListener('click', (e) => {
                const removeBtn = e.target.closest('#mRemove');
                if (!removeBtn) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                if (!confirm('Remove this material file?')) return;

                if (fileInput) fileInput.value = '';
                if (removeFlag) removeFlag.value = '1';
                if (newNameEl) newNameEl.textContent = '';
                if (fileNameEl) fileNameEl.textContent = 'No file attached';
                if (metaEl) metaEl.textContent = 'Will be removed when you click Save Changes.';
                notify('File marked for removal.');
            }, true);

            // Cancel / X -> resets pending file state & closes without saving
            document.addEventListener('click', (e) => {
                const cancelBtn = e.target.closest('#mCancel, #mClose');
                if (!cancelBtn) return;
                e.preventDefault();
                e.stopImmediatePropagation();

                if (fileInput) fileInput.value = '';
                if (removeFlag) removeFlag.value = '0';
                if (newNameEl) newNameEl.textContent = '';
                closeModal();
            }, true);

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && ((editModal && !editModal.hidden) || (matPanel && !matPanel.hidden))) {
                    closeModal();
                }
            });
        })();