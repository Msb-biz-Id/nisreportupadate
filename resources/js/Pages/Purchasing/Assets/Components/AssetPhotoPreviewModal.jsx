import React, { useEffect, useState } from 'react';
import { X, ChevronLeft, ChevronRight, ExternalLink, Image as ImageIcon } from 'lucide-react';

export default function AssetPhotoPreviewModal({
    isOpen,
    onClose,
    photos = [],
    initialIndex = 0,
    title = 'Pratinjau Foto Aset',
}) {
    const [currentIndex, setCurrentIndex] = useState(initialIndex);

    useEffect(() => {
        if (isOpen) {
            setCurrentIndex(Math.min(Math.max(0, initialIndex), Math.max(0, photos.length - 1)));
        }
    }, [isOpen, initialIndex, photos.length]);

    useEffect(() => {
        if (!isOpen) return;

        const handleKeyDown = (e) => {
            if (e.key === 'Escape') {
                onClose();
            } else if (e.key === 'ArrowLeft' && photos.length > 1) {
                setCurrentIndex((prev) => (prev - 1 + photos.length) % photos.length);
            } else if (e.key === 'ArrowRight' && photos.length > 1) {
                setCurrentIndex((prev) => (prev + 1) % photos.length);
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, photos.length, onClose]);

    if (!isOpen || !photos.length) return null;

    const activePhoto = photos[currentIndex] || photos[0];
    const activeUrl = typeof activePhoto === 'string' ? activePhoto : activePhoto?.url;
    const activeLabel = typeof activePhoto === 'object' && activePhoto?.title ? activePhoto.title : title;

    const handlePrev = (e) => {
        e.stopPropagation();
        setCurrentIndex((prev) => (prev - 1 + photos.length) % photos.length);
    };

    const handleNext = (e) => {
        e.stopPropagation();
        setCurrentIndex((prev) => (prev + 1) % photos.length);
    };

    return (
        <div
            className="fixed inset-0 z-[70] bg-slate-950/85 backdrop-blur-sm flex flex-col items-center justify-center p-4 animate-in fade-in duration-150"
            onClick={onClose}
        >
            {/* Top Bar */}
            <div
                className="w-full max-w-4xl flex items-center justify-between text-white mb-3 px-2"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="flex items-center gap-2.5 min-w-0">
                    <ImageIcon className="w-4 h-4 text-indigo-400 shrink-0" />
                    <span className="text-sm font-semibold truncate">{activeLabel}</span>
                    {photos.length > 1 && (
                        <span className="text-xs px-2 py-0.5 rounded-full bg-white/15 text-slate-200 font-mono shrink-0">
                            {currentIndex + 1} / {photos.length}
                        </span>
                    )}
                </div>
                <div className="flex items-center gap-2 shrink-0">
                    {activeUrl && (
                        <a
                            href={activeUrl}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-medium text-white transition"
                        >
                            <ExternalLink className="w-3.5 h-3.5" />
                            Buka Asli
                        </a>
                    )}
                    <button
                        type="button"
                        onClick={onClose}
                        className="p-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white transition"
                        aria-label="Tutup pratinjau"
                    >
                        <X className="w-5 h-5" />
                    </button>
                </div>
            </div>

            {/* Main Image Container */}
            <div
                className="relative w-full max-w-4xl flex-1 max-h-[75vh] flex items-center justify-center"
                onClick={(e) => e.stopPropagation()}
            >
                {photos.length > 1 && (
                    <button
                        type="button"
                        onClick={handlePrev}
                        className="absolute left-2 z-10 p-2.5 rounded-full bg-slate-900/70 hover:bg-slate-900 text-white border border-white/15 transition shadow-lg"
                        aria-label="Foto sebelumnya"
                    >
                        <ChevronLeft className="w-5 h-5" />
                    </button>
                )}

                <img
                    src={activeUrl}
                    alt={activeLabel}
                    className="max-w-full max-h-[72vh] object-contain rounded-xl shadow-2xl border border-white/10 bg-slate-900/40"
                />

                {photos.length > 1 && (
                    <button
                        type="button"
                        onClick={handleNext}
                        className="absolute right-2 z-10 p-2.5 rounded-full bg-slate-900/70 hover:bg-slate-900 text-white border border-white/15 transition shadow-lg"
                        aria-label="Foto berikutnya"
                    >
                        <ChevronRight className="w-5 h-5" />
                    </button>
                )}
            </div>

            {/* Thumbnail Strip */}
            {photos.length > 1 && (
                <div
                    className="mt-3 flex items-center gap-2 overflow-x-auto max-w-4xl px-2 py-1"
                    onClick={(e) => e.stopPropagation()}
                >
                    {photos.map((p, idx) => {
                        const thumbUrl = typeof p === 'string' ? p : p?.url;
                        const isActive = idx === currentIndex;
                        return (
                            <button
                                key={idx}
                                type="button"
                                onClick={() => setCurrentIndex(idx)}
                                className={`w-14 h-14 rounded-lg overflow-hidden border-2 shrink-0 transition ${
                                    isActive
                                        ? 'border-indigo-400 ring-2 ring-indigo-400/50 scale-105'
                                        : 'border-white/20 opacity-60 hover:opacity-100'
                                }`}
                            >
                                <img
                                    src={thumbUrl}
                                    alt={`Thumbnail ${idx + 1}`}
                                    className="w-full h-full object-cover"
                                />
                            </button>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
