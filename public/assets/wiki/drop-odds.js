/*
 * Aragon wiki drop odds, a copy of App\Services\Wiki\DropOdds (PHP). Keep both in step; the shared cases in
 * tests/Unit/drop-odds-cases.json run against each (vendor/bin/phpunit, node tests/Unit/drop-odds.test.mjs).
 *
 * Page use: any element with [data-odds] (data-rule, data-kind, data-chance, data-rare, data-bond) gets its
 * text set to the odds at the drop rate typed into [data-droprate-input]. The value is kept in localStorage.
 */
(function (root) {
    'use strict';

    function scaled(chance, rate) {
        return rate > 0 ? Math.floor(chance / (rate / 100 + 1)) : chance;
    }

    function adjusted(chance, rate) {
        return rate > 0 ? scaled(chance, rate) + 1 : chance;
    }

    /** "1 in N" as N; null = every kill. */
    function oneIn(rule, kind, chance, rare, bond, dropRate) {
        if (kind === 'always' || chance <= 0) return null;
        if (kind === 'extra') return chance + 1;
        var rate = Math.max(0, dropRate || 0);

        if (rule === 'elite') {
            return Math.max(2, rare ? adjusted(chance, rate) : chance) + 1;
        }

        var effective = rule === 'none' ? 0 : (rule === 'bondsOnly' ? (bond ? rate : 0) : rate);
        if (rule !== 'none' && (rule !== 'bondsOnly' || bond) && scaled(chance, effective) <= 1) {
            return null;
        }
        return adjusted(chance, effective) + 1;
    }

    function format(n) {
        return n === null ? 'Always' : '1/' + n.toLocaleString('en-US');
    }

    // Rarity band, as DropOdds::rarity (PHP): colours the odds cell.
    function rarity(n) {
        if (n === null) return 'always';
        if (n <= 25) return 'common';
        if (n <= 99) return 'uncommon';
        if (n <= 999) return 'rare';
        return 'very-rare';
    }

    var api = { oneIn: oneIn, format: format, rarity: rarity };
    var BANDS = ['always', 'common', 'uncommon', 'rare', 'very-rare'];
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
        return;
    }
    root.AragonDropOdds = api;

    var KEY = 'aragon-wiki-droprate';

    function update(rate) {
        document.querySelectorAll('[data-odds]').forEach(function (el) {
            var d = el.dataset;
            var n = oneIn(d.rule, d.kind, parseInt(d.chance, 10), d.rare === '1', d.bond === '1', rate);
            el.textContent = format(n);
            BANDS.forEach(function (b) { el.classList.toggle('is-' + b, b === rarity(n)); });
            el.classList.toggle('is-boosted', rate > 0 && el.textContent !== el.dataset.base);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var inputs = document.querySelectorAll('[data-droprate-input]');
        if (!inputs.length) return;
        var saved = parseInt(localStorage.getItem(KEY) || '0', 10) || 0;
        inputs.forEach(function (input) {
            input.value = saved;
            input.addEventListener('input', function () {
                var rate = Math.max(0, Math.min(10000, parseInt(input.value, 10) || 0));
                try { localStorage.setItem(KEY, String(rate)); } catch (e) {}
                inputs.forEach(function (other) { if (other !== input) other.value = rate; });
                update(rate);
            });
        });
        update(saved);
    });
})(this);
