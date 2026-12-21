/**
 * Tiny, dependency-free celebration effects. Everything here is purely decorative and
 * silently does nothing when the person has asked for reduced motion.
 */
const reduced = () =>
    typeof window === 'undefined' ||
    document.documentElement.dataset.motion === 'reduced' ||
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

type Origin = { x: number; y: number } | HTMLElement | null | undefined;

function point(origin: Origin): { x: number; y: number } {
    if (origin instanceof HTMLElement) {
        const r = origin.getBoundingClientRect();

        return { x: r.left + r.width / 2, y: r.top + r.height / 2 };
    }

    return origin ?? { x: window.innerWidth / 2, y: window.innerHeight / 3 };
}

/** A short burst of confetti from a point (an element, coordinates, or the top-middle of the screen). */
export function confetti(origin?: Origin, count = 90): void {
    if (reduced()) return;
    const { x, y } = point(origin);

    const canvas = document.createElement('canvas');
    canvas.width = window.innerWidth;
    canvas.height = window.innerHeight;
    Object.assign(canvas.style, {
        position: 'fixed',
        inset: '0',
        pointerEvents: 'none',
        zIndex: '80',
    });
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);
    const ctx = canvas.getContext('2d');
    if (!ctx) return canvas.remove();

    // Use the accent colour plus a few friendly extras.
    const accent =
        getComputedStyle(document.documentElement)
            .getPropertyValue('--primary')
            .trim() || '#2563eb';
    const colors = [
        accent,
        '#f59e0b',
        '#10b981',
        '#ec4899',
        '#8b5cf6',
        '#06b6d4',
    ];

    const parts = Array.from({ length: count }, () => {
        const angle = -Math.PI / 2 + (Math.random() - 0.5) * Math.PI * 1.1;
        const speed = 6 + Math.random() * 9;

        return {
            x,
            y,
            vx: Math.cos(angle) * speed,
            vy: Math.sin(angle) * speed,
            size: 5 + Math.random() * 6,
            rot: Math.random() * Math.PI,
            vr: (Math.random() - 0.5) * 0.4,
            color: colors[Math.floor(Math.random() * colors.length)],
            life: 0,
        };
    });

    const start = performance.now();
    function frame(now: number) {
        const t = now - start;
        ctx!.clearRect(0, 0, canvas.width, canvas.height);
        for (const p of parts) {
            p.vy += 0.32; // gravity
            p.vx *= 0.99;
            p.x += p.vx;
            p.y += p.vy;
            p.rot += p.vr;
            const alpha = Math.max(0, 1 - t / 1700);
            ctx!.save();
            ctx!.globalAlpha = alpha;
            ctx!.translate(p.x, p.y);
            ctx!.rotate(p.rot);
            ctx!.fillStyle = p.color;
            ctx!.fillRect(-p.size / 2, -p.size / 4, p.size, p.size / 2);
            ctx!.restore();
        }
        if (t < 1700) requestAnimationFrame(frame);
        else canvas.remove();
    }
    requestAnimationFrame(frame);
}

/** "+10" floating up and fading from an element — the little reward for ticking a chore. */
export function floatText(text: string, origin?: Origin): void {
    if (reduced()) return;
    const { x, y } = point(origin);
    const el = document.createElement('div');
    el.textContent = text;
    el.setAttribute('aria-hidden', 'true');
    Object.assign(el.style, {
        position: 'fixed',
        left: `${x}px`,
        top: `${y}px`,
        transform: 'translate(-50%, -50%)',
        pointerEvents: 'none',
        zIndex: '80',
        fontWeight: '700',
        fontSize: '1.25rem',
        color: 'var(--primary)',
        textShadow: '0 1px 2px rgb(0 0 0 / 0.15)',
        transition:
            'transform 0.9s cubic-bezier(.2,.8,.2,1), opacity 0.9s ease-out',
        opacity: '1',
    });
    document.body.appendChild(el);
    requestAnimationFrame(() => {
        el.style.transform = 'translate(-50%, -130%) scale(1.25)';
        el.style.opacity = '0';
    });
    setTimeout(() => el.remove(), 1000);
}
