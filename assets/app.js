(function () {
    // Confirm before delete
    document.querySelectorAll('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
    });

    // Client-side validation (the server validates again)
    document.querySelectorAll('form[data-validate]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var bad = false;
            f.querySelectorAll('input,select,textarea').forEach(function (el) {
                if (el.offsetParent === null) return; // hidden fields are skipped
                var ok = el.checkValidity();
                el.classList.toggle('bad', !ok);
                if (!ok) bad = true;
            });
            if (bad) { e.preventDefault(); var first = f.querySelector('.bad'); if (first) first.focus(); }
        });
    });

    // Register: show barangay only for BHW, filter facility list by role
    var role = document.getElementById('role');
    if (role) {
        var wrap = document.getElementById('brgyWrap');
        var fac = document.querySelector('select[name=fac_id]');
        var sync = function () {
            var bhw = role.value === 'BHW';
            wrap.classList.toggle('hidden', !bhw);
            var need = role.value === 'Hospital Staff' ? 'Hospital' : 'RHU';
            Array.prototype.forEach.call(fac.options, function (o) {
                if (!o.value) return;
                o.hidden = o.dataset.type !== need;
                if (o.hidden && o.selected) fac.value = '';
            });
        };
        role.addEventListener('change', sync); sync();
    }

    // Discharge form: add/remove medicines and live risk level
    var meds = document.getElementById('meds');
    if (meds) {
        var form = document.getElementById('dischForm');
        var rules = JSON.parse(form.dataset.rules);
        var out = document.getElementById('riskOut');
        var calc = function () {
            var n = 0;
            meds.querySelectorAll('.med').forEach(function (r) { if (r.querySelector('input').value.trim()) n++; });
            var f = (form.prior.checked ? 1 : 0) + (form.emerg.checked ? 1 : 0) + (n >= 5 ? 1 : 0);
            var lvl = 'Low';
            rules.forEach(function (r) { if (f >= r.min && f <= r.max) lvl = r.level; });
            out.textContent = lvl + ' (' + f + ' factor' + (f === 1 ? '' : 's') + ')';
            out.className = 'pill ' + lvl.toLowerCase();
        };
        document.getElementById('addMed').addEventListener('click', function () {
            var c = meds.querySelector('.med').cloneNode(true);
            c.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            meds.appendChild(c); calc();
        });
        meds.addEventListener('click', function (e) {
            if (e.target.classList.contains('rm')) {
                if (meds.querySelectorAll('.med').length > 1) e.target.closest('.med').remove();
                calc();
            }
        });
        form.addEventListener('input', calc); form.addEventListener('change', calc); calc();
    }

    // Visit form: show tracing box only when consult was missed
    var vf = document.getElementById('visitForm');
    if (vf) {
        var box = document.getElementById('traceBox');
        var t = function () { box.classList.toggle('hidden', vf.consult.value !== 'N'); };
        vf.addEventListener('change', t); t();
    }

    // Show/hide password buttons
    document.querySelectorAll('[data-eye]').forEach(function (b) {
        b.addEventListener('click', function () {
            var i = b.parentNode.querySelector('input');
            i.type = i.type === 'password' ? 'text' : 'password';
        });
    });

    // Step-by-step forms (registration, patient form): one <form>, several <section data-step>
    document.querySelectorAll('form[data-wizard]').forEach(function (f) {
        var steps = f.querySelectorAll('[data-step]');
        var marks = f.querySelectorAll('.stepper .step');
        var back = f.querySelector('[data-back]'), next = f.querySelector('[data-next]');
        var submit = f.querySelector('[data-submit]'), cancel = f.querySelector('[data-cancel]');
        var line = document.querySelector('[data-stepline]');
        var cur = 0;
        function show(n) {
            cur = n;
            steps.forEach(function (s, i) { s.classList.toggle('hidden', i !== n); });
            marks.forEach(function (m, i) {
                m.classList.toggle('done', i < n); m.classList.toggle('on', i === n);
                m.querySelector('i').innerHTML = i < n ? '&#10003;' : (i + 1);
            });
            back.classList.toggle('hidden', n === 0); cancel.classList.toggle('hidden', n !== 0);
            next.classList.toggle('hidden', n === steps.length - 1);
            submit.classList.toggle('hidden', n !== steps.length - 1);
            if (line) line.innerHTML = steps[n].dataset.title || '';
        }
        function stepOk() {
            var ok = true;
            steps[cur].querySelectorAll('input,select,textarea').forEach(function (el) {
                if (el.offsetParent === null) return;
                var v = el.checkValidity(); el.classList.toggle('bad', !v);
                if (!v && ok) { ok = false; el.focus(); }
            });
            return ok;
        }
        next.addEventListener('click', function () { if (stepOk()) show(cur + 1); });
        back.addEventListener('click', function () { show(cur - 1); });
        f.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && cur < steps.length - 1) { e.preventDefault(); next.click(); }
        });
        show(0);
    });

    // Visit list tabs (All / Overdue / Today / This week)
    document.querySelectorAll('[data-tabs]').forEach(function (box) {
        var rows = document.querySelectorAll('tr[data-buckets]');
        var empty = document.querySelector('tr[data-empty]');
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-tab]'); if (!b) return;
            box.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
            var shown = 0;
            rows.forEach(function (r) {
                var show = r.dataset.buckets.split(' ').indexOf(b.dataset.tab) > -1;
                r.classList.toggle('hidden', !show); if (show) shown++;
            });
            if (empty) empty.classList.toggle('hidden', shown > 0);
        });
    });

    // Live table search box (admin users)
    document.querySelectorAll('[data-filter]').forEach(function (inp) {
        inp.addEventListener('input', function () {
            var q = inp.value.toLowerCase();
            document.querySelectorAll('#' + inp.dataset.filter + ' tbody tr').forEach(function (r) {
                r.classList.toggle('hidden', r.textContent.toLowerCase().indexOf(q) === -1);
            });
        });
    });
})();
