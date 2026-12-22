import type { TreeData } from '@poe2-toolkit/tree-core';
import type { RenderResources } from '@poe2-toolkit/tree-react';
import { describe, expect, it } from 'vitest';
import { notableReference, reconcileNotablePriority } from './treeNotables';

function treeData(nodes: Record<number, unknown>): TreeData {
    return { nodes } as unknown as TreeData;
}

const data = treeData({
    1: { name: 'Fire Mastery', isNotable: true, stats: ['+10% fire'] },
    2: { name: 'Cadence', isKeystone: true, stats: ['No mana'] },
    3: {
        name: 'Deadeye Focus',
        isNotable: true,
        ascendancyName: 'Deadeye',
        stats: [],
    },
    10: { name: 'Plain Node', stats: [] },
    11: { name: 'Dexterity', stats: [] },
});

describe('reconcileNotablePriority', () => {
    it('seeds an empty priority from the allocation in allocation order', () => {
        expect(reconcileNotablePriority([], [11, 2, 10, 1], data)).toEqual([
            2, 1,
        ]);
    });

    it('keeps the stored order and appends newly allocated notables at the end', () => {
        expect(reconcileNotablePriority([1], [10, 1, 2], data)).toEqual([1, 2]);
    });

    it('drops de-allocated notables', () => {
        expect(reconcileNotablePriority([2, 1], [1], data)).toEqual([1]);
    });

    it('ignores non-landmark allocated nodes', () => {
        expect(reconcileNotablePriority([], [10, 11], data)).toEqual([]);
    });

    it('is idempotent on a settled list', () => {
        const settled = reconcileNotablePriority([], [1, 2], data);

        expect(reconcileNotablePriority(settled, [1, 2], data)).toEqual(
            settled,
        );
    });
});

describe('notableReference', () => {
    it('builds a notable reference with joined stat lines and the node tooltip-react draws', () => {
        expect(notableReference(data, 1)).toEqual({
            type: 'notable',
            id: 'Fire Mastery',
            name: 'Fire Mastery',
            category: 'Notable',
            tooltip: '+10% fire',
            color: null,
            sprite: null,
            skill: 1,
            node: expect.objectContaining({
                name: 'Fire Mastery',
                stats: ['+10% fire'],
            }),
        });
    });

    it('labels keystones', () => {
        expect(notableReference(data, 2)?.category).toBe('Keystone');
    });

    it('labels an ascendancy notable with its ascendancy', () => {
        expect(notableReference(data, 3)?.category).toBe('Deadeye notable');
    });

    it('returns null for a non-landmark node', () => {
        expect(notableReference(data, 10)).toBeNull();
    });

    it('gives a class replacement its own icon and the place of the node it replaces', () => {
        // The Witch shows node 20 as node 900, which shares its name with notable 30.
        const witch = {
            nodes: {
                20: {
                    skill: 20,
                    name: 'Rapid Recharge',
                    icon: 'base.dds',
                    isNotable: true,
                    stats: [],
                },
                30: {
                    skill: 30,
                    name: 'Living Death',
                    icon: 'namesake.dds',
                    isNotable: true,
                    stats: [],
                },
                900: {
                    skill: 900,
                    name: 'Living Death',
                    icon: 'replacement.dds',
                    stats: [],
                },
            },
            classes: [{ id: 0, overridePairs: { 20: 900 }, ascendancies: [] }],
        } as unknown as TreeData;
        const image = new Image();
        Object.defineProperties(image, {
            naturalWidth: { value: 100 },
            naturalHeight: { value: 100 },
        });
        const frame = (x: number) => ({
            atlas: 'skills',
            x,
            y: 0,
            w: 10,
            h: 10,
        });
        const resources = {
            manifest: {
                frames: {
                    'notableActive:base.dds': frame(10),
                    'notableActive:namesake.dds': frame(20),
                    'notableActive:replacement.dds': frame(30),
                },
            },
            atlases: { skills: image },
        } as unknown as RenderResources;

        expect(
            notableReference(
                witch,
                20,
                { classId: 0, allocated: [20] },
                resources,
            ),
        ).toMatchObject({
            name: 'Living Death',
            skill: 20,
            sprite: { x: 30 },
        });
    });

    it("names an overridden notable as the build's ascendancy shows it", () => {
        // The Abyssal Lich plays on the Lich's disc and shows node 20 as node 900.
        const lich = {
            nodes: {
                20: {
                    skill: 20,
                    name: 'Price of Power',
                    isNotable: true,
                    ascendancyName: 'Lich',
                    stats: ['a'],
                },
                900: { skill: 900, name: 'Steward of Kulemak', stats: ['b'] },
            },
            classes: [
                {
                    id: 0,
                    ascendancies: [
                        { id: 'Lich' },
                        {
                            id: 'Abyssal Lich',
                            replaces: 'Lich',
                            overridePairs: { 20: 900 },
                        },
                    ],
                },
            ],
        } as unknown as TreeData;

        expect(
            notableReference(lich, 20, {
                classId: 0,
                ascendId: 'Abyssal Lich',
                allocated: [20],
            }),
        ).toMatchObject({
            name: 'Steward of Kulemak',
            category: 'Abyssal Lich notable',
            tooltip: 'b',
        });
        expect(
            notableReference(lich, 20, {
                classId: 0,
                ascendId: 'Lich',
                allocated: [20],
            }),
        ).toMatchObject({
            name: 'Price of Power',
            category: 'Lich notable',
        });
    });
});
