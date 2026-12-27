const MAX_DIMENSION = 800; // pasfoto 3x4 cm tetap tajam saat dicetak
const MAX_BYTES = 1800 * 1024; // di bawah batas upload server 2MB
const INITIAL_QUALITY = 0.82;

function loadImage(src) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error('Gagal membaca gambar'));
        img.src = src;
    });
}

function canvasToBlob(canvas, mime, quality) {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), mime, quality);
    });
}

/**
 * Kompres & perkecil foto sebelum diunggah agar tidak gagal karena batas upload PHP (2MB).
 * Mengembalikan File baru berformat JPEG, atau file asli jika proses gagal.
 */
export async function compressImageForUpload(file, options = {}) {
    if (!file || !file.type || !file.type.startsWith('image/')) {
        return file;
    }

    const maxDimension = options.maxDimension || MAX_DIMENSION;
    const maxBytes = options.maxBytes || MAX_BYTES;
    const objectUrl = URL.createObjectURL(file);
    let image;

    try {
        image = await loadImage(objectUrl);
    } catch {
        URL.revokeObjectURL(objectUrl);
        return file;
    }

    const sourceWidth = image.naturalWidth || image.width;
    const sourceHeight = image.naturalHeight || image.height;

    if (!sourceWidth || !sourceHeight) {
        URL.revokeObjectURL(objectUrl);
        return file;
    }

    let scale = Math.min(1, maxDimension / Math.max(sourceWidth, sourceHeight));
    let quality = INITIAL_QUALITY;
    let blob = null;

    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d');

    for (let attempt = 0; attempt < 4; attempt++) {
        const targetWidth = Math.max(1, Math.round(sourceWidth * scale));
        const targetHeight = Math.max(1, Math.round(sourceHeight * scale));

        canvas.width = targetWidth;
        canvas.height = targetHeight;

        if (!ctx) break;

        ctx.clearRect(0, 0, targetWidth, targetHeight);
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, targetWidth, targetHeight);
        ctx.drawImage(image, 0, 0, targetWidth, targetHeight);

        blob = await canvasToBlob(canvas, 'image/jpeg', quality);

        if (!blob || blob.size <= maxBytes) {
            break;
        }

        // Perkecil bertahap jika ukuran masih di atas batas.
        if (attempt % 2 === 0) {
            quality = Math.max(0.6, quality - 0.1);
        } else {
            scale *= 0.85;
        }
    }

    URL.revokeObjectURL(objectUrl);

    if (!blob) {
        return file;
    }

    const baseName = (file.name || 'foto').replace(/\.[^.]+$/, '');
    return new File([blob], `${baseName}.jpg`, {
        type: 'image/jpeg',
        lastModified: Date.now(),
    });
}
