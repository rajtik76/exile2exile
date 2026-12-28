import { expect, test } from 'vitest';
import { classArt } from '@/lib/classArt';

test('finds the art by the display name', () => {
    const art = classArt('Blood Mage');

    expect(art?.wide).toContain('blood-mage-wide');
    expect(art?.narrow).toContain('blood-mage-narrow');
    expect(art?.fill).toContain('blood-mage-fill');
});

test('has nothing for a name without art or no name', () => {
    expect(classArt('No Such Ascendancy')).toBeNull();
    expect(classArt(null)).toBeNull();
});

test('has a class without a fill, which only an ascendancy is set on', () => {
    expect(classArt('Witch')?.wide).toContain('witch-wide');
    expect(classArt('Witch')?.fill).toBeNull();
});
