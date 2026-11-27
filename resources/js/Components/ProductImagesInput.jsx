import { useEffect, useMemo, useRef, useState } from 'react';
import { FaCamera, FaStar, FaTimes } from 'react-icons/fa';

export const MAX_PRODUCT_IMAGES = 6;

/**
 * Shrink a photo in the browser before upload: phone photos are 3-5 MB, which is slow
 * on mobile data and wastes storage. Returns the original file if anything fails.
 */
async function resizeImage(file, maxSize = 1280, quality = 0.82) {
    if (!file.type.startsWith('image/')) return file;
    try {
        const url = URL.createObjectURL(file);
        const img = await new Promise((resolve, reject) => {
            const el = new Image();
            el.onload = () => resolve(el);
            el.onerror = reject;
            el.src = url;
        });
        URL.revokeObjectURL(url);

        const scale = Math.min(1, maxSize / Math.max(img.width, img.height));
        if (scale === 1 && file.size < 400 * 1024) return file;

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(img.width * scale);
        canvas.height = Math.round(img.height * scale);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff'; // JPEG has no transparency; avoid black backgrounds for PNGs
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
        if (!blob) return file;
        const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
        return new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() });
    } catch {
        return file;
    }
}

/**
 * Picker for a product's images.
 *  - existing:  [{ id, url }] already saved on the server (in cover-first order)
 *  - removeIds: ids of existing images the user removed
 *  - coverId:   id of the existing image chosen as cover (null = keep current)
 *  - files:     new File objects to upload
 */
export default function ProductImagesInput({ existing = [], removeIds = [], coverId = null, files = [], onChange, error }) {
    const inputRef = useRef(null);
    const [busy, setBusy] = useState(false);

    const kept = existing.filter((img) => !removeIds.includes(img.id));
    const total = kept.length + files.length;
    const remainingSlots = MAX_PRODUCT_IMAGES - total;

    const previews = useMemo(() => files.map((f) => URL.createObjectURL(f)), [files]);
    useEffect(() => () => previews.forEach((u) => URL.revokeObjectURL(u)), [previews]);

    const update = (patch) => onChange({ files, removeIds, coverId, ...patch });

    // The image that will be the cover after saving.
    const coverKeptId = coverId && kept.some((i) => i.id === coverId) ? coverId : kept[0]?.id;

    const handlePick = async (e) => {
        const picked = Array.from(e.target.files || []).slice(0, Math.max(0, remainingSlots));
        e.target.value = '';
        if (!picked.length) return;
        setBusy(true);
        const resized = await Promise.all(picked.map((f) => resizeImage(f)));
        setBusy(false);
        update({ files: [...files, ...resized] });
    };

    const removeExisting = (id) =>
        update({ removeIds: [...removeIds, id], coverId: coverId === id ? null : coverId });

    const removeNew = (idx) => update({ files: files.filter((_, i) => i !== idx) });

    const makeNewFileCover = (idx) => update({ files: [files[idx], ...files.filter((_, i) => i !== idx)] });

    const tile = 'relative aspect-square overflow-hidden rounded-lg border bg-gray-50';
    const removeBtn =
        'absolute right-1 top-1 flex h-6 w-6 items-center justify-center rounded-full bg-black/60 text-white hover:bg-red-600';
    const coverBadge =
        'absolute bottom-1 left-1 rounded bg-indigo-600 px-1.5 py-0.5 text-[10px] font-semibold text-white';
    const coverBtn =
        'absolute bottom-1 left-1 flex items-center gap-1 rounded bg-white/90 px-1.5 py-0.5 text-[10px] font-semibold text-gray-700 shadow hover:bg-white';

    return (
        <div className="w-full">
            <div className="flex items-baseline justify-between">
                <label className="block text-sm font-medium text-gray-700">Photos</label>
                <span className="text-xs text-gray-400">
                    {total}/{MAX_PRODUCT_IMAGES} · first photo is the cover
                </span>
            </div>

            <div className="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-6">
                {kept.map((img) => (
                    <div key={`e-${img.id}`} className={`${tile} ${img.id === coverKeptId ? 'border-indigo-500 ring-2 ring-indigo-200' : 'border-gray-200'}`}>
                        <img src={img.url} alt="" className="h-full w-full object-cover" />
                        <button type="button" onClick={() => removeExisting(img.id)} className={removeBtn} title="Remove photo">
                            <FaTimes size={10} />
                        </button>
                        {img.id === coverKeptId ? (
                            <span className={coverBadge}>Cover</span>
                        ) : (
                            <button type="button" onClick={() => update({ coverId: img.id })} className={coverBtn} title="Use as cover">
                                <FaStar size={9} /> Cover
                            </button>
                        )}
                    </div>
                ))}

                {files.map((file, idx) => {
                    const isCover = kept.length === 0 && idx === 0;
                    return (
                        <div key={`n-${idx}-${file.name}`} className={`${tile} ${isCover ? 'border-indigo-500 ring-2 ring-indigo-200' : 'border-dashed border-emerald-400'}`}>
                            <img src={previews[idx]} alt="" className="h-full w-full object-cover" />
                            <button type="button" onClick={() => removeNew(idx)} className={removeBtn} title="Remove photo">
                                <FaTimes size={10} />
                            </button>
                            {isCover ? (
                                <span className={coverBadge}>Cover</span>
                            ) : kept.length === 0 ? (
                                <button type="button" onClick={() => makeNewFileCover(idx)} className={coverBtn} title="Use as cover">
                                    <FaStar size={9} /> Cover
                                </button>
                            ) : (
                                <span className="absolute bottom-1 left-1 rounded bg-emerald-600 px-1.5 py-0.5 text-[10px] font-semibold text-white">New</span>
                            )}
                        </div>
                    );
                })}

                {remainingSlots > 0 && (
                    <button
                        type="button"
                        onClick={() => inputRef.current?.click()}
                        disabled={busy}
                        className={`${tile} flex flex-col items-center justify-center gap-1 border-dashed border-gray-300 text-gray-500 transition hover:border-indigo-400 hover:text-indigo-600 disabled:opacity-60`}
                    >
                        <FaCamera size={18} />
                        <span className="text-[11px] font-semibold">{busy ? 'Preparing…' : 'Add photo'}</span>
                    </button>
                )}
            </div>

            <input ref={inputRef} type="file" accept="image/jpeg,image/png,image/webp" multiple className="hidden" onChange={handlePick} />

            {error && <p className="mt-1 text-sm text-red-600">{error}</p>}
        </div>
    );
}
