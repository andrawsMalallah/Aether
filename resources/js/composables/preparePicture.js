// Aether shows pictures at 80 pixels or less; this stays sharp on dense screens.
const LONGEST_SIDE = 512;
// The server refuses files over 2 MB, and photos from a phone are often larger.
const LARGE_FILE = 1024 * 1024;
const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

async function shrink(file) {
    const picture = await createImageBitmap(file);

    try {
        const scale = Math.min(1, LONGEST_SIDE / Math.max(picture.width, picture.height));

        if (scale === 1 && file.size <= LARGE_FILE && ACCEPTED_TYPES.includes(file.type)) {
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(picture.width * scale));
        canvas.height = Math.max(1, Math.round(picture.height * scale));
        const context = canvas.getContext('2d');
        context.imageSmoothingQuality = 'high';
        context.drawImage(picture, 0, 0, canvas.width, canvas.height);

        // PNG keeps transparent parts, and every browser can write it.
        const type = ACCEPTED_TYPES.includes(file.type) ? file.type : 'image/png';
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, type, 0.9));

        return new File([blob], file.name, { type: blob.type });
    } finally {
        picture.close();
    }
}

/**
 * Makes the picture chosen in a form small enough to send. The server still checks every file.
 * Returns false, with the reason under the field, when the file is not a picture.
 */
export async function preparePicture(form, field) {
    form.clearErrors(field);

    if (!form[field]) {
        return true;
    }

    try {
        form[field] = await shrink(form[field]);

        return true;
    } catch {
        form.setError(field, 'This file is not a picture Aether can read. Choose a JPG, PNG or WebP picture.');

        return false;
    }
}
