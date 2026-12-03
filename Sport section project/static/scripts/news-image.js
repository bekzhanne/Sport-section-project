// Instant feedback for the image upload field in admin/news_form.php.
// The server check (check_news_upload in includes/news.php) stays authoritative; this only
// tells the editor right away whether the chosen file will be accepted and previews it.
document.addEventListener('DOMContentLoaded', () => {
    const input = document.querySelector('input[type="file"][name="image_file"]');
    if (!input) return;

    const field = input.closest('.news-image-field');
    const status = field.querySelector('.news-image-status');
    const maxBytes = Number(input.dataset.maxBytes) || 5 * 1024 * 1024;
    const allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    let preview = field.querySelector('.news-image-preview');
    const originalSrc = preview ? preview.querySelector('img').src : null;
    let objectUrl = null;

    const formatSize = bytes => (bytes >= 1024 * 1024
        ? `${(bytes / 1024 / 1024).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`);

    function showMessage(type, text) {
        status.textContent = '';
        input.classList.toggle('is-invalid', type === 'error');
        input.classList.toggle('is-valid', type === 'success');
        if (!text) return;

        const message = document.createElement('span');
        message.className = type === 'error' ? 'form-error' : 'form-success';
        message.textContent = text;
        status.appendChild(message);
    }

    function showPreview(src, caption) {
        if (!preview) {
            preview = document.createElement('figure');
            preview.className = 'news-image-preview';
            preview.innerHTML = '<img alt=""><figcaption></figcaption>';
            field.prepend(preview);
        }
        preview.querySelector('img').src = src;
        preview.querySelector('figcaption').textContent = caption;
    }

    function resetPreview() {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = null;
        if (originalSrc) {
            showPreview(originalSrc, 'Current image');
        } else if (preview) {
            preview.remove();
            preview = null;
        }
    }

    input.addEventListener('change', () => {
        const file = input.files[0];
        resetPreview();

        if (!file) {
            showMessage(null, '');
            return;
        }

        let error = null;
        if (!allowed.includes(file.type)) {
            error = `"${file.name}" is not a JPG, PNG, WebP or GIF image.`;
        } else if (file.size > maxBytes) {
            error = `"${file.name}" is ${formatSize(file.size)}. Maximum size is ${formatSize(maxBytes)}.`;
        }

        if (error) {
            input.value = ''; // never send a file we already know the server will reject
            showMessage('error', error);
            return;
        }

        objectUrl = URL.createObjectURL(file);
        showPreview(objectUrl, 'New image (not saved yet)');
        showMessage('success', `"${file.name}" (${formatSize(file.size)}) is ready. Save the article to upload it.`);
    });
});
