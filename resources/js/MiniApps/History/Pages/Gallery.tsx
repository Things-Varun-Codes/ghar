import { router, useHttp, usePage } from '@inertiajs/react';
import * as Sentry from '@sentry/react';
import { ImagePlus, Images } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';

import { count } from '@/lib/plural';
import type { FormData as MomentDetails } from '@/MiniApps/History/Components/EventForm';
import EventSheet from '@/MiniApps/History/Components/EventSheet';
import FilterSegmented, {
    GALLERY_PANEL_ID,
} from '@/MiniApps/History/Components/FilterSegmented';
import MasonryGrid from '@/MiniApps/History/Components/MasonryGrid';
import type { GalleryMediaItem } from '@/MiniApps/History/Components/MasonryGrid';
import SortDropdown from '@/MiniApps/History/Components/SortDropdown';
import { useConvertingRows } from '@/MiniApps/History/Hooks/useConvertingRows';
import HistoryLayout from '@/MiniApps/History/Layouts/HistoryLayout';
import {
    autoTitle,
    readPhotoDetails,
} from '@/MiniApps/History/lib/photoDetails';
import type { PhotoDetails } from '@/MiniApps/History/lib/photoDetails';
import type { MemberBirthday } from '@/MiniApps/History/lib/types';
import { gallery } from '@/routes/apps/our-history';
import * as placesRoutes from '@/routes/places';
import EmptyState from '@/Shell/Components/EmptyState';
import Fab from '@/Shell/Components/Fab';
import LoadMoreScroll from '@/Shell/Components/LoadMoreScroll';
import MediaLightbox from '@/Shell/Components/MediaLightbox';
import type { MediaLightboxHandle } from '@/Shell/Components/MediaLightbox';

type PaginatedMedia = {
    data: GalleryMediaItem[];
    current_page: number;
    last_page: number;
    next_page_url: string | null;
    total: number;
};

type Filters = {
    type: string;
    year: number | null;
};

type Counts = {
    photos: number;
    videos: number;
    events: number;
};

type Props = {
    media: PaginatedMedia;
    filters: Filters;
    available_years: number[];
    counts: Counts;
    order: 'newest-first' | 'oldest-first';
    birthdays: MemberBirthday[];
};

type Point = { lat: number; lng: number };

type FoundPlace = {
    place_id: string;
    name: string;
    address: string;
    lat: number;
    lng: number;
};

const PHOTO_TYPES = 'image/jpeg,image/png,image/webp,image/heic,image/heif';

/* Where the device is now, if the user allows it; null when they don't or there's no fix. */
function devicePosition(): Promise<Point | null> {
    return new Promise((resolve) => {
        if (!('geolocation' in navigator)) {
            resolve(null);

            return;
        }

        navigator.geolocation.getCurrentPosition(
            (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude }),
            () => resolve(null),
            // The timeout starts once permission is given, not while the prompt is up.
            { timeout: 10_000, maximumAge: 5 * 60_000 },
        );
    });
}

