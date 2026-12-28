'use strict';

window.stsPage.register(view => {
    const uploadForm = document.querySelector('[data-profile-photo-upload]');
    const portrait = document.querySelector('.profile-heading__icon img');

    if (portrait) {
        // decode() also settles for cached images whose load/error event has passed.
        const avatar = portrait.parentElement;
        const timer = setTimeout(() => avatar.setAttribute('data-photo-loading', ''), 120);
        const settled = usable => {
            clearTimeout(timer);
            portrait.hidden = !usable;
            avatar.removeAttribute('data-photo-loading');
        };
        if (portrait.decode) {
            portrait.decode().then(() => settled(true), () => settled(false));
        } else if (portrait.complete) {
            settled(portrait.naturalWidth > 0);
        } else {
            portrait.addEventListener('load', () => settled(true), {once: true});
            portrait.addEventListener('error', () => settled(false), {once: true});
        }
        view.on(window, 'pageshow', event => {
            if (event.persisted && portrait.complete) settled(portrait.naturalWidth > 0);
        });
    }

    async function prepareProfilePhoto(file, uploadLimit) {
        const image = await createImageBitmap(file);
        try {
            const longestEdge = Math.max(image.width, image.height);
            if (longestEdge <= 4096 && file.size <= uploadLimit) return null;

            const scale = Math.min(1, 768 / longestEdge);
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(image.width * scale));
            canvas.height = Math.max(1, Math.round(image.height * scale));
            const context = canvas.getContext('2d', {alpha: false});
            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(image, 0, 0, canvas.width, canvas.height);

            const resized = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.92));
            if (!resized || resized.size > uploadLimit) throw new Error();
            return resized;
        } finally {
            image.close();
        }
    }

    if (uploadForm && typeof createImageBitmap === 'function' && typeof FormDataEvent !== 'undefined') {
        const input = uploadForm.elements.namedItem('photo');
        const submit = uploadForm.querySelector('button[type="submit"]');
        const status = uploadForm.querySelector('[role="status"]');
        const uploadLimit = Number(uploadForm.elements.namedItem('MAX_FILE_SIZE').value);
        const photoTypes = ['image/jpeg', 'image/png', 'image/webp'];
        let prepared = null;
        let resubmitting = false;
        let preparation;

        function finishPreparation() {
            preparation = null;
            submit.removeAttribute('aria-busy');
            submit.disabled = false;
            input.disabled = false;
        }

        function cancelPreparation() {
            if (!preparation) return;
            finishPreparation();
            status.textContent = '';
        }
        view.cleanup(cancelPreparation);
        view.on(window, 'pagehide', cancelPreparation);
        view.on(window, 'offline', cancelPreparation);
        view.on(window.navigation, 'navigate', event => {
            if (!event.destination.sameDocument) cancelPreparation();
        });

        uploadForm.addEventListener('formdata', event => {
            if (prepared) event.formData.set('photo', prepared, 'profil.jpg');
        });

        uploadForm.addEventListener('submit', async event => {
            if (resubmitting || event.defaultPrevented) return;
            const file = input.files[0];
            if (!file) return;
            event.preventDefault();
            if (submit.disabled) return;
            if (file.type && !photoTypes.includes(file.type)) {
                status.textContent = 'JPG, PNG veya WebP biçiminde bir fotoğraf seçin.';
                return;
            }

            const attempt = Symbol();
            preparation = attempt;
            submit.setAttribute('aria-busy', 'true');
            submit.disabled = true;
            input.disabled = true;
            status.textContent = 'Fotoğraf hazırlanıyor…';
            let resized = null;
            try {
                resized = await prepareProfilePhoto(file, uploadLimit);
            } catch {
                if (preparation === attempt && file.size > uploadLimit) {
                    finishPreparation();
                    status.textContent = 'Bu fotoğraf tarayıcıda hazırlanamadı. Başka bir fotoğraf seçin.';
                    return;
                }
            }
            // Leaving during resize must not submit this file after Back or a retry.
            if (preparation !== attempt) return;
            finishPreparation();
            prepared = resized;
            resubmitting = true;
            try {
                status.textContent = '';
                uploadForm.requestSubmit(submit);
            } finally {
                resubmitting = false;
                prepared = null;
            }
        });

        input.addEventListener('change', () => {
            status.textContent = '';
        });
    }
});
