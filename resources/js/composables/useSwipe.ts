/**
 * Horizontal swipe detection that plays nicely with scrolling: the gesture only counts when it
 * is clearly more horizontal than vertical, so scrolling a page diagonally never flips it.
 */
export function useSwipe(
    onSwipeLeft: () => void,
    onSwipeRight: () => void,
    threshold = 50,
) {
    let startX = 0;
    let startY = 0;

    function onTouchStart(e: TouchEvent) {
        startX = e.touches[0].clientX;
        startY = e.touches[0].clientY;
    }

    function onTouchEnd(e: TouchEvent) {
        const dx = e.changedTouches[0].clientX - startX;
        const dy = e.changedTouches[0].clientY - startY;
        if (Math.abs(dx) < threshold || Math.abs(dx) < Math.abs(dy) * 1.5)
            return;
        if (dx > 0) onSwipeRight();
        else onSwipeLeft();
    }

    return { onTouchStart, onTouchEnd };
}
