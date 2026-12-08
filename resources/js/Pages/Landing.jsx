import React, { useState, useEffect, useRef } from 'react';
import { Head, Link } from '@inertiajs/react';
import { ThemeToggle, useTheme } from '../Components/ThemeToggle';

function getWibClock() {
    try {
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        })
            .format(new Date())
            .replace(/\./g, ':');
    } catch {
        return new Date().toTimeString().slice(0, 8);
    }
}

/* Deteksi Reduced Motion, Save-Data, atau perangkat <= 4 core sesuai Clearday spec */
function useCalmMode() {
    const [calm, setCalm] = useState(false);

    useEffect(() => {
        if (typeof window === 'undefined') return undefined;

        const evaluate = () => {
            const reduced =
                window.matchMedia &&
                window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const saveData = Boolean(navigator.connection && navigator.connection.saveData);
            const lowCores =
                typeof navigator.hardwareConcurrency === 'number' &&
                navigator.hardwareConcurrency <= 4;

            setCalm(Boolean(reduced || saveData || lowCores));
        };

        evaluate();

        if (!window.matchMedia) return undefined;
        const mq = window.matchMedia('(prefers-reduced-motion: reduce)');
        mq.addEventListener('change', evaluate);
        return () => mq.removeEventListener('change', evaluate);
    }, []);

    return calm;
}

/* Smooth Scroll dengan Easing untuk Navigasi Anchor */
function smoothScrollToTarget(e, selector) {
    if (typeof window === 'undefined') return;
    if (selector === '#top') {
        e.preventDefault();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
    }

    const target = document.querySelector(selector);
    if (!target) return;

    e.preventDefault();
    const headerOffset = window.innerWidth >= 768 ? 96 : 80;
    const elementTop = target.getBoundingClientRect().top + window.scrollY;
    window.scrollTo({
        top: Math.max(0, elementTop - headerOffset),
        behavior: 'smooth',
    });
}

/* Scroll Reveal halus saat section masuk ke layar */
function RevealBlock({ children, className = '', delay = 0, calmMode = false }) {
    const ref = useRef(null);
    const [shown, setShown] = useState(calmMode);

    useEffect(() => {
        if (calmMode) {
            setShown(true);
            return undefined;
        }
        const el = ref.current;
        if (!el) return undefined;

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setShown(true);
                    observer.disconnect();
                }
            },
            { threshold: 0.1, rootMargin: '0px 0px -40px 0px' }
        );

        observer.observe(el);
        return () => observer.disconnect();
    }, [calmMode]);

    return (
        <div
            ref={ref}
            style={{
                transitionDelay: calmMode ? '0ms' : `${delay}ms`,
            }}
            className={`transition-all duration-[640ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                shown ? 'translate-y-0 opacity-100' : 'translate-y-4 opacity-0'
            } ${className}`}
        >
            {children}
        </div>
    );
}

/* Brand Ring Mark */
function BrandRingMark({ size = 24, variant = 'blue', spin = false, className = '' }) {
    const stroke = Math.max(3, Math.round(size / 6));
    const gradient =
        variant === 'sky'
            ? 'conic-gradient(from 45deg, rgba(255,255,255,0.22) 0deg, rgba(255,255,255,0.55) 140deg, #FFFFFF 320deg, rgba(255,255,255,0.22) 360deg)'
            : 'conic-gradient(from 45deg, #DCEBFD 0deg, #74A8F7 150deg, #1257E3 320deg, #DCEBFD 360deg)';

    return (
        <span
            aria-hidden="true"
            className={`inline-block shrink-0 rounded-full ${
                spin ? 'clearday-spin-12s' : ''
            } ${className}`}
            style={{
                width: `${size}px`,
                height: `${size}px`,
                background: gradient,
                WebkitMask: `radial-gradient(farthest-side, transparent calc(100% - ${stroke}px), #000 calc(100% - ${stroke}px))`,
                mask: `radial-gradient(farthest-side, transparent calc(100% - ${stroke}px), #000 calc(100% - ${stroke}px))`,
            }}
        />
    );
}

/* Pill Label */
function PillLabel({ icon, text, onSky = false }) {
    return (
        <span
            className={`inline-flex min-h-7 items-center gap-2 rounded-full py-1 pl-1.5 pr-3.5 text-left text-[14px] font-medium leading-[1.3] md:min-h-8 ${
                onSky ? 'bg-(--cd-inverse)/16 text-white' : 'bg-(--cd-surface) text-(--cd-ink)'
            }`}
        >
            <span
                className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full ${
                    onSky ? 'bg-(--cd-card) text-(--cd-accent)' : 'bg-(--cd-primary) text-white'
                }`}
            >
                {icon}
            </span>
            <span>{text}</span>
        </span>
    );
}

/* Primary Pill Button */
function PrimaryPillButton({
    href,
    onClick,
    children,
    onSky = false,
    buttonRef = null,
    className = '',
}) {
    return (
        <Link
            ref={buttonRef}
            href={href}
            onClick={onClick}
            className={`group inline-flex h-12 min-w-[120px] items-center justify-between gap-4 rounded-full pl-6 pr-2 text-[15px] font-medium leading-[1.2] transition-all duration-[160ms] ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-2 focus-visible:outline-offset-2 ${
                onSky
                    ? 'bg-(--cd-inverse) text-white hover:bg-(--cd-inverse-hover) focus-visible:outline-white'
                    : 'bg-(--cd-primary) text-white shadow-[0_12px_24px_-6px_rgba(18,87,227,0.32)] hover:bg-[#0E46BD] active:bg-[#0B3A9E] focus-visible:outline-(--cd-primary)'
            } ${className}`}
        >
            <span>{children}</span>
            <span
                className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full transition-transform duration-[160ms] ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:translate-x-0.5 ${
                    onSky ? 'bg-(--cd-card) text-(--cd-ink)' : 'bg-(--cd-card) text-(--cd-accent)'
                }`}
            >
                <svg className="h-4 w-4" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                    <path
                        d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                    />
                </svg>
            </span>
        </Link>
    );
}

/* Interactive Kinetic Grid Canvas */
function KineticGridCanvas({
    baseCellDesktop = 80,
    baseCellTablet = 64,
    baseCellMobile = 56,
    fadeDownward = true,
    magnetRef = null,
    calmMode = false,
}) {
    const canvasRef = useRef(null);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) return undefined;
        const ctx = canvas.getContext('2d');
        if (!ctx) return undefined;

        let animId = null;
        let isVisible = true;
        let width = 0;
        let height = 0;
        let dpr = 1;
        let pointer = { x: -9999, y: -9999, active: false };
        let magnet = { x: -9999, y: -9999, active: false };
        let nodes = [];
        let cols = 0;
        let rows = 0;
        const startTime = performance.now();

        const getCellSize = (w) => {
            if (w >= 1100) return baseCellDesktop;
            if (w >= 720) return baseCellTablet;
            return baseCellMobile;
        };

        const buildGrid = () => {
            const rect = canvas.parentElement?.getBoundingClientRect();
            if (!rect) return;
            width = rect.width;
            height = rect.height;
            dpr = Math.min(window.devicePixelRatio || 1, 2);

            canvas.width = Math.round(width * dpr);
            canvas.height = Math.round(height * dpr);
            canvas.style.width = `${width}px`;
            canvas.style.height = `${height}px`;

            const cell = getCellSize(width);
            const halfCols = Math.ceil(width / 2 / cell) + 1;
            cols = halfCols * 2 + 1;
            rows = Math.ceil(height / cell) + 2;

            const centerX = width / 2;
            nodes = [];

            for (let r = 0; r < rows; r++) {
                const rowNodes = [];
                const baseY = r * cell;
                for (let c = -halfCols; c <= halfCols; c++) {
                    const baseX = centerX + c * cell;
                    rowNodes.push({
                        bx: baseX,
                        by: baseY,
                        x: baseX,
                        y: baseY,
                        vx: 0,
                        vy: 0,
                    });
                }
                nodes.push(rowNodes);
            }
        };

        const updateMagnet = () => {
            if (!magnetRef?.current || !canvas.parentElement) {
                magnet.active = false;
                return;
            }
            const parentRect = canvas.parentElement.getBoundingClientRect();
            const btnRect = magnetRef.current.getBoundingClientRect();
            magnet.x = btnRect.left - parentRect.left + btnRect.width / 2;
            magnet.y = btnRect.top - parentRect.top + btnRect.height / 2;
        };

        const drawFrame = (now) => {
            ctx.save();
            ctx.scale(dpr, dpr);
            ctx.clearRect(0, 0, width, height);

            const introAlpha = calmMode ? 1 : Math.min(1, (now - startTime) / 1200);
            const baseLineOpacity = calmMode ? 0.08 : 0.09;

            const targetX = magnet.active ? magnet.x : pointer.x;
            const targetY = magnet.active ? magnet.y : pointer.y;
            const hasFocus = magnet.active || pointer.active;
            const influenceRadius = magnet.active ? 220 : 190;

            if (hasFocus && !calmMode) {
                const glow = ctx.createRadialGradient(
                    targetX,
                    targetY,
                    0,
                    targetX,
                    targetY,
                    influenceRadius
                );
                glow.addColorStop(0, `rgba(255, 255, 255, ${0.1 * introAlpha})`);
                glow.addColorStop(1, 'rgba(255, 255, 255, 0)');
                ctx.fillStyle = glow;
                ctx.fillRect(0, 0, width, height);
            }

            for (let r = 0; r < rows; r++) {
                for (let c = 0; c < cols; c++) {
                    const n = nodes[r][c];
                    let tx = n.bx;
                    let ty = n.by;

                    if (hasFocus && !calmMode) {
                        const dx = targetX - n.bx;
                        const dy = targetY - n.by;
                        const dist = Math.hypot(dx, dy);
                        if (dist < 400 && dist > 0.01) {
                            const pull = Math.pow(1 - dist / 400, 2) * 18;
                            tx += (dx / dist) * pull;
                            ty += (dy / dist) * pull;
                        }
                    }

                    n.vx = (n.vx + (tx - n.x) * 0.05) * 0.72;
                    n.vy = (n.vy + (ty - n.y) * 0.05) * 0.72;
                    n.x += n.vx;
                    n.y += n.vy;
                }
            }

            const getVerticalFade = (y) => {
                if (!fadeDownward) return 1;
                const ratio = y / Math.max(1, height);
                if (ratio <= 0.38) return 1;
                if (ratio >= 0.7) return 0;
                return 1 - (ratio - 0.38) / (0.7 - 0.38);
            };

            const getProximity = (x, y) => {
                if (!hasFocus || calmMode) return 0;
                const d = Math.hypot(targetX - x, targetY - y);
                if (d >= influenceRadius) return 0;
                return Math.pow(1 - d / influenceRadius, 3);
            };

            for (let r = 0; r < rows; r++) {
                for (let c = 0; c < cols; c++) {
                    const n = nodes[r][c];
                    const vFade = getVerticalFade(n.by);
                    if (vFade <= 0.01) continue;

                    if (c < cols - 1) {
                        const right = nodes[r][c + 1];
                        const mx = (n.x + right.x) * 0.5;
                        const my = (n.y + right.y) * 0.5;
                        const s = getProximity(mx, my);
                        const alpha = (baseLineOpacity + 0.85 * s) * vFade * introAlpha;
                        ctx.beginPath();
                        ctx.moveTo(n.x, n.y);
                        ctx.lineTo(right.x, right.y);
                        ctx.lineWidth = 0.6 + 1.8 * s;
                        ctx.strokeStyle =
                            s > 0.02
                                ? `rgba(176, 212, 255, ${alpha})`
                                : `rgba(255, 255, 255, ${alpha})`;
                        ctx.stroke();
                    }

                    if (r < rows - 1) {
                        const down = nodes[r + 1][c];
                        const mx = (n.x + down.x) * 0.5;
                        const my = (n.y + down.y) * 0.5;
                        const s = getProximity(mx, my);
                        const alpha = (baseLineOpacity + 0.85 * s) * vFade * introAlpha;
                        ctx.beginPath();
                        ctx.moveTo(n.x, n.y);
                        ctx.lineTo(down.x, down.y);
                        ctx.lineWidth = 0.6 + 1.8 * s;
                        ctx.strokeStyle =
                            s > 0.02
                                ? `rgba(176, 212, 255, ${alpha})`
                                : `rgba(255, 255, 255, ${alpha})`;
                        ctx.stroke();
                    }

                    const dotS = getProximity(n.x, n.y);
                    const dotRadius = 0.9 + 1.6 * dotS;
                    const dotAlpha = (0.05 + 0.85 * dotS) * vFade * introAlpha;
                    ctx.beginPath();
                    ctx.arc(n.x, n.y, dotRadius, 0, Math.PI * 2);
                    ctx.fillStyle = `rgba(255, 255, 255, ${dotAlpha})`;
                    ctx.fill();
                }
            }

            ctx.restore();

            if (!calmMode && isVisible) {
                animId = requestAnimationFrame(drawFrame);
            }
        };

        buildGrid();
        updateMagnet();

        const parent = canvas.parentElement;
        const onPointerMove = (e) => {
            if (!parent) return;
            const rect = parent.getBoundingClientRect();
            pointer.x = e.clientX - rect.left;
            pointer.y = e.clientY - rect.top;
            pointer.active = true;
        };
        const onPointerLeave = () => {
            pointer.active = false;
        };

        const btnEl = magnetRef?.current;
        const onBtnEnter = () => {
            updateMagnet();
            magnet.active = true;
        };
        const onBtnLeave = () => {
            magnet.active = false;
        };

        const observer = new IntersectionObserver(
            ([entry]) => {
                isVisible = entry.isIntersecting;
                if (isVisible && !calmMode && !animId) {
                    animId = requestAnimationFrame(drawFrame);
                } else if (!isVisible && animId) {
                    cancelAnimationFrame(animId);
                    animId = null;
                }
            },
            { threshold: 0.05 }
        );

        if (parent) {
            observer.observe(parent);
            parent.addEventListener('pointermove', onPointerMove, { passive: true });
            parent.addEventListener('pointerleave', onPointerLeave);
        }
        if (btnEl) {
            btnEl.addEventListener('mouseenter', onBtnEnter);
            btnEl.addEventListener('mouseleave', onBtnLeave);
            btnEl.addEventListener('focus', onBtnEnter);
            btnEl.addEventListener('blur', onBtnLeave);
        }

        const onResize = () => {
            buildGrid();
            updateMagnet();
            if (calmMode) drawFrame(performance.now());
        };
        window.addEventListener('resize', onResize);

        animId = requestAnimationFrame(drawFrame);

        return () => {
            if (animId) cancelAnimationFrame(animId);
            observer.disconnect();
            window.removeEventListener('resize', onResize);
            if (parent) {
                parent.removeEventListener('pointermove', onPointerMove);
                parent.removeEventListener('pointerleave', onPointerLeave);
            }
            if (btnEl) {
                btnEl.removeEventListener('mouseenter', onBtnEnter);
                btnEl.removeEventListener('mouseleave', onBtnLeave);
                btnEl.removeEventListener('focus', onBtnEnter);
                btnEl.removeEventListener('blur', onBtnLeave);
            }
        };
    }, [baseCellDesktop, baseCellTablet, baseCellMobile, fadeDownward, magnetRef, calmMode]);

    return (
        <canvas
            ref={canvasRef}
            aria-hidden="true"
            className="pointer-events-none absolute inset-0 h-full w-full"
        />
    );
}

