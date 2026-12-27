const targetBytes = 512 * 1024;
const maxBytes = 1024 * 1024;

/** @returns {Promise<Blob>} */
function encode(canvas, type, quality = undefined) {
    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('Could not encode this image.')), type, quality);
    });
}

// Draw from the original every time. Preserve transparency and keep small screenshots lossless.
/** @param {File} file */
async function optimize(file) {
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) {
        throw new Error('Choose a PNG, JPEG or WebP image.');
    }
    if (file.size > 20 * maxBytes) throw new Error('Choose an image smaller than 20 MB.');

    const bitmap = await createImageBitmap(file).catch(() => null);
    if (!bitmap) throw new Error('Could not read this image. Try a different file.');

    const canvas = document.createElement('canvas');
    try {
        const { width, height } = bitmap;
        if (width * height > 40000000) throw new Error('Choose an image up to 40 megapixels.');
        if (Math.max(width, height) <= 2048 && file.size <= targetBytes) return file;

        const ctx = canvas.getContext('2d');
        let scale = Math.min(1, 2048 / Math.max(width, height));
        for (let attempt = 0; attempt < 6; attempt++) {
            canvas.width = Math.max(1, Math.round(width * scale));
            canvas.height = Math.max(1, Math.round(height * scale));
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            if (file.type === 'image/png') {
                const png = await encode(canvas, 'image/png');
                if (png.size <= targetBytes) return png;
            }

            let result = await encode(canvas, 'image/webp', 0.87);
            // Browsers without a WebP encoder return PNG. Only JPEG input is guaranteed opaque.
            if (result.type === 'image/png' && file.type === 'image/jpeg') {
                result = await encode(canvas, 'image/jpeg', 0.86);
            }
            if (result.size > targetBytes && result.type !== 'image/png') {
                result = await encode(canvas, result.type, 0.77);
            }
            if (result.size <= targetBytes || (attempt === 5 && result.size <= maxBytes)) return result;
            scale *= Math.max(0.6, Math.min(0.9, Math.sqrt(targetBytes / result.size)));
        }
        throw new Error('This image is too large to save. Try a smaller crop.');
    } finally {
        bitmap.close();
        canvas.width = canvas.height = 0;
    }
}

export async function uploadImage(field, file) {
    const image = await optimize(file);
    const body = new FormData();
    body.append('image', image, 'image.' + image.type.split('/')[1]);
    body.append('_token', field.form.elements.namedItem('_token').value);
    const response = await fetch(field.dataset.uploadUrl, {
        method: 'POST', body, headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(60000),
    });
    const data = await response.json().catch(() => null);
    if (!response.ok || !data?.src) {
        throw new Error(data?.errors?.image?.[0] ?? 'Image upload failed. Check your connection and try again.');
    }
    return { src: data.src, size: image.size };
}
