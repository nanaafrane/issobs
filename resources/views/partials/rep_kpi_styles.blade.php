{{-- The Accounts figure cards (.rep-kpi), as on the Receipts report. button.rep-kpi filters the page; .is-active = chosen. --}}
<style>
    .rep-kpi { display:block; height:100%; border-radius:10px; padding:.9rem 1.1rem; background:#fff; border:1px solid #e5e7eb; color:inherit; }
    .rep-kpi .label { font-size:.72rem; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; }
    .rep-kpi .value { font-size:1.45rem; font-weight:700; line-height:1.3; font-variant-numeric:tabular-nums; }
    .rep-kpi .sub { font-size:.82rem; color:#6b7280; }
    .rep-kpi .progress { height:4px; margin-top:.45rem; }
    a.rep-kpi:hover, button.rep-kpi:hover { border-color:#696cff; }
    a.rep-kpi:hover { box-shadow:0 0 0 2px rgba(105,108,255,.15); }
    button.rep-kpi { width:100%; text-align:left; cursor:pointer; }
    button.rep-kpi.is-active { border-color:#696cff; box-shadow:0 0 0 2px rgba(105,108,255,.25); background:#f8f8ff; }
    .rep-kpi:focus-visible { outline:2px solid #696cff; outline-offset:2px; }
    @media (max-width: 575.98px) { .rep-kpi { padding:.7rem .9rem; } .rep-kpi .value { font-size:1.25rem; } }
</style>
