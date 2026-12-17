(function () {
    const photoIn = document.getElementById('photoIn');
    const photoFrame = document.getElementById('bigAvatarFrame');
    const subjCards = Array.from(document.querySelectorAll('#subjectsGrid .subj-box-card'));
    const subjCount = document.getElementById('subjCountBadge');
    const profileForm = document.getElementById('profileForm');
    const discardBtn = document.getElementById('discardChangesBtn');

    const galForm = document.getElementById('galleryForm');
    const galCaption = document.getElementById('galCaptionInput');
    const galFileIn = document.getElementById('galFileInput');
    const browseGalBtn = document.getElementById('browseGalBtn');
    const addGalBtn = document.getElementById('addGalBtn');
    const galGrid = document.getElementById('galleryCardsGrid');
    const galCount = document.getElementById('galCountBadge');

    function showToast(msg) {
        const toast = document.querySelector('.toast');
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2200);
    }

    function syncSubjects() {
        const activeTotal = document.querySelectorAll('#subjectsGrid input[type="checkbox"]:checked').length;
        if (subjCount) {
            subjCount.textContent = activeTotal + ' active ' + (activeTotal === 1 ? 'offering' : 'offerings');
        }
        subjCards.forEach((card) => {
            const cb = card.querySelector('input[type="checkbox"]');
            card.classList.toggle('is-active', Boolean(cb && cb.checked));
        });
    }

    function syncGalleryCount() {
        if (!galGrid || !galCount) return;
        const count = galGrid.querySelectorAll('.gal-item-card').length;
        galCount.textContent = count + ' gallery ' + (count === 1 ? 'item' : 'items');
    }

    function syncAddGalleryButton() {
        if (!addGalBtn) return;
        const hasCap = Boolean(galCaption && galCaption.value.trim() !== '');
        const hasFile = Boolean(galFileIn && galFileIn.files && galFileIn.files.length > 0);
        addGalBtn.classList.toggle('ready', hasCap || hasFile);
    }

    function bindDeleteButtons() {
    if (!galGrid) return;
    galGrid.querySelectorAll('.gal-del-x').forEach((btn) => {
        if (btn.dataset.boundDelete === '1') return;
        btn.dataset.boundDelete = '1';

        btn.onclick = async function () {
            const card = this.closest('.gal-item-card');
            const gid = this.dataset.galleryId || (card ? card.dataset.galleryId : '');
            if (!gid) {
                if (card) {
                    card.remove();
                    syncGalleryCount();
                    showToast('Image removed from gallery.');
                }
                return;
            }

            const fd = new FormData();
            fd.append('action', 'delete_gallery');
            fd.append('gallery_id', gid);

            try {
                const res = await fetch(window.location.href, {
                    method: 'POST',
                    body: fd
                });
                const data = await res.json();
                if (!data || !data.ok) {
                    showToast('Delete failed: ' + ((data && data.error) || 'Could not remove item.'));
                    return;
                }

                if (card) card.remove();
                syncGalleryCount();
                showToast('Image removed from gallery.');
            } catch (err) {
                console.error('Gallery delete error:', err);
                showToast('Network error while deleting image.');
            }
        };
    });
}

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    if (photoIn && photoFrame) {
        photoIn.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;
            const url = URL.createObjectURL(file);
            photoFrame.innerHTML = `<img src="${url}" alt="Tutor photo">`;
            showToast('Profile photo preview updated.');
        });
    }

    document.querySelectorAll('#subjectsGrid input[type="checkbox"]').forEach((cb) => {
        cb.addEventListener('change', syncSubjects);
    });

    if (browseGalBtn && galFileIn) {
        browseGalBtn.addEventListener('click', function () {
            galFileIn.click();
        });
        galFileIn.addEventListener('change', function () {
            if (this.files && this.files[0] && galCaption && galCaption.value.trim() === '') {
                galCaption.value = this.files[0].name.replace(/\.[^/.]+$/, '');
            }
            syncAddGalleryButton();
        });
    }

    if (galCaption) {
        galCaption.addEventListener('input', syncAddGalleryButton);
    }

