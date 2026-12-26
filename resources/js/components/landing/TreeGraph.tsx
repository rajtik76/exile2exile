import type { CSSProperties } from 'react';
import { TREE_NODES, TREE_PATHS } from '@/components/landing/treePaths';

const NODE_ART = import.meta.glob<string>(
    '../../../images/landing/nodes/*.webp',
    { eager: true, import: 'default' },
);

/**
 * The allocated paths and passive nodes that light up over the tree icon.
 * landing.css runs them from the trunk outwards.
 */
export default function TreeGraph() {
    const paths = TREE_PATHS.map(({ d, delay, duration }) => (
        <path
            key={d}
            pathLength="1"
            d={d}
            style={
                { '--t': `${delay}s`, '--d': `${duration}s` } as CSSProperties
            }
        />
    ));

    return (
        <svg
            className="graph"
            viewBox="0 0 1024 1024"
            aria-hidden
            focusable="false"
        >
            <g className="halo">{paths}</g>
            <g className="path">{paths}</g>
            {TREE_NODES.map(({ art, x, y, size, delay }) => (
                <image
                    key={`${x}-${y}`}
                    className="node"
                    href={NODE_ART[`../../../images/landing/nodes/${art}.webp`]}
                    x={x}
                    y={y}
                    width={size}
                    height={size}
                    style={{ '--t': `${delay}s` } as CSSProperties}
                />
            ))}
        </svg>
    );
}