/* Signature 2: Mirrored Concurrency Flow Diagram */
function ConcurrencyFlowDiagram({ calmMode }) {
    const canvasRef = useRef(null);
    const containerRef = useRef(null);
    const nodeRef = useRef(null);
    const pillRefs = useRef([]);
    const [hoveredIndex, setHoveredIndex] = useState(null);
    const hoveredRef = useRef(null);
    const [pulseNode, setPulseNode] = useState(false);

    useEffect(() => {
        hoveredRef.current = hoveredIndex;
    }, [hoveredIndex]);

    useEffect(() => {
        if (calmMode) return undefined;
        const interval = setInterval(() => {
            if (!document.hidden) {
                setPulseNode(true);
                setTimeout(() => setPulseNode(false), 750);
            }
        }, 4200);
        return () => clearInterval(interval);
    }, [calmMode]);

    const leftSources = [
        {
            name: 'Portal Kandidat',
            desc: 'Pengajuan lamaran konkuren',
            initials: 'PK',
        },
        {
            name: 'Jalur Strict 2PL',
            desc: 'Exclusive row lock InnoDB',
            initials: '2P',
        },
        {
            name: 'Jalur Validasi OCC',
            desc: 'Compare-And-Swap versi baris',
            initials: 'OC',
        },
    ];

    const rightSources = [
        {
            name: 'Tabel Lowongan #2',
            desc: 'Saldo posisi & nomor versi',
            initials: 'LW',
        },
        {
            name: 'Tabel Lamaran',
            desc: 'Pencatatan identitas kandidat',
            initials: 'LM',
        },
        {
            name: 'Transaction Logs',
            desc: 'Jejak komit & pembatalan',
            initials: 'TL',
        },
    ];

    useEffect(() => {
        const canvas = canvasRef.current;
        const container = containerRef.current;
        if (!canvas || !container) return undefined;
        const ctx = canvas.getContext('2d');
        if (!ctx) return undefined;

        let animId = null;
        let isVisible = true;
        let curves = [];
        let width = 0;
        let height = 0;
        let dpr = 1;

        const comets = Array.from({ length: 6 }, (_, idx) => ({
            t: calmMode ? 0.5 : (idx * 0.19) % 1,
            speed: 0.24 + (idx % 3) * 0.055,
            pauseUntil: calmMode ? 0 : performance.now() + idx * 320,
            ripple: 0,
        }));

        const measureCurves = () => {
            const cRect = container.getBoundingClientRect();
            const nEl = nodeRef.current;
            if (!nEl) return;
            const nRect = nEl.getBoundingClientRect();

            width = cRect.width;
            height = cRect.height;
            dpr = Math.min(window.devicePixelRatio || 1, 2);

            canvas.width = Math.round(width * dpr);
            canvas.height = Math.round(height * dpr);
            canvas.style.width = `${width}px`;
            canvas.style.height = `${height}px`;

            const nodeCx = nRect.left - cRect.left + nRect.width / 2;
            const nodeCy = nRect.top - cRect.top + nRect.height / 2;
            const nodeR = nRect.width / 2;

            curves = [];
            for (let i = 0; i < 6; i++) {
                const pEl = pillRefs.current[i];
                if (!pEl) continue;
                const pRect = pEl.getBoundingClientRect();
                const isLeft = i < 3;
                const isDesktop = width >= 1024;

                let sx;
                let sy;
                let ex;
                let ey;
                let cp1x;
                let cp1y;
                let cp2x;
                let cp2y;

                if (isDesktop) {
                    sx = isLeft ? pRect.right - cRect.left : pRect.left - cRect.left;
                    sy = pRect.top - cRect.top + pRect.height / 2;
                    ex = isLeft ? nodeCx - nodeR : nodeCx + nodeR;
                    ey = nodeCy + ((i % 3) - 1) * 14;
                    const midX = (sx + ex) / 2;
                    cp1x = midX;
                    cp1y = sy;
                    cp2x = midX;
                    cp2y = ey;
                } else {
                    const isTopRow = i < 4;
                    sx = pRect.left - cRect.left + pRect.width / 2;
                    sy = isTopRow ? pRect.bottom - cRect.top : pRect.top - cRect.top;
                    ex = nodeCx + (i % 2 === 0 ? -16 : 16);
                    ey = isTopRow ? nodeCy - nodeR : nodeCy + nodeR;
                    const midY = (sy + ey) / 2;
                    cp1x = sx;
                    cp1y = midY;
                    cp2x = ex;
                    cp2y = midY;
                }

                curves.push({ sx, sy, cp1x, cp1y, cp2x, cp2y, ex, ey });
            }
        };

        const evalBezier = (c, t) => {
            const mt = 1 - t;
            const x =
                mt * mt * mt * c.sx +
                3 * mt * mt * t * c.cp1x +
                3 * mt * t * t * c.cp2x +
                t * t * t * c.ex;
            const y =
                mt * mt * mt * c.sy +
                3 * mt * mt * t * c.cp1y +
                3 * mt * t * t * c.cp2y +
                t * t * t * c.ey;
            return { x, y };
        };

        let lastTime = performance.now();
        let lineRgb = '11, 18, 32';
        let frameCount = 0;

        const render = (now) => {
            const dt = Math.min(0.05, (now - lastTime) / 1000);
            lastTime = now;

            /* Warna garis mengikuti tema (token --cd-line-rgb), dibaca ulang tiap 30 frame. */
            if (frameCount % 30 === 0) {
                const token = getComputedStyle(canvas).getPropertyValue('--cd-line-rgb').trim();
                if (token) {
                    lineRgb = token;
                }
            }
            frameCount += 1;

            ctx.save();
            ctx.scale(dpr, dpr);
            ctx.clearRect(0, 0, width, height);

            const activeHover = hoveredRef.current;

            curves.forEach((c, idx) => {
                const isHighlighted = activeHover === idx;
                const isDimmed = activeHover !== null && !isHighlighted;

                ctx.beginPath();
                ctx.moveTo(c.sx, c.sy);
                ctx.bezierCurveTo(c.cp1x, c.cp1y, c.cp2x, c.cp2y, c.ex, c.ey);
                ctx.lineWidth = isHighlighted ? 1.5 : 1;
                ctx.strokeStyle = isHighlighted
                    ? 'rgba(18, 87, 227, 0.55)'
                    : isDimmed
                    ? `rgba(${lineRgb}, 0.06)`
                    : `rgba(${lineRgb}, 0.16)`;
                ctx.stroke();

                const comet = comets[idx];
                if (!calmMode) {
                    if (now >= comet.pauseUntil) {
                        const mult = isHighlighted ? 1.55 : 1;
                        comet.t += comet.speed * mult * dt;
                        if (comet.t >= 1) {
                            comet.t = 0;
                            comet.ripple = 1;
                            comet.pauseUntil = now + 200 + ((idx * 173) % 750);
                        }
                    }
                    if (comet.ripple > 0) {
                        comet.ripple = Math.max(0, comet.ripple - dt * 1.8);
                    }
                }

                if (comet.ripple > 0) {
                    ctx.beginPath();
                    ctx.arc(c.ex, c.ey, 4 + (1 - comet.ripple) * 14, 0, Math.PI * 2);
                    ctx.strokeStyle = `rgba(18, 87, 227, ${comet.ripple * 0.45})`;
                    ctx.lineWidth = 1.5;
                    ctx.stroke();
                }

                if (calmMode || now >= comet.pauseUntil) {
                    const tailSteps = 14;
                    const tailSpan = width >= 1024 ? 0.18 : 0.14;
                    const alphaBase = isDimmed ? 0.25 : 1;

                    for (let s = tailSteps; s >= 1; s--) {
                        const tt = Math.max(0, comet.t - (s / tailSteps) * tailSpan);
                        const pt = evalBezier(c, tt);
                        const frac = 1 - s / tailSteps;
                        ctx.beginPath();
                        ctx.arc(pt.x, pt.y, 1.2 + frac * 1.2, 0, Math.PI * 2);
                        ctx.fillStyle = `rgba(18, 87, 227, ${frac * 0.42 * alphaBase})`;
                        ctx.fill();
                    }

                    const head = evalBezier(c, comet.t);
                    ctx.beginPath();
                    ctx.arc(head.x, head.y, 4.5, 0, Math.PI * 2);
                    ctx.fillStyle = `rgba(18, 87, 227, ${alphaBase})`;
                    ctx.fill();
                }
            });

            ctx.restore();

            if (!calmMode && isVisible) {
                animId = requestAnimationFrame(render);
            }
        };

        measureCurves();
        const observer = new IntersectionObserver(
            ([entry]) => {
                isVisible = entry.isIntersecting;
                if (isVisible && !calmMode && !animId) {
                    lastTime = performance.now();
                    animId = requestAnimationFrame(render);
                } else if (!isVisible && animId) {
                    cancelAnimationFrame(animId);
                    animId = null;
                }
            },
            { threshold: 0.08 }
        );

        observer.observe(container);
        const onResize = () => {
            measureCurves();
            if (calmMode) render(performance.now());
        };
        window.addEventListener('resize', onResize);
        animId = requestAnimationFrame(render);

        return () => {
            if (animId) cancelAnimationFrame(animId);
            observer.disconnect();
            window.removeEventListener('resize', onResize);
        };
    }, [calmMode]);

    const allPills = [...leftSources, ...rightSources];

    const steps = [
        {
            num: '1',
            title: 'Akuisisi permintaan konkuren',
            desc: 'Kandidat mengirimkan pengajuan posisi melalui jalur Strict 2PL atau Optimistic Concurrency Control.',
            tag: 'POST /flashsale',
        },
        {
            num: '2',
            title: 'Isolasi baris & validasi versi',
            desc: 'Mesin InnoDB menahan Exclusive Lock atau memverifikasi kecocokan version baris secara atomik.',
            tag: 'ACID Isolation',
        },
        {
            num: '3',
            title: 'Komit posisi & jejak audit',
            desc: 'Kuota tersisa berkurang satu, status tercatat ke tabel lamaran, dan log eksekusi tersimpan.',
            tag: 'Zero Overbooking',
        },
    ];

    return (
        <section
            id="arsitektur"
            className="scroll-mt-20 overflow-x-clip py-16 md:scroll-mt-24 md:py-20 lg:py-24"
        >
            <div className="mx-auto max-w-[1200px] px-5 md:px-8 lg:px-0">
                <RevealBlock calmMode={calmMode}>
                    <div className="mx-auto flex max-w-[760px] flex-col items-center text-center">
                        <PillLabel
                            text="Arsitektur Konkurensi"
                            icon={
                                <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none">
                                    <path
                                        d="M3 5H13M3 8H10M3 11H13"
                                        stroke="currentColor"
                                        strokeWidth="1.75"
                                        strokeLinecap="round"
                                    />
                                </svg>
                            }
                        />

                        <h2 className="font-figtree mt-4 text-balance text-[clamp(28px,1.143vw+23.54px,40px)] font-medium leading-[1.15] tracking-[-0.025em] text-(--cd-ink)">
                            Banyak Permintaan Masuk ke{' '}
                            <span className="whitespace-nowrap text-(--cd-accent)">Satu Keputusan</span>
                        </h2>

                        <p className="mt-4 max-w-[560px] text-pretty text-[clamp(16px,0.19vw+15.3px,18px)] leading-[1.5] tracking-[-0.005em] text-(--cd-muted)">
                            Setiap pengajuan lamaran mengalir melewati mekanisme penguncian dan
                            validasi versi sebelum mengubah kapasitas kursi tersedia.
                        </p>
                    </div>
                </RevealBlock>

                <RevealBlock calmMode={calmMode} delay={100}>
                    <div
                        ref={containerRef}
                        className="relative mt-12 rounded-[28px] py-8"
                        style={{
                            backgroundImage:
                                'linear-gradient(to right, rgba(var(--cd-line-rgb),0.06) 1px, transparent 1px), linear-gradient(to bottom, rgba(var(--cd-line-rgb),0.06) 1px, transparent 1px)',
                            backgroundSize: '160px 160px',
                            backgroundPosition: 'center center',
                            WebkitMaskImage:
                                'radial-gradient(ellipse 88% 85% at 50% 50%, #000 68%, transparent 100%)',
                            maskImage:
                                'radial-gradient(ellipse 88% 85% at 50% 50%, #000 68%, transparent 100%)',
                        }}
                    >
                        <canvas
                            ref={canvasRef}
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0 h-full w-full"
                        />

                        {/* Desktop 3-Column Mirror Layout */}
                        <div className="relative z-10 hidden items-center justify-between lg:flex">
                            <div className="flex flex-col gap-5">
                                {leftSources.map((item, idx) => (
                                    <div
                                        key={item.name}
                                        ref={(el) => {
                                            pillRefs.current[idx] = el;
                                        }}
                                        onMouseEnter={() => setHoveredIndex(idx)}
                                        onMouseLeave={() => setHoveredIndex(null)}
                                        className="relative flex h-[60px] w-[248px] items-center gap-3 rounded-full border border-(--cd-ink)/[0.08] bg-gradient-to-b from-(--cd-card) to-(--cd-surface)/65 pl-2 pr-5 transition-colors duration-[160ms] hover:border-(--cd-ink)/[0.16]"
                                        style={{
                                            boxShadow: 'inset 0 1px 0 0 var(--cd-highlight)',
                                        }}
                                    >
                                        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-(--cd-primary)/12 bg-gradient-to-b from-(--cd-card) to-(--cd-tint) text-[13px] font-semibold text-(--cd-accent)">
                                            {item.initials}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate text-[15px] font-semibold leading-tight text-(--cd-ink)">
                                                {item.name}
                                            </p>
                                            <p className="truncate text-[13px] leading-tight text-(--cd-muted)">
                                                {item.desc}
                                            </p>
                                        </div>
                                        <span
                                            aria-hidden="true"
                                            className={`absolute -right-1 top-1/2 h-2 w-2 -translate-y-1/2 rounded-full border-[1.5px] border-(--cd-primary) transition-colors ${
                                                hoveredIndex === idx ? 'bg-(--cd-primary)' : 'bg-(--cd-card)'
                                            }`}
                                        />
                                    </div>
                                ))}
                            </div>

                            <div className="relative flex items-center justify-center">
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute h-[340px] w-[340px] rounded-full bg-(--cd-tint)/55 blur-3xl"
                                />
                                <div
                                    ref={nodeRef}
                                    className={`relative flex h-32 w-32 flex-col items-center justify-center rounded-full bg-(--cd-card) shadow-[0_12px_24px_-6px_rgba(18,87,227,0.32)] transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] ${
                                        pulseNode ? 'scale-105' : 'scale-100'
                                    }`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className={`pointer-events-none absolute inset-0 rounded-full ${
                                            calmMode ? '' : 'clearday-spin-10s'
                                        }`}
                                        style={{
                                            background:
                                                'conic-gradient(from 0deg, #DCEBFD 0deg, #1257E3 300deg, #DCEBFD 360deg)',
                                            WebkitMask:
                                                'radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 4px))',
                                            mask: 'radial-gradient(farthest-side, transparent calc(100% - 4px), #000 calc(100% - 4px))',
                                        }}
                                    />
                                    <BrandRingMark size={24} variant="blue" />
                                    <span className="font-figtree mt-1.5 text-[17px] font-semibold tracking-[-0.02em] text-(--cd-ink)">
                                        BoundTech
                                    </span>
                                </div>
                            </div>

                            <div className="flex flex-col gap-5">
                                {rightSources.map((item, rIdx) => {
                                    const idx = rIdx + 3;
                                    return (
                                        <div
                                            key={item.name}
                                            ref={(el) => {
                                                pillRefs.current[idx] = el;
                                            }}
                                            onMouseEnter={() => setHoveredIndex(idx)}
                                            onMouseLeave={() => setHoveredIndex(null)}
                                            className="relative flex h-[60px] w-[248px] items-center gap-3 rounded-full border border-(--cd-ink)/[0.08] bg-gradient-to-b from-(--cd-card) to-(--cd-surface)/65 pl-2 pr-5 transition-colors duration-[160ms] hover:border-(--cd-ink)/[0.16]"
                                            style={{
                                                boxShadow: 'inset 0 1px 0 0 var(--cd-highlight)',
                                            }}
                                        >
                                            <span
                                                aria-hidden="true"
                                                className={`absolute -left-1 top-1/2 h-2 w-2 -translate-y-1/2 rounded-full border-[1.5px] border-(--cd-primary) transition-colors ${
                                                    hoveredIndex === idx ? 'bg-(--cd-primary)' : 'bg-(--cd-card)'
                                                }`}
                                            />
                                            <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-(--cd-primary)/12 bg-gradient-to-b from-(--cd-card) to-(--cd-tint) text-[13px] font-semibold text-(--cd-accent)">
                                                {item.initials}
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-[15px] font-semibold leading-tight text-(--cd-ink)">
                                                    {item.name}
                                                </p>
                                                <p className="truncate text-[13px] leading-tight text-(--cd-muted)">
                                                    {item.desc}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>

                        {/* Tablet / Mobile Stacked Mirror Layout (< 1024px) */}
                        <div className="relative z-10 mx-auto flex max-w-[560px] flex-col items-center gap-8 lg:hidden">
                            <div className="grid w-full grid-cols-2 gap-3">
                                {allPills.slice(0, 4).map((item) => (
                                    <div
                                        key={item.name}
                                        className="flex h-[52px] items-center gap-2.5 rounded-full border border-(--cd-ink)/[0.08] bg-(--cd-card) pl-2 pr-3.5 md:h-[60px]"
                                    >
                                        <span className="flex h-[34px] w-[34px] shrink-0 items-center justify-center rounded-full border border-(--cd-primary)/12 bg-(--cd-tint)/70 text-[12px] font-semibold text-(--cd-accent) md:h-11 md:w-11">
                                            {item.initials}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate text-[14px] font-semibold text-(--cd-ink) md:text-[15px]">
                                                {item.name}
                                            </p>
                                            <p className="hidden truncate text-[13px] text-(--cd-muted) md:block">
                                                {item.desc}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                            </div>

                            <div className="relative flex h-28 w-28 flex-col items-center justify-center rounded-full border-4 border-(--cd-primary) bg-(--cd-card) shadow-[0_12px_24px_-6px_rgba(18,87,227,0.32)]">
                                <BrandRingMark size={20} variant="blue" />
                                <span className="font-figtree mt-1 text-[15px] font-semibold text-(--cd-ink)">
                                    BoundTech
                                </span>
                            </div>

                            <div className="grid w-full grid-cols-2 gap-3">
                                {allPills.slice(4, 6).map((item) => (
                                    <div
                                        key={item.name}
                                        className="flex h-[52px] items-center gap-2.5 rounded-full border border-(--cd-ink)/[0.08] bg-(--cd-card) pl-2 pr-3.5 md:h-[60px]"
                                    >
                                        <span className="flex h-[34px] w-[34px] shrink-0 items-center justify-center rounded-full border border-(--cd-primary)/12 bg-(--cd-tint)/70 text-[12px] font-semibold text-(--cd-accent) md:h-11 md:w-11">
                                            {item.initials}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="truncate text-[14px] font-semibold text-(--cd-ink) md:text-[15px]">
                                                {item.name}
                                            </p>
                                            <p className="hidden truncate text-[13px] text-(--cd-muted) md:block">
                                                {item.desc}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </RevealBlock>

                {/* 3 Equal Centered Steps under Diagram */}
                <RevealBlock calmMode={calmMode} delay={160}>
                    <div className="relative mt-14 lg:mt-[72px]">
                        <div
                            aria-hidden="true"
                            className="absolute left-[16.66%] right-[16.66%] top-[18px] hidden h-px bg-(--cd-inverse)/[0.12] md:block"
                        />
                        <div className="grid grid-cols-1 gap-8 md:grid-cols-3 md:gap-6">
                            {steps.map((step) => (
                                <div
                                    key={step.num}
                                    className="relative flex flex-col items-center text-center"
                                >
                                    <span className="relative z-10 flex h-9 w-9 items-center justify-center rounded-full bg-(--cd-tint) text-[14px] font-semibold tabular-figures text-(--cd-accent) ring-4 ring-(--cd-bg)">
                                        {step.num}
                                    </span>
                                    <h3 className="font-figtree mt-4 text-balance text-[clamp(18px,0.19vw+17.3px,20px)] font-semibold leading-[1.3] tracking-[-0.01em] text-(--cd-ink)">
                                        {step.title}
                                    </h3>
                                    <p className="mt-2 max-w-[320px] text-pretty text-[16px] leading-[1.55] text-(--cd-muted)">
                                        {step.desc}
                                    </p>
                                    <span className="mt-3 inline-flex h-6 items-center rounded-full bg-(--cd-surface) px-2.5 text-[13px] font-medium text-(--cd-muted)">
                                        {step.tag}
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                </RevealBlock>
            </div>
        </section>
    );
}

/* Bento Vignette 1: Interactive 2PL vs OCC Race Comparator dengan Sliding Indicator */
function RaceComparatorVignette({ versiSaatIni }) {
    const [mode, setMode] = useState('2pl');

    const rows =
        mode === '2pl'
            ? [
                  {
                      who: 'Kandidat A · 0.0s',
                      detail: 'SELECT ... FOR UPDATE → Kunci X diperoleh',
                      status: 'Committed',
                      ok: true,
                  },
                  {
                      who: 'Kandidat B · 0.1s',
                      detail: 'Antre kunci InnoDB → Komit setelah A selesai',
                      status: 'Committed',
                      ok: true,
                  },
              ]
            : [
                  {
                      who: 'Kandidat A · 0.0s',
                      detail: `Baca v${versiSaatIni} → Validasi cocok → v${versiSaatIni + 1}`,
                      status: 'Committed',
                      ok: true,
                  },
                  {
                      who: 'Kandidat B · 0.1s',
                      detail: `Baca v${versiSaatIni} → Konflik v${versiSaatIni + 1} terdeteksi`,
                      status: 'Rolled Back',
                      ok: false,
                  },
              ];

    return (
        <div className="mt-6 rounded-[14px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div
                    role="tablist"
                    aria-label="Pilih mode simulasi transaksi"
                    className="relative inline-grid grid-cols-2 rounded-full bg-(--cd-surface) p-1"
                >
                    <span
                        aria-hidden="true"
                        className={`pointer-events-none absolute inset-y-1 left-1 w-[calc(50%-4px)] rounded-full border border-(--cd-ink)/[0.08] bg-(--cd-card) transition-transform duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                            mode === 'occ' ? 'translate-x-full' : 'translate-x-0'
                        }`}
                    />
                    <button
                        type="button"
                        role="tab"
                        aria-selected={mode === '2pl'}
                        onClick={() => setMode('2pl')}
                        className={`relative z-10 h-8 rounded-full px-3.5 text-[13px] font-medium transition-colors duration-[160ms] ${
                            mode === '2pl'
                                ? 'text-(--cd-ink)'
                                : 'text-(--cd-muted) hover:text-(--cd-ink)'
                        }`}
                    >
                        Strict 2PL
                    </button>
                    <button
                        type="button"
                        role="tab"
                        aria-selected={mode === 'occ'}
                        onClick={() => setMode('occ')}
                        className={`relative z-10 h-8 rounded-full px-3.5 text-[13px] font-medium transition-colors duration-[160ms] ${
                            mode === 'occ'
                                ? 'text-(--cd-ink)'
                                : 'text-(--cd-muted) hover:text-(--cd-ink)'
                        }`}
                    >
                        Validasi OCC
                    </button>
                </div>

                <span className="rounded-full bg-(--cd-surface) px-2.5 py-1 text-[13px] font-medium tabular-figures text-(--cd-muted)">
                    Contoh Simulasi
                </span>
            </div>

            <div className="mt-4 divide-y divide-(--cd-ink)/[0.08] rounded-[10px] border border-(--cd-ink)/[0.08]">
                {rows.map((r) => (
                    <div
                        key={`${mode}-${r.who}`}
                        className="clearday-fade-in flex flex-wrap items-center justify-between gap-2 px-3.5 py-3"
                    >
                        <div>
                            <p className="text-[14px] font-semibold text-(--cd-ink)">{r.who}</p>
                            <p className="text-[13px] text-(--cd-muted)">{r.detail}</p>
                        </div>
                        <span
                            className={`inline-flex h-6 items-center rounded-full px-2.5 text-[13px] font-medium ${
                                r.ok
                                    ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                    : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                            }`}
                        >
                            {r.ok ? '✓ ' : '× '}
                            {r.status}
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}

export default function Landing({
    lowongan = {},
    kuotaAwal = 20,
    sisa = 0,
    jumlahPelamar = 0,
    kuotaTerpakai = 0,
}) {
    const calmMode = useCalmMode();
    const { isDark, toggleTheme, themeClassName } = useTheme();
    const heroPrimaryBtnRef = useRef(null);
    const closingPrimaryBtnRef = useRef(null);
    const faqBtnRefs = useRef([]);

    const buildUrl = (path) => {
        if (typeof window === 'undefined') return path;
        const basePath = window.location.pathname
            .replace(/\/flashsale\/?$/, '')
            .replace(/\/$/, '');
        return `${basePath}${path}`;
    };

    const idLowongan = lowongan?.id_lowongan ?? lowongan?.id ?? 2;
    const formattedReqId = String(idLowongan).padStart(2, '0');
    const judulLowongan =
        lowongan?.judul_lowongan ??
        lowongan?.posisi ??
        lowongan?.judul ??
        'Software Engineer';
    const lokasiKerja = lowongan?.lokasi ?? 'Yogyakarta · Hybrid';
    const departemen = lowongan?.departemen ?? 'Core Systems Engineering';

    const kuotaAwalInt = Math.max(1, Number(kuotaAwal) || 20);
    const sisaInt = Math.max(0, Number(sisa ?? lowongan?.jumlah_posisi) || 0);
    const kuotaTerpakaiInt = Math.max(
        0,
        Number(kuotaTerpakai ?? kuotaAwalInt - sisaInt)
    );
    const jumlahPelamarInt = Number(jumlahPelamar) || 0;
    const versiSaatIni = Number(lowongan?.version ?? 1);
    const persenTersedia = Math.min(
        100,
        Math.max(0, Math.round((sisaInt / kuotaAwalInt) * 100))
    );

    const statusLowonganRaw = String(lowongan?.status_lowongan ?? 'dibuka')
        .toLowerCase()
        .trim();
    const isOpen = sisaInt > 0 && statusLowonganRaw === 'dibuka';

    const [isScrolled, setIsScrolled] = useState(false);
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [wibTime, setWibTime] = useState(() => getWibClock());
    const [openFaq, setOpenFaq] = useState(0);
    const [showpieceBeat, setShowpieceBeat] = useState(0);

    useEffect(() => {
        if (typeof window !== 'undefined') {
            window.sessionStorage.setItem('boundtech_visited_landing', '1');
        }
    }, []);

    useEffect(() => {
        const onScroll = () => {
            setIsScrolled(window.scrollY > 8);
        };
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    useEffect(() => {
        const timer = setInterval(() => setWibTime(getWibClock()), 1000);
        return () => clearInterval(timer);
    }, []);

    useEffect(() => {
        if (calmMode) return undefined;
        let interval = null;
        const startTimeout = setTimeout(() => {
            interval = setInterval(() => {
                if (!document.hidden) {
                    setShowpieceBeat((prev) => (prev + 1) % 4);
                }
            }, 4200);
        }, 2400);

        return () => {
            clearTimeout(startTimeout);
            if (interval) clearInterval(interval);
        };
    }, [calmMode]);

    useEffect(() => {
        if (!mobileMenuOpen) return undefined;
        document.body.style.overflow = 'hidden';
        const onKeyDown = (e) => {
            if (e.key === 'Escape') setMobileMenuOpen(false);
        };
        window.addEventListener('keydown', onKeyDown);
        return () => {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [mobileMenuOpen]);

    const unlockRegistration = () => {
        if (typeof window !== 'undefined') {
            window.sessionStorage.setItem('boundtech_visited_landing', '1');
        }
    };

    const sampleIncomingCandidates = [
        { name: 'Raka Pratama', mode: 'Strict 2PL', time: 'Baru saja' },
        { name: 'Nadia Kusuma', mode: 'Validasi OCC', time: '2 dtk lalu' },
        { name: 'Dimas Saputra', mode: 'Strict 2PL', time: '5 dtk lalu' },
        { name: 'Alya Rahmawati', mode: 'Validasi OCC', time: '8 dtk lalu' },
    ];

    const rotatedFeed = [
        sampleIncomingCandidates[showpieceBeat % 4],
        sampleIncomingCandidates[(showpieceBeat + 1) % 4],
        sampleIncomingCandidates[(showpieceBeat + 2) % 4],
    ];

    const sampleOutputs = [
        {
            title: `Komit Strict 2PL · Versi v${versiSaatIni}`,
            detail: 'Kunci eksklusif FOR UPDATE dilepas setelah baris lamaran tersimpan.',
            badge: 'Committed · 3.01s',
        },
        {
            title: `Validasi OCC · Versi v${versiSaatIni}`,
            detail: 'Compare-And-Swap cocok tanpa menahan kunci pembacaan kandidat lain.',
            badge: 'Committed · 3.00s',
        },
    ];
    const currentOutput = sampleOutputs[Math.floor(showpieceBeat / 2) % 2];

    const faqs = [
        {
            q: 'Bagaimana integritas kuota 20 kursi dijaga saat diakses bersamaan?',
            a: 'Setiap pengajuan diproses melalui transaksi atomik pada tabel lowongan. Jalur Strict 2PL menahan Exclusive Lock (FOR UPDATE) hingga komit selesai, sedangkan jalur OCC memvalidasi nomor versi baris secara atomik sebelum mengurangi jumlah posisi.',
        },
        {
            q: 'Apa perbedaan pengalaman kandidat antara jalur 2PL dan OCC?',
            a: 'Pada Strict 2PL, kandidat yang masuk bersamaan diproses berurutan mengikuti antrean kunci InnoDB. Pada OCC, keduanya berjalan paralel tanpa kunci, namun kandidat yang kalah cepat saat validasi versi otomatis dibatalkan tanpa merusak saldo kuota.',
        },
        {
            q: 'Apakah status kuota dan daftar pelamar langsung terbarui setelah pengajuan?',
            a: 'Ya. Begitu transaksi berstatus Committed, identitas kandidat tercatat di tabel lamaran, sisa posisi berkurang satu, dan nomor versi baris meningkat seketika.',
        },
    ];

    const handleFaqKeyDown = (e, idx) => {
        const total = faqs.length;
        let nextIdx = null;
        if (e.key === 'ArrowDown') nextIdx = (idx + 1) % total;
        else if (e.key === 'ArrowUp') nextIdx = (idx - 1 + total) % total;
        else if (e.key === 'Home') nextIdx = 0;
        else if (e.key === 'End') nextIdx = total - 1;

        if (nextIdx !== null) {
            e.preventDefault();
            faqBtnRefs.current[nextIdx]?.focus();
        }
    };

    return (
        <div
            id="top"
            className={`min-h-screen scroll-smooth bg-(--cd-bg) text-(--cd-ink) antialiased selection:bg-(--cd-primary) selection:text-white ${themeClassName}`}
        >
            <Head title={`BoundTech Careers — ${judulLowongan}`}>
                <link rel="preconnect" href="https://fonts.googleapis.com" />
                <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />
                <link
                    href="https://fonts.googleapis.com/css2?family=Figtree:wght@500;600&family=Inter:wght@400;500;600&display=swap"
                    rel="stylesheet"
                />
            </Head>

            <style>{`
                html {
                    scroll-behavior: smooth;
                }
                .font-figtree {
                    font-family: "Figtree", "Inter", system-ui, -apple-system, "Segoe UI", sans-serif;
                }
                body, .font-inter {
                    font-family: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
                }
                .tabular-figures {
                    font-variant-numeric: tabular-nums lining-nums;
                }
                .clearday-sky-arc {
                    clip-path: ellipse(168% 100% at 50% 0%);
                }
                @media (min-width: 768px) {
                    .clearday-sky-arc {
                        clip-path: ellipse(132% 100% at 50% 0%);
                    }
                }
                @media (min-width: 1024px) {
                    .clearday-sky-arc {
                        clip-path: ellipse(117% 100% at 50% 0%);
                    }
                }
                @keyframes cleardaySpin {
                    from { transform: rotate(0deg); }
                    to { transform: rotate(360deg); }
                }
                @keyframes cleardayRayBreathA {
                    0%, 100% { opacity: 0.85; }
                    50% { opacity: 1; }
                }
                @keyframes cleardayRayBreathB {
                    0%, 100% { opacity: 1; }
                    50% { opacity: 0.78; }
                }
                @keyframes cleardaySkyDrift {
                    0%, 100% { transform: translateX(-0.9vw); }
                    50% { transform: translateX(0.9vw); }
                }
                @keyframes cleardayHeroRise {
                    from {
                        opacity: 0;
                        transform: translateY(12px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                @keyframes cleardayCardRise {
                    from {
                        opacity: 0;
                        transform: translateY(24px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                @keyframes cleardayFadeIn {
                    from {
                        opacity: 0;
                        transform: translateY(4px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                .clearday-hero-rise-1 {
                    animation: cleardayHeroRise 600ms cubic-bezier(0.22, 1, 0.36, 1) both;
                }
                .clearday-hero-rise-2 {
                    animation: cleardayHeroRise 600ms cubic-bezier(0.22, 1, 0.36, 1) 80ms both;
                }
                .clearday-hero-rise-3 {
                    animation: cleardayHeroRise 600ms cubic-bezier(0.22, 1, 0.36, 1) 160ms both;
                }
                .clearday-hero-rise-4 {
                    animation: cleardayHeroRise 600ms cubic-bezier(0.22, 1, 0.36, 1) 240ms both;
                }
                .clearday-card-center {
                    animation: cleardayCardRise 640ms cubic-bezier(0.22, 1, 0.36, 1) 120ms both;
                }
                .clearday-card-side {
                    animation: cleardayCardRise 640ms cubic-bezier(0.22, 1, 0.36, 1) 200ms both;
                }
                .clearday-fade-in {
                    animation: cleardayFadeIn 320ms cubic-bezier(0.22, 1, 0.36, 1) both;
                }
                .clearday-spin-12s {
                    animation: cleardaySpin 12s linear infinite;
                }
                .clearday-spin-10s {
                    animation: cleardaySpin 10s linear infinite;
                }
                .clearday-ray-a {
                    animation: cleardayRayBreathA 8.2s ease-in-out infinite;
                }
                .clearday-ray-b {
                    animation: cleardayRayBreathB 9.2s ease-in-out infinite;
                }
                .clearday-word-drift {
                    animation: cleardaySkyDrift 56s ease-in-out infinite;
                }
                @media (prefers-reduced-motion: reduce) {
                    html {
                        scroll-behavior: auto;
                    }
                    .clearday-hero-rise-1,
                    .clearday-hero-rise-2,
                    .clearday-hero-rise-3,
                    .clearday-hero-rise-4,
                    .clearday-card-center,
                    .clearday-card-side,
                    .clearday-fade-in,
                    .clearday-spin-12s,
                    .clearday-spin-10s,
                    .clearday-ray-a,
                    .clearday-ray-b,
                    .clearday-word-drift {
                        animation: none !important;
                    }
                }
            `}</style>

            {/* Keyboard Skip Link */}
            <a
                href="#main-content"
                onClick={(e) => smoothScrollToTarget(e, '#main-content')}
                className="fixed left-5 top-4 z-[70] -translate-y-24 rounded-full bg-(--cd-card) px-5 py-3 text-[15px] font-medium text-(--cd-ink) shadow-[0_24px_48px_-16px_rgba(18,52,120,0.14)] transition-transform focus:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
            >
                Lewati ke Konten
            </a>

            {/* Fixed Adaptive Header */}
            <header
                className={`pointer-events-none fixed inset-x-0 top-0 z-50 ${isScrolled ? '' : 'cd-on-brand'}`}
            >
                <div
                    className={`pointer-events-auto mx-auto flex items-center justify-between transition-all duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                        isScrolled
                            ? 'mt-2 h-[60px] max-w-[1120px] rounded-full border border-(--cd-ink)/[0.06] bg-(--cd-card)/82 pl-4 pr-2 shadow-[0_14px_36px_-18px_rgba(18,52,120,0.32)] backdrop-blur-xl backdrop-saturate-[1.4] md:mt-3.5 md:h-16 md:pl-6'
                            : 'h-16 max-w-full px-5 md:h-20 md:px-8 xl:px-12'
                    }`}
                    style={
                        isScrolled
                            ? {
                                  boxShadow:
                                      'inset 0 1px 0 0 var(--cd-highlight), 0 14px 36px -18px rgba(18,52,120,0.32)',
                              }
                            : undefined
                    }
                >
                    <a
                        href="#top"
                        onClick={(e) => smoothScrollToTarget(e, '#top')}
                        className="flex items-center gap-2.5 rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
                    >
                        <BrandRingMark size={24} variant={isScrolled ? 'blue' : 'sky'} />
                        <span
                            className={`font-figtree text-[23px] font-semibold tracking-[-0.025em] transition-colors duration-[320ms] ${
                                isScrolled ? 'text-(--cd-ink)' : 'text-white'
                            }`}
                        >
                            BoundTech
                        </span>
                    </a>

                    <nav
                        aria-label="Navigasi Utama"
                        className={`hidden h-[52px] items-center rounded-full p-1 transition-all duration-[320ms] lg:flex ${
                            isScrolled
                                ? 'bg-transparent'
                                : 'border border-white/[0.22] bg-(--cd-card)/[0.12] backdrop-blur-md'
                        }`}
                        style={
                            !isScrolled
                                ? { boxShadow: 'inset 0 1px 0 0 rgba(255,255,255,0.26)' }
                                : undefined
                        }
                    >
                        {[
                            { href: '#arsitektur', label: 'Arsitektur' },
                            { href: '#jaminan', label: 'Standar Sistem' },
                            { href: '#fitur', label: 'Kapabilitas' },
                            { href: '#faq', label: 'Pertanyaan' },
                        ].map((nav) => (
                            <a
                                key={nav.href}
                                href={nav.href}
                                onClick={(e) => smoothScrollToTarget(e, nav.href)}
                                className={`inline-flex h-11 items-center rounded-full px-4 text-[15px] font-medium leading-[1.2] transition-colors duration-[160ms] active:underline active:underline-offset-4 ${
                                    isScrolled
                                        ? 'text-(--cd-ink) hover:bg-(--cd-surface)'
                                        : 'text-white hover:bg-(--cd-card)/[0.14]'
                                }`}
                            >
                                {nav.label}
                            </a>
                        ))}
                    </nav>

                    <div className="hidden items-center gap-3 lg:flex">
                        <ThemeToggle
                            isDark={isDark}
                            onToggle={toggleTheme}
                            variant={isScrolled ? 'default' : 'sky'}
                        />
                        <Link
                            href={buildUrl('/flashsale')}
                            onClick={unlockRegistration}
                            className={`inline-flex h-12 items-center justify-center rounded-full px-6 text-[15px] font-medium leading-[1.2] transition-all duration-[160ms] ${
                                isScrolled
                                    ? 'bg-(--cd-primary) text-white shadow-[0_12px_24px_-6px_rgba(18,87,227,0.32)] hover:bg-[#0E46BD] active:bg-[#0B3A9E]'
                                    : 'bg-(--cd-card) text-(--cd-ink) hover:bg-(--cd-surface)'
                            }`}
                        >
                            Portal Lamaran
                        </Link>
                    </div>

                    <div className="flex items-center gap-2 lg:hidden">
                    <ThemeToggle
                        isDark={isDark}
                        onToggle={toggleTheme}
                        variant={isScrolled ? 'default' : 'sky'}
                    />
                    <button
                        type="button"
                        onClick={() => setMobileMenuOpen(true)}
                        className="inline-flex h-11 items-center gap-2.5 rounded-full bg-(--cd-inverse) pl-2 pr-4 text-[15px] font-medium text-white transition-colors hover:bg-(--cd-inverse-hover)"
                    >
                        <span className="flex h-7 w-7 items-center justify-center rounded-full bg-(--cd-card) text-(--cd-ink)">
                            <svg className="h-4 w-4" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                                <path
                                    d="M3 5.5H13M3 10.5H13"
                                    stroke="currentColor"
                                    strokeWidth="1.6"
                                    strokeLinecap="round"
                                />
                            </svg>
                        </span>
                        <span>Menu</span>
                    </button>
                    </div>
                </div>
            </header>

            {/* Full-Screen Phone Menu Sheet (< 1024px) */}
            {mobileMenuOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label="Menu Navigasi"
                    className="clearday-fade-in fixed inset-0 z-[60] bg-(--cd-inverse)/48 backdrop-blur-xs lg:hidden"
                >
                    <div className="flex h-full flex-col justify-between bg-(--cd-bg) px-5 pb-8 pt-2 md:px-12">
                        <div>
                            <div className="flex h-16 items-center justify-between md:h-20">
                                <div className="flex items-center gap-2.5">
                                    <BrandRingMark size={24} variant="blue" />
                                    <span className="font-figtree text-[23px] font-semibold tracking-[-0.025em] text-(--cd-ink)">
                                        BoundTech
                                    </span>
                                </div>

                                <button
                                    type="button"
                                    onClick={() => setMobileMenuOpen(false)}
                                    className="inline-flex h-11 items-center gap-2 rounded-full bg-(--cd-surface) px-4 text-[15px] font-medium text-(--cd-ink)"
                                >
                                    <span>Tutup</span>
                                </button>
                            </div>

                            <nav className="mt-6 divide-y divide-(--cd-ink)/[0.08] border-y border-(--cd-ink)/[0.08]">
                                {[
                                    { href: '#arsitektur', label: 'Arsitektur Konkurensi' },
                                    { href: '#jaminan', label: 'Standar Sistem' },
                                    { href: '#fitur', label: 'Kapabilitas Mesin' },
                                    { href: '#faq', label: 'Pertanyaan Umum' },
                                ].map((item) => (
                                    <a
                                        key={item.href}
                                        href={item.href}
                                        onClick={(e) => {
                                            setMobileMenuOpen(false);
                                            smoothScrollToTarget(e, item.href);
                                        }}
                                        className="font-figtree flex h-14 items-center text-[clamp(20px,0.381vw+18.51px,24px)] font-medium text-(--cd-ink) hover:bg-(--cd-surface)"
                                    >
                                        {item.label}
                                    </a>
                                ))}
                            </nav>
                        </div>

                        <PrimaryPillButton
                            href={buildUrl('/flashsale')}
                            onClick={() => {
                                unlockRegistration();
                                setMobileMenuOpen(false);
                            }}
                            className="w-full"
                        >
                            Masuk ke Portal Lamaran
                        </PrimaryPillButton>
                    </div>
                </div>
            )}

            <main id="main-content">
                {/* ===============================================================
                 |  1. THE SKY PANEL (Signature 1 — Full-Bleed Arched Showpiece)
                 =============================================================== */}
                <section className="relative overflow-x-clip">
                    <div
                        className="clearday-sky-arc relative min-h-[780px] w-full overflow-hidden pt-24 md:min-h-[880px] md:pt-32 lg:min-h-[940px]"
                        style={{ background: 'var(--cd-sky)' }}
                    >
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0"
                            style={{ background: 'var(--cd-sky-veil)' }}
                        />

                        <KineticGridCanvas
                            baseCellDesktop={80}
                            baseCellTablet={64}
                            baseCellMobile={56}
                            fadeDownward={true}
                            magnetRef={heroPrimaryBtnRef}
                            calmMode={calmMode}
                        />

                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0 hidden overflow-hidden md:block"
                        >
                            <div
                                className="clearday-ray-a absolute -top-24 left-[8%] h-[680px] w-[260px] origin-top -rotate-[24deg] blur-[10px]"
                                style={{
                                    background:
                                        'linear-gradient(180deg, rgba(255,255,255,0.17) 0%, rgba(255,255,255,0.06) 30%, rgba(255,255,255,0) 92%)',
                                }}
                            />
                            <div
                                className="clearday-ray-b absolute -top-20 left-[14%] h-[620px] w-[120px] origin-top -rotate-[32deg] blur-[10px]"
                                style={{
                                    background:
                                        'linear-gradient(180deg, rgba(255,255,255,0.12) 0%, rgba(255,255,255,0.04) 30%, rgba(255,255,255,0) 92%)',
                                }}
                            />
                            <div
                                className="clearday-ray-b absolute -top-24 right-[8%] h-[680px] w-[260px] origin-top rotate-[24deg] blur-[10px]"
                                style={{
                                    background:
                                        'linear-gradient(180deg, rgba(255,255,255,0.17) 0%, rgba(255,255,255,0.06) 30%, rgba(255,255,255,0) 92%)',
                                }}
                            />
                            <div
                                className="clearday-ray-a absolute -top-20 right-[14%] h-[620px] w-[120px] origin-top rotate-[32deg] blur-[10px]"
                                style={{
                                    background:
                                        'linear-gradient(180deg, rgba(255,255,255,0.12) 0%, rgba(255,255,255,0.04) 30%, rgba(255,255,255,0) 92%)',
                                }}
                            />
                        </div>

                        {/* Centered Hero Copy Stack */}
                        <div className="relative z-10 mx-auto flex max-w-[880px] flex-col items-center px-5 text-center">
                            <div className={calmMode ? '' : 'clearday-hero-rise-1'}>
                                <PillLabel
                                    onSky
                                    text={`Lowongan #${formattedReqId} · ${sisaInt} dari ${kuotaAwalInt} Kursi`}
                                    icon={
                                        <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none">
                                            <circle
                                                cx="8"
                                                cy="8"
                                                r="4.5"
                                                stroke="currentColor"
                                                strokeWidth="1.75"
                                            />
                                        </svg>
                                    }
                                />
                            </div>

                            <h1
                                className={`font-figtree mt-4 max-w-[880px] text-balance text-[clamp(36px,2.286vw+27.09px,60px)] font-medium leading-[1.08] tracking-[-0.035em] text-white ${
                                    calmMode ? '' : 'clearday-hero-rise-2'
                                }`}
                            >
                                Rekrutmen{' '}
                                <BrandRingMark
                                    variant="sky"
                                    spin={!calmMode}
                                    className="mx-1 inline-block align-[-0.1em] !h-[0.78em] !w-[0.78em]"
                                />{' '}
                                {judulLowongan}
                                <br />
                                dengan Isolasi Transaksi Nyata
                            </h1>

                            <p
                                className={`mt-6 max-w-[560px] text-pretty text-[clamp(16px,0.19vw+15.3px,18px)] leading-[1.5] tracking-[-0.005em] text-[#EDF4FF] ${
                                    calmMode ? '' : 'clearday-hero-rise-3'
                                }`}
                            >
                                Pengajuan kandidat pada divisi {departemen} ({lokasiKerja})
                                dilindungi langsung oleh penguncian baris basis data waktu nyata.
                            </p>

                            {/* Hero CTA Row (Tanpa Monitor Server) */}
                            <div
                                className={`cd-on-brand mt-8 flex w-full max-w-[400px] flex-col items-center justify-center gap-3 sm:max-w-none sm:flex-row ${
                                    calmMode ? '' : 'clearday-hero-rise-4'
                                }`}
                            >
                                <PrimaryPillButton
                                    buttonRef={heroPrimaryBtnRef}
                                    href={buildUrl('/flashsale')}
                                    onClick={unlockRegistration}
                                    onSky
                                    className="w-full sm:w-auto"
                                >
                                    {isOpen ? 'Ajukan Lamaran Sekarang' : 'Lihat Portal Lamaran'}
                                </PrimaryPillButton>

                                <a
                                    href="#arsitektur"
                                    onClick={(e) => smoothScrollToTarget(e, '#arsitektur')}
                                    className="inline-flex h-12 w-full items-center justify-center rounded-full bg-(--cd-card) px-6 text-[15px] font-medium leading-[1.2] text-(--cd-ink) transition-colors duration-[160ms] hover:bg-(--cd-surface) sm:w-auto"
                                >
                                    Pelajari Arsitektur
                                </a>
                            </div>
                        </div>

                        {/* Three Showpiece Interface Card Stacks */}
                        <div
                            aria-hidden="true"
                            className="relative mx-auto mt-12 w-[min(1264px,calc(100%-40px))] md:w-[min(1264px,calc(100%-128px))]"
                        >
                            <div
                                className="pointer-events-none absolute left-1/2 top-[120px] h-[300px] w-[520px] -translate-x-1/2 -translate-y-1/2 rounded-full blur-3xl lg:h-[400px] lg:w-[1100px]"
                                style={{
                                    background:
                                        'radial-gradient(ellipse at center, rgba(255,255,255,0.36) 0%, rgba(255,255,255,0) 72%)',
                                }}
                            />

                            {/* Mobile Peeking Empty Rims (< 1024px) */}
                            <div className="pointer-events-none absolute inset-x-0 top-6 flex justify-center lg:hidden">
                                <div className="h-[340px] w-[min(448px,100%)] rounded-[28px] border border-white/32 bg-(--cd-card)/28 p-2 backdrop-blur-md">
                                    <div className="h-full w-full rounded-[20px] bg-(--cd-card)/95" />
                                </div>
                            </div>

                            <div className="relative grid grid-cols-1 items-start justify-center gap-8 lg:grid-cols-3">
                                {/* LEFT STACK: INPUT */}
                                <div
                                    className={`hidden flex-col gap-2 lg:mt-16 lg:flex ${
                                        calmMode ? '' : 'clearday-card-side'
                                    }`}
                                >
                                    <div className="rounded-[28px] border border-white/32 bg-(--cd-card)/28 p-2 shadow-[0_24px_48px_-16px_rgba(18,52,120,0.14)] backdrop-blur-md">
                                        <div className="flex h-[56px] items-center justify-between rounded-[20px] bg-(--cd-card) px-5 ring-1 ring-[#123478]/10">
                                            <div className="flex items-center gap-2.5">
                                                <span className="h-2.5 w-2.5 rounded-full bg-(--cd-success)" />
                                                <span className="text-[14px] font-medium text-(--cd-ink)">
                                                    Antrean Masuk Konkuren
                                                </span>
                                            </div>
                                            <span className="rounded-full bg-(--cd-surface) px-2.5 py-0.5 text-[13px] font-medium tabular-figures text-(--cd-muted)">
                                                Simulasi
                                            </span>
                                        </div>
                                    </div>

                                    <div className="rounded-[28px] border border-white/32 bg-(--cd-card)/28 p-2 shadow-[0_24px_48px_-16px_rgba(18,52,120,0.14)] backdrop-blur-md">
                                        <div className="rounded-[20px] bg-(--cd-card) p-6 ring-1 ring-[#123478]/10">
                                            <div className="flex items-center justify-between">
                                                <span className="text-[14px] font-medium text-(--cd-muted)">
                                                    Permintaan Kandidat
                                                </span>
                                                <span className="font-mono text-[13px] tabular-figures text-(--cd-muted)">
                                                    {wibTime}
                                                </span>
                                            </div>

                                            <div className="mt-4 space-y-2.5">
                                                {rotatedFeed.map((entry, idx) => (
                                                    <div
                                                        key={`${entry.name}-${idx}`}
                                                        className={`flex items-center justify-between rounded-[14px] border px-3.5 py-2.5 transition-all duration-[420ms] ${
                                                            idx === 0
                                                                ? 'border-(--cd-primary)/25 bg-(--cd-tint)/45'
                                                                : 'border-(--cd-ink)/[0.08] bg-(--cd-bg)'
                                                        }`}
                                                    >
                                                        <div className="flex items-center gap-2.5">
                                                            <span
                                                                className={`flex h-7 w-7 items-center justify-center rounded-full text-[12px] font-semibold ${
                                                                    idx === 0
                                                                        ? 'bg-(--cd-primary) text-white'
                                                                        : 'bg-(--cd-tint) text-(--cd-accent)'
                                                                }`}
                                                            >
                                                                {entry.name.slice(0, 1)}
                                                            </span>
                                                            <div>
                                                                <p className="text-[14px] font-medium leading-tight text-(--cd-ink)">
                                                                    {entry.name}
                                                                </p>
                                                                <p className="text-[13px] leading-tight text-(--cd-muted)">
                                                                    {entry.mode}
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <span className="text-[13px] tabular-figures text-(--cd-muted)">
                                                            {entry.time}
                                                        </span>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {/* CENTER STACK: ANSWER */}
                                <div
                                    className={`mx-auto w-full max-w-[400px] lg:max-w-none ${
                                        calmMode ? '' : 'clearday-card-center'
                                    }`}
                                >
                                    <div className="rounded-[28px] border border-white/32 bg-(--cd-card)/28 p-2 shadow-[0_24px_48px_-16px_rgba(18,52,120,0.14)] backdrop-blur-md">
                                        <div className="rounded-[20px] bg-(--cd-card) p-7 ring-1 ring-[#123478]/10">
                                            <div className="flex items-center justify-between">
                                                <span className="inline-flex h-6 items-center gap-1.5 rounded-full bg-(--cd-tint) px-2.5 text-[13px] font-medium text-(--cd-accent)">
                                                    Lowongan #{formattedReqId}
                                                </span>
                                                <span className="inline-flex h-6 items-center rounded-full bg-(--cd-surface) px-2.5 text-[13px] font-medium tabular-figures text-(--cd-ink)">
                                                    Versi v{versiSaatIni}
                                                </span>
                                            </div>

                                            <p className="font-figtree mt-4 text-[22px] font-medium leading-snug text-(--cd-ink)">
                                                {judulLowongan}
                                            </p>
                                            <p className="mt-1 text-[14px] text-(--cd-muted)">
                                                Kapasitas basis data terverifikasi
                                            </p>

                                            <div className="mt-6 rounded-[14px] bg-(--cd-surface) p-4">
                                                <div className="flex items-baseline justify-between">
                                                    <span className="text-[14px] font-medium text-(--cd-muted)">
                                                        Kursi Tersedia
                                                    </span>
                                                    <span className="inline-flex h-6 items-center rounded-full bg-(--cd-success-bg) px-2 text-[13px] font-medium tabular-figures text-(--cd-success)">
                                                        {persenTersedia}% Tersisa
                                                    </span>
                                                </div>

                                                <div className="mt-2 flex items-baseline gap-1.5">
                                                    <span className="text-[clamp(30px,0.952vw+26.3px,40px)] font-semibold leading-[1.1] tracking-[-0.03em] tabular-figures text-(--cd-ink)">
                                                        {sisaInt}
                                                    </span>
                                                    <span className="text-[13px] tabular-figures text-(--cd-muted)">
                                                        dari {kuotaAwalInt} posisi
                                                    </span>
                                                </div>

                                                <div className="mt-3 h-1.5 w-full overflow-hidden rounded-xs bg-(--cd-card)">
                                                    <div
                                                        className="h-full rounded-xs bg-(--cd-primary) transition-all duration-[480ms]"
                                                        style={{ width: `${persenTersedia}%` }}
                                                    />
                                                </div>
                                            </div>

                                            <div className="mt-5 divide-y divide-(--cd-ink)/[0.08] text-[14px]">
                                                <div className="flex items-center justify-between py-2.5">
                                                    <span className="text-(--cd-muted)">
                                                        Pelamar Tercatat
                                                    </span>
                                                    <span className="font-semibold tabular-figures text-(--cd-ink)">
                                                        {jumlahPelamarInt} kandidat
                                                    </span>
                                                </div>
                                                <div className="flex items-center justify-between py-2.5">
                                                    <span className="text-(--cd-muted)">
                                                        Kuota Terpakai
                                                    </span>
                                                    <span className="font-semibold tabular-figures text-(--cd-ink)">
                                                        {kuotaTerpakaiInt} kursi
                                                    </span>
                                                </div>
                                                <div className="flex items-center justify-between pt-2.5">
                                                    <span className="text-(--cd-muted)">
                                                        Selisih Konsistensi
                                                    </span>
                                                    <span className="inline-flex h-6 items-center rounded-full bg-(--cd-success-bg) px-2.5 text-[13px] font-medium tabular-figures text-(--cd-success)">
                                                        0 · Sinkron
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {/* RIGHT STACK: OUTPUT */}
                                <div
                                    className={`hidden flex-col gap-2 lg:mt-16 lg:flex ${
                                        calmMode ? '' : 'clearday-card-side'
                                    }`}
                                >
                                    <div className="rounded-[28px] border border-white/32 bg-(--cd-card)/28 p-2 shadow-[0_24px_48px_-16px_rgba(18,52,120,0.14)] backdrop-blur-md">
                                        <div className="flex h-[56px] items-center justify-between rounded-[20px] bg-(--cd-card) px-5 ring-1 ring-[#123478]/10">
                                            <span className="text-[14px] font-medium text-(--cd-ink)">
                                                Status Transaksi
                                            </span>
                                            <span className="inline-flex h-6 items-center rounded-full bg-(--cd-success-bg) px-2.5 text-[13px] font-medium text-(--cd-success)">
                                                ✓ {currentOutput.badge}
                                            </span>
                                        </div>
                                    </div>

                                    <div className="rounded-[28px] border border-white/32 bg-(--cd-card)/28 p-2 shadow-[0_24px_48px_-16px_rgba(18,52,120,0.14)] backdrop-blur-md">
                                        <div className="rounded-[20px] bg-(--cd-card) p-6 ring-1 ring-[#123478]/10">
                                            <div className="flex items-center justify-between">
                                                <span className="text-[14px] font-medium text-(--cd-muted)">
                                                    Hasil Eksekusi Server
                                                </span>
                                                <span className="rounded-full bg-(--cd-surface) px-2.5 py-0.5 text-[13px] font-medium text-(--cd-muted)">
                                                    Simulasi
                                                </span>
                                            </div>

                                            <p className="font-figtree mt-4 text-[19px] font-semibold leading-snug text-(--cd-ink)">
                                                {currentOutput.title}
                                            </p>
                                            <p className="mt-2 text-[14px] leading-relaxed text-(--cd-muted)">
                                                {currentOutput.detail}
                                            </p>

                                            <div className="mt-5 space-y-2 rounded-[14px] bg-(--cd-surface) p-3.5 text-[13px]">
                                                <div className="flex items-center gap-2 font-medium text-(--cd-success)">
                                                    <span className="flex h-4 w-4 items-center justify-center rounded-full bg-(--cd-success) text-[10px] text-white">
                                                        ✓
                                                    </span>
                                                    <span>Saldo jumlah_posisi tervalidasi</span>
                                                </div>
                                                <div className="flex items-center gap-2 font-medium text-(--cd-success)">
                                                    <span className="flex h-4 w-4 items-center justify-center rounded-full bg-(--cd-success) text-[10px] text-white">
                                                        ✓
                                                    </span>
                                                    <span>Tercatat pada transaction_logs</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {/* ===============================================================
                 |  2. SIGNATURE FLOW DIAGRAM (Many Sources -> One Answer)
                 =============================================================== */}
                <ConcurrencyFlowDiagram calmMode={calmMode} />

                {/* ===============================================================
                 |  3. THREE TRAY CARDS WITH FEATURED MIDDLE CARD
                 =============================================================== */}
                <section
                    id="jaminan"
                    className="scroll-mt-20 py-16 md:scroll-mt-24 md:py-20 lg:py-24"
                >
                    <div className="mx-auto max-w-[1200px] px-5 md:px-8 lg:px-0">
                        <RevealBlock calmMode={calmMode}>
                            <div className="mx-auto flex max-w-[760px] flex-col items-center text-center">
                                <PillLabel
                                    text="Standar Sistem"
                                    icon={
                                        <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none">
                                            <path
                                                d="M8 2.5L13 5V8.5C13 11.4 10.8 13.7 8 14.5C5.2 13.7 3 11.4 3 8.5V5L8 2.5Z"
                                                stroke="currentColor"
                                                strokeWidth="1.6"
                                                strokeLinejoin="round"
                                            />
                                        </svg>
                                    }
                                />

                                <h2 className="font-figtree mt-4 text-balance text-[clamp(28px,1.143vw+23.54px,40px)] font-medium leading-[1.15] tracking-[-0.025em] text-(--cd-ink)">
                                    Dirancang untuk{' '}
                                    <span className="whitespace-nowrap text-(--cd-accent)">
                                        Integritas Kuota
                                    </span>{' '}
                                    di Setiap Sesi
                                </h2>

                                <p className="mt-4 max-w-[560px] text-pretty text-[clamp(16px,0.19vw+15.3px,18px)] leading-[1.5] tracking-[-0.005em] text-(--cd-muted)">
                                    Tiga pilar perlindungan yang memastikan kapasitas {kuotaAwalInt}{' '}
                                    kursi tetap akurat walau puluhan pelamar mengakses bersamaan.
                                </p>
                            </div>
                        </RevealBlock>

                        <RevealBlock calmMode={calmMode} delay={100}>
                            <div className="mt-12 grid grid-cols-1 items-center gap-6 md:grid-cols-2 lg:grid-cols-3">
                                {/* Card 1 */}
                                <div className="order-2 rounded-[28px] bg-(--cd-surface) p-2 lg:order-1">
                                    <article
                                        className="flex h-full flex-col justify-between rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-6 md:p-8"
                                        style={{
                                            backgroundImage:
                                                'var(--cd-wash-strong)',
                                        }}
                                    >
                                        <div>
                                            <span className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-(--cd-primary) text-white">
                                                <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none">
                                                    <rect
                                                        x="5"
                                                        y="11"
                                                        width="14"
                                                        height="9"
                                                        rx="2"
                                                        stroke="currentColor"
                                                        strokeWidth="1.5"
                                                    />
                                                    <path
                                                        d="M8 11V7a4 4 0 118 0v4"
                                                        stroke="currentColor"
                                                        strokeWidth="1.5"
                                                        strokeLinecap="round"
                                                    />
                                                </svg>
                                            </span>

                                            <h3 className="font-figtree mt-6 text-balance text-[clamp(20px,0.381vw+18.51px,24px)] font-medium leading-[1.25] tracking-[-0.02em] text-(--cd-ink)">
                                                Penguncian Pesimis Strict 2PL
                                            </h3>

                                            <p className="mt-3 text-pretty text-[16px] leading-[1.55] text-(--cd-muted)">
                                                Menahan Exclusive Lock pada baris lowongan sejak awal
                                                transaksi sehingga kandidat berikutnya menunggu secara
                                                berurutan hingga proses selesai.
                                            </p>
                                        </div>

                                        <div className="mt-8 pt-2">
                                            <Link
                                                href={buildUrl('/flashsale')}
                                                onClick={unlockRegistration}
                                                className="group inline-flex h-11 items-center gap-1.5 text-[15px] font-medium text-(--cd-accent) hover:text-(--cd-accent-hover) hover:underline hover:underline-offset-4"
                                            >
                                                <span>Uji Jalur 2PL</span>
                                                <svg
                                                    className="h-4 w-4 transition-transform duration-[160ms] group-hover:translate-x-1"
                                                    viewBox="0 0 16 16"
                                                    fill="none"
                                                >
                                                    <path
                                                        d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12"
                                                        stroke="currentColor"
                                                        strokeWidth="1.6"
                                                        strokeLinecap="round"
                                                        strokeLinejoin="round"
                                                    />
                                                </svg>
                                            </Link>
                                        </div>
                                    </article>
                                </div>

                                {/* Card 2 (Featured Middle Card) */}
                                <div className="order-1 rounded-[28px] bg-(--cd-surface) p-2 md:col-span-2 lg:order-2 lg:col-span-1">
                                    <article
                                        className="flex flex-col justify-between rounded-[20px] p-6 text-white md:p-8 lg:py-11"
                                        style={{
                                            background:
                                                'linear-gradient(180deg, #1552C8 0%, #1B63D6 100%)',
                                        }}
                                    >
                                        <div>
                                            <div className="flex items-center justify-between">
                                                <span className="flex h-9 w-9 items-center justify-center rounded-full bg-(--cd-card) text-(--cd-accent)">
                                                    <BrandRingMark size={20} variant="blue" />
                                                </span>
                                                <span className="inline-flex h-6 items-center rounded-full bg-(--cd-inverse)/16 px-2.5 text-[13px] font-medium text-white">
                                                    Jaminan Utama
                                                </span>
                                            </div>

                                            <h3 className="font-figtree mt-6 text-balance text-[clamp(20px,0.381vw+18.51px,24px)] font-medium leading-[1.25] tracking-[-0.02em] text-white">
                                                Nol Overbooking dan Nol Lost Update
                                            </h3>

                                            <p className="mt-3 text-pretty text-[16px] leading-[1.55] text-[#EDF4FF]">
                                                Setiap mutasi kuota terikat dalam transaksi ACID penuh.
                                                Jumlah pelamar yang diterima tidak pernah melampaui
                                                kapasitas {kuotaAwalInt} kursi yang tersedia.
                                            </p>
                                        </div>

                                        <div className="mt-8 border-t border-white/32 pt-5">
                                            <div className="flex items-baseline justify-between">
                                                <span className="text-[14px] text-[#EDF4FF]">
                                                    Kapasitas Aktif
                                                </span>
                                                <span className="text-[clamp(30px,0.952vw+26.3px,40px)] font-semibold leading-[1.1] tracking-[-0.03em] tabular-figures text-white">
                                                    {sisaInt}
                                                    <span className="ml-1 text-[13px] font-normal text-[#EDF4FF]">
                                                        / {kuotaAwalInt} kursi
                                                    </span>
                                                </span>
                                            </div>
                                        </div>
                                    </article>
                                </div>

                                {/* Card 3 */}
                                <div className="order-3 rounded-[28px] bg-(--cd-surface) p-2">
                                    <article
                                        className="flex h-full flex-col justify-between rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-6 md:p-8"
                                        style={{
                                            backgroundImage:
                                                'var(--cd-wash-strong)',
                                        }}
                                    >
                                        <div>
                                            <span className="flex h-9 w-9 items-center justify-center rounded-[10px] bg-(--cd-primary) text-white">
                                                <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none">
                                                    <path
                                                        d="M9 12.5L11.2 14.7L15.5 9.8"
                                                        stroke="currentColor"
                                                        strokeWidth="1.5"
                                                        strokeLinecap="round"
                                                        strokeLinejoin="round"
                                                    />
                                                    <circle
                                                        cx="12"
                                                        cy="12"
                                                        r="8"
                                                        stroke="currentColor"
                                                        strokeWidth="1.5"
                                                    />
                                                </svg>
                                            </span>

                                            <h3 className="font-figtree mt-6 text-balance text-[clamp(20px,0.381vw+18.51px,24px)] font-medium leading-[1.25] tracking-[-0.02em] text-(--cd-ink)">
                                                Validasi Optimis Berbasis Versi
                                            </h3>

                                            <p className="mt-3 text-pretty text-[16px] leading-[1.55] text-(--cd-muted)">
                                                Membaca snapshot versi baris tanpa menahan kunci, lalu
                                                menjalankan pembaruan Compare-And-Swap atomik saat
                                                validasi akhir.
                                            </p>
                                        </div>

                                        <div className="mt-8 pt-2">
                                            <Link
                                                href={buildUrl('/flashsale')}
                                                onClick={unlockRegistration}
                                                className="group inline-flex h-11 items-center gap-1.5 text-[15px] font-medium text-(--cd-accent) hover:text-(--cd-accent-hover) hover:underline hover:underline-offset-4"
                                            >
                                                <span>Uji Jalur OCC</span>
                                                <svg
                                                    className="h-4 w-4 transition-transform duration-[160ms] group-hover:translate-x-1"
                                                    viewBox="0 0 16 16"
                                                    fill="none"
                                                >
                                                    <path
                                                        d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12"
                                                        stroke="currentColor"
                                                        strokeWidth="1.6"
                                                        strokeLinecap="round"
                                                        strokeLinejoin="round"
                                                    />
                                                </svg>
                                            </Link>
                                        </div>
                                    </article>
                                </div>
                            </div>
                        </RevealBlock>
                    </div>
                </section>

                {/* ===============================================================
                 |  4. BENTO ARCHITECTURE SECTION (7 + 5(2) over 4 + 4 + 4)
                 =============================================================== */}
                <section
                    id="fitur"
                    className="scroll-mt-20 py-16 md:scroll-mt-24 md:py-20 lg:py-24"
                >
                    <div className="mx-auto max-w-[1200px] px-5 md:px-8 lg:px-0">
                        <RevealBlock calmMode={calmMode}>
                            <div className="mx-auto flex max-w-[760px] flex-col items-center text-center">
                                <PillLabel
                                    text="Kapabilitas Mesin"
                                    icon={
                                        <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none">
                                            <rect
                                                x="3"
                                                y="3"
                                                width="4"
                                                height="4"
                                                rx="1"
                                                stroke="currentColor"
                                                strokeWidth="1.6"
                                            />
                                            <rect
                                                x="9"
                                                y="3"
                                                width="4"
                                                height="4"
                                                rx="1"
                                                stroke="currentColor"
                                                strokeWidth="1.6"
                                            />
                                            <rect
                                                x="3"
                                                y="9"
                                                width="10"
                                                height="4"
                                                rx="1"
                                                stroke="currentColor"
                                                strokeWidth="1.6"
                                            />
                                        </svg>
                                    }
                                />

                                <h2 className="font-figtree mt-4 text-balance text-[clamp(28px,1.143vw+23.54px,40px)] font-medium leading-[1.15] tracking-[-0.025em] text-(--cd-ink)">
                                    Transparansi Penuh dari{' '}
                                    <span className="whitespace-nowrap text-(--cd-accent)">
                                        Lapisan Basis Data
                                    </span>
                                </h2>

                                <p className="mt-4 max-w-[560px] text-pretty text-[clamp(16px,0.19vw+15.3px,18px)] leading-[1.5] tracking-[-0.005em] text-(--cd-muted)">
                                    Setiap komponen dirancang agar perilaku penguncian, versi baris,
                                    dan hasil komit dapat diamati langsung tanpa tebakan.
                                </p>
                            </div>
                        </RevealBlock>

                        <RevealBlock calmMode={calmMode} delay={100}>
                            <div className="mt-12 grid grid-cols-1 gap-6 lg:grid-cols-12">
                                <div className="rounded-[28px] bg-(--cd-surface) p-2 lg:col-span-7">
                                    <article
                                        className="flex h-full flex-col justify-between rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-6 transition-colors duration-[160ms] hover:border-(--cd-ink)/[0.16] xl:p-8"
                                        style={{
                                            backgroundImage:
                                                'var(--cd-wash)',
                                        }}
                                    >
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2.5">
                                                <h3 className="font-figtree text-[clamp(20px,0.381vw+18.51px,24px)] font-medium leading-[1.25] tracking-[-0.02em] text-(--cd-ink)">
                                                    Perbandingan Langsung 2PL dan OCC
                                                </h3>
                                                <span className="inline-flex h-6 items-center rounded-full bg-(--cd-surface) px-2.5 text-[13px] font-medium text-(--cd-muted)">
                                                    Interaktif
                                                </span>
                                            </div>
                                            <p className="mt-2.5 text-[16px] leading-[1.55] text-(--cd-muted)">
                                                Bandingkan bagaimana dua pengajuan bersamaan ditangani:
                                                mengantre melalui kunci eksklusif atau divalidasi lewat
                                                nomor versi.
                                            </p>
                                        </div>

                                        <RaceComparatorVignette versiSaatIni={versiSaatIni} />
                                    </article>
                                </div>

                                <div className="flex flex-col gap-6 lg:col-span-5">
                                    <div className="flex-1 rounded-[28px] bg-(--cd-surface) p-2">
                                        <article
                                            className="flex h-full flex-col justify-between rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-6 transition-colors duration-[160ms] hover:border-(--cd-ink)/[0.16] xl:p-8"
                                            style={{
                                                backgroundImage:
                                                    'var(--cd-wash)',
                                            }}
                                        >
                                            <div>
                                                <h3 className="font-figtree text-[clamp(20px,0.381vw+18.51px,24px)] font-medium leading-[1.25] tracking-[-0.02em] text-(--cd-ink)">
                                                    Inspeksi Kunci InnoDB
                                                </h3>
                                                <p className="mt-2 text-[16px] leading-[1.55] text-(--cd-muted)">
                                                    Membaca langsung tabel sistem{' '}
                                                    <code className="font-mono text-[14px] text-(--cd-ink)">
                                                        performance_schema.data_locks
                                                    </code>{' '}
                                                    untuk melihat lock mode dan status antrean.
                                                </p>
                                            </div>

                                            <div
                                                aria-hidden="true"
                                                className="mt-6 flex items-center justify-between rounded-[14px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-4"
                                            >
                                                <span className="font-mono text-[13px] text-(--cd-ink)">
                                                    RECORD · X,REC_NOT_GAP
                                                </span>
                                                <span className="inline-flex h-6 items-center rounded-full bg-(--cd-tint) px-2.5 text-[13px] font-medium text-(--cd-accent)">
                                                    GRANTED
                                                </span>
                                            </div>
                                        </article>
                                    </div>

                                    <div className="flex-1 rounded-[28px] bg-(--cd-surface) p-2">
                                        <article
                                            className="flex h-full flex-col justify-between rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-6 transition-colors duration-[160ms] hover:border-(--cd-ink)/[0.16] xl:p-8"
                                            style={{
                                                backgroundImage:
                                                    'var(--cd-wash)',
                                            }}
                                        >
                                            <div>
                                                <h3 className="font-figtree text-[clamp(20px,0.381vw+18.51px,24px)] font-medium leading-[1.25] tracking-[-0.02em] text-(--cd-ink)">
                                                    Presisi Waktu Milidetik
                                                </h3>
                                                <p className="mt-2 text-[16px] leading-[1.55] text-(--cd-muted)">
                                                    Mencatat stempel waktu mulai, validasi, hingga
                                                    selesai pada tabel{' '}
                                                    <code className="font-mono text-[14px] text-(--cd-ink)">
                                                        transaction_logs
                                                    </code>
                                                    .
                                                </p>
                                            </div>

                                            <div
                                                aria-hidden="true"
                                                className="mt-6 flex items-center justify-between rounded-[14px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-4 tabular-figures"
                                            >
                                                <span className="text-[14px] font-medium text-(--cd-muted)">
                                                    Jeda Simulasi Server
                                                </span>
                                                <span className="font-mono text-[14px] font-semibold text-(--cd-ink)">
                                                    3.000 ms
                                                </span>
                                            </div>
                                        </article>
                                    </div>
                                </div>
                            </div>
                        </RevealBlock>

                        <RevealBlock calmMode={calmMode} delay={160}>
                            <div className="mt-6 grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                                {[
                                    {
                                        title: 'Laravel & PHP 8',
                                        desc: 'Orkestrasi DB::transaction atomik serta pencatatan log di luar transaksi utama agar rollback tetap terekam.',
                                        chip: 'Application Layer',
                                        value: 'DB::transaction()',
                                    },
                                    {
                                        title: 'MySQL InnoDB Engine',
                                        desc: 'Pengendalian kunci tingkat baris dan pembacaan konsisten MVCC tanpa memblokir query SELECT biasa.',
                                        chip: 'Storage Engine',
                                        value: `Row v${versiSaatIni}`,
                                    },
                                    {
                                        title: 'React & Inertia.js',
                                        desc: 'Sinkronisasi langsung props lowongan, daftar pelamar, dan peringatan status tanpa reload penuh.',
                                        chip: 'Client Interface',
                                        value: 'Inertia Props',
                                    },
                                ].map((item) => (
                                    <div key={item.title} className="rounded-[28px] bg-(--cd-surface) p-2">
                                        <article
                                            className="flex h-full flex-col justify-between rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-6 transition-colors duration-[160ms] hover:border-(--cd-ink)/[0.16] xl:p-8"
                                            style={{
                                                backgroundImage:
                                                    'var(--cd-wash)',
                                            }}
                                        >
                                            <div>
                                                <h3 className="font-figtree text-[clamp(20px,0.381vw+18.51px,24px)] font-medium leading-[1.25] tracking-[-0.02em] text-(--cd-ink)">
                                                    {item.title}
                                                </h3>
                                                <p className="mt-2.5 text-[16px] leading-[1.55] text-(--cd-muted)">
                                                    {item.desc}
                                                </p>
                                            </div>

                                            <div
                                                aria-hidden="true"
                                                className="mt-6 flex items-center justify-between rounded-[14px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-4"
                                            >
                                                <span className="text-[13px] font-medium text-(--cd-muted)">
                                                    {item.chip}
                                                </span>
                                                <span className="rounded-full bg-(--cd-tint) px-2.5 py-0.5 font-mono text-[13px] font-medium tabular-figures text-(--cd-accent)">
                                                    {item.value}
                                                </span>
                                            </div>
                                        </article>
                                    </div>
                                ))}
                            </div>
                        </RevealBlock>
                    </div>
                </section>

                {/* ===============================================================
                 |  5. FAQ ACCORDION SECTION (Smooth CSS Grid Height Animation)
                 =============================================================== */}
                <section
                    id="faq"
                    className="scroll-mt-20 py-16 md:scroll-mt-24 md:py-20 lg:py-24"
                >
                    <div className="mx-auto max-w-[1200px] px-5 md:px-8 lg:px-0">
                        <RevealBlock calmMode={calmMode}>
                            <div className="mx-auto flex max-w-[760px] flex-col items-center text-center">
                                <PillLabel
                                    text="Pertanyaan Umum"
                                    icon={
                                        <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none">
                                            <path
                                                d="M6.2 6.2C6.5 5.2 7.3 4.7 8.2 4.7C9.4 4.7 10.2 5.4 10.2 6.4C10.2 7.3 9.5 7.8 8.7 8.2C8.2 8.5 8 8.9 8 9.5M8 11.6H8.01"
                                                stroke="currentColor"
                                                strokeWidth="1.6"
                                                strokeLinecap="round"
                                            />
                                        </svg>
                                    }
                                />

                                <h2 className="font-figtree mt-4 text-balance text-[clamp(28px,1.143vw+23.54px,40px)] font-medium leading-[1.15] tracking-[-0.025em] text-(--cd-ink)">
                                    Detail Teknis{' '}
                                    <span className="whitespace-nowrap text-(--cd-accent)">
                                        Pendaftaran Kandidat
                                    </span>
                                </h2>
                            </div>
                        </RevealBlock>

                        <RevealBlock calmMode={calmMode} delay={100}>
                            <div className="mx-auto mt-12 max-w-[800px] rounded-[28px] bg-(--cd-surface) p-2">
                                <div className="divide-y divide-(--cd-ink)/[0.08] overflow-hidden rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card)">
                                    {faqs.map((item, idx) => {
                                        const isOpenItem = openFaq === idx;
                                        const numStr = String(idx + 1).padStart(2, '0');
                                        const panelId = `faq-panel-${numStr}`;
                                        const buttonId = `faq-btn-${numStr}`;

                                        return (
                                            <div key={numStr} className="relative">
                                                {/* Animated 2px Primary Left Rail */}
                                                <span
                                                    aria-hidden="true"
                                                    className={`absolute inset-y-0 left-0 w-0.5 origin-top bg-(--cd-primary) transition-transform duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                                                        isOpenItem ? 'scale-y-100' : 'scale-y-0'
                                                    }`}
                                                />

                                                <button
                                                    ref={(el) => {
                                                        faqBtnRefs.current[idx] = el;
                                                    }}
                                                    id={buttonId}
                                                    type="button"
                                                    aria-expanded={isOpenItem}
                                                    aria-controls={panelId}
                                                    onClick={() =>
                                                        setOpenFaq(isOpenItem ? -1 : idx)
                                                    }
                                                    onKeyDown={(e) => handleFaqKeyDown(e, idx)}
                                                    className="group flex min-h-16 w-full items-center justify-between gap-4 px-5 py-[18px] text-left transition-colors duration-[160ms] hover:bg-(--cd-surface)/60 focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-(--cd-primary) sm:px-6 sm:py-5"
                                                >
                                                    <div className="flex items-baseline gap-6 sm:gap-10">
                                                        <span
                                                            className={`text-[14px] font-medium tabular-figures transition-colors duration-[320ms] ${
                                                                isOpenItem
                                                                    ? 'text-(--cd-accent)'
                                                                    : 'text-(--cd-muted)'
                                                            }`}
                                                        >
                                                            {numStr}
                                                        </span>
                                                        <span className="font-figtree text-balance text-[clamp(18px,0.19vw+17.3px,20px)] font-semibold leading-[1.3] tracking-[-0.01em] text-(--cd-ink)">
                                                            {item.q}
                                                        </span>
                                                    </div>

                                                    <span
                                                        className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full transition-colors duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                                                            isOpenItem
                                                                ? 'bg-(--cd-primary) text-white'
                                                                : 'bg-(--cd-surface) text-(--cd-ink) group-hover:bg-(--cd-card)'
                                                        }`}
                                                    >
                                                        <svg
                                                            className={`h-4 w-4 transition-transform duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                                                                isOpenItem ? 'rotate-[135deg]' : ''
                                                            }`}
                                                            viewBox="0 0 16 16"
                                                            fill="none"
                                                            aria-hidden="true"
                                                        >
                                                            <path
                                                                d="M8 3.5V12.5M3.5 8H12.5"
                                                                stroke="currentColor"
                                                                strokeWidth="1.75"
                                                                strokeLinecap="round"
                                                            />
                                                        </svg>
                                                    </span>
                                                </button>

                                                {/* Smooth Height + Opacity + 6px Rise Accordion Panel */}
                                                <div
                                                    id={panelId}
                                                    role="region"
                                                    aria-labelledby={buttonId}
                                                    className={`grid transition-[grid-template-rows] duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                                                        isOpenItem
                                                            ? 'grid-rows-[1fr]'
                                                            : 'grid-rows-[0fr]'
                                                    }`}
                                                >
                                                    <div className="overflow-hidden">
                                                        <div
                                                            className={`px-5 pb-6 transition-all duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] sm:pl-[84px] sm:pr-6 ${
                                                                isOpenItem
                                                                    ? 'translate-y-0 opacity-100'
                                                                    : 'translate-y-1.5 opacity-0'
                                                            }`}
                                                        >
                                                            <p className="max-w-[31.5em] text-pretty text-[16px] leading-[1.55] text-(--cd-muted)">
                                                                {item.a}
                                                            </p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        </RevealBlock>

                        <p className="mt-8 text-center text-[15px] text-(--cd-muted)">
                            Siap mengajukan lamaran pada sesi ini?{' '}
                            <Link
                                href={buildUrl('/flashsale')}
                                onClick={unlockRegistration}
                                className="group inline-flex h-11 items-center gap-1.5 font-medium text-(--cd-accent) hover:text-(--cd-accent-hover) hover:underline hover:underline-offset-4"
                            >
                                <span>Masuk ke Portal Pendaftaran</span>
                                <svg
                                    className="h-4 w-4 transition-transform duration-[160ms] group-hover:translate-x-1"
                                    viewBox="0 0 16 16"
                                    fill="none"
                                >
                                    <path
                                        d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12"
                                        stroke="currentColor"
                                        strokeWidth="1.6"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                    />
                                </svg>
                            </Link>
                        </p>
                    </div>
                </section>

                {/* ===============================================================
                 |  6. CLOSING CARD (Tanpa Monitor Server)
                 =============================================================== */}
                <section className="py-12 md:py-16">
                    <div className="mx-auto max-w-[1200px] px-5 md:px-8 lg:px-0">
                        <RevealBlock calmMode={calmMode}>
                            <div
                                className="cd-on-brand relative overflow-hidden rounded-[28px] px-4 py-10 text-center text-white sm:px-8 sm:py-12 lg:px-20 lg:py-[104px]"
                                style={{
                                    background: 'var(--cd-cta)',
                                    boxShadow: 'inset 0 0 0 1px var(--cd-cta-ring)',
                                }}
                            >
                                <KineticGridCanvas
                                    baseCellDesktop={64}
                                    baseCellTablet={56}
                                    baseCellMobile={48}
                                    fadeDownward={false}
                                    magnetRef={closingPrimaryBtnRef}
                                    calmMode={calmMode}
                                />

                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute left-1/2 top-1/2 h-[420px] w-[960px] -translate-x-1/2 -translate-y-1/2 rounded-full bg-(--cd-card)/[0.08] blur-3xl"
                                />

                                <div className="relative z-10 mx-auto flex max-w-[680px] flex-col items-center rounded-[28px] px-1 sm:bg-(--cd-cta-panel) sm:px-6 sm:py-6 sm:backdrop-blur-[10px]">
                                    <PillLabel
                                        onSky
                                        text={`Batch #${formattedReqId} · ${sisaInt} Kursi Tersedia`}
                                        icon={
                                            <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none">
                                                <path
                                                    d="M4 8.2L6.8 11L12 5.5"
                                                    stroke="currentColor"
                                                    strokeWidth="1.75"
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                />
                                            </svg>
                                        }
                                    />

                                    <h2 className="font-figtree mt-4 text-balance text-[clamp(28px,1.143vw+23.54px,40px)] font-medium leading-[1.15] tracking-[-0.025em] text-white">
                                        Amankan Posisi {judulLowongan} Anda Sekarang
                                    </h2>

                                    <p className="mt-4 max-w-[560px] text-pretty text-[clamp(16px,0.19vw+15.3px,18px)] leading-[1.5] tracking-[-0.005em] text-[#EDF4FF]">
                                        Pilih metode isolasi transaksi Strict 2PL atau Validasi OCC
                                        langsung pada portal pendaftaran BoundTech HRIS.
                                    </p>

                                    <div className="my-10 flex w-full max-w-[400px] flex-col items-center justify-center gap-3 sm:max-w-none sm:flex-row">
                                        <PrimaryPillButton
                                            buttonRef={closingPrimaryBtnRef}
                                            href={buildUrl('/flashsale')}
                                            onClick={unlockRegistration}
                                            onSky
                                            className="w-full sm:w-auto"
                                        >
                                            Masuk ke Portal Pendaftaran
                                        </PrimaryPillButton>

                                        <a
                                            href="#arsitektur"
                                            onClick={(e) => smoothScrollToTarget(e, '#arsitektur')}
                                            className="inline-flex h-12 w-full items-center justify-center rounded-full bg-(--cd-card) px-6 text-[15px] font-medium leading-[1.2] text-(--cd-ink) transition-colors duration-[160ms] hover:bg-(--cd-surface) sm:w-auto"
                                        >
                                            Lihat Alur Transaksi
                                        </a>
                                    </div>

                                    <div className="flex flex-wrap items-center justify-center gap-x-6 gap-y-2 text-[14px] font-medium text-white">
                                        <span className="inline-flex items-center gap-2">
                                            <span className="flex h-4 w-4 items-center justify-center rounded-full bg-(--cd-card) text-[11px] font-semibold text-(--cd-accent)">
                                                ✓
                                            </span>
                                            Isolasi Transaksi ACID
                                        </span>
                                        <span className="inline-flex items-center gap-2">
                                            <span className="flex h-4 w-4 items-center justify-center rounded-full bg-(--cd-card) text-[11px] font-semibold text-(--cd-accent)">
                                                ✓
                                            </span>
                                            Konfirmasi Komit Instan
                                        </span>
                                        <span className="inline-flex items-center gap-2">
                                            <span className="flex h-4 w-4 items-center justify-center rounded-full bg-(--cd-card) text-[11px] font-semibold text-(--cd-accent)">
                                                ✓
                                            </span>
                                            Audit Log Waktu Nyata
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </RevealBlock>
                    </div>
                </section>
            </main>

            {/* ===============================================================
             |  7. CLEARDAY FOOTER WITH HORIZON-CLIPPED BRAND WORDMARK
             =============================================================== */}
            <footer className="overflow-hidden bg-(--cd-bg) pt-14 md:pt-[72px] lg:pt-20">
                <div className="mx-auto max-w-[1200px] px-5 md:px-8 lg:px-0">
                    <div className="grid grid-cols-1 gap-10 md:grid-cols-12">
                        <div className="md:col-span-4">
                            <a
                                href="#top"
                                onClick={(e) => smoothScrollToTarget(e, '#top')}
                                aria-label="BoundTech Beranda"
                                className="inline-flex h-11 w-11 items-center justify-center rounded-full"
                            >
                                <BrandRingMark size={28} variant="blue" />
                            </a>
                            <p className="mt-2 max-w-[280px] text-[13px] leading-[1.4] text-(--cd-muted)">
                                Sistem rekrutmen berkonkurensi tinggi BoundTech dengan isolasi
                                transaksi basis data terverifikasi.
                            </p>
                        </div>

                        <div className="grid grid-cols-2 gap-8 sm:grid-cols-3 md:col-span-6 md:col-start-7">
                            <div>
                                <p className="text-[14px] font-medium text-(--cd-ink)">Portal</p>
                                <ul className="mt-3 space-y-1">
                                    <li>
                                        <Link
                                            href={buildUrl('/flashsale')}
                                            onClick={unlockRegistration}
                                            className="inline-flex h-11 items-center text-[16px] text-(--cd-muted) transition-colors hover:text-(--cd-ink) hover:underline hover:underline-offset-4"
                                        >
                                            Ajukan Lamaran
                                        </Link>
                                    </li>
                                    <li>
                                        <a
                                            href="#jaminan"
                                            onClick={(e) => smoothScrollToTarget(e, '#jaminan')}
                                            className="inline-flex h-11 items-center text-[16px] text-(--cd-muted) transition-colors hover:text-(--cd-ink) hover:underline hover:underline-offset-4"
                                        >
                                            Jaminan Kuota
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <div>
                                <p className="text-[14px] font-medium text-(--cd-ink)">Arsitektur</p>
                                <ul className="mt-3 space-y-1">
                                    <li>
                                        <a
                                            href="#arsitektur"
                                            onClick={(e) => smoothScrollToTarget(e, '#arsitektur')}
                                            className="inline-flex h-11 items-center text-[16px] text-(--cd-muted) transition-colors hover:text-(--cd-ink) hover:underline hover:underline-offset-4"
                                        >
                                            Diagram Alur
                                        </a>
                                    </li>
                                    <li>
                                        <a
                                            href="#fitur"
                                            onClick={(e) => smoothScrollToTarget(e, '#fitur')}
                                            className="inline-flex h-11 items-center text-[16px] text-(--cd-muted) transition-colors hover:text-(--cd-ink) hover:underline hover:underline-offset-4"
                                        >
                                            Strict 2PL &amp; OCC
                                        </a>
                                    </li>
                                </ul>
                            </div>

                            <div>
                                <p className="text-[14px] font-medium text-(--cd-ink)">Informasi</p>
                                <ul className="mt-3 space-y-1">
                                    <li>
                                        <a
                                            href="#jaminan"
                                            onClick={(e) => smoothScrollToTarget(e, '#jaminan')}
                                            className="inline-flex h-11 items-center text-[16px] text-(--cd-muted) transition-colors hover:text-(--cd-ink) hover:underline hover:underline-offset-4"
                                        >
                                            Standar Sistem
                                        </a>
                                    </li>
                                    <li>
                                        <a
                                            href="#faq"
                                            onClick={(e) => smoothScrollToTarget(e, '#faq')}
                                            className="inline-flex h-11 items-center text-[16px] text-(--cd-muted) transition-colors hover:text-(--cd-ink) hover:underline hover:underline-offset-4"
                                        >
                                            Pertanyaan Umum
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div className="mt-12 flex flex-col items-center justify-between gap-4 border-t border-(--cd-ink)/[0.08] pt-6 text-[13px] text-(--cd-muted) sm:flex-row">
                        <span>© 2026 BoundTech Engineering</span>
                        <span className="tabular-figures">
                            Lowongan #{formattedReqId} · {wibTime} WIB
                        </span>
                        <a
                            href="#top"
                            onClick={(e) => smoothScrollToTarget(e, '#top')}
                            className="group inline-flex h-11 items-center gap-1.5 text-[15px] font-medium text-(--cd-accent) hover:text-(--cd-accent-hover) hover:underline hover:underline-offset-4"
                        >
                            <span>Kembali ke Atas</span>
                            <svg
                                className="h-4 w-4 transition-transform duration-[160ms] group-hover:-translate-y-0.5"
                                viewBox="0 0 16 16"
                                fill="none"
                            >
                                <path
                                    d="M8 12.5V3.5M8 3.5L4 7.5M8 3.5L12 7.5"
                                    stroke="currentColor"
                                    strokeWidth="1.6"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                />
                            </svg>
                        </a>
                    </div>
                </div>

                {/* Giant Sky-Clipped Brand Wordmark */}
                <div
                    aria-hidden="true"
                    className="mt-12 flex select-none justify-center overflow-hidden md:mt-16"
                >
                    <span
                        className={`font-figtree block whitespace-nowrap text-center text-[22vw] font-medium leading-[0.82] tracking-[-0.05em] md:text-[20vw] lg:text-[min(22vw,310px)] ${
                            calmMode ? '' : 'clearday-word-drift'
                        }`}
                        style={{
                            marginBottom: '-0.13em',
                            backgroundImage:
                                'linear-gradient(180deg, #1552C8 0%, #1B63D6 52%, #7EB6F6 82%, #DCEBFD 100%)',
                            WebkitBackgroundClip: 'text',
                            backgroundClip: 'text',
                            WebkitTextFillColor: 'transparent',
                            color: '#1B63D6',
                        }}
                    >
                        BoundTech
                    </span>
                </div>
            </footer>
        </div>
    );
}