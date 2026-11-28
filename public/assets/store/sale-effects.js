/* Store sale banner: countdown and the theme's falling effect (docs/discounts-plan.md, section 5).
   No dependencies. The effect is off when the visitor asks for reduced motion, and only runs while the banner
   is on screen and the tab is visible. */
(function () {
    'use strict';

    function pad(n) { return n < 10 ? '0' + n : String(n); }

    function startCountdown(el) {
        var ends = Date.parse(el.getAttribute('data-ends'));
        if (isNaN(ends)) { return; }
        var units = {};
        el.querySelectorAll('[data-unit]').forEach(function (u) { units[u.getAttribute('data-unit')] = u; });

        function tick() {
            var left = Math.max(0, Math.floor((ends - Date.now()) / 1000));
            units.d && (units.d.textContent = Math.floor(left / 86400));
            units.h && (units.h.textContent = pad(Math.floor(left / 3600) % 24));
            units.m && (units.m.textContent = pad(Math.floor(left / 60) % 60));
            units.s && (units.s.textContent = pad(left % 60));
            if (left === 0) {
                el.classList.add('is-over');
                clearInterval(timer);
            }
        }
        var timer = setInterval(tick, 1000);
        tick();
    }

    var PALETTES = {
        snow: ['#ffffff', '#e6f3ff', '#cfe8ff'],
        leaves: ['#f08a24', '#c2410c', '#eab308', '#9a3412'],
        confetti: null, // theme colours
        embers: ['#ffb347', '#ff7a18', '#ffd27a']
    };

    function startEffect(banner) {
        var kind = banner.getAttribute('data-effect');
        var canvas = banner.querySelector('canvas.sale-effect');
        if (!kind || !canvas || !canvas.getContext || !(kind in PALETTES)) { return; }
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }

        var ctx = canvas.getContext('2d');
        var styles = getComputedStyle(document.documentElement);
        var palette = PALETTES[kind] || [
            styles.getPropertyValue('--sale-accent').trim() || '#e2b65c',
            styles.getPropertyValue('--sale-accent2').trim() || '#c41e3a',
            '#ffffff'
        ];
        var w = 0, h = 0, ratio = Math.min(window.devicePixelRatio || 1, 2);
        var parts = [];
        var running = false, onScreen = true, frame = null;

        function resize() {
            w = banner.clientWidth; h = banner.clientHeight;
            canvas.width = Math.round(w * ratio); canvas.height = Math.round(h * ratio);
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            var count = Math.round(Math.min(70, Math.max(18, w / 18)));
            while (parts.length < count) { parts.push(spawn(true)); }
            parts.length = count;
        }

        function rnd(a, b) { return a + Math.random() * (b - a); }

        function spawn(anywhere) {
            var rising = kind === 'embers';
            return {
                x: rnd(0, w),
                y: anywhere ? rnd(0, h) : (rising ? h + 5 : -10),
                r: kind === 'snow' ? rnd(1, 3) : kind === 'embers' ? rnd(1, 2.4) : rnd(3, 6),
                vy: rising ? -rnd(0.3, 0.9) : rnd(0.3, kind === 'snow' ? 0.9 : 1.2),
                vx: rnd(-0.3, 0.3),
                a: rnd(0, Math.PI * 2),
                va: rnd(-0.05, 0.05),
                sway: rnd(0.5, 1.5),
                c: palette[Math.floor(Math.random() * palette.length)],
                o: rnd(0.45, 0.95)
            };
        }

        function draw() {
            ctx.clearRect(0, 0, w, h);
            for (var i = 0; i < parts.length; i++) {
                var p = parts[i];
                p.a += p.va;
                p.x += p.vx + Math.sin(p.a) * 0.3 * p.sway;
                p.y += p.vy;
                if (p.y > h + 12 || p.y < -14 || p.x < -14 || p.x > w + 14) { parts[i] = spawn(false); continue; }
                ctx.globalAlpha = kind === 'embers' ? p.o * Math.max(0, p.y / h) : p.o;
                ctx.fillStyle = p.c;
                if (kind === 'snow' || kind === 'embers') {
                    ctx.beginPath(); ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2); ctx.fill();
                } else {
                    ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.a);
                    if (kind === 'leaves') { ctx.beginPath(); ctx.ellipse(0, 0, p.r, p.r / 2.2, 0, 0, Math.PI * 2); ctx.fill(); }
                    else { ctx.fillRect(-p.r / 2, -p.r / 4, p.r, p.r / 2); }
                    ctx.restore();
                }
            }
            ctx.globalAlpha = 1;
            frame = requestAnimationFrame(draw);
        }

        function update() {
            var want = onScreen && !document.hidden;
            if (want && !running) { running = true; frame = requestAnimationFrame(draw); }
            else if (!want && running) { running = false; cancelAnimationFrame(frame); }
        }

        resize();
        window.addEventListener('resize', resize);
        document.addEventListener('visibilitychange', update);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (entries) { onScreen = entries[0].isIntersecting; update(); }).observe(banner);
        }
        update();
    }

    function init() {
        document.querySelectorAll('.sale-countdown[data-ends]').forEach(startCountdown);
        document.querySelectorAll('.sale-banner[data-effect]').forEach(startEffect);
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
