import { hubArt } from '@poe2-toolkit/tree-core';
import type { CatalogClass, TreeData } from '@poe2-toolkit/tree-core';
import { centreSprites as hubSprites } from '@poe2-toolkit/tree-react';
import type { CentreSprites } from '@poe2-toolkit/tree-react';
import { useEffect, useState } from 'react';
import { withAssetVersion } from '@/lib/assetVersion';
import { reportCaught } from '@/lib/errorReport';
import { TREE_BASE, treeAssetUrl } from '@/lib/tree-scene';

/**
 * The class catalog: the one place the frontend learns which classes and
 * ascendancies exist and which centre art shows them. The list itself is the tree
 * extract's `classes.json` (tree-core's `classCatalog`), a few KB, so a picker, a
 * label or a portrait never waits for the multi-MB tree; with the tree loaded, its
 * `data.classes` carries the same names.
 *
 * A PoB export's numeric `classId` is not stable across versions, so builds are
 * keyed by class *name* and the id is resolved from the live tree here.
 */

/** What a class lookup needs, shared by the catalog and the loaded tree's `data.classes`. */
interface NamedClass {
    name: string;
    ascendancies: readonly { id: string; name: string; internalId: string }[];
}

let catalog: CatalogClass[] | null = null;
let catalogPromise: Promise<CatalogClass[]> | null = null;

/** Fetch `classes.json` once; every caller shares the same request. */
export function loadClassCatalog(): Promise<CatalogClass[]> {
    catalogPromise ??= fetch(withAssetVersion(`${TREE_BASE}/classes.json`))
        .then((response) => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            return response.json() as Promise<CatalogClass[]>;
        })
        .then((classes) => (catalog = classes))
        .catch((error: unknown) => {
            catalogPromise = null;
            reportCaught('loading the class catalog', error);

            throw error;
        });

    return catalogPromise;
}

/** The class catalog as a component sees it while `classes.json` loads. */
export interface ClassCatalogState {
    /** Null until loaded (immediately, once it has), and while `failed`. */
    classes: CatalogClass[] | null;
    /** The last load failed; `retry` asks again. */
    failed: boolean;
    retry: () => void;
}

/** The class catalog, loaded once and shared by every component that reads it. */
export function useClassCatalog(): ClassCatalogState {
    const [classes, setClasses] = useState(catalog);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (classes !== null || failed) {
            return;
        }

        let cancelled = false;

        loadClassCatalog()
            .then((loaded) => {
                if (!cancelled) {
                    setClasses(loaded);
                }
            })
            .catch(() => {
                if (!cancelled) {
                    setFailed(true);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [classes, failed]);

    return { classes, failed, retry: () => setFailed(false) };
}

/** A class by name, matched case-insensitively (a stored build may carry any casing). */
export function findClass<T extends NamedClass>(
    classes: readonly T[],
    name: string | null | undefined,
): T | null {
    if (!name) {
        return null;
    }

    const lower = name.toLowerCase();

    return classes.find((cls) => cls.name.toLowerCase() === lower) ?? null;
}

/**
 * An ascendancy of the class by either key a build stores: its id (the display name,
 * which the class gallery and the tree renderer use) or GGG's internal id
 * (`Mercenary2`, which a PoB import stores).
 */
export function findAscendancy<T extends NamedClass>(
    classes: readonly T[],
    className: string | null | undefined,
    key: string | null | undefined,
): T['ascendancies'][number] | null {
    if (!key) {
        return null;
    }

    return (
        findClass(classes, className)?.ascendancies.find(
            (asc) => asc.id === key || asc.internalId === key,
        ) ?? null
    );
}

/**
 * Resolve a class *name* to its GGG class id (the index in `data.classes`), or
 * null when the tree carries no such class.
 *
 * The name is the only key stable across versions: an older Mercenary export
 * carries `classId` 3, which is Duelist in the live tree.
 */
export function resolveClassId(
    data: TreeData,
    name: string | null | undefined,
): number | null {
    return findClass(data.classes, name)?.id ?? null;
}

/** A build's stored ascendancy key as its display name within the loaded tree, or null. */
export function resolveAscendancyName(
    data: TreeData,
    className: string | null | undefined,
    ascendId: string | null | undefined,
): string | null {
    return findAscendancy(data.classes, className, ascendId)?.name ?? null;
}

/**
 * The display name for a build's stored ascendancy, without the tree: from the
 * catalog, else (still loading) the name the server resolved (`resolved`).
 * Null when nothing resolves - never a raw internal id, which would read as garbage.
 */
export function ascendancyLabel(
    classes: readonly CatalogClass[] | null,
    className: string | null | undefined,
    ascendId: string | null | undefined,
    resolved: string | null,
): string | null {
    if (!className || !ascendId) {
        return null;
    }

    return findAscendancy(classes ?? [], className, ascendId)?.name ?? resolved;
}

/** URL of a centre image (portrait or hub ring) by its name in the extract's `centre/`. */
export function centreArtUrl(name: string): string {
    return treeAssetUrl(`centre/${name}`);
}

/**
 * The portrait a class (and optional ascendancy) shows: the ascendancy's, else the
 * class's. Null for a class the catalog does not list.
 */
export function classPortraitUrl(
    classes: readonly CatalogClass[],
    className: string,
    ascendancy?: string | null,
): string | null {
    const cls = findClass(classes, className);

    if (!cls) {
        return null;
    }

    const asc = findAscendancy(classes, className, ascendancy);

    return centreArtUrl(asc?.portrait ?? cls.portrait);
}

/** The tree renderer's hub art for a class id + ascendancy id; undefined for an unknown class. */
export function centreSprites(
    data: TreeData,
    classId: number | null,
    ascendancy: string | null,
): CentreSprites | undefined {
    const art =
        classId === null
            ? null
            : hubArt(data, classId, ascendancy ?? undefined);

    return art ? hubSprites(art, centreArtUrl) : undefined;
}
