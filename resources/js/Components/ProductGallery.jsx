import { useCallback, useEffect, useState } from 'react';
import { FaChevronLeft, FaChevronRight, FaTimes } from 'react-icons/fa';

/** A product's own photos, or (for a size without photos) its family's photos. */
export const productImages = (product) =>
    product?.images?.length ? product.images : product?.family_images || [];

/** Small square thumbnail of a product's cover image, or its first letter when it has none. */
export function ProductThumb({ product, size = 'h-12 w-12', onClick, className = '' }) {
    const images = productImages(product);
    const cover = images[0]?.url || product?.cover_image?.url;
    const count = images.length;

    const inner = cover ? (
        <img src={cover} alt={product.name} loading="lazy" className="h-full w-full object-cover" />
    ) : (
        <span className="text-base font-bold uppercase text-indigo-400">{product?.name?.trim()?.[0] || '?'}</span>
    );

    const classes = `relative flex shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-indigo-50 ${size} ${className}`;

    if (cover && onClick) {
        return (
            <button type="button" onClick={onClick} className={`${classes} focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500`} title="View photos">
                {inner}
                {count > 1 && (
                    <span className="absolute bottom-0.5 right-0.5 rounded bg-black/60 px-1 text-[9px] font-semibold leading-4 text-white">
                        {count}
                    </span>
                )}
            </button>
        );
    }
    return <div className={classes}>{inner}</div>;
}

/** Full-screen photo viewer for one product. Arrow keys / buttons to switch, Esc to close. */
export default function ProductGallery({ product, onClose }) {
    const images = productImages(product);
    const [index, setIndex] = useState(0);

    useEffect(() => setIndex(0), [product?.id]);

    const move = useCallback((dir) => setIndex((i) => (i + dir + images.length) % images.length), [images.length]);

    useEffect(() => {
        if (!product) return;
        const onKey = (e) => {
            if (e.key === 'Escape') onClose();
            if (e.key === 'ArrowRight') move(1);
            if (e.key === 'ArrowLeft') move(-1);
        };
        document.addEventListener('keydown', onKey);
        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = prevOverflow;
        };
    }, [product, onClose, move]);

    if (!product || images.length === 0) return null;
    const current = images[Math.min(index, images.length - 1)];

    return (
        <div className="fixed inset-0 z-[60] flex flex-col bg-gray-950/90 print:hidden" onClick={onClose} role="dialog" aria-modal="true">
            <div className="flex items-center justify-between px-4 py-3 text-white">
                <div className="min-w-0">
                    <p className="truncate font-semibold">{product.name}</p>
                    {images.length > 1 && <p className="text-xs text-gray-400">{index + 1} / {images.length}</p>}
                </div>
                <button type="button" onClick={onClose} className="rounded-full bg-white/10 p-2 hover:bg-white/20" aria-label="Close">
                    <FaTimes />
                </button>
            </div>

            <div className="relative flex min-h-0 flex-1 items-center justify-center px-4">
                <img
                    src={current.url}
                    alt={product.name}
                    onClick={(e) => e.stopPropagation()}
                    className="max-h-full max-w-full rounded-lg object-contain shadow-2xl"
                />
                {images.length > 1 && (
                    <>
                        <button
                            type="button"
                            onClick={(e) => { e.stopPropagation(); move(-1); }}
                            className="absolute left-2 top-1/2 -translate-y-1/2 rounded-full bg-white/15 p-3 text-white hover:bg-white/25 sm:left-6"
                            aria-label="Previous photo"
                        >
                            <FaChevronLeft />
                        </button>
                        <button
                            type="button"
                            onClick={(e) => { e.stopPropagation(); move(1); }}
                            className="absolute right-2 top-1/2 -translate-y-1/2 rounded-full bg-white/15 p-3 text-white hover:bg-white/25 sm:right-6"
                            aria-label="Next photo"
                        >
                            <FaChevronRight />
                        </button>
                    </>
                )}
            </div>

            {images.length > 1 && (
                <div className="flex justify-center gap-2 overflow-x-auto px-4 py-3" onClick={(e) => e.stopPropagation()}>
                    {images.map((img, i) => (
                        <button
                            key={img.id}
                            type="button"
                            onClick={() => setIndex(i)}
                            className={`h-14 w-14 shrink-0 overflow-hidden rounded-md border-2 ${i === index ? 'border-white' : 'border-transparent opacity-60 hover:opacity-100'}`}
                        >
                            <img src={img.url} alt="" className="h-full w-full object-cover" />
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
