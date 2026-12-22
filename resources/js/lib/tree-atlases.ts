import type { RenderResources } from '@poe2-toolkit/tree-react';
import { spriteManifest } from '@poe2-toolkit/tree-scene';
import type { AtlasFrameMap } from '@poe2-toolkit/tree-scene';
import { withAssetVersion } from '@/lib/assetVersion';
import { isRecord } from '@/lib/guards';
import type { ReferenceSprite } from '@/lib/planReferences';

/**
 * Loads GGG webp atlases + their JSON frame maps into a {@link RenderResources}
 * the tree renderer can blit from. The frame keys come from tree-extractor as
 * the renderer looks them up; geometry stays in the core, this only supplies
 * pixels.
 */

/** Atlases that back nodes: skill icons, frames, mastery patterns. */
const NODE_ATLASES = ['skills', 'frame', 'mastery-effect-active'];

/** The skill icons alone, for a reader that draws nothing else of the tree. */
export const ICON_ATLASES = ['skills'];

export async function loadTreeAtlases(
    assetBase: string,
    stamp: (url: string) => string = withAssetVersion,
    names: readonly string[] = NODE_ATLASES,
): Promise<RenderResources> {
    const loaded = await Promise.all(
        names.map(async (name) => {
            const [json, image] = await Promise.all([
                fetch(stamp(`${assetBase}/${name}.json`)).then((response) => {
                    if (!response.ok) {
                        throw new Error(
                            `HTTP ${response.status} for ${name}.json`,
                        );
                    }

                    return response.json() as Promise<unknown>;
                }),
                loadImage(stamp(`${assetBase}/${name}.webp`)),
            ]);

            // The manifest is deploy-served data; refuse anything that is not
            // a frame map rather than blitting from NaN coordinates.
            if (!isRecord(json) || !isRecord(json.frames)) {
                throw new Error(`Malformed atlas manifest: ${name}.json`);
            }

            return [name, json as unknown as AtlasFrameMap, image] as const;
        }),
    );

    return {
        manifest: spriteManifest(
            Object.fromEntries(loaded.map(([name, map]) => [name, map])),
        ),
        atlases: Object.fromEntries(
            loaded.map(([name, , image]) => [name, image]),
        ),
    };
}

/**
 * One frame of a loaded atlas as a CSS crop (for {@link SpriteIcon}-style
 * rendering outside the canvas), or null when the key is unknown or its atlas
 * is not a loaded image.
 */
export function atlasSprite(
    resources: RenderResources,
    key: string,
): ReferenceSprite | null {
    const frame = resources.manifest.frames[key];
    const image = frame ? resources.atlases[frame.atlas] : undefined;

    if (!frame || !(image instanceof HTMLImageElement) || !image.naturalWidth) {
        return null;
    }

    return {
        url: image.src,
        x: frame.x,
        y: frame.y,
        w: frame.w,
        h: frame.h,
        sheetW: image.naturalWidth,
        sheetH: image.naturalHeight,
    };
}

function loadImage(src: string): Promise<HTMLImageElement> {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error(`Failed to load ${src}`));
        img.src = src;
    });
}
