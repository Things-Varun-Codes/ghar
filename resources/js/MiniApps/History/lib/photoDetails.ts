import { formatPlainDate } from '@/lib/dates';

export type PhotoDetails = {
    /* "YYYY-MM-DD", from the earliest photo that says when it was taken. */
    date: string | null;
    lat: number | null;
    lng: number | null;
};

/* EXIF's "2024:05:12 14:03:11" as "2024-05-12"; a blank camera clock ("0000:00:00") is no date. */
export function exifDate(value: string | undefined): string | null {
    const match = value?.match(/^(\d{4}):(\d{2}):(\d{2})/);

    if (
        !match ||
        match[1] === '0000' ||
        match[2] === '00' ||
        match[3] === '00'
    ) {
        return null;
    }

    return `${match[1]}-${match[2]}-${match[3]}`;
}

/*
 * When and where the photos were taken, as their metadata says. The earliest dated photo sets the
 * date, and its point wins over the others'. A file that can't be read just tells us nothing.
 */
export async function readPhotoDetails(files: File[]): Promise<PhotoDetails> {
    const { default: ExifReader } = await import('exifreader');

    const read = await Promise.all(
        files.map(async (file) => {
            try {
                // The metadata sits at the front of a photo; reading all of each one would stall a phone.
                const tags = await ExifReader.load(file, {
                    expanded: true,
                    length: 256 * 1024,
                });
                const lat = tags.gps?.Latitude;
                const lng = tags.gps?.Longitude;
                const hasPoint =
                    typeof lat === 'number' &&
                    typeof lng === 'number' &&
                    Number.isFinite(lat) &&
                    Number.isFinite(lng) &&
                    // Some cameras write 0,0 when they had no fix.
                    !(lat === 0 && lng === 0);

                return {
                    date: exifDate(tags.exif?.DateTimeOriginal?.description),
                    lat: hasPoint ? lat : null,
                    lng: hasPoint ? lng : null,
                };
                // eslint-disable-next-line local/no-silent-error -- a photo with no or odd metadata is normal; it just tells us nothing, and the others still can.
            } catch {
                return { date: null, lat: null, lng: null };
            }
        }),
    );

    // Dated photos first, earliest first; undated keep their order at the end.
    read.sort((a, b) => {
        if (a.date === null || b.date === null) {
            return (a.date === null ? 1 : 0) - (b.date === null ? 1 : 0);
        }

        return a.date.localeCompare(b.date);
    });
    const located = read.find((r) => r.lat !== null);

    return {
        date: read[0]?.date ?? null,
        lat: located?.lat ?? null,
        lng: located?.lng ?? null,
    };
}

/* A title nobody had to type: the town or city it was in, else when. */
export function autoTitle(area: string | null, date: string): string {
    return (
        area ??
        `Photos from ${formatPlainDate(date, { intl: { day: 'numeric', month: 'long', year: 'numeric' } })}`
    );
}