export default function Gallery({
    media,
    filters,
    available_years,
    counts,
    order,
    birthdays,
}: Props) {
    const lightboxRef = useRef<MediaLightboxHandle>(null);
    const pickerRef = useRef<HTMLInputElement>(null);
    const { today } = usePage().props;
    const { get } = useHttp<
        Record<string, never>,
        { place: FoundPlace | null; area: string | null } | undefined
    >();
    const [sheetOpen, setSheetOpen] = useState(false);
    const [draft, setDraft] = useState<{
        files: File[];
        prefill: Partial<MomentDetails>;
    } | null>(null);

    /*
     * Picked photos become a moment with nothing to type: the date and place the photos carry
     * (or, for today's, where the device is), and a title from them. All of it stays editable.
     */
    async function addPhotos(files: File[]) {
        if (files.length === 0) {
            return;
        }

        const reading = toast.loading('Reading your photos…');
        let details: PhotoDetails = { date: null, lat: null, lng: null };

        try {
            details = await readPhotoDetails(files);
        } catch (error) {
            // The reader didn't load (offline, a new deploy): the photos still go in, dated today.
            Sentry.captureException(error, {
                tags: { component: 'History/Gallery', surface: 'frontend' },
            });
        }

        // A camera with its clock wrong can't date a moment after today.
        const date =
            details.date !== null && details.date <= today
                ? details.date
                : today;
        const point: Point | null =
            details.lat !== null && details.lng !== null
                ? { lat: details.lat, lng: details.lng }
                : date === today
                  ? await devicePosition()
                  : null;
        let place: FoundPlace | null = null;
        let area: string | null = null;

        if (point) {
            try {
                const found = await get(
                    placesRoutes.reverse.url({ query: point }),
                );
                place = found?.place ?? null;
                area = found?.area ?? null;
                // eslint-disable-next-line local/no-silent-error -- no place is the contract when the lookup fails or is throttled: the moment saves without one and the place can be picked later.
            } catch {
                place = null;
            }
        }

        toast.dismiss(reading);
        setDraft({
            files,
            prefill: {
                occurred_on: date,
                title: autoTitle(area, date),
                location_place_id: place?.place_id ?? null,
                location_name: place?.name ?? null,
                location_address: place?.address ?? null,
                location_lat: place?.lat ?? null,
                location_lng: place?.lng ?? null,
            },
        });
        setSheetOpen(true);
    }

    const pickPhotos = () => pickerRef.current?.click();

    const loadedMedia = media.data;

    // Same order as loadedMedia, so a tile's index is its slide's index.
    const slides = useMemo(
        () =>
            loadedMedia.map((m) => ({
                ...m,
                title: m.event_title,
                subtitle: m.event_date,
            })),
        [loadedMedia],
    );

    useConvertingRows('media', loadedMedia, (m) => m.pending === true);

    const hasFilters = filters.type !== 'all' || filters.year !== null;

    const extraParams: Record<string, string | number> = {};

    if (filters.type !== 'all') {
        extraParams.type = filters.type;
    }

    if (filters.year) {
        extraParams.year = filters.year;
    }

    // A kind with none is left out: "25 photos across 26 moments", not "· 0 videos".
    const kinds = [
        counts.photos > 0 && count(counts.photos, 'photo'),
        counts.videos > 0 && count(counts.videos, 'video'),
    ].filter(Boolean);
    const galleryCountLine =
        kinds.length > 0
            ? `${kinds.join(' · ')} across ${count(counts.events, 'moment')}`
            : '';

    return (
        <HistoryLayout
            activeTab="gallery"
            count={
                <span className="font-sans text-(length:--text-body) text-(--history-ink-soft)">
                    {galleryCountLine}
                </span>
            }
            controls={
                <div className="history-gallery-controls flex items-center gap-3">
                    <FilterSegmented
                        filters={filters}
                        availableYears={available_years}
                        counts={counts}
                        order={order}
                    />
                    <SortDropdown
                        currentOrder={order}
                        basePath={gallery.url()}
                        extraParams={extraParams}
                    />
                </div>
            }
        >
            <div
                id={GALLERY_PANEL_ID}
                role="tabpanel"
                className="history-gallery-wide min-w-0 flex-1"
            >
                {loadedMedia.length === 0 && !hasFilters && (
                    <EmptyState
                        icon={Images}
                        title="No photos or videos yet."
                        body="Add photos and they'll show up here, dated and placed from the photos."
                        action={
                            <button
                                type="button"
                                onClick={pickPhotos}
                                className="history-btn-add-first shell-press"
                            >
                                Add photos
                            </button>
                        }
                    />
                )}

                {loadedMedia.length === 0 && hasFilters && (
                    <EmptyState
                        icon={Images}
                        title={`No ${filters.type !== 'all' ? filters.type : 'photos or videos'}${filters.year ? ` in ${filters.year}` : ''}.`}
                        action={
                            <button
                                type="button"
                                onClick={() =>
                                    router.get(window.location.pathname)
                                }
                                className="history-clear-filters shell-press"
                            >
                                Clear filters
                            </button>
                        }
                    />
                )}

                {loadedMedia.length > 0 && (
                    <LoadMoreScroll prop="media">
                        <MasonryGrid
                            media={loadedMedia}
                            onTileClick={(index) =>
                                lightboxRef.current?.open(index)
                            }
                        />
                    </LoadMoreScroll>
                )}
            </div>

            <MediaLightbox ref={lightboxRef} media={slides} />

            <Fab
                ariaLabel="Add photos"
                icon={
                    <ImagePlus aria-hidden="true" size={24} strokeWidth={2.5} />
                }
                onClick={pickPhotos}
            />
            <input
                ref={pickerRef}
                type="file"
                multiple
                accept={PHOTO_TYPES}
                className="sr-only"
                tabIndex={-1}
                aria-hidden="true"
                onChange={(e) => {
                    const files = Array.from(e.target.files ?? []);
                    // Cleared, so picking the same photos again still fires.
                    e.target.value = '';
                    void addPhotos(files);
                }}
            />

            <EventSheet
                open={sheetOpen}
                onOpenChange={setSheetOpen}
                mode="add"
                editingEvent={null}
                birthdays={birthdays}
                prefill={draft?.prefill}
                initialFiles={draft?.files}
            />
        </HistoryLayout>
    );
}
