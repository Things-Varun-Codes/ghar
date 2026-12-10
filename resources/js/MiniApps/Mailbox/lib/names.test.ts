import { describe, expect, it } from 'vitest';
import { namesFor } from './names';

describe('namesFor', () => {
    const { who, Who } = namesFor([{ id: 2, name: 'Meera' }] as never, 1);

    it('names the viewer, a member and a stranger', () => {
        expect([who(1), Who(1)]).toEqual(['you', 'You']);
        expect([who(2), Who(2)]).toEqual(['Meera', 'Meera']);
        expect(who(9)).toBe('someone');
    });
});
