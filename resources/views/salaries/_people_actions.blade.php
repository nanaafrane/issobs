{{--
    The action bar under a list on the Salary payments page (App\Support\SalaryActions): everything
    the Master, Bank, MoMo, hold and top-up tables of the Transactions pages did.

    Only the buttons that fit the ticked guards show, three at most (Delete is apart, under "More").
    Guards in different states are ticked together? A pill per state chooses which ones to act on.

    Script only: the page's own script calls SpActions.setup() once and .loaded() / .painted() after it
    draws. Needs $can (SalaryActions::can). The bar is #spActBar, in the modal's footer.
--}}
<style>
    #spActBar { display: block; border-top: 1px solid #e5e7eb; padding: .6rem 1.25rem; background: var(--bs-body-bg, #fff); }
    #spActBar .sa-row { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem .6rem; }
    #spActBar .sa-pill { border: 1px solid #d1d5db; background: #fff; border-radius: 999px; padding: .15rem .7rem; font-size: .8rem; color: #374151; }
    #spActBar .sa-pill[aria-pressed="true"] { background: #111827; border-color: #111827; color: #fff; }
    #spActBar .sa-btns { margin-left: auto; display: flex; flex-wrap: wrap; gap: .4rem; }
    #spActBar .sa-funds { font-size: .8rem; color: #4b5563; margin-top: .35rem; }
    #spActBar .sa-funds .over { color: #b42318; font-weight: 600; }
    #spActBar .sa-panel { border: 1px solid #e5e7eb; border-radius: .6rem; padding: .7rem .85rem; margin-top: .5rem; background: #f9fafb; }
    #spActBar .sa-amounts { max-height: 11rem; overflow: auto; }
    #spActBar .sa-amounts label { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .15rem 0; font-size: .85rem; }
    #spActBar .sa-amounts input { max-width: 9rem; text-align: right; }
    #spPeopleModal .sp-chip { display: inline-block; border-radius: 999px; padding: .05rem .5rem; font-size: .7rem; font-weight: 600; white-space: nowrap; }
    #spPeopleModal .sp-chip-pay { background: #eef2f6; color: #475467; }
    #spPeopleModal .sp-chip-budget { background: #fef3c7; color: #92400e; }
    #spPeopleModal .sp-chip-saved, #spPeopleModal .sp-chip-topup { background: #e0e7ff; color: #3730a3; }
    #spPeopleModal .sp-chip-confirmed, #spPeopleModal .sp-chip-paid, #spPeopleModal .sp-chip-topup_paid { background: #dcfce7; color: #166534; }
    #spPeopleModal .sp-chip-held { background: #ffedd5; color: #9a3412; }
    #spPeopleModal #spPeopleTable thead th { position: sticky; top: 0; z-index: 2; background: var(--bs-body-bg, #fff); }
    #spPeopleModal #spPeopleTable tfoot td { position: sticky; bottom: 0; z-index: 1; background: #f8f9fa; }
    #spPeopleModal tr.sp-on td { background: #eef2ff !important; --bs-table-bg-type: #eef2ff; }
