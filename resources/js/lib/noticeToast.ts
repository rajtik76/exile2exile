import { COLOR } from '@/components/brand';

/** The look of a notice toast: stone, a line border and the ember edge on the left. */
export const NOTICE_TOAST = {
    style: {
        background: COLOR.stone800,
        border: `1px solid ${COLOR.line}`,
        borderLeft: `3px solid ${COLOR.ember500}`,
        borderRadius: 2,
        color: COLOR.paper,
        boxShadow: '0 10px 30px rgba(0,0,0,0.55)',
    },
    classNames: {
        title: 'font-display text-base font-normal text-paper',
        description: 'font-ui text-[13px] text-slate!',
    },
};
