import { beforeEach, expect, test, vi } from 'vitest';
import {
    handOffPobCode,
    isPobbinLink,
    looksImportable,
    takePobCode,
} from '@/lib/pobCode';

beforeEach(() => window.sessionStorage.clear());

test('accepts pobb.in links and export codes, not short or foreign text', () => {
    expect(isPobbinLink(' https://pobb.in/abc-123 ')).toBe(true);
    expect(looksImportable('https://pobb.in/abc-123')).toBe(true);
    expect(looksImportable('eNrt'.repeat(20))).toBe(true);
    expect(looksImportable('eNrt')).toBe(false);
    expect(looksImportable('https://example.com/abc')).toBe(false);
});

test('hands a code over once', () => {
    handOffPobCode(' https://pobb.in/abc ');

    expect(takePobCode()).toBe('https://pobb.in/abc');
    expect(takePobCode()).toBeNull();
});

test('blocked storage loses the code without throwing', () => {
    const blocked = vi
        .spyOn(Storage.prototype, 'setItem')
        .mockImplementation(() => {
            throw new Error('blocked');
        });

    expect(() => handOffPobCode('https://pobb.in/abc')).not.toThrow();
    blocked.mockRestore();
});