</style>
<script>
window.SpActions = (function () {
    var can = @json($can);
    var url = @json(route('salary-payments.people.act')), token = @json(csrf_token());
    // Every action: the states it applies to, and how it asks. The server checks all of it again.
    var ACTS = @json(\App\Support\SalaryActions::ACTS);
    var STATES = [
        ['pay', 'to pay', ['save', 'budget', 'hold'], ['delete']],
        ['listed', 'on the pay list', ['openlist', 'unlist', 'hold'], ['delete']],
        ['held', 'on hold', ['main'], ['delete']],
        ['paid', 'paid', ['unapprove', 'topup'], []],
        ['topup', 'top-ups to pay', ['topup_pay', 'topup_reverse'], ['topup_delete']],
        ['topup_paid', 'top-ups paid', ['topup_reverse'], []]
    ];
    var LOOK = {
        save: ['Save to pay list', 'btn-success', 'bx-list-plus'], budget: ['Save to budget', 'btn-outline-primary', 'bx-calculator'],
        openlist: ['Open the pay list', 'btn-success', 'bx-list-check'], unlist: ['Take off the list', 'btn-outline-secondary', 'bx-list-minus'],
        hold: ['Hold', 'btn-outline-warning', 'bx-pause-circle'], main: ['Move to main', 'btn-success', 'bx-undo'],
        unapprove: ['Unapprove', 'btn-outline-danger', 'bx-revision'], topup: ['Add top-up', 'btn-success', 'bx-plus-circle'],
        topup_pay: ['Pay top-up', 'btn-success', 'bx-check-circle'], topup_reverse: ['Reverse top-up', 'btn-outline-secondary', 'bx-undo'],
        topup_delete: ['Delete top-up', 'btn-danger', 'bx-trash'], 'delete': ['Delete salary', 'btn-danger', 'bx-trash']
    };
    // Shown above the confirm button. {n} guards, {sum} amount.
    var ASK = {
        hold: 'Put {n} on hold? They are not paid until moved back to main.',
        main: 'Move {n} back to main? They can then be paid.',
        unlist: 'Take {n} off the pay list? They stay to be paid.',
        unapprove: 'Unapprove {n} · GH₵ {sum}? The money goes back on the account it came from and they are to be paid again.',
        topup: 'Top-up for {n}, paid by MoMo.',
        topup_pay: 'Pay {n} · GH₵ {sum} now? The money leaves the MoMo or bank salary funds.',
        topup_reverse: 'Reverse {n} · GH₵ {sum}? If paid, the money goes back.',
        topup_delete: 'Delete {n}? This cannot be undone.',
        'delete': 'Delete the salary of {n} · GH₵ {sum}? This cannot be undone. Paid salaries are never deleted.'
    };
    var bar, opt, people = [], funds = {}, ticks = new Map(), group = null, panel = null, msg = null, busy = false, dirty = false;
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); };
    var fmt = function (n) { return Number(n || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
    var key = function (p) { return p.kind + ':' + p.id; };
    var sum = function (l) { return l.reduce(function (a, p) { return a + Number(p.to_pay || 0); }, 0); };
    var any = Object.keys(can).some(function (k) { return can[k]; });
    var allowed = function (a) { return a === 'openlist' || can[a]; };
    var stateOf = function (s) { return STATES.filter(function (x) { return x[0] === s; })[0]; };
    // A guard this user can do nothing with has no tick box.
    var usable = function (p) { var s = stateOf(p.state); return !!s && s[2].concat(s[3]).some(function (a) { return a !== 'openlist' && can[a]; }); };
    var picked = function () { return Array.from(ticks.values()); };
    var inGroup = function () { return picked().filter(function (p) { return p.state === group; }); };

    /** Money of the ticked "to pay" guards against what is free, per channel. */
    function fit(list) {
        var out = [];
        Object.keys(funds).forEach(function (ch) {
            var mine = list.filter(function (p) { return p.channel === ch; });
            if (!mine.length) { return; }
            var s = Math.round(sum(mine) * 100) / 100, f = funds[ch];
            out.push({f: f, n: mine.length, sum: s, after: Math.round((f.free - s) * 100) / 100, over: !f.ok || s - f.free > 0.004});
        });
        return out;
    }

    function draw() {
        if (!bar) { return; }
        var all = picked(), html = '';
        if (msg) {
            html += '<div class="alert alert-' + ({success: 'success', warning: 'warning'}[msg.level] || 'danger') + ' py-2 mb-2 small d-flex align-items-start gap-2" role="status"><span class="flex-grow-1">' + esc(msg.message)
                + '</span><button type="button" class="btn-close" style="font-size:.65rem" data-sa="closemsg" aria-label="Close"></button></div>';
        }
        if (!all.length) {
            var room = can.save && Object.keys(funds).some(function (c) { return funds[c].ok && funds[c].free > 0.004; });
            html += '<div class="sa-row small text-muted"><span>' + (any ? 'Tick guards to save them to the pay list, hold, unapprove or top up.' : 'View only.') + '</span>'
                + (room ? '<span class="sa-btns"><button type="button" class="btn btn-sm btn-outline-secondary" data-sa="fill" title="Tick guards still to pay in this list, pay-first ones first, until the free funds are used">Fill to funds</button></span>' : '') + '</div>';
            bar.innerHTML = html;
            return;
        }
        var groups = STATES.filter(function (s) { return all.some(function (p) { return p.state === s[0]; }); });
        if (!groups.some(function (s) { return s[0] === group; })) { group = groups[0][0]; panel = null; }
        var list = inGroup(), st = stateOf(group), hidden = all.filter(function (p) { return !opt.shown(p); }).length;

        html += '<div class="sa-row"><span><strong>' + all.length + '</strong> ticked · GH₵ <strong>' + fmt(sum(all)) + '</strong></span>'
            + (hidden ? '<span class="small text-warning-emphasis">' + hidden + ' not in the list as filtered</span>' : '')
            + '<a href="#" class="small" data-sa="clear">Clear</a>';
        if (groups.length > 1) {
            html += '<span class="small text-muted ms-2">Act on:</span>' + groups.map(function (s) {
                var n = all.filter(function (p) { return p.state === s[0]; }).length;
                return '<button type="button" class="sa-pill" data-sa="group" data-g="' + s[0] + '" aria-pressed="' + (s[0] === group) + '">' + n + ' ' + s[1] + '</button>';
            }).join('');
        } else { html += '<span class="small text-muted">' + st[1] + '</span>'; }
        html += '<span class="sa-btns">' + st[2].filter(allowed).map(function (a) {
            if (a === 'openlist') {
                var runs = list.map(function (p) { return p.list_run; }).filter(function (r, i, x) { return x.indexOf(r) === i; });
                return runs.map(function (r) { return '<a class="btn btn-sm ' + LOOK[a][1] + '" href="' + opt.listUrl.replace('__RUN__', r) + '"><i class="bx ' + LOOK[a][2] + '"></i> ' + LOOK[a][0] + '</a>'; }).slice(0, 2).join('');
            }
            return button(a, list.length);
        }).join('');
        var more = st[3].filter(allowed);
        if (more.length) {
            html += '<span class="dropup"><button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">More</button><ul class="dropdown-menu dropdown-menu-end">'
                + more.map(function (a) { return '<li><button type="button" class="dropdown-item text-danger" data-sa="act" data-a="' + a + '"><i class="bx ' + LOOK[a][2] + ' me-1"></i> ' + LOOK[a][0] + ' (' + list.length + ')</button></li>'; }).join('') + '</ul></span>';
        }
        html += '</span></div>';

        if (group === 'pay' && can.save && !panel) {
            var over = false;
            html += '<div class="sa-funds">' + fit(list).map(function (x) {
                over = over || x.over;
                if (!x.f.ok) { return '<div class="over"><i class="bx bx-error-circle"></i> ' + x.f.label + ': no funds yet for ' + x.n + ' (GH₵ ' + fmt(x.sum) + '). Save to budget, or ' + (x.f.fund_url ? '<a href="' + esc(x.f.fund_url) + '">fund ' + x.f.label + ' salaries</a>' : 'have ' + x.f.label + ' salaries funded') + '.</div>'; }
                return '<div class="' + (x.over ? 'over' : '') + '">' + x.f.label + ': ' + x.n + ' · GH₵ ' + fmt(x.sum) + ' of ' + fmt(x.f.free) + ' free · '
                    + (x.over ? 'over by ' + fmt(-x.after) + ', untick some or add funds' : fmt(x.after) + ' left after saving') + '</div>';
            }).join('') + '</div>';
            if (over && opt.canDecide) {
                html += '<input type="text" id="saOver" class="form-control form-control-sm mt-1" maxlength="255" style="max-width:26rem" placeholder="Reason to save beyond the funds (at least 5 letters)" aria-label="Reason to save beyond the funds">';
            }
        }
        if (panel) { html += panelHtml(list); }
        bar.innerHTML = html;
        var first = bar.querySelector('.sa-panel input');
        if (first) { first.focus(); }
    }
    function button(a, n) {
        return '<button type="button" class="btn btn-sm ' + LOOK[a][1] + '" data-sa="act" data-a="' + a + '"' + (busy ? ' disabled' : '') + '><i class="bx ' + LOOK[a][2] + '"></i> ' + LOOK[a][0] + ' (' + n + ')</button>';
    }
    function panelHtml(list) {
        var noun = panel.indexOf('topup_') === 0 ? ' top-up' + (list.length === 1 ? '' : 's') : ' guard' + (list.length === 1 ? '' : 's');
        var h = '<form class="sa-panel" data-a="' + panel + '"><div class="mb-2">' + ASK[panel].replace('{n}', '<strong>' + list.length + noun + '</strong>').replace('{sum}', fmt(sum(list))) + '</div>';
        if (panel === 'topup') {
            h += '<div class="sa-amounts mb-2">' + list.map(function (p) {
                return '<label><span>' + esc(p.name) + ' <span class="text-muted small">' + esc(p.office) + '</span></span><input type="number" step="0.01" min="0.01" class="form-control form-control-sm" data-id="' + p.id + '" placeholder="Amount" required></label>';
            }).join('') + '</div>';
        }
        if (panel === 'hold') { h += '<input type="text" name="reason" class="form-control form-control-sm mb-2" maxlength="255" placeholder="Reason for the hold (shown on the list)" aria-label="Reason for the hold">'; }
        if (panel === 'unapprove') { h += '<input type="text" name="reason" class="form-control form-control-sm mb-2" minlength="5" maxlength="255" required placeholder="Note: why unapprove?" aria-label="Note: why unapprove?">'; }
        if (panel === 'topup') { h += '<input type="text" name="reason" class="form-control form-control-sm mb-2" maxlength="255" required placeholder="Reason for the top-up" aria-label="Reason for the top-up">'; }
        return h + '<button type="submit" class="btn btn-sm ' + LOOK[panel][1].replace('outline-', '') + '"' + (busy ? ' disabled' : '') + '>' + (busy ? 'Working…' : LOOK[panel][0] + ' (' + list.length + ')') + '</button>'
            + ' <button type="button" class="btn btn-sm btn-link" data-sa="cancel">Cancel</button></form>';
    }

    function send(a, extra) {
        var list = inGroup().filter(function (p) { return ACTS[a].indexOf(p.state) >= 0; });
        if (busy || !list.length) { return; }
        busy = true;
        bar.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
        fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest'},
            body: JSON.stringify(Object.assign({act: a, ids: list.map(function (p) { return p.id; }).join(',')}, extra || {}))
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (d) {
                if (r.status === 419) { return {level: 'error', message: 'You were signed out, or this page is too old. Reload it and try again. Nothing was changed.'}; }
                return {level: r.ok ? d.level : 'error', message: d.message || 'It did not work (error ' + r.status + '). Reload the page to see what was done.'};
            });
        }).catch(function () {
            return {level: 'error', message: 'No answer from the server. Reload the page to see what was done before trying again.'};
        }).then(function (d) {
            busy = false; msg = d; dirty = true;
            if (d.level !== 'error') { list.forEach(function (p) { ticks.delete(key(p)); }); panel = null; }
            draw();
            opt.reload();   // fresh states, amounts and funds; what stays ticked stays ticked
        });
    }

    function onClick(e) {
        var b = e.target.closest('[data-sa]');
        if (!b) { return; }
        e.preventDefault();
        var s = b.dataset.sa;
        if (s === 'clear') { ticks.clear(); panel = null; paint(); draw(); }
        else if (s === 'closemsg') { msg = null; draw(); }
        else if (s === 'cancel') { panel = null; draw(); }
        else if (s === 'group') { group = b.dataset.g; panel = null; draw(); }
        else if (s === 'fill') { fill(); }
        else if (s === 'act') {
            var a = b.dataset.a;
            msg = null;
            if (a === 'save') {
                var over = document.getElementById('saOver');
                if (fit(inGroup()).some(function (x) { return x.over; })) {
                    // Only a payroll approver can go on beyond the funds.
                    if (!over) { msg = {level: 'error', message: 'Not saved: this is more than the free funds. Untick some guards, or save them to the budget and have it funded.'}; draw(); return; }
                    if (over.value.trim().length < 5) { over.focus(); return; }
                }
                send('save', {reason: over ? over.value.trim() : ''});
            } else if (a === 'budget') { send('budget'); }
            else { panel = a; draw(); }
        }
    }
    function onSubmit(e) {
        var f = e.target.closest('.sa-panel');
        if (!f) { return; }
        e.preventDefault();
        var extra = {reason: f.elements.reason ? f.elements.reason.value.trim() : ''};
        if (f.dataset.a === 'topup') {
            extra.amounts = {};
            f.querySelectorAll('.sa-amounts input').forEach(function (i) { extra.amounts[i.dataset.id] = i.value; });
        }
        send(f.dataset.a, extra);
    }
    /** Tick guards still to pay, pay-first ones first, until the free funds of their channel are used. */
    function fill() {
        var room = {};
        Object.keys(funds).forEach(function (c) { room[c] = funds[c].ok ? funds[c].free : 0; });
        ticks.clear();
        opt.list().filter(function (p) { return p.state === 'pay' && !p.no_net && p.to_pay > 0; })
            .map(function (p, i) { return [p, i]; }).sort(function (a, b) { return b[0].priority - a[0].priority || a[1] - b[1]; })
            .forEach(function (x) { var p = x[0]; if (p.to_pay <= room[p.channel] + 0.004) { room[p.channel] -= p.to_pay; ticks.set(key(p), p); } });
        paint(); draw();
    }
    /** Boxes on screen follow the ticks. */
    function paint() {
        opt.body.querySelectorAll('.sp-tick').forEach(function (b) { b.checked = ticks.has(b.value); b.closest('tr').classList.toggle('sp-on', b.checked); });
        var box = opt.body.querySelector('#spTickAll');
        if (box) {
            var l = opt.list().filter(usable), n = l.filter(function (p) { return ticks.has(key(p)); }).length;
            box.checked = n > 0 && n === l.length; box.indeterminate = n > 0 && n < l.length; box.disabled = !l.length;
        }
    }

    return {
        any: any, usable: usable, key: key,
        chip: function (p) {
            var k = p.list || (p.budget ? 'budget' : p.state);
            var t = {pay: 'To pay', budget: 'In budget', saved: 'Pay list · saved', confirmed: 'Pay list · confirmed', paid: 'Paid', held: p.status === 'rejected' ? 'Rejected' : 'On hold', topup: 'Top-up saved', topup_paid: 'Top-up paid'}[k];
            return '<span class="sp-chip sp-chip-' + k + '">' + t + '</span>';
        },
        /** o: {body, reload(), list() rows as filtered, shown(p), listUrl, canDecide} */
        setup: function (o) {
            opt = o; bar = document.getElementById('spActBar');
            bar.addEventListener('click', onClick);
            bar.addEventListener('submit', onSubmit);
            opt.body.addEventListener('change', function (e) {
                if (e.target.matches('.sp-tick')) {
                    var p = people.filter(function (x) { return key(x) === e.target.value; })[0];
                    if (e.target.checked && p) { ticks.set(key(p), p); } else { ticks.delete(e.target.value); }
                } else if (e.target.id === 'spTickAll') {
                    opt.list().filter(usable).forEach(function (p) { if (e.target.checked) { ticks.set(key(p), p); } else { ticks.delete(key(p)); } });
                } else { return; }
                msg = null; panel = null; paint(); draw();
            });
        },
        /** Another list was opened. */
        open: function () { ticks.clear(); group = null; panel = null; msg = null; people = []; funds = {}; if (bar) { bar.innerHTML = ''; } },
        /** The list arrived, or came again after an action: ticks take the fresh rows; who left the list is unticked. */
        loaded: function (d) {
            people = d.people; funds = d.funds || {};
            var by = new Map(people.map(function (p) { return [key(p), p]; }));
            Array.from(ticks.keys()).forEach(function (k) { if (by.has(k)) { ticks.set(k, by.get(k)); } else { ticks.delete(k); } });
        },
        painted: function () { paint(); if (!panel) { draw(); } },
        /** Something changed: the figures on the page behind are old. */
        changed: function () { return dirty; }
    };
})();
</script>
