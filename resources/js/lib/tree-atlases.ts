import type { RenderResources } from '@poe2-toolkit/tree-react';
import { withAssetVersion } from '@/lib/assetVersion';
import { isRecord } from '@/lib/guards';
import type { ReferenceSprite } from '@/lib/planReferences';

/**
 * Loads GGG webp atlases + their JSON frame maps into a {@link RenderResources}
 * the tree renderer can blit from. This is harness glue: it knows GGG's atlas
 * naming (the `frame:` prefix, per-variant icon keys) and normalises it to the
 * domain keys `@poe2-toolkit/tree-react` looks up. Geometry stays in the core; this only
 * supplies pixels.
 */

interface AtlasJson {
    frames: Record<
        string,
        { frame: { x: number; y: number; w: number; h: number } }
    >;
}

/** Atlases that back nodes: skill icons, frames, mastery patterns. */
const NODE_ATLASES = ['skills', 'frame', 'mastery-effect-active'] as const;

export async function loadTreeAtlases(
    assetBase: string,
    stamp: (url: string) => string = withAssetVersion,
): Promise<RenderResources> {
    const frames: RenderResources['manifest']['frames'] = {};
    const atlases: RenderResources['atlases'] = {};

    await Promise.all(
        NODE_ATLASES.map(async (name) => {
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

            atlases[name] = image;
            const tag = `${name}:`;

            for (const [key, value] of Object.entries(
                (json as unknown as AtlasJson).frames,
            )) {
                // Strip the atlas-name tag (`frame:`, `line:`); keep variant-prefixed
                // keys like `normalActive:` / `masteryEffectActive:`.
                const domainKey = key.startsWith(tag)
                    ? key.slice(tag.length)
                    : key;
                frames[domainKey] = {
                    atlas: name,
                    x: value.frame.x,
                    y: value.frame.y,
                    w: value.frame.w,
                    h: value.frame.h,
                };
            }
        }),
    );

    return { manifest: { frames }, atlases };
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
