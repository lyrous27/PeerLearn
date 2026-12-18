document.addEventListener("DOMContentLoaded", function () {
    // 1. Navigation (boleh jalan kt semua pages dlm student)
    const menuBtn = document.querySelector(".menu");
    const sideNav = document.querySelector("aside.side");
    if (menuBtn && sideNav) {
        menuBtn.addEventListener("click", function () {
            sideNav.classList.toggle("open");
        });
    }

    // 2. Fungsi toast umum (boleh pkai kt mna pages yang ada .toast)
    const toastEl = document.querySelector(".toast");
    let toastTimer = null;

    function showToast(msg) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.add("show");
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toastEl.classList.remove("show");
        }, 2800);
    }

    // 3. Profil student (only jalan if profile ada) 
    const editBtn = document.getElementById("edit");
    const section1 = document.getElementById("section1Card");
    const form = document.getElementById("profileForm");
    const photoInput = document.getElementById("profilePhotoInput");
    const uploadPhotoBtn = document.getElementById("uploadPhotoBtn");
    const photoPreview = document.getElementById("studentPhotoPreview");
    const noPhotoLabel = document.getElementById("noPhotoLabel");
    const photoFileName = document.getElementById("photoFileName");

    if (editBtn && section1 && form) {
        const editableFields = Array.from(section1.querySelectorAll("[data-edit]"));
        let isEditing = false;

        function setEditMode(editing) {
            isEditing = editing;
            editBtn.textContent = editing ? "Done" : "Edit Profile";
            editBtn.setAttribute("aria-pressed", editing ? "true" : "false");

            editableFields.forEach(function (el) {
                el.readOnly = !editing;
            });

            if (uploadPhotoBtn) {
                uploadPhotoBtn.classList.toggle("is-active", editing);
            }

            if (editing && editableFields.length > 0) {
                editableFields[0].focus();
            }

            editBtn.addEventListener("click", function () {
            if (isEditing) {
                form.submit();
            } else {
                setEditMode(true);
            }
            });
        }

        if (photoInput) {
            photoInput.addEventListener("change", function () {
                const file = photoInput.files && photoInput.files[0];
                if (!file) return;

                if (photoFileName) {
                    photoFileName.textContent = file.name;
                }
                if (photoPreview) {
                    photoPreview.src = URL.createObjectURL(file);
                    photoPreview.style.display = "block";
                }
                if (noPhotoLabel) {
                    noPhotoLabel.style.display = "none";
                }

                showToast("Uploading photo...");
                if (typeof form.requestSubmit === "function") {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            });
        }

        if (toastEl && toastEl.dataset.saved === "1") {
            showToast("Profile updated successfully.");
        }

        editBtn.addEventListener("click", function () {
            if (!isEditing) {
                setEditMode(true);
            } else {
                setEditMode(false);
                if (typeof form.requestSubmit === "function") {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            }
        });
    }
});

// 4. Request cancellation for a student booking (awaits tutor approval)
window.requestBookingCancellation = function requestBookingCancellation(bookingId) {
  const id = Number(bookingId || 0);
  if (!id) return;

  const reason = prompt('Reason for cancellation (optional):') ?? '';
  if (!confirm('Submit cancellation request? It will be sent to the tutor for approval.')) return;

  const body = new URLSearchParams({
    ajax_action: 'request_cancel',
    booking_id: String(id),
    reason
  });

  // Support both /student/bookings.php and root-level calls
  const actionUrl = window.location.pathname.includes('/student/')
    ? 'bookings.php'
    : 'student/bookings.php';

  fetch(actionUrl, { method: 'POST', body })
    .then((res) => res.json())
    .then((data) => {
      if (!data.ok) throw new Error(data.error || 'Could not submit cancellation request');
      if (typeof showToast === 'function') {
        showToast('Cancellation request submitted for tutor approval.');
      } else {
        alert('Cancellation request submitted for tutor approval.');
      }
      window.location.reload();
    })
    .catch((err) => {
      if (typeof showToast === 'function') {
        showToast(err.message);
      } else {
        alert(err.message);
      }
    });
};