/**
 * Confetti and streamers that celebrate a gift card leaving its envelope.
 *
 * It is its own composable, and not `useConfetti`, because this celebration is
 * tuned for the reveal: a pearl and silver palette, long satin streamers and
 * several volleys fired around the card instead of a single pop over a dialog.
 * The canvas lives above everything (`z-index` 3000), never captures pointer
 * events and removes itself once the last particle is gone.
 */

const SILVER_PALETTE = ['#FFFFFF', '#F2F5F8', '#DFE4EA', '#C3CBD6', '#9BA5B2', '#FFFFFF'];

const GRAVITY = 0.16;
const DRAG = 0.986;

const randomBetween = (min, max) => min + Math.random() * (max - min);
const pick = (list) => list[Math.floor(Math.random() * list.length)];

const prefersReducedMotion = () => typeof window !== 'undefined'
    && typeof window.matchMedia === 'function'
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function useGiftCardConfetti() {
    let canvas = null;
    let context = null;
    let frameId = null;
    let lastFrame = 0;
    let elapsed = 0;
    let particles = [];
    let schedule = [];
    let palette = SILVER_PALETTE;
    let origin = { x: 0.5, y: 0.45 };

    const resize = () => {
        if (!canvas) return;

        const ratio = window.devicePixelRatio || 1;
        canvas.width = canvas.clientWidth * ratio;
        canvas.height = canvas.clientHeight * ratio;
        context.setTransform(ratio, 0, 0, ratio, 0, 0);
    };

    const teardown = () => {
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
        schedule = [];
        elapsed = 0;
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

    const addConfetti = (x, y, angle, power, life) => {
        const direction = angle * (Math.PI / 180);
        const speed = power * randomBetween(0.5, 1.15);

        particles.push({
            kind: 'confetti',
            x,
            y,
            vx: Math.cos(direction) * speed,
            vy: Math.sin(direction) * speed,
            width: randomBetween(6, 12),
            height: randomBetween(3, 6),
            color: pick(palette),
            rotation: randomBetween(0, Math.PI * 2),
            spin: randomBetween(-0.28, 0.28),
            flip: randomBetween(0, Math.PI * 2),
            flipSpeed: randomBetween(0.09, 0.22),
            sway: randomBetween(0.4, 1.5),
            age: 0,
            life: life * randomBetween(0.75, 1.2),
        });
    };

    const addStreamer = (x, y, angle, power) => {
        const direction = angle * (Math.PI / 180);
        const speed = power * randomBetween(0.55, 1.1);

        particles.push({
            kind: 'streamer',
            x,
            y,
            vx: Math.cos(direction) * speed,
            vy: Math.sin(direction) * speed,
            length: randomBetween(54, 116),
            width: randomBetween(3.5, 6.5),
            color: pick(palette),
            rotation: randomBetween(0, Math.PI * 2),
            spin: randomBetween(-0.05, 0.05),
            phase: randomBetween(0, Math.PI * 2),
            wave: randomBetween(0.07, 0.13),
            sway: randomBetween(0.7, 2.2),
            age: 0,
            life: randomBetween(190, 300),
        });
    };

    /** One volley: confetti squares flying out plus a few satin streamers. */
    const volley = ({ x, y, angle, spread, power, confetti, streamers }) => {
        for (let index = 0; index < confetti; index += 1) {
            addConfetti(x, y, angle + randomBetween(-spread / 2, spread / 2), power, randomBetween(140, 220));
        }

        for (let index = 0; index < streamers; index += 1) {
            addStreamer(x, y, angle + randomBetween(-spread / 2.4, spread / 2.4), power * 0.86);
        }
    };

    const paintConfetti = (particle) => {
        context.save();
        context.translate(particle.x, particle.y);
        context.rotate(particle.rotation);
        // The paper turns in the air: squashing it on X fakes the 3D flip.
        context.scale(Math.cos(particle.flip), 1);
        context.fillStyle = particle.color;
        context.globalAlpha = Math.min(1, (particle.life - particle.age) / 36);
        context.fillRect(-particle.width / 2, -particle.height / 2, particle.width, particle.height);
        context.restore();
    };

    const paintStreamer = (particle) => {
        const segments = 12;
        const step = particle.length / segments;

        context.save();
        context.translate(particle.x, particle.y);
        context.rotate(particle.rotation);
        context.globalAlpha = Math.min(1, (particle.life - particle.age) / 46);
        context.strokeStyle = particle.color;
        context.lineWidth = particle.width;
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.beginPath();
        context.moveTo(0, 0);

        for (let index = 1; index <= segments; index += 1) {
            const wave = Math.sin(particle.phase + index * 0.9) * particle.width * 1.5;
            context.lineTo(index * step, wave);
        }

        context.stroke();
        context.restore();
    };

    const step = (particle, delta) => {
        particle.age += delta;
        particle.vy += GRAVITY * delta;
        particle.vx *= Math.pow(DRAG, delta);
        particle.x += particle.vx * delta;
        particle.y += particle.vy * delta;
        particle.rotation += particle.spin * delta;

        if (particle.kind === 'confetti') {
            particle.flip += particle.flipSpeed * delta;
            particle.x += Math.sin(particle.age * 0.05) * particle.sway * delta;
            return;
        }

        particle.phase += particle.wave * delta;
        particle.x += Math.sin(particle.age * 0.035) * particle.sway * delta;
        particle.vy = Math.min(particle.vy, 2.6);
    };

    const paint = (now) => {
        const delta = Math.min((now - lastFrame) || 16, 34) / 16.67;
        lastFrame = now;
        elapsed += delta * 16.67;

        context.clearRect(0, 0, canvas.clientWidth, canvas.clientHeight);

        schedule = schedule.filter((entry) => {
            if (entry.at > elapsed) return true;

            entry.run();
            return false;
        });

        particles = particles.filter((particle) => {
            step(particle, delta);

            return particle.age < particle.life && particle.y < canvas.clientHeight + 140;
        });

        particles.forEach((particle) => {
            if (particle.kind === 'streamer') paintStreamer(particle);
            else paintConfetti(particle);
        });

        if (particles.length || schedule.length) {
            frameId = requestAnimationFrame(paint);
            return;
        }

        frameId = null;
        teardown();
    };

    /**
     * Fires the celebration around the given point (fractions of the viewport):
     * a central pop of confetti and streamers, two side cannons and a short rain
     * of falling paper. `colors` overrides the silver palette of the house.
     */
    const celebrate = ({ at = { x: 0.5, y: 0.42 }, colors = null } = {}) => {
        if (prefersReducedMotion()) return;

        ensureCanvas();
        palette = Array.isArray(colors) && colors.length ? colors : SILVER_PALETTE;
        origin = at;

        const width = canvas.clientWidth;
        const height = canvas.clientHeight;
        const pop = { x: origin.x * width, y: origin.y * height };
        const left = { x: width * 0.1, y: height * 0.74 };
        const right = { x: width * 0.9, y: height * 0.74 };

        schedule = [
            { at: 0, run: () => volley({ ...pop, angle: -90, spread: 360, power: 12, confetti: 70, streamers: 10 }) },
            { at: 90, run: () => volley({ ...left, angle: -62, spread: 46, power: 14, confetti: 26, streamers: 4 }) },
            { at: 130, run: () => volley({ ...right, angle: -118, spread: 46, power: 14, confetti: 26, streamers: 4 }) },
            { at: 260, run: () => volley({ ...pop, angle: -90, spread: 220, power: 13, confetti: 34, streamers: 4 }) },
            { at: 430, run: () => volley({ ...left, angle: -70, spread: 40, power: 11, confetti: 18, streamers: 3 }) },
            { at: 470, run: () => volley({ ...right, angle: -110, spread: 40, power: 11, confetti: 18, streamers: 3 }) },
            { at: 650, run: () => volley({ ...pop, angle: -90, spread: 160, power: 10, confetti: 22, streamers: 3 }) },
            { at: 830, run: () => volley({ ...left, angle: -84, spread: 30, power: 9, confetti: 14, streamers: 2 }) },
            { at: 870, run: () => volley({ ...right, angle: -96, spread: 30, power: 9, confetti: 14, streamers: 2 }) },
        ];

        elapsed = 0;
        lastFrame = performance.now();

        if (!frameId) frameId = requestAnimationFrame(paint);
    };

    return { celebrate, stop: teardown };
}
