import { describe, expect, it, vi } from 'vitest';
import { autoTitle, exifDate, readPhotoDetails } from './photoDetails';

type Fake = { date?: string; lat?: number; lng?: number } | 'unreadable';

const fakes = new Map<File, Fake>();

vi.mock('exifreader', () => ({
    default: {
        load: async (file: File) => {
            const fake = fakes.get(file);

            if (fake === 'unreadable' || fake === undefined) {
                throw new Error('MetadataMissingError');
            }

            return {
                exif: fake.date
                    ? { DateTimeOriginal: { description: fake.date } }
                    : {},
                gps:
                    fake.lat !== undefined
                        ? { Latitude: fake.lat, Longitude: fake.lng }
                        : undefined,
            };
        },
    },
}));

function photo(fake: Fake): File {
    const file = new File(['x'], 'p.jpg', { type: 'image/jpeg' });
    fakes.set(file, fake);

    return file;
}

describe('exifDate', () => {
    it('reads the date part of an EXIF timestamp', () => {
        expect(exifDate('2024:05:12 14:03:11')).toBe('2024-05-12');
    });

    it('treats a blank camera clock or nothing as no date', () => {
        expect(exifDate('0000:00:00 00:00:00')).toBeNull();
        expect(exifDate('2024:00:12 00:00:00')).toBeNull();
        expect(exifDate(undefined)).toBeNull();
        expect(exifDate('yesterday')).toBeNull();
    });
});

describe('readPhotoDetails', () => {
    it('takes the earliest date, and that photo’s place over a later one’s', async () => {
        const details = await readPhotoDetails([
            photo({ date: '2024:05:13 09:00:00', lat: 1, lng: 2 }),
            photo({ date: '2024:05:12 18:00:00', lat: 12.98, lng: 77.62 }),
            photo({}),
        ]);

        expect(details).toEqual({ date: '2024-05-12', lat: 12.98, lng: 77.62 });
    });

    it('finds a place on an undated photo when no dated one has one', async () => {
        const details = await readPhotoDetails([
            photo({ date: '2024:05:12 18:00:00' }),
            photo({ lat: 12.98, lng: 77.62 }),
        ]);

        expect(details).toEqual({ date: '2024-05-12', lat: 12.98, lng: 77.62 });
    });

    it('ignores 0,0 and photos it cannot read', async () => {
        const details = await readPhotoDetails([
            photo('unreadable'),
            photo({ lat: 0, lng: 0 }),
        ]);

        expect(details).toEqual({ date: null, lat: null, lng: null });
    });
});

describe('autoTitle', () => {
    it('is the town or city, else the date', () => {
        expect(autoTitle('Bengaluru', '2024-05-12')).toBe('Bengaluru');
        expect(autoTitle(null, '2024-05-12')).toBe('Photos from 12 May 2024');
    });
});
