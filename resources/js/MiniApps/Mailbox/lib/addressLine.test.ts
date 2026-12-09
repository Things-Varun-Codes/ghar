import { describe, expect, it } from 'vitest';
import { addressLine } from './addressLine';

describe('addressLine', () => {
    it('names everyone up to three', () => {
        expect(addressLine(['Meera'])).toBe('Meera');
        expect(addressLine(['Kabir', 'Meera'])).toBe('Kabir & Meera');
        expect(addressLine(['Kabir', 'Meera', 'Ravi'])).toBe(
            'Kabir, Meera & Ravi',
        );
    });

    it('counts the rest past three', () => {
        expect(addressLine(['Asha', 'Kabir', 'Meera', 'Ravi'])).toBe(
            'Asha, Kabir & 2 more',
        );
    });

    it('is empty with nobody', () => {
        expect(addressLine([])).toBe('');
    });
});