if (galForm && galGrid) {
    galForm.addEventListener('submit', async function (e) {
        e.preventDefault();

        const cap = (galCaption ? galCaption.value.trim() : '') || 'Teaching gallery image';
        const file = galFileIn && galFileIn.files && galFileIn.files[0] ? galFileIn.files[0] : null;
        if (!file) {
            showToast('Please choose an image first.');
            return;
        }

        const fd = new FormData();
        fd.append('action', 'upload_gallery');
        fd.append('caption', cap);
        fd.append('gallery_image', file);

        try {
            const res = await fetch(window.location.href, {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (!data || !data.ok) {
                showToast('Upload failed: ' + ((data && data.error) || 'Unknown error'));
                return;
            }

            const item = data.item;
            const gid = item.gallery_id || '';
            const imgSrc = item.image_path || URL.createObjectURL(file);
            const fileLabel = item.file_label || file.name;
            const displayCap = item.caption || cap || cap;

            const card = document.createElement('div');
            card.className = 'gal-item-card';
            if (gid) card.dataset.galleryId = gid;

            card.innerHTML = `
                <div class="gal-preview-box">
                    <img src="${escapeHtml(imgSrc)}" alt="${escapeHtml(cap)}" style="max-width:100%;max-height:140px;object-fit:cover;border-radius:8px;">
                </div>
                <div class="gal-cap-bar">
                    <span>${escapeHtml(displayCap)}</span>
                    <button type="button" class="gal-del-x" aria-label="Remove image"${gid ? ` data-gallery-id="${escapeHtml(gid)}"` : ''}>X</button>
                </div>
            `;

            galGrid.appendChild(card);
            bindDeleteButtons();
            syncGalleryCount();
            galForm.reset();
            syncAddGalleryButton();
            showToast('Image added to gallery.');
        } catch (err) {
            console.error('Gallery upload error:', err);
            showToast('Network error while uploading image.');
        }
    });
}

    if (profileForm) {
        profileForm.addEventListener('submit', function (e) {
            showToast('Tutor profile changes saved.');
        });
    }

    if (discardBtn && profileForm) {
        discardBtn.addEventListener('click', function () {
            profileForm.reset();
            syncSubjects();
            showToast('Changes discarded.');
        });
    }

    syncSubjects();
    syncGalleryCount();
    syncAddGalleryButton();
    bindDeleteButtons();

// Auto-save Section 3 (Tutoring Information & Operational Settings)
    const rateInput = document.querySelector('[name="hourly_rate"]');
    const durationSelect = document.querySelector('[name="session_duration"]');
    const venueInput = document.querySelector('[name="venue"]');
    const availSelect = document.querySelector('[name="availability_mode"]');

    const sec3Fields = [rateInput, durationSelect, venueInput, availSelect].filter(Boolean);
    let sec3Timer = null;

    async function autoSaveSection3() {
        const body = new URLSearchParams({
            action: 'autosave_section3',
            hourly_rate: rateInput ? rateInput.value : '18.00',
            session_duration: durationSelect ? durationSelect.value : '60-90 minutes',
            venue: venueInput ? venueInput.value : 'Library Discussion Room',
            availability_mode: availSelect ? availSelect.value : 'In person & online'
        });

        try {
            const res = await fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            });
            const data = await res.json();

            if (data.ok) {
                showToast('Tutoring settings saved.');
            } else {
                showToast('Save failed: ' + (data.error || 'Unknown error'));
            }
        } catch (err) {
            console.error('Section 3 autosave error:', err);
            showToast('Network error while saving settings.');
        }
    }

    sec3Fields.forEach((el) => {
        el.addEventListener('change', () => {
            clearTimeout(sec3Timer);
            sec3Timer = setTimeout(autoSaveSection3, 150);
        });
    });

    async function autoSaveSubjects() {
        const checkedIds = Array.from(
            document.querySelectorAll('#subjectsGrid input[type="checkbox"]:checked')
        ).map((cb) => cb.value);

        const params = new URLSearchParams();
        params.append('action', 'autosave_subjects');
        checkedIds.forEach((id) => params.append('subject_ids[]', id));

        try {
            const res = await fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: params.toString()
            });
            const data = await res.json();
            if (data.ok) {
                showToast('Subject offerings saved.');
            } else {
                showToast('Failed to save subjects: ' + (data.error || 'Unknown error'));
            }
        } catch (err) {
            console.error('Subjects autosave error:', err);
        }
    }

    document.querySelectorAll('#subjectsGrid input[type="checkbox"]').forEach((cb) => {
        cb.addEventListener('change', () => {
            const card = cb.closest('.subj-box-card');
            if (card) {
                card.classList.toggle('is-active', cb.checked);
            }
            autoSaveSubjects();
        });
    });
})();