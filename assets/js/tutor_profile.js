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
            btn.onclick = function () {
                const card = this.closest('.gal-item-card');
                if (card) {
                    card.remove();
                    syncGalleryCount();
                    showToast('Image removed from gallery.');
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
        galForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const cap = (galCaption ? galCaption.value.trim() : '') || 'Teaching gallery image';
            const file = galFileIn && galFileIn.files ? galFileIn.files[0] : null;
            const fileName = file ? file.name : 'teaching-session.jpg';
            const previewContent = file
                ? `<img src="${URL.createObjectURL(file)}" alt="${escapeHtml(cap)}">`
                : `<span>✦</span><span>${escapeHtml(fileName)}</span>`;

            const card = document.createElement('div');
            card.className = 'gal-item-card';
            card.innerHTML = `
                <div class="gal-preview-box">${previewContent}</div>
                <div class="gal-cap-bar">
                    <span>${escapeHtml(cap)}</span>
                    <button type="button" class="gal-del-x" aria-label="Remove image">✕</button>
                </div>
            `;
            galGrid.appendChild(card);
            bindDeleteButtons();
            syncGalleryCount();
            galForm.reset();
            syncAddGalleryButton();
            showToast('Image added to gallery.');
        });
    }

    if (profileForm) {
        profileForm.addEventListener('submit', function (e) {
            e.preventDefault();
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
})();