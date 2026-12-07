/**
 * Confetti celebration on a full screen canvas.
 *
 * Kept in-house (and deliberately small) instead of pulling a dependency: the POS
 * only needs a one shot burst to celebrate a created order. The canvas lives
 * above the dialogs (`z-index` 3000), never captures pointer events and removes
 * itself from the DOM once every particle is gone.
 *
 * Particles are plain objects animated by hand in `requestAnimationFrame`, so the
 * whole thing costs a few hundred bytes of state and a single paint loop.
 *
 * Users who asked their system to reduce motion get no confetti at all.
 */

const COLORS = ['#FE6A12', '#FFE4D2', '#10b981', '#34d399', '#60a5fa'];
const GRAVITY = 0.18;
const DRAG = 0.985;
const FADE_FRAMES = 40;

const randomBetween = (min, max) => min + Math.random() * (max - min);

const prefersReducedMotion = () => typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function useConfetti() {
    let canvas = null;
    let context = null;
    let frameId = null;
    let rainId = null;
    let particles = [];

    const resize = () => {
        if (!canvas) return;

        const ratio = window.devicePixelRatio || 1;
        canvas.width = canvas.clientWidth * ratio;
        canvas.height = canvas.clientHeight * ratio;
        // Work in CSS pixels: the particles never have to think about density.
        context.setTransform(ratio, 0, 0, ratio, 0, 0);
    };

    const teardown = () => {
        if (rainId) {
            clearInterval(rainId);
            rainId = null;
        }

        if (frameId) {
            cancelAnimationFrame(frameId);
            frameId = null;
        }

        if (canvas) {
            window.removeEventListener('resize', resize);
            canvas.remove();
            canvas = null;
            context = null;
        }

        particles = [];
    };

    const ensureCanvas = () => {
        if (canvas) return;

        canvas = document.createElement('canvas');
        canvas.setAttribute('aria-hidden', 'true');
        Object.assign(canvas.style, {
            position: 'fixed',
            inset: '0',
            width: '100%',
            height: '100%',
            pointerEvents: 'none',
            zIndex: '3000',
        });

        document.body.appendChild(canvas);
        context = canvas.getContext('2d');
        resize();
        window.addEventListener('resize', resize);
    };

    const paint = () => {
        context.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);
        particles = particles.filter((particle) => particle.life > 0);

        particles.forEach((particle) => {
            particle.vy += GRAVITY;
            particle.vx *= DRAG;
            particle.x += particle.vx;
            particle.y += particle.vy;
            particle.rotation += particle.spin;
            particle.life -= 1;

            context.save();
            context.translate(particle.x, particle.y);
            context.rotate(particle.rotation);
            context.globalAlpha = Math.min(1, particle.life / FADE_FRAMES);
            context.fillStyle = particle.color;
            context.fillRect(-particle.size / 2, -particle.size / 4, particle.size, particle.size / 2);
            context.restore();
        });

        if (particles.length) {
            frameId = requestAnimationFrame(paint);
            return;
        }

        frameId = null;
        teardown();
    };

    const run = () => {
        if (frameId) return;

        frameId = requestAnimationFrame(paint);
    };


    /**
     * Spawns one burst. `origin` is a fraction of the viewport (0 to 1), `angle`
     * is in degrees measured from the x axis pointing right (so -90 shoots
     * straight up) and `power` is the initial speed.
     */
    const burst = ({ origin = { x: 0.5, y: 0.45 }, count = 60, angle = -90, spread = 360, power = 10 } = {}) => {
        const originX = origin.x * canvas.clientWidth;
        const originY = origin.y * canvas.clientHeight;

        for (let index = 0; index < count; index += 1) {
            const direction = (angle + randomBetween(-spread / 2, spread / 2)) * (Math.PI / 180);
            const speed = power * randomBetween(0.55, 1.15);

            particles.push({
                x: originX,
                y: originY,
                vx: Math.cos(direction) * speed,
                vy: Math.sin(direction) * speed,
                size: randomBetween(6, 11),
                color: COLORS[Math.floor(Math.random() * COLORS.length)],
                rotation: randomBetween(0, Math.PI),
                spin: randomBetween(-0.3, 0.3),
                life: randomBetween(70, 130),
            });
        }
    };

    /** Pops around the success check and adds a short rain of side bursts. */
    const celebrate = () => {
        if (prefersReducedMotion()) return;

        ensureCanvas();
        burst({ origin: { x: 0.5, y: 0.42 }, count: 70, spread: 360, power: 11 });
        run();

        let remaining = 4;

        rainId = setInterval(() => {
            remaining -= 1;

            if (remaining <= 0 || !canvas) {
                clearInterval(rainId);
                rainId = null;
                return;
            }

            burst({ origin: { x: 0.42, y: 0.46 }, count: 14, angle: -60, spread: 55, power: 10 });
            burst({ origin: { x: 0.58, y: 0.46 }, count: 14, angle: -120, spread: 55, power: 10 });
            run();
        }, 180);
    };

    return { celebrate, stop: teardown };
}
