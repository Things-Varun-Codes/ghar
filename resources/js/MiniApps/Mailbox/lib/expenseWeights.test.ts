import { describe, expect, it } from 'vitest';

import {
    parseWeight,
    weightInput,
    weightedPreview,
} from '@/MiniApps/Mailbox/lib/expenseWeights';

describe('parseWeight', () => {
    it('reads whole shares and treats blank as not sharing', () => {
        expect(parseWeight('2', 'shares')).toBe(2);
        expect(parseWeight(' ', 'shares')).toBe(0);
        expect(parseWeight('1.5', 'shares')).toBeNull();
        expect(parseWeight('1001', 'shares')).toBeNull();
    });

    it('reads a percent into hundredths', () => {
        expect(parseWeight('25', 'percent')).toBe(2500);
        expect(parseWeight('33.33', 'percent')).toBe(3333);
        expect(parseWeight('12.5%', 'percent')).toBe(1250);
        expect(parseWeight('100', 'percent')).toBe(10_000);
        expect(parseWeight('100.01', 'percent')).toBeNull();
        expect(parseWeight('1.234', 'percent')).toBeNull();
        expect(parseWeight('-5', 'percent')).toBeNull();
    });
});

describe('weightInput', () => {
    it('gives back what parseWeight read', () => {
        expect(weightInput(3, 'shares')).toBe('3');
        expect(weightInput(3333, 'percent')).toBe('33.33');
        expect(weightInput(1250, 'percent')).toBe('12.5');
        expect(parseWeight(weightInput(1250, 'percent'), 'percent')).toBe(1250);
    });
});

describe('weightedPreview', () => {
    it('splits in proportion, rounding down', () => {
        expect(weightedPreview(9000, [2, 1])).toEqual([6000, 3000]);
        expect(weightedPreview(100, [1, 1, 1])).toEqual([33, 33, 33]);
        expect(weightedPreview(100, [0, 0])).toEqual([0, 0]);
    });
});
